<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

/**
 * Validation for user-supplied disk paths. A path is contained when it
 * is relative, free of traversal segments (..), NUL bytes and drive or
 * root prefixes — anything else could escape the disk root, which the
 * Flysystem normalizer handles differently per driver.
 */
final class Paths
{
    public static function isContained(string $path): bool
    {
        if (
            str_contains($path, "\0")
            || str_starts_with($path, '/')
            || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1
        ) {
            return false;
        }

        return ! in_array('..', explode('/', str_replace('\\', '/', $path)), true);
    }
}
