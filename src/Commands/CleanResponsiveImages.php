<?php

namespace Infernalmedia\ResponsiveImageCraft\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\Commands\Concerns\TranslatesConsole;
use Infernalmedia\ResponsiveImageCraft\ImageInfoFromString;
use Infernalmedia\ResponsiveImageCraft\Support\DimensionsManifest;
use Infernalmedia\ResponsiveImageCraft\Support\Disks;
use Infernalmedia\ResponsiveImageCraft\Support\PackageConfig;
use Infernalmedia\ResponsiveImageCraft\Support\Paths;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Deletes target variants that generation would never produce anymore:
 * orphans whose source image is gone, and files that no longer match the
 * configured sizes/formats. Sources are the shared source of truth — since
 * they are either committed or on the shared remote disk, a variant backed
 * by an existing source is never deleted, which keeps the command safe in
 * multi-developer workflows.
 *
 * Files that cannot be variant or full-size outputs (foreign extensions)
 * are never considered, and only the target directory is scanned — but
 * any recognized image file inside it with no backing source is deleted,
 * so keep the directory dedicated to generated variants.
 *
 * Manifest entries whose source is gone are pruned along the way.
 */
final class CleanResponsiveImages extends Command
{
    use TranslatesConsole;

    private const string REASON_ORPHAN = 'orphan';

    private const string REASON_OUTDATED = 'outdated';

    protected $signature = 'responsive-image-craft:clean
        {--source-disk= : Disk to scan for source images}
        {--target-disk= : Disk where variants live}
        {--relative-source-path= : Directory scanned on the source disk}
        {--target-directory= : Directory scanned on the target disk}
        {--dry-run : List stale files without deleting them}';

    protected $description = 'Delete responsive image variants whose source image no longer exists or that no longer match the configuration';

    public function handle(): int
    {
        $sourceDisk = $this->resolveDisk(
            'source-disk',
            $this->t('prompts.source_disk'),
            PackageConfig::sourceDisk()
        );
        $targetDisk = $this->resolveDisk(
            'target-disk',
            $this->t('prompts.target_disk'),
            PackageConfig::targetDisk()
        );
        $sourceDirectory = $this->resolveDirectory(
            'relative-source-path',
            $this->t('prompts.source_directory'),
            PackageConfig::sourceDirectory(),
            $sourceDisk
        );
        $targetDirectory = $this->resolveDirectory(
            'target-directory',
            $this->t('prompts.target_directory'),
            PackageConfig::targetDirectory(),
            $targetDisk
        );

        foreach ([$sourceDirectory, $targetDirectory] as $path) {
            if (! Paths::isContained($path)) {
                $this->error($this->t('common.invalid_path', ['path' => $path]));

                return self::FAILURE;
            }
        }

        $sourceKeys = $this->sourceKeys($sourceDisk, $sourceDirectory);
        $formats = array_unique(array_merge(
            PackageConfig::inputFormats(),
            PackageConfig::outputFormats()
        ));

        /** @var array<string, string> $stale file => reason */
        $stale = collect(Storage::disk($targetDisk)->allFiles($targetDirectory))
            ->mapWithKeys(fn (string $file) => [
                $file => $this->staleReason($file, $targetDirectory, $sourceDirectory, $sourceKeys, $formats),
            ])
            ->filter()
            ->all();

        if ($stale === []) {
            $this->info($this->t('clean.none'));

            return self::SUCCESS;
        }

        foreach (array_keys($stale) as $file) {
            $this->line($file);
        }

        if ($this->option('dry-run')) {
            $this->info($this->tChoice('clean.would_delete', count($stale)));

            return self::SUCCESS;
        }

        if (! $this->confirmDeletion(count($stale))) {
            $this->info($this->t('common.aborted'));

            return self::SUCCESS;
        }

        $manifest = DimensionsManifest::load(PackageConfig::dimensionsManifest());
        $pruned = false;

        foreach ($stale as $file => $reason) {
            Storage::disk($targetDisk)->delete($file);

            if ($reason === self::REASON_ORPHAN && $manifest->dimensions($this->manifestKey($file)) !== null) {
                $manifest->forget($this->manifestKey($file));
                $pruned = true;
            }
        }

        if ($pruned) {
            $manifest->save(PackageConfig::dimensionsManifest());
        }

        $this->info($this->tChoice('clean.deleted', count($stale)));

        return self::SUCCESS;
    }

