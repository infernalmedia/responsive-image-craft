<?php

namespace Infernalmedia\ResponsiveImageCraft\Commands;

use Closure;
use Illuminate\Console\Command;
use Infernalmedia\ResponsiveImageCraft\Support\Disks;
use Infernalmedia\ResponsiveImageCraft\Support\FlysystemSyncTransport;
use Infernalmedia\ResponsiveImageCraft\Support\PackageConfig;
use Infernalmedia\ResponsiveImageCraft\Support\RcloneSyncTransport;
use Infernalmedia\ResponsiveImageCraft\Support\SyncDiff;
use Infernalmedia\ResponsiveImageCraft\Support\SyncListing;
use Infernalmedia\ResponsiveImageCraft\Support\SyncTransport;
use Throwable;

use function Laravel\Prompts\select;

/**
 * Synchronizes the media directories — the configured source directory,
 * the extra sync_directories and the generated variants — between a local
 * staging disk and a remote disk (typically a DigitalOcean Space), copying
 * only missing or outdated files. Day-to-day, apps point their disks at
 * the remote and never pull anything; the pull direction exists to stage
 * a local checkout for media curation. Transfers are strictly additive:
 * deletion belongs to the clean and delete-source commands, whose
 * source-based semantics are safe in multi-developer workflows.
 */
final class SyncResponsiveImages extends Command
{
    protected $signature = 'responsive-image-craft:sync
        {--push : Upload local files to the remote disk}
        {--pull : Download files from the remote disk to the local disk}
        {--local-disk= : Local staging disk (default: the configured target disk)}
        {--remote-disk= : Remote disk (default: the configured remote disk)}
        {--variants-only : Synchronize only the generated variants directory}
        {--force : Transfer files even when they look up to date}
        {--dry-run : List the files that would be transferred without copying}
        {--engine= : Force the transfer engine: rclone or flysystem}';

    protected $description = 'Synchronize media directories between the local staging disk and a remote disk';

    private const string DIRECTION_PUSH = 'push';

    private const string DIRECTION_PULL = 'pull';

    public function handle(): int
    {
        if ($this->option('push') && $this->option('pull')) {
            $this->error('Use either --push or --pull, not both.');

            return self::FAILURE;
        }

        $localDisk = $this->resolveDisk('local-disk', 'Which local disk holds the staging files?', PackageConfig::targetDisk());
        $remoteDisk = $this->resolveDisk('remote-disk', 'Which remote disk should be synchronized?', PackageConfig::remoteDisk());
        $direction = $this->resolveDirection();
        $transport = $this->resolveTransport($localDisk, $remoteDisk);

        if ($transport === null) {
            return self::FAILURE;
        }

        $exitCode = self::SUCCESS;

        foreach ($this->directories() as $directory) {
            $exitCode |= $this->syncDirectory($transport, $localDisk, $remoteDisk, $direction, $directory);
        }

        return $exitCode === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Directories to synchronize: the media directories (source directory
     * plus the extra sync_directories) and the generated variants
     * directory. --variants-only restricts the set to the variants.
     *
     * @return string[]
     */
    private function directories(): array
    {
        $directories = $this->option('variants-only')
            ? []
            : PackageConfig::mediaDirectories();

        $directories[] = PackageConfig::targetDirectory();

        return array_values(array_unique($directories));
    }

    private function syncDirectory(
        SyncTransport $transport,
        string $localDisk,
        string $remoteDisk,
        string $direction,
        string $directory
    ): int {
        $pushing = $direction === self::DIRECTION_PUSH;

        [$sourceDisk, $destinationDisk] = $pushing ? [$localDisk, $remoteDisk] : [$remoteDisk, $localDisk];

        $source = SyncListing::files($sourceDisk, $directory);
        $destination = SyncListing::files($destinationDisk, $directory);
        $transfers = SyncDiff::transfers($source, $destination, (bool) $this->option('force'));

        $this->info(
            $pushing
                ? "{$directory}: pushing [{$localDisk}] → [{$remoteDisk}]"
                : "{$directory}: pulling [{$remoteDisk}] → [{$localDisk}]"
        );

        if ($transfers === []) {
            $this->info('Everything is already up to date.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            foreach ($transfers as $file) {
                $this->line("  - {$file}");
            }

            $this->info(count($transfers).' files would be transferred.');

            return self::SUCCESS;
        }

        $progressBar = $this->output->createProgressBar(count($transfers));
        $progressBar->start();

        try {
            $transport->transfer(
                $sourceDisk,
                $directory,
                $destinationDisk,
                $directory,
                $transfers,
                function (string $file) use ($progressBar): void {
                    $progressBar->advance();
                }
            );
        } catch (Throwable $exception) {
            $progressBar->clear();
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $progressBar->finish();
        $this->newLine(2);
        $this->info(count($transfers).' files transferred.');

        return self::SUCCESS;
    }

    private function resolveDirection(): string
    {
        if ($this->option('pull')) {
            return self::DIRECTION_PULL;
        }

        if ($this->option('push')) {
            return self::DIRECTION_PUSH;
        }

        $direction = $this->prompted(fn () => select(
            label: 'Which direction should be synchronized?',
            options: [
                self::DIRECTION_PUSH => 'Push — upload local files to the remote disk',
                self::DIRECTION_PULL => 'Pull — download remote files to the local disk',
            ],
            default: self::DIRECTION_PUSH,
        ));

        return $direction === self::DIRECTION_PULL ? self::DIRECTION_PULL : self::DIRECTION_PUSH;
    }

    private function resolveTransport(string $localDisk, string $remoteDisk): ?SyncTransport
    {
        $engine = $this->stringOption('engine');

        if ($engine === 'flysystem') {
            $this->info('Using the flysystem engine.');

            return new FlysystemSyncTransport;
        }

        if ($engine === 'rclone') {
            $binary = RcloneSyncTransport::binaryPath(PackageConfig::rcloneBinary());

            if ($binary === null) {
                $this->error('The rclone binary is not installed or not in PATH.');

                return null;
            }

            if (! RcloneSyncTransport::supports($localDisk, $remoteDisk)) {
                $this->error('rclone requires one local disk and one s3 disk — falling back is not possible with --engine=rclone.');

                return null;
            }

            $this->info('Using the rclone engine.');

            return new RcloneSyncTransport($binary);
        }

        if ($engine !== null) {
            $this->error("Unknown engine [{$engine}] — use rclone or flysystem.");

            return null;
        }

        $binary = RcloneSyncTransport::binaryPath(PackageConfig::rcloneBinary());

        if ($binary !== null && RcloneSyncTransport::supports($localDisk, $remoteDisk)) {
            $this->info('Using the rclone engine.');

            return new RcloneSyncTransport($binary);
        }

        $this->info('Using the flysystem engine.');

        return new FlysystemSyncTransport;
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
}
