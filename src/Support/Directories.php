<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

/**
 * Directory-tree comparisons on filesystem disks.
 */
final class Directories
{
    /**
     * Whether two directories on the same disk share files — equal, or
     * one nested inside the other. An empty directory is the disk root,
     * which contains every other directory.
     */
    public static function overlap(string $diskA, string $dirA, string $diskB, string $dirB): bool
    {
        if ($diskA !== $diskB) {
            return false;
        }

        $a = trim($dirA, '/');
        $b = trim($dirB, '/');

        if ($a === $b || $a === '' || $b === '') {
            return true;
        }

        return str_starts_with($a, "{$b}/") || str_starts_with($b, "{$a}/");
    }
}
