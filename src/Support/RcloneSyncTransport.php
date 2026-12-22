<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

use Closure;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\TemporaryDirectory\TemporaryDirectory;

/**
 * Transfers files through the rclone binary: parallel transfers, native
 * skipping and retries. Used when rclone is installed, one disk is a local
 * driver and the other an s3 driver — the remote is described through
 * RCLONE_CONFIG_* environment variables so credentials never hit argv.
 * Progress is live: each file's afterFile callback fires as soon as its
 * "Copied" line shows up in the rclone output, with unannounced files
 * reported once the run completes.
 */
final class RcloneSyncTransport implements SyncTransport
{
    private const string REMOTE_NAME = 'ricsync';

    public function __construct(
        private readonly string $binary = 'rclone'
    ) {}

    /**
     * Whether rclone can handle a transfer between the two disks: one must
     * be a local driver and the other an s3 driver.
     */
    public static function supports(string $diskA, string $diskB): bool
    {
        $drivers = [
            config("filesystems.disks.{$diskA}.driver"),
            config("filesystems.disks.{$diskB}.driver"),
        ];

        return in_array('local', $drivers, true) && in_array('s3', $drivers, true);
    }

    /**
     * rclone binary path, or null when not installed.
     */
    public static function binaryPath(string $binary = 'rclone'): ?string
    {
        $which = trim((string) shell_exec('which '.escapeshellarg($binary).' 2>/dev/null'));

        return $which === '' ? null : $which;
    }

    public function transfer(
        string $sourceDisk,
        string $sourceDirectory,
        string $destinationDisk,
        string $destinationDirectory,
        array $files,
        ?Closure $afterFile = null
    ): void {
        if ($files === []) {
            return;
        }

        $s3Disk = $this->s3Disk($sourceDisk, $destinationDisk);
        $temporaryDirectory = (new TemporaryDirectory)->create();
        $reported = [];
        $buffer = '';

        try {
            $filesFrom = $temporaryDirectory->path('files.txt');
            file_put_contents($filesFrom, implode("\n", $files)."\n");

            $result = Process::env(self::remoteEnv((array) config("filesystems.disks.{$s3Disk}")))
                ->timeout(3600)
                ->start([
                    $this->binary,
                    'copy',
                    $this->spec($sourceDisk, $sourceDirectory, $s3Disk),
                    $this->spec($destinationDisk, $destinationDirectory, $s3Disk),
                    '--files-from',
                    $filesFrom,
                    '--transfers',
                    '8',
                    '--checkers',
                    '8',
                    '--stats-one-line',
                    '-v',
                ], function (string $type, string $output) use (&$buffer, &$reported, $files, $afterFile): void {
                    $buffer .= $output;

                    while (($end = strpos($buffer, "\n")) !== false) {
                        $file = self::copiedFile(substr($buffer, 0, $end));
                        $buffer = substr($buffer, $end + 1);

                        if ($file !== null && in_array($file, $files, true) && ! isset($reported[$file])) {
                            $reported[$file] = true;
                            $afterFile?->__invoke($file);
                        }
                    }
                })
                ->wait();

            if ($result->failed()) {
                throw new RuntimeException(
                    'rclone exited with code '.$result->exitCode().': '.trim($result->errorOutput())
                );
            }
        } finally {
            $temporaryDirectory->delete();
        }

        if ($afterFile !== null) {
            foreach ($files as $file) {
                if (! isset($reported[$file])) {
                    $afterFile($file);
                }
            }
        }
    }

    /**
     * The file a verbose rclone output line reports as copied
     * ("INFO  : name: Copied (new)"), or null for any other line.
     */
    public static function copiedFile(string $line): ?string
    {
        if (preg_match('/INFO\s+:\s+(.+?):\s*Copied/', $line, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Environment variables describing the s3 disk as an rclone remote.
     * Keys/secrets travel through the process environment, never argv.
     *
     * @param  array<string, mixed>  $diskConfig
     * @return array<string, string>
     */
    public static function remoteEnv(array $diskConfig): array
    {
        $endpoint = self::endpoint($diskConfig);

        return array_filter([
            'RCLONE_CONFIG_'.strtoupper(self::REMOTE_NAME).'_TYPE' => 's3',
            'RCLONE_CONFIG_'.strtoupper(self::REMOTE_NAME).'_PROVIDER' => self::provider($endpoint),
            'RCLONE_CONFIG_'.strtoupper(self::REMOTE_NAME).'_ACCESS_KEY_ID' => (string) ($diskConfig['key'] ?? ''),
            'RCLONE_CONFIG_'.strtoupper(self::REMOTE_NAME).'_SECRET_ACCESS_KEY' => (string) ($diskConfig['secret'] ?? ''),
            'RCLONE_CONFIG_'.strtoupper(self::REMOTE_NAME).'_ENDPOINT' => $endpoint,
            'RCLONE_CONFIG_'.strtoupper(self::REMOTE_NAME).'_REGION' => (string) ($diskConfig['region'] ?? ''),
            'RCLONE_CONFIG_'.strtoupper(self::REMOTE_NAME).'_ACL' => 'public-read',
        ], fn (string $value) => $value !== '');
    }

    /**
     * rclone provider matching the endpoint, e.g. DigitalOcean for Spaces.
     */
    public static function provider(string $endpoint): string
    {
        return match (true) {
            str_contains($endpoint, 'digitaloceanspaces.com') => 'DigitalOcean',
            str_contains($endpoint, 'amazonaws.com') => 'AWS',
            default => 'Other',
        };
    }

    /**
     * rclone location of a directory on the given disk: an absolute path
     * for local disks, `remote:bucket/prefix` for the s3 one.
     *
     * @param  array<string, mixed>  $s3Config
     */
    public static function location(array $s3Config, string $directory): string
    {
        $bucket = (string) ($s3Config['bucket'] ?? '');
        $root = trim((string) ($s3Config['root'] ?? ''), '/');
        $directory = trim($directory, '/');

        $prefix = implode('/', array_filter(
            [$root, $directory],
            fn (string $part) => $part !== ''
        ));

        return $prefix === ''
            ? self::REMOTE_NAME.":{$bucket}"
            : self::REMOTE_NAME.":{$bucket}/{$prefix}";
    }

    /**
     * @param  array<string, mixed>  $diskConfig
     */
    private static function endpoint(array $diskConfig): string
    {
        return (string) preg_replace(
            '#^https?://#',
            '',
            (string) ($diskConfig['endpoint'] ?? '')
        );
    }

    private function s3Disk(string $sourceDisk, string $destinationDisk): string
    {
        if (config("filesystems.disks.{$sourceDisk}.driver") === 's3') {
            return $sourceDisk;
        }

        return $destinationDisk;
    }

    private function spec(string $disk, string $directory, string $s3Disk): string
    {
        if ($disk === $s3Disk) {
            return self::location((array) config("filesystems.disks.{$disk}"), $directory);
        }

        return rtrim(Storage::disk($disk)->path(trim($directory, '/')), '/');
    }
}
