<?php

namespace Infernalmedia\ResponsiveImageCraft\Commands;

use Closure;
use Illuminate\Console\Command;
use Infernalmedia\ResponsiveImageCraft\Commands\Concerns\TranslatesConsole;
use Infernalmedia\ResponsiveImageCraft\Support\Disks;
use Infernalmedia\ResponsiveImageCraft\Support\FlysystemSyncTransport;
use Infernalmedia\ResponsiveImageCraft\Support\PackageConfig;
use Infernalmedia\ResponsiveImageCraft\Support\RcloneSyncTransport;
use Infernalmedia\ResponsiveImageCraft\Support\SyncDiff;
use Infernalmedia\ResponsiveImageCraft\Support\SyncListing;
use Infernalmedia\ResponsiveImageCraft\Support\SyncTransport;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;

/**
 * Synchronizes the media directories — the configured source directory,
 * the extra sync_directories and the generated variants — between a local
 * working-copy disk and a remote disk (typically a DigitalOcean Space),
 * copying only missing or outdated files. Day-to-day, apps point their
 * disks at the remote and never pull anything; the pull direction exists
 * to assemble a local working copy for media curation — a scratch area
 * on a local disk, unrelated to any staging environment. Transfers are
 * strictly additive: deletion belongs to the clean and delete-source
 * commands, whose source-based semantics are safe in multi-developer
 * workflows.
 */
final class SyncResponsiveImages extends Command
{
    use TranslatesConsole;

    protected $signature = 'responsive-image-craft:sync
        {--push : Upload local files to the remote disk}
        {--pull : Download files from the remote disk to the local disk}
        {--local-disk= : Local disk holding the working copy (default: the first local source/target disk)}
        {--remote-disk= : Remote disk (default: the configured remote disk)}
        {--variants-only : Synchronize only the generated variants directory}
        {--force : Transfer files even when they look up to date}
        {--dry-run : List the files that would be transferred without copying}
        {--engine= : Force the transfer engine: rclone or flysystem}';

    protected $description = 'Synchronize media directories between a local working copy and a remote disk';

    private const string DIRECTION_PUSH = 'push';

    private const string DIRECTION_PULL = 'pull';

