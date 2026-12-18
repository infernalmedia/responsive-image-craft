<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

use Closure;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Streams files between any two Flysystem disks, sequentially. Works with
 * every driver — the fallback when rclone is unavailable or cannot map the
 * configured disks.
 */
final class FlysystemSyncTransport implements SyncTransport
{
    public function transfer(
        string $sourceDisk,
        string $sourceDirectory,
        string $destinationDisk,
        string $destinationDirectory,
        array $files,
        ?Closure $afterFile = null
    ): void {
        foreach ($files as $file) {
            $this->copy($sourceDisk, $sourceDirectory, $destinationDisk, $destinationDirectory, $file);

            if ($afterFile !== null) {
                $afterFile($file);
            }
        }
    }

    private function copy(
        string $sourceDisk,
        string $sourceDirectory,
        string $destinationDisk,
        string $destinationDirectory,
        string $file
    ): void {
        $sourcePath = $this->join($sourceDirectory, $file);
        $destinationPath = $this->join($destinationDirectory, $file);

        $stream = Storage::disk($sourceDisk)->readStream($sourcePath);

        if (! is_resource($stream)) {
            throw new RuntimeException("Unable to read {$sourcePath} from the [{$sourceDisk}] disk.");
        }

        try {
            Storage::disk($destinationDisk)->writeStream(
                $destinationPath,
                $stream,
                ['visibility' => 'public']
            );
        } finally {
            fclose($stream);
        }
    }

    private function join(string $directory, string $file): string
    {
        $directory = trim($directory, '/');

        return $directory === '' ? $file : "{$directory}/{$file}";
    }
}