    /**
     * Source images keyed by full path without extension, with the source
     * extension as value — needed to apply the skip-format rules.
     *
     * @return array<string, string>
     */
    private function sourceKeys(string $sourceDisk, string $sourceDirectory): array
    {
        return collect(Storage::disk($sourceDisk)->allFiles($sourceDirectory))
            ->map(fn (string $file) => new ImageInfoFromString($file, $sourceDisk))
            ->filter(fn (ImageInfoFromString $image) => $image->isSupportedFile())
            ->mapWithKeys(fn (ImageInfoFromString $image) => [
                $image->getRelativePathnameWithoutExtension() => $image->getFileExtension(),
            ])
            ->all();
    }

    private function resolveDisk(string $option, string $label, string $default): string
    {
        $disk = $this->stringOption($option) ?? $this->prompted(fn () => select(
            label: $label,
            options: Disks::options($default),
            default: $default,
        ));

        return is_string($disk) && $disk !== '' ? $disk : $default;
    }

    private function resolveDirectory(string $option, string $label, string $default, string $disk): string
    {
        $directory = $this->stringOption($option) ?? $this->prompted(fn () => text(
            label: $label,
            default: $default,
            hint: $this->t('prompts.on_disk', ['disk' => Disks::describe($disk)]),
        ));

        return is_string($directory) && $directory !== '' ? $directory : $default;
    }

    /**
     * Ask before deleting when interactive; proceed otherwise.
     */
    private function confirmDeletion(int $count): bool
    {
        return $this->prompted(fn () => confirm(
            label: $this->tChoice('clean.confirm', $count),
            default: false,
        )) ?? true;
    }

    /**
     * Run the given prompt only when the console is interactive.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $prompt
     * @return TValue|null
     */
    private function prompted(Closure $prompt): mixed
    {
        return $this->input->isInteractive() ? $prompt() : null;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The manifest key for a target file: its path without extension,
     * minus the @{width} variant suffix.
     */
    private function manifestKey(string $file): string
    {
        $withoutExtension = substr($file, 0, -(strlen(pathinfo($file, PATHINFO_EXTENSION)) + 1));

        return (string) preg_replace(
            '/'.preg_quote(PackageConfig::filenameSpacer(), '/').'\d+$/',
            '',
            $withoutExtension
        );
    }

    /**
     * Why a target file is stale: orphaned from any source image
     * (REASON_ORPHAN), or no longer produced by the configured
     * sizes/formats (REASON_OUTDATED). Null when the file is current.
     *
     * @param  array<string, string>  $sourceKeys
     * @param  string[]  $formats
     */
    private function staleReason(
        string $file,
        string $targetDirectory,
        string $sourceDirectory,
        array $sourceKeys,
        array $formats
    ): ?string {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        // Foreign extensions are never touched — the target disk may hold
        // unrelated content on a shared bucket.
        if (! in_array($extension, $formats, true)) {
            return null;
        }

        $relative = $this->stripDirectoryPrefix($file, $targetDirectory);
        $directory = pathinfo($relative, PATHINFO_DIRNAME);
        $name = pathinfo($relative, PATHINFO_FILENAME);
        $spacer = preg_quote(PackageConfig::filenameSpacer(), '/');

        $variant = preg_match('/^(.*)'.$spacer.'(\d+)$/', $name, $matches) === 1;

        if ($variant) {
            $name = $matches[1];
            $width = (int) $matches[2];
        }

        $baseKey = implode('/', array_filter(
            [trim($sourceDirectory, '/'), $directory === '.' ? '' : $directory, $name],
            fn (string $part) => $part !== ''
        ));

        $sourceExtension = $sourceKeys[$baseKey] ?? null;

        if ($sourceExtension === null) {
            return self::REASON_ORPHAN;
        }

        // Formats the generation never produces for this source are stale,
        // whether the file is a sized variant or a full-size conversion.
        $skipped = PackageConfig::skipFormats()[$sourceExtension] ?? [];

        if ($extension !== $sourceExtension && in_array($extension, $skipped, true)) {
            return self::REASON_OUTDATED;
        }

        if (! $variant) {
            // Full-size outputs are expected when the format still is —
            // converted formats no longer in output_formats are stale.
            return $extension !== $sourceExtension
                && ! in_array($extension, PackageConfig::outputFormats(), true)
                    ? self::REASON_OUTDATED
                    : null;
        }

        if (! in_array($width, PackageConfig::sizes(), true)) {
            return self::REASON_OUTDATED;
        }

        return in_array($extension, PackageConfig::outputFormats(), true)
            ? null
            : self::REASON_OUTDATED;
    }

    /**
     * Strip the target directory prefix from a file path, keeping the path
     * unchanged when it lives outside of it.
     */
    private function stripDirectoryPrefix(string $file, string $directory): string
    {
        $prefix = trim($directory, '/');

        if ($prefix === '') {
            return $file;
        }

        return str_starts_with($file, $prefix.'/')
            ? substr($file, strlen($prefix) + 1)
            : $file;
    }
}
