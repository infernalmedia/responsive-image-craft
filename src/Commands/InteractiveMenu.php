<?php

namespace Infernalmedia\ResponsiveImageCraft\Commands;

use Closure;
use Illuminate\Console\Command;
use Infernalmedia\ResponsiveImageCraft\Commands\Concerns\TranslatesConsole;
use Infernalmedia\ResponsiveImageCraft\Support\Directories;
use Infernalmedia\ResponsiveImageCraft\Support\PackageConfig;
use Infernalmedia\ResponsiveImageCraft\Support\RcloneSyncTransport;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;

/**
 * Interactive hub for the responsive-image-craft commands. A menu routes
 * each choice to the existing command — which keeps its own step-by-step
 * prompts — plus a configuration check and a suggestion to push after a
 * successful generation. Pure routing: every behaviour stays in the
 * delegated command, the hub only sequences them.
 */
final class InteractiveMenu extends Command
{
    use TranslatesConsole;

    protected $signature = 'ric
        {task? : Jump straight to a task (generate, sync, clean, delete-source, check)}';

    protected $description = 'Interactive hub for the responsive-image-craft commands';

    private const string TASK_CHECK = 'check';

    private const string TASK_QUIT = 'quit';

    public function handle(): int
    {
        $task = $this->taskArgument();

        if ($task !== null && ! array_key_exists($task, $this->menu())) {
            $this->error($this->t('menu.unknown_task', ['task' => $task]));
            $this->printTasks();

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->info($this->t('menu.non_interactive'));
            $this->printTasks();

            return self::SUCCESS;
        }

        if ($task !== null) {
            return $this->runTask($task);
        }

        while (true) {
            $task = (string) select(
                $this->t('menu.select_label'),
                $this->menu()
            );

            if ($task === self::TASK_QUIT) {
                return self::SUCCESS;
            }

            $this->runTask($task);
        }
    }

    /**
     * Run one task and, after a successful generation, offer the natural
     * next step of pushing the new files to the remote disk.
     */
    private function runTask(string $task): int
    {
        $exitCode = match ($task) {
            self::TASK_CHECK => $this->check(),
            self::TASK_QUIT => self::SUCCESS,
            default => $this->call('responsive-image-craft:'.$task),
        };

        if (
            $task === 'generate'
            && $exitCode === self::SUCCESS
            && $this->prompted(fn () => confirm(
                label: $this->t('menu.push_confirm'),
                default: false,
            ))
        ) {
            return $this->call('responsive-image-craft:sync', ['--push' => true]);
        }

        return $exitCode;
    }

    /**
     * Preflight: every check prints one line; the task fails when any
     * required check does. rclone is informational only — sync falls
     * back to the flysystem engine without it.
     */
    private function check(): int
    {
        $this->info($this->t('menu.check.title'));

        $ok = true;

        foreach (
            [
                'source_disk' => PackageConfig::sourceDisk(),
                'target_disk' => PackageConfig::targetDisk(),
                'remote_disk' => PackageConfig::remoteDisk(),
            ] as $key => $disk
        ) {
            $ok = $this->report(
                is_array(config("filesystems.disks.{$disk}")),
                $this->t('menu.check.disk_configured', ['key' => $key, 'disk' => $disk]),
                $this->t('menu.check.disk_not_configured', ['key' => $key, 'disk' => $disk]),
            ) && $ok;
        }

        foreach (
            ['source_disk' => PackageConfig::sourceDisk(), 'target_disk' => PackageConfig::targetDisk()] as $key => $disk
        ) {
            $url = config("filesystems.disks.{$disk}.url");

            $ok = $this->report(
                is_string($url) && $url !== '',
                $this->t('menu.check.disk_has_url', ['key' => $key, 'disk' => $disk]),
                $this->t('menu.check.disk_no_url', ['key' => $key, 'disk' => $disk]),
            ) && $ok;
        }

        if (Directories::overlap(
            PackageConfig::sourceDisk(),
            PackageConfig::sourceDirectory(),
            PackageConfig::targetDisk(),
            PackageConfig::targetDirectory()
        )) {
            $this->warn('  ! '.$this->t('menu.check.dirs_overlap'));
        }

        $manifest = PackageConfig::dimensionsManifest();
        $ok = $this->report(
            is_writable($manifest) || (is_dir(dirname($manifest)) && is_writable(dirname($manifest))),
            $this->t('menu.check.manifest_writable', ['manifest' => $manifest]),
            $this->t('menu.check.manifest_not_writable', ['manifest' => $manifest]),
        ) && $ok;

        $binary = RcloneSyncTransport::binaryPath(PackageConfig::rcloneBinary());
        $this->report(
            $binary !== null,
            $this->t('menu.check.rclone_found', ['binary' => $binary ?? '']),
            $this->t('menu.check.rclone_not_found'),
        );

        $this->line($this->t('menu.check.enabled', [
            'state' => PackageConfig::enabled()
                ? $this->t('common.yes')
                : $this->t('common.no'),
        ]));

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function report(bool $passed, string $okMessage, string $failMessage): bool
    {
        if ($passed) {
            $this->line("  ✓ {$okMessage}");
        } else {
            $this->warn("  ✗ {$failMessage}");
        }

        return $passed;
    }

    /**
     * Menu keys map to the delegated command names; labels are translated.
     *
     * @return array<string, string>
     */
    private function menu(): array
    {
        return [
            'generate' => $this->t('menu.tasks.generate'),
            'sync' => $this->t('menu.tasks.sync'),
            'clean' => $this->t('menu.tasks.clean'),
            'delete-source' => $this->t('menu.tasks.delete-source'),
            self::TASK_CHECK => $this->t('menu.tasks.check'),
            self::TASK_QUIT => $this->t('menu.tasks.quit'),
        ];
    }

    private function printTasks(): void
    {
        foreach ($this->menu() as $name => $label) {
            if ($name === self::TASK_QUIT) {
                continue;
            }

            $this->line("  ric {$name} — {$label}");
        }
    }

    private function taskArgument(): ?string
    {
        $task = $this->argument('task');

        return is_string($task) && $task !== '' ? strtolower($task) : null;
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
}
