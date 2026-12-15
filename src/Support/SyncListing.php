<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\FileAttributes;
use Throwable;

/**
 * Builds file listings (path → size/mtime metadata) for sync comparisons.
 * Uses a single deep `listContents` call so remote disks only pay one
 * paginated listing instead of one HEAD request per file.
 */
final class SyncListing
{
    /**
     * Files under the given directory, keyed by path relative to it.
     * A missing or unreadable directory yields an empty listing.
     *
     * @return array<string, array{size: int, mtime: int}>
     */
    public static function files(string $disk, string $directory): array
    {
        $files = [];
        $prefix = trim($directory, '/');
        $prefix = $prefix === '' ? '' : $prefix.'/';

        // listContents is lazy: failures surface while iterating, so the
        // whole iteration lives inside the try.
        try {
            foreach (Storage::disk($disk)->listContents(trim($directory, '/'), true) as $item) {
                if (! $item instanceof FileAttributes) {
                    continue;
                }

                $path = $item->path();

                if ($prefix !== '' && str_starts_with($path, $prefix)) {
                    $path = substr($path, strlen($prefix));
                }

                $files[$path] = [
                    'size' => $item->fileSize() ?? 0,
                    'mtime' => $item->lastModified() ?? 0,
                ];
            }
        } catch (Throwable) {
            return [];
        }

        return $files;
    }
}
