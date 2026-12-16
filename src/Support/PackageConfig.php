<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

final class PackageConfig
{
    private const string PREFIX = 'responsive-image-craft.';

    public static function enabled(): bool
    {
        return (bool) config(self::PREFIX.'enabled', true);
    }

    /**
     * Locale forced on the console output — null means the app locale.
     */
    public static function locale(): ?string
    {
        $locale = config(self::PREFIX.'locale');

        return is_string($locale) && $locale !== '' ? $locale : null;
    }

    public static function sourceDisk(): string
    {
        return (string) config(self::PREFIX.'source_disk', 'public');
    }

    public static function targetDisk(): string
    {
        return (string) config(self::PREFIX.'target_disk', 's3');
    }

    public static function sourceDirectory(): string
    {
        return (string) config(self::PREFIX.'source_directory', 'images');
    }

    public static function targetDirectory(): string
    {
        return (string) config(self::PREFIX.'target_directory', 'images');
    }

    public static function remoteDisk(): string
    {
        return (string) config(self::PREFIX.'remote_disk', 's3');
    }

    public static function rcloneBinary(): string
    {
        return (string) config(self::PREFIX.'rclone_binary', 'rclone');
    }

    /**
     * Extra media directories synced alongside the source directory.
     *
     * @return string[]
     */
    public static function syncDirectories(): array
    {
        return array_values(array_filter(
            array_map('strval', (array) config(self::PREFIX.'sync_directories', []))
        ));
    }

    /**
     * Every media directory synced besides the variants: the source
     * directory plus the configured extra ones.
     *
     * @return string[]
     */
    public static function mediaDirectories(): array
    {
        return array_values(array_unique([
            self::sourceDirectory(),
            ...self::syncDirectories(),
        ]));
    }

    /**
     * Path of the committed dimensions manifest file.
     */
    public static function dimensionsManifest(): string
    {
        return (string) config(
            self::PREFIX.'dimensions_manifest',
            base_path('responsive-images-dimensions.json')
        );
    }

    /**
     * @return int[]
     */
    public static function sizes(): array
    {
        return array_map('intval', (array) config(self::PREFIX.'sizes', []));
    }

    /**
     * @return string[]
     */
    public static function outputFormats(): array
    {
        return (array) config(self::PREFIX.'output_formats', []);
    }

    /**
     * @return array<string, string[]>
     */
    public static function skipFormats(): array
    {
        return (array) config(self::PREFIX.'skip_formats', []);
    }

    /**
     * @return string[]
     */
    public static function ignoredExtensions(): array
    {
        return (array) config(self::PREFIX.'ignored_extensions', []);
    }

    /**
     * @return string[]
     */
    public static function ignoredFilenames(): array
    {
        return (array) config(self::PREFIX.'ignored_filenames', []);
    }

    /**
     * @return string[]
     */
    public static function inputFormats(): array
    {
        return (array) config(self::PREFIX.'input_formats', []);
    }

    public static function filenameSpacer(): string
    {
        return (string) config(self::PREFIX.'filename_spacer', '@');
    }

    public static function containerCssClassName(): string
    {
        return (string) config(self::PREFIX.'container_css_class_name', 'img-container');
    }

    public static function optimize(): bool
    {
        return (bool) config(self::PREFIX.'optimize', true);
    }

    public static function quality(string $extension): ?int
    {
        $quality = config(self::PREFIX.'quality.'.$extension);

        return $quality === null ? null : (int) $quality;
    }
}
