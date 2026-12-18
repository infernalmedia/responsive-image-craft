<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

use Illuminate\Filesystem\Filesystem;
use Throwable;

/**
 * Registry of source image dimensions, stored as a small committed JSON
 * file — like a lock file. Written by the generation command and job,
 * read by the Blade component so width/height can be emitted without
 * touching the source images, even when they live on a remote disk.
 * Teammates share it through git; entries are immutable per image and
 * sorted one per line so merges stay trivial.
 */
final class DimensionsManifest
{
    /**
     * @param  array<string, array{width: int, height: int}>  $entries
     */
    public function __construct(
        private array $entries = []
    ) {}

    /**
     * Load the manifest from the given path. A missing or corrupt file —
     * or an unreadable location — yields an empty manifest: dimensions are
     * an enhancement, never a hard dependency.
     */
    public static function load(string $path): self
    {
        try {
            $decoded = is_file($path)
                ? json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)
                : null;
        } catch (Throwable) {
            return new self;
        }

        $entries = [];

        foreach ((array) $decoded as $key => $entry) {
            if (is_array($entry) && isset($entry['width'], $entry['height'])) {
                $entries[(string) $key] = [
                    'width' => (int) $entry['width'],
                    'height' => (int) $entry['height'],
                ];
            }
        }

        return new self($entries);
    }

    /**
     * Record dimensions for the given key (target path without extension).
     */
    public function put(string $key, int $width, int $height): void
    {
        $this->entries[$key] = ['width' => $width, 'height' => $height];
    }

    /**
     * Drop the given key — used when the source image it describes is gone.
     */
    public function forget(string $key): void
    {
        unset($this->entries[$key]);
    }

    /**
     * Dimensions for the given key, when known.
     *
     * @return array{width: int, height: int}|null
     */
    public function dimensions(string $key): ?array
    {
        return $this->entries[$key] ?? null;
    }

    /**
     * @return array<string, array{width: int, height: int}>
     */
    public function all(): array
    {
        return $this->entries;
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    /**
     * Persist the manifest: sorted keys, one entry per line, so git merges
     * stay trivial when two developers generate different images.
     */
    public function save(string $path): void
    {
        ksort($this->entries);

        $lines = [];

        foreach ($this->entries as $key => $dimensions) {
            $lines[] = '    '.json_encode($key, JSON_UNESCAPED_SLASHES).': '.json_encode($dimensions, JSON_UNESCAPED_SLASHES);
        }

        $json = $lines === [] ? '{}' : "{\n".implode(",\n", $lines)."\n}";

        (new Filesystem)->ensureDirectoryExists(dirname($path));
        file_put_contents($path, $json."\n");
    }
}
