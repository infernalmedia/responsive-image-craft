<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

/**
 * Computes which files need to be transferred between two listings.
 * A file is transferred when it is missing on the destination, when its
 * size differs, or when the source copy is newer than the destination one.
 */
final class SyncDiff
{
    /**
     * @param  array<string, array{size: int, mtime: int}>  $source
     * @param  array<string, array{size: int, mtime: int}>  $destination
     * @return string[] Paths needing a transfer, sorted for determinism
     */
    public static function transfers(array $source, array $destination, bool $force = false): array
    {
        if ($force) {
            $paths = array_keys($source);
            sort($paths);

            return $paths;
        }

        $transfers = [];

        foreach ($source as $path => $meta) {
            $target = $destination[$path] ?? null;

            if (
                $target === null
                || $target['size'] !== $meta['size']
                || $meta['mtime'] > $target['mtime']
            ) {
                $transfers[] = $path;
            }
        }

        sort($transfers);

        return $transfers;
    }
}