    public function handle(): int
    {
        if ($this->option('push') && $this->option('pull')) {
            $this->error($this->t('sync.direction_conflict'));

            return self::FAILURE;
        }

        $direction = $this->resolveDirection();
        $localDisk = $this->resolveDisk(
            'local-disk',
            $direction === self::DIRECTION_PULL
                ? $this->t('sync.local_disk_pull')
                : $this->t('sync.local_disk_push'),
            $this->defaultLocalDisk()
        );
        $remoteDisk = $this->resolveDisk(
            'remote-disk',
            $this->t('sync.remote_disk'),
            PackageConfig::remoteDisk()
        );
        $transport = $this->resolveTransport($localDisk, $remoteDisk);

        if ($transport === null) {
            return self::FAILURE;
        }

        $pushing = $direction === self::DIRECTION_PUSH;
        $plans = [];

        foreach ($this->directories() as $directory) {
            $plan = $this->planDirectory($pushing, $localDisk, $remoteDisk, $directory);

            if ($plan !== null) {
                $plans[] = $plan;
            }
        }

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $total = array_sum(array_map(
            fn (array $plan) => count($plan['transfers']),
            $plans
        ));

        if ($total > 0 && ! $this->confirmTransfer($total)) {
            $this->info($this->t('sync.aborted'));

            return self::SUCCESS;
        }

        $exitCode = self::SUCCESS;

        foreach ($plans as $plan) {
            $exitCode |= $this->transferDirectory($transport, $plan);
        }

        return $exitCode === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Working-copy default: the first configured source/target disk
     * backed by a local driver — a remote default would silently point
     * the sync at itself in remote-first setups.
     */
    private function defaultLocalDisk(): string
    {
        foreach ([PackageConfig::targetDisk(), PackageConfig::sourceDisk()] as $disk) {
            if (config("filesystems.disks.{$disk}.driver") === 'local') {
                return $disk;
            }
        }

        return PackageConfig::sourceDisk();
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

    /**
     * Diff one synchronized directory and print what was found. Returns
     * the transfer plan when files need copying — null on dry-run or
     * when the directory is already up to date.
     *
     * @return array{sourceDisk: string, destinationDisk: string, directory: string, transfers: string[]}|null
     */
    private function planDirectory(
        bool $pushing,
        string $localDisk,
        string $remoteDisk,
        string $directory
    ): ?array {
        [$sourceDisk, $destinationDisk] = $pushing ? [$localDisk, $remoteDisk] : [$remoteDisk, $localDisk];

        $transfers = SyncDiff::transfers(
            SyncListing::files($sourceDisk, $directory),
            SyncListing::files($destinationDisk, $directory),
            (bool) $this->option('force')
        );

        $this->info($this->t(
            $pushing ? 'sync.pushing' : 'sync.pulling',
            ['directory' => $directory, 'local' => $localDisk, 'remote' => $remoteDisk]
        ));

        if ($transfers === []) {
            $this->info($this->t('sync.up_to_date'));

            return null;
        }

        if ($this->option('dry-run')) {
            foreach ($transfers as $file) {
                $this->line("  - {$file}");
            }

            $this->info($this->tChoice('sync.would_transfer', count($transfers)));

            return null;
        }

        return compact('sourceDisk', 'destinationDisk', 'directory', 'transfers');
    }

    /**
     * @param  array{sourceDisk: string, destinationDisk: string, directory: string, transfers: string[]}  $plan
     */
    private function transferDirectory(SyncTransport $transport, array $plan): int
    {
        $progressBar = $this->output->createProgressBar(count($plan['transfers']));
        $progressBar->start();

        try {
            $transport->transfer(
                $plan['sourceDisk'],
                $plan['directory'],
                $plan['destinationDisk'],
                $plan['directory'],
                $plan['transfers'],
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
        $this->info($this->tChoice('sync.transferred', count($plan['transfers'])));

        return self::SUCCESS;
    }

    /**
     * Recap and ask before transferring when interactive; proceed
     * otherwise.
     */
    private function confirmTransfer(int $count): bool
    {
        return $this->prompted(fn () => confirm(
            label: $this->tChoice('sync.confirm', $count),
            default: false,
        )) ?? true;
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
            label: $this->t('sync.select_direction'),
            options: [
                self::DIRECTION_PUSH => $this->t('sync.direction_push'),
                self::DIRECTION_PULL => $this->t('sync.direction_pull'),
            ],
            default: self::DIRECTION_PUSH,
        ));

        return $direction === self::DIRECTION_PULL ? self::DIRECTION_PULL : self::DIRECTION_PUSH;
    }

    private function resolveTransport(string $localDisk, string $remoteDisk): ?SyncTransport
    {
        $engine = $this->stringOption('engine');

        if ($engine === 'flysystem') {
            $this->info($this->t('sync.engine_flysystem'));

            return new FlysystemSyncTransport;
        }

        if ($engine === 'rclone') {
            $binary = RcloneSyncTransport::binaryPath(PackageConfig::rcloneBinary());

            if ($binary === null) {
                $this->error($this->t('sync.rclone_missing'));

                return null;
            }

            if (! RcloneSyncTransport::supports($localDisk, $remoteDisk)) {
                $this->error($this->t('sync.rclone_requires_s3'));

                return null;
            }

            $this->info($this->t('sync.engine_rclone'));

            return new RcloneSyncTransport($binary);
        }

        if ($engine !== null) {
            $this->error($this->t('sync.unknown_engine', ['engine' => $engine]));

            return null;
        }

        $binary = RcloneSyncTransport::binaryPath(PackageConfig::rcloneBinary());

        if ($binary !== null && RcloneSyncTransport::supports($localDisk, $remoteDisk)) {
            $this->info($this->t('sync.engine_rclone'));

            return new RcloneSyncTransport($binary);
        }

        $this->info($this->t('sync.engine_flysystem'));

        return new FlysystemSyncTransport;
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
