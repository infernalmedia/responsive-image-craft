<?php

namespace Infernalmedia\ResponsiveImageCraft\Commands\Concerns;

use Infernalmedia\ResponsiveImageCraft\Support\PackageConfig;

/**
 * Translation helpers for the commands' user-facing strings: every
 * message lives under the responsive-image-craft:: namespace and is
 * resolved in the configured package locale, falling back to the app
 * locale when the config key is unset.
 */
trait TranslatesConsole
{
    /**
     * @param  array<string, string|int>  $replace
     */
    private function t(string $key, array $replace = []): string
    {
        return (string) __('responsive-image-craft::messages.'.$key, $replace, PackageConfig::locale());
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private function tChoice(string $key, int $number, array $replace = []): string
    {
        return (string) trans_choice(
            'responsive-image-craft::messages.'.$key,
            $number,
            $replace,
            PackageConfig::locale()
        );
    }
}
