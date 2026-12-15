<?php

namespace Infernalmedia\ResponsiveImageCraft\Commands;

use Closure;
use Illuminate\Console\Command;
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
    protected $signature = 'ric
        {task? : Jump straight to a task (generate, sync, clean, delete-source, check)}';

    protected $description = 'Interactive hub for the responsive-image-craft commands';

    private const string TASK_CHECK = 'check';

    private const string TASK_QUIT = 'quit';

    /** @var array<string, string> */
    private const array MENU = [
        'generate' => 'Generate responsive image variants',
        'sync' => 'Synchronize media with a remote disk',
        'clean' => 'Clean up stale variants',
        'delete-source' => 'Delete a source image and its variants',
        self::TASK_CHECK => 'Check configuration',
        self::TASK_QUIT => 'Quit',
    ];

    public function handle(): int
    {
        $task = $this->taskArgument();

        if ($task !== null && ! array_key_exists($task, self::MENU)) {
            $this->error("Unknown task [{$task}].");
            $this->printTasks();

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->info('This command is interactive — call a task directly instead:');
            $this->printTasks();

            return self::SUCCESS;
        }

        if ($task !== null) {
            return $this->runTask($task);
        }

        while (true) {
            $task = (string) select('What do you want to do?', self::MENU);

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
                label: 'Push the generated files to the remote disk?',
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
        $this->info('Checking configuration…');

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
                "{$key} [{$disk}] is a configured filesystem disk",
                "{$key} [{$disk}] is not a configured filesystem disk",
            ) && $ok;
        }

        foreach (
            ['source_disk' => PackageConfig::sourceDisk(), 'target_disk' => PackageConfig::targetDisk()] as $key => $disk
        ) {
            $url = config("filesystems.disks.{$disk}.url");

            $ok = $this->report(
                is_string($url) && $url !== '',
                "{$key} [{$disk}] has a url — rendered URLs will be prefixed",
                "{$key} [{$disk}] has no url — rendering will throw InvalidDiskException",
            ) && $ok;
        }

        $manifest = PackageConfig::dimensionsManifest();
        $ok = $this->report(
            is_writable($manifest) || (is_dir(dirname($manifest)) && is_writable(dirname($manifest))),
            "dimensions manifest [{$manifest}] is writable",
            "dimensions manifest [{$manifest}] is not writable",
        ) && $ok;

        $binary = RcloneSyncTransport::binaryPath(PackageConfig::rcloneBinary());
        $this->report(
            $binary !== null,
            "rclone binary found at [{$binary}] — the fast sync engine will be used",
            'rclone binary not found — sync will fall back to the flysystem engine',
        );

        $this->line('  responsive images enabled: '.(PackageConfig::enabled() ? 'yes' : 'no'));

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

    private function printTasks(): void
    {
        foreach (self::MENU as $name => $label) {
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
