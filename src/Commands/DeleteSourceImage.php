<?php

namespace Infernalmedia\ResponsiveImageCraft\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\ImageInfoFromString;
use Infernalmedia\ResponsiveImageCraft\Support\DimensionsManifest;
use Infernalmedia\ResponsiveImageCraft\Support\Disks;
use Infernalmedia\ResponsiveImageCraft\Support\GenerationOptions;
use Infernalmedia\ResponsiveImageCraft\Support\ImageProcessor;
use Infernalmedia\ResponsiveImageCraft\Support\PackageConfig;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Deletes a source image and everything generation produced from it: the
 * source file on the source disk, every variant and full-size conversion
 * on the target disk, and its dimensions manifest entry. This is the only
 * supported way to remove an original — sync is additive and clean only
 * manages variants.
 */
final class DeleteSourceImage extends Command
{
    protected $signature = 'responsive-image-craft:delete-source
        {path? : Source image path, relative to the source disk}
        {--source-disk= : Disk the source image lives on}
        {--target-disk= : Disk where variants live}
        {--dry-run : List what would be deleted without deleting}
        {--force : Delete without asking for confirmation}';

    protected $description = 'Delete a source image, its generated variants and its dimensions manifest entry';

    public function handle(): int
    {
        $sourceDisk = $this->resolveDisk(
            'source-disk',
            'Which disk contains the source image?',
            PackageConfig::sourceDisk()
        );
        $targetDisk = $this->resolveDisk(
            'target-disk',
            'Which disk contains the generated variants?',
            PackageConfig::targetDisk()
        );

        $path = $this->stringArgument('path') ?? $this->prompted(fn () => text(
            label: 'Path to the source image on the source disk',
            required: true,
        ));

        if (! is_string($path) || trim($path) === '') {
            $this->error('A source image path is required.');

            return self::FAILURE;
        }

        $image = new ImageInfoFromString($path, $sourceDisk);

        if (! $image->isSupportedFile()) {
            $this->error("[{$image->getRelativePathname()}] is not a supported source image.");

            return self::FAILURE;
        }

        $baseKey = (new ImageProcessor(GenerationOptions::fromConfig()))->manifestKey($image);
        $targets = $this->targets($sourceDisk, $targetDisk, $image, $baseKey);
        $manifest = DimensionsManifest::load(PackageConfig::dimensionsManifest());

        if ($targets === [] && $manifest->dimensions($baseKey) === null) {
            $this->info("Nothing found for [{$image->getRelativePathname()}].");

            return self::SUCCESS;
        }

        foreach ($targets as [$disk, $file]) {
            $this->line("[{$disk}] {$file}");
        }

        if ($manifest->dimensions($baseKey) !== null) {
            $this->line('dimensions manifest entry');
        }

        if ($this->option('dry-run')) {
            $this->info(count($targets).' files would be deleted.');

            return self::SUCCESS;
        }

        if (! $this->confirmDeletion(count($targets))) {
            $this->info('Aborted — nothing was deleted.');

            return self::SUCCESS;
        }

        foreach ($targets as [$disk, $file]) {
            try {
                Storage::disk($disk)->delete($file);
            } catch (Throwable $exception) {
                $this->warn("[{$disk}] {$file}: {$exception->getMessage()}");
            }
        }

        if ($manifest->dimensions($baseKey) !== null) {
            $manifest->forget($baseKey);
            $manifest->save(PackageConfig::dimensionsManifest());
        }

        $this->info(count($targets).' files deleted.');

        return self::SUCCESS;
    }

    /**
     * Every file to delete: the source itself plus its variants and
     * full-size conversions on the target disk.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function targets(
        string $sourceDisk,
        string $targetDisk,
        ImageInfoFromString $image,
        string $baseKey
    ): array {
        $targets = [];

        if (Storage::disk($sourceDisk)->exists($image->getRelativePathname())) {
            $targets[] = [$sourceDisk, $image->getRelativePathname()];
        }

        $spacer = preg_quote(PackageConfig::filenameSpacer(), '/');
        $formats = array_unique(array_merge(
            PackageConfig::inputFormats(),
            PackageConfig::outputFormats()
        ));

        foreach (Storage::disk($targetDisk)->allFiles(PackageConfig::targetDirectory()) as $file) {
            $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

            if (! in_array($extension, $formats, true)) {
                continue;
            }

            $withoutExtension = substr($file, 0, -(strlen($extension) + 1));

            if ($withoutExtension === $baseKey || preg_match('/^'.preg_quote($baseKey, '/').$spacer.'\d+$/', $withoutExtension) === 1) {
                $targets[] = [$targetDisk, $file];
            }
        }

        return $targets;
    }

    /**
     * Ask before deleting when interactive and --force is not given;
     * proceed otherwise.
     */
    private function confirmDeletion(int $count): bool
    {
        if ($this->option('force')) {
            return true;
        }

        $confirmed = $this->prompted(fn () => confirm(
            label: "Delete the source image and {$count} related files?",
            default: false,
        ));

        return $confirmed ?? true;
    }

    private function resolveDisk(string $option, string $label, string $default): string
    {
        $disk = $this->stringOption($option) ?? $this->prompted(fn () => select(
            label: $label,
            options: Disks::all($default),
            default: $default,
        ));

        return is_string($disk) && $disk !== '' ? $disk : $default;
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

    private function stringArgument(string $name): ?string
    {
        $value = $this->argument($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
