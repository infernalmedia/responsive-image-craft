<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

/**
 * Lists the filesystem disks configured in the app.
 */
final class Disks
{
    /**
     * Every configured disk name, with extra names appended when missing.
     *
     * @return string[]
     */
    public static function all(string ...$include): array
    {
        /** @var array<array-key, mixed> $disks */
        $disks = config('filesystems.disks') ?? [];

        return array_values(array_unique(array_map(
            'strval',
            [...array_keys($disks), ...$include]
        )));
    }

    /**
     * Select-prompt options: each disk name mapped to a "name (location)"
     * label, so a local `public` disk rooted at storage/app/public cannot
     * be mistaken for the project public/ directory. Local disks show
     * their root path; remote ones show bucket/folder/root parts.
     *
     * @return array<string, string>
     */
    public static function options(string ...$include): array
    {
        $options = [];

        foreach (self::all(...$include) as $disk) {
            $options[$disk] = self::describe($disk);
        }

        return $options;
    }

    /**
     * "name (location)" label of a single disk — select options and
     * muted prompt hints share this vocabulary so the operator can
     * recognize the disk they just picked.
     */
    public static function describe(string $disk): string
    {
        $location = self::location($disk);

        return $location === null ? $disk : "{$disk} ({$location})";
    }

    /**
     * Human-readable location of a disk, or null when it exposes none.
     */
    private static function location(string $disk): ?string
    {
        $config = config("filesystems.disks.{$disk}");

        if (! is_array($config)) {
            return null;
        }

        $parts = [];

        foreach (['bucket', 'folder'] as $key) {
            $value = $config[$key] ?? null;

            if (is_string($value) && $value !== '') {
                $parts[] = $value;
            }
        }

        $root = $config['root'] ?? null;

        if (is_string($root) && $root !== '') {
            $parts[] = self::relativeToBasePath($root);
        }

        return $parts === [] ? null : implode('/', $parts);
    }

    /**
     * Show disk roots inside the project as project-relative paths —
     * `storage/app/public` reads better than an absolute path in a menu.
     */
    private static function relativeToBasePath(string $path): string
    {
        $base = rtrim(base_path(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
