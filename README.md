# Responsive Image Craft

[![Latest Version on Packagist](https://img.shields.io/packagist/v/infernalmedia/responsive-image-craft.svg?style=flat-square)](https://packagist.org/packages/infernalmedia/responsive-image-craft)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/infernalmedia/responsive-image-craft/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/infernalmedia/responsive-image-craft/actions?query=workflow%3Arun-tests+branch%3Amain)
[![Code Coverage](https://img.shields.io/codecov/c/github/infernalmedia/responsive-image-craft?style=flat-square)](https://codecov.io/gh/infernalmedia/responsive-image-craft)
[![Total Downloads](https://img.shields.io/packagist/dt/infernalmedia/responsive-image-craft.svg?style=flat-square)](https://packagist.org/packages/infernalmedia/responsive-image-craft)

Tools for generating and displaying responsive images in a Laravel app:

- an Artisan command that generates variants for every image of a source disk,
- a Blade component that renders a `<picture>` with the matching `srcset`s,
- SCSS mixins that turn those variants into CSS variables for `background-image` use,
- a sync command that mirrors media directories between a local working copy and a remote bucket (S3 / DigitalOcean Space),
- a committed dimensions manifest so rendered pages get `width`/`height` even when the source images live on a remote disk.

Requires PHP 8.4+ and Laravel 12 or 13. **Upgrading from 0.x? See [UPGRADING.md](UPGRADING.md).**

## Installation

```bash
composer require infernalmedia/responsive-image-craft
```

Publish the configuration file:

```bash
php artisan vendor:publish --tag=responsive-image-craft-config
```

The package also ships a [Laravel Boost](https://laravel.com/php/ai/boost) skill — `boost:install` picks it up automatically so your AI assistant knows the commands, the manifest convention and the remote-first workflow.

<details>
<summary>Default configuration</summary>

```php
return [
    // Toggle responsive images (srcset / CSS variables) vs. the original.
    'enabled' => env('USE_RESPONSIVE_IMAGES', true),

    // Language of the Artisan output — shipped: en, fr (null = app locale).
    'locale' => env('RESPONSIVE_IMAGES_LOCALE'),

    'source_disk' => env('RESPONSIVE_IMAGES_SOURCE_DISK', 'public'),
    'target_disk' => env('RESPONSIVE_IMAGES_TARGET_DISK', 's3'),
    'source_directory' => env('RESPONSIVE_IMAGES_SOURCE_DIRECTORY', 'images'),
    'target_directory' => env('RESPONSIVE_IMAGES_TARGET_DIRECTORY', 'images'),

    // Remote disk synchronized by responsive-image-craft:sync.
    'remote_disk' => env('RESPONSIVE_IMAGES_REMOTE_DISK', 's3'),

    // rclone binary used by sync when available.
    'rclone_binary' => env('RESPONSIVE_IMAGES_RCLONE_BINARY', 'rclone'),

    // Extra media directories synced alongside sources and variants.
    'sync_directories' => [],

    // Committed JSON file holding detected source dimensions.
    'dimensions_manifest' => env(
        'RESPONSIVE_IMAGES_DIMENSIONS_MANIFEST',
        base_path('responsive-images-dimensions.json')
    ),

    // Widths (px) for which variants are generated.
    'sizes' => explode(',', env('RESPONSIVE_IMAGES_SIZES', '320,640,880,1024,1200,1760,2100')),

    // Output formats generated per source image.
    'output_formats' => ['jpg', 'png', 'avif', 'webp'],

    // Output formats skipped per source extension.
    'skip_formats' => ['jpg' => ['png'], 'png' => ['jpg'], 'webp' => [], 'avif' => []],

    // Source extensions / filenames never processed.
    'ignored_extensions' => ['svg'],
    'ignored_filenames' => ['favicon'],

    // Accepted source formats.
    'input_formats' => ['jpg', 'webp', 'png', 'avif', 'gif'],

    // Spacer between filename and width (photo@880.jpg).
    'filename_spacer' => '@',

    // Wrapper class of the Blade component.
    'container_css_class_name' => 'img-container',

    // Run spatie/image-optimizer on generated files.
    'optimize' => env('RESPONSIVE_IMAGES_OPTIMIZE', true),

    // Compression quality per output format (0-100, empty = driver defaults).
    'quality' => [
        // 'jpg' => 80, 'webp' => 80, 'avif' => 65,
    ],

    // Publish targets for the package assets.
    'scss_path' => resource_path('/scss/utilities'),
    'js_path' => resource_path('/js'),
];
```

</details>

The **source and target disks need a `url` configured** in `config/filesystems.php` — it prefixes every generated URL (`<img src>`, `srcset`, CSS variables).

### Image optimization

`spatie/image-optimizer` only works with locally reachable binaries (`jpegoptim`, `optipng`, `pngquant`, `gifsicle`, `avifenc`, `cwebp`…). Install them — see [the package docs](https://github.com/spatie/image-optimizer#optimization-tools) — or disable the step:

```php
'optimize' => false,
```

## Generating variants

```bash
php artisan responsive-image-craft:generate
```

> **Prefer guidance?** `php artisan ric` opens an interactive menu that routes you through every command below (generate, sync, clean, delete-source) plus a configuration check — `php artisan ric {task}` jumps straight to one. Console output ships `en` and `fr` translations — it follows the app's `locale`, or the `locale` config key (`RESPONSIVE_IMAGES_LOCALE`) to pin one.

For every file under `source_directory` on `source_disk`, the command writes onto `target_disk`/`target_directory`: the original itself (in every allowed output format) plus one resized variant per configured width, named `photo@880.jpg`.

The source disk may be remote (S3, FTP…): files are streamed to a temporary directory before processing. Each image is decoded once per output format and sizes are resized descending — far fewer image loads than 0.x.

| Option                       | Effect                                                    |
| ---------------------------- | --------------------------------------------------------- |
| `--source-disk=disk`         | List **and** read originals on another disk               |
| `--relative-source-path=dir` | Subdirectory of `source_directory` to scan (default `''`) |
| `--path=dir/photo.jpg`       | Process a single file                                     |
| `--force`                    | Regenerate variants that already exist                    |
| `--sizes=320,640`            | Override the size list                                    |
| `--extensions=webp,avif`     | Override the output formats                               |
| `--dry-run`                  | List what would be generated, write nothing               |
| `--queue`                    | Dispatch one `GenerateResponsiveImageJob` per image       |

Run the command in an interactive terminal without options and it asks for the missing values: run mode (process now / dry run / queue), source disk, scope (whole directory or a single file), directory, widths, output formats and whether to regenerate existing variants. Any option passed on the command line is not asked again — and `--no-interaction` disables prompting entirely (CI, scripts).

### Dimensions manifest

Each generated image also records its source `width`/`height` into `responsive-images-dimensions.json` (the `dimensions_manifest` path). It's a small generated file **meant to be committed**, like a lock file — sorted JSON, one entry per line, so `git merge` resolves concurrent additions cleanly. The Blade component reads it to emit `width`/`height` without touching the source files, which is what makes fully remote source disks work at render time.

```json
{
    "images/hero": {"width":1920,"height":1080},
    "images/photo": {"width":320,"height":240}
}
```

Already-generated images are **skipped** on incremental runs (unless `--force`), and a summary is always written to `images-log.json` on the target disk:

```json
{
    "images_generated": {
        "images/photo.jpg": ["photo.jpg", "photo.webp", "photo@880.jpg"]
    },
    "images_skipped": { "images/icon.png": ["already generated"] },
    "images_in_error": { "images/broken.png": ["Unable to decode input"] }
}
```

### Queue mode

`--queue` hands the work to your queue — one `GenerateResponsiveImageJob` per image (each job resolves the file, generates its variants and writes its entry in the JSON log). Failures bubble up to Laravel's failed-jobs handling.

### Cleaning up stale variants

```bash
php artisan responsive-image-craft:clean        # delete stale variants
php artisan responsive-image-craft:clean --dry-run
```

A variant is **stale** when its source no longer exists, or when it no longer matches the configured sizes/formats (e.g. a removed width, a format now skipped or dropped from `output_formats`). Files with foreign extensions are never touched, so the target disk may share a bucket with unrelated content. Orphaned dimensions-manifest entries are pruned at the same time.

Interactively, it asks for the source/target disks and directory, lists the stale files and asks for confirmation before deleting anything.

## Remote media and synchronization

The natural production topology is **remote-first**: point `source_disk` and `target_disk` at an S3-compatible bucket (e.g. a DigitalOcean Space) and let pages render URLs straight from it — the committed manifest supplies `width`/`height`, so a fresh checkout displays images correctly with zero local media.

`responsive-image-craft:sync` is the escape hatch: it mirrors the media directories between a local working copy — a scratch area on a local disk used to pull media down for curation and push it back, unrelated to any staging environment — and `remote_disk`, copying only missing or outdated files. The synchronized directories are `source_directory` plus everything in `sync_directories` (videos, PDFs…), and `target_directory` for the generated variants.

```bash
php artisan responsive-image-craft:sync --pull      # stage everything locally
php artisan responsive-image-craft:sync --pull --variants-only
php artisan responsive-image-craft:sync --push      # send curated files back
php artisan responsive-image-craft:sync --push --dry-run
```

| Option              | Effect                                                         |
| ------------------- | -------------------------------------------------------------- |
| `--push` / `--pull` | Direction (asked interactively when neither is given)          |
| `--local-disk=`     | Local disk holding the working copy (default: the configured target disk) |
| `--remote-disk=`    | Remote disk (default: `remote_disk`)                           |
| `--variants-only`   | Synchronize only the generated variants directory              |
| `--force`           | Transfer files even when they look up to date                  |
| `--dry-run`         | List the files that would be transferred without copying       |
| `--engine=`         | Force the transfer engine: `rclone` or `flysystem`             |

Run interactively and the command recaps how many files will move, then asks for confirmation before copying. Transfers are **strictly additive** — sync never deletes. For a local↔S3 pair, an installed `rclone` binary is auto-detected and used (much faster than Flysystem streaming); credentials reach it through `RCLONE_CONFIG_*` env vars, never on the command line. Use `--engine=flysystem` to force the fallback — the command announces which engine runs (`Using the rclone/flysystem engine.`).

> **Known limitation:** a file counts as "changed" when its size differs or its `mtime` is newer than the remote copy. Replacing a file with a *same-sized* one whose `mtime` is not newer — e.g. restored from a backup with `cp -p` — is silently skipped. Run with `--force` (or `touch` the file) to push it. A `--checksum` mode would close the gap but costs one hash per file per run — not planned unless a real workflow needs it.

### Deleting a source image

Because sync is additive, removing an original is a dedicated operation:

```bash
php artisan responsive-image-craft:delete-source images/photo.jpg
php artisan responsive-image-craft:delete-source images/photo.jpg --dry-run
php artisan responsive-image-craft:delete-source           # asks for the path
```

It deletes the source file, every variant and full-size conversion on the target disk, and the manifest entry — after listing them and asking for confirmation (`--force` skips it). Interactively it also asks for the path when omitted and the disks to use.

### Media URLs

For files that live alongside the sources but are not images (videos, PDFs — the `sync_directories` crowd), the facade builds their URL from the source disk:

```php
ResponsiveImageCraft::mediaUrl('videos/clip.mp4');
// https://cdn.example.com/videos/clip.mp4
```

### Events

```php
Infernalmedia\ResponsiveImageCraft\Events\ResponsiveImageGenerated;        // file, generated[]
Infernalmedia\ResponsiveImageCraft\Events\ResponsiveImageGenerationFailed; // file, exception
```

## Displaying images

```blade
<x-infernal-responsive-img
    src="images/photo.jpg"
    alt="A photo"
    class="my-img"
    loading="lazy"
    decoding="async"
    sizes="(min-width: 1200px) 50vw, 100vw"
    fetch-priority="high"
    img-attributes='data-zoom="true" itemprop="image"'
/>
```

Attributes accepted: `alt`, `loading`, `decoding`, `sizes`, `width`, `height`, `fetch-priority`, `img-attributes`, `skip-responsive`, plus any attribute (merged onto `<img>`).

Renders:

```html
<picture class="img-container">
    <source
        type="image/webp"
        srcset="https://…/photo@320.webp 320w, …"
        sizes="…"
    />
    …
    <img
        loading="lazy"
        decoding="async"
        fetchpriority="high"
        class="my-img"
        src="https://…/photo.jpg"
        alt="A photo"
        width="800"
        height="600"
        data-zoom="true"
        …
    />
</picture>
```

`width`/`height` are **detected automatically** when omitted — read from the source file on local disks, or from the committed `dimensions_manifest` when the source lives on a remote disk. The `sizes` attribute then defaults to the matching `Npx` breakpoints. When neither the file nor the manifest knows the dimensions, they stay unset and the full size list is used. With `skip-responsive` (or `enabled=false`) a plain `<img>` pointing at the source disk is rendered.

### CSS variables

```php
$vars = \ResponsiveImageCraft::getCssVariables('images/photo.jpg');
// ['--image-320px' => 'url(https://…/photo@320.jpg)', …, '--image-original' => 'url(…)']
```

Each entry is prefixed with the **target disk `url`** (source disk when `enabled=false`), so it can be inlined on any element and picked up by the SCSS mixins.

## SCSS helpers

The package ships two Sass partials for responsive `background-image` usage. Publish them with:

```bash
php artisan vendor:publish --tag=responsive-image-craft-scss
```

The SCSS lands in `scss_path` (`resources/scss/utilities` by default) and `AssetsScssFile.js` in `js_path` (`resources/js`).

### The `_assets.scss` partial

Both helpers `@use "../assets"`, so they expect a `_assets.scss` partial **one directory above** them (`resources/scss/_assets.scss` by default) exposing two variables:

```scss
// resources/scss/_assets.scss
$assetsUrl: "https://cdn.example.com"; // or null for relative URLs
$filenameSpacer: "@"; // must match the filename_spacer config
```

`AssetsScssFile` generates this file at build time from your env vars — call it in `vite.config.js` or a build script:

```js
import { AssetsScssFile } from "./resources/js/AssetsScssFile";

new AssetsScssFile().createSCSSFile(
    new Map([
        ["$assetsUrl", process.env.VITE_ASSETS_URL],
        ["$filenameSpacer", "@"],
    ]),
);
// writes ./resources/scss/_assets.scss — pass a custom path to the
// constructor if your layout differs (one level above the mixins)
```

### `responsive-background-image()`

Builds every variant URL from a relative path — the most straightforward option for static assets:

```scss
@use "utilities/responsive-background-images" as ri;

.card {
    @include ri.responsive-background-image(
        "images/photo.jpg",
        // path relative to $assetsUrl
        (jpg, webp, avif),
        // formats to include in image-set()
        (640, 320) // breakpoints — largest first
    );
}
```

Compiles to (simplified):

```css
.card {
    background-image: url("https://cdn.example.com/images/photo.jpg");
    background-image: image-set(
        url("…/photo.jpg") type("image/jpeg"),
        url("…/photo.webp") type("image/webp"),
        url("…/photo.avif") type("image/avif")
    );
}
@media only screen and (max-width: 639px) {
    .card {
        background-image: url("…/photo@640.jpg");
        background-image: image-set(…);
    }
}
@media only screen and (max-width: 319px) {
    .card {
        background-image: url("…/photo@320.jpg");
        background-image: image-set(…);
    }
}
```

The breakpoints are the generated `name@width.ext` widths — **unitless numbers**, listed **largest to smallest** so the smallest matching variant wins the `max-width` cascade.

### `responsive-background-image-from-existing-css-var()`

Pairs with `ResponsiveImageCraft::getCssVariables()` for dynamic images (CMS-driven, user uploads). Render the variables inline:

```blade
<div class="hero" style="{!! ResponsiveImageCraft::getCssVariables('images/hero.jpg', 880) !!}">
    …
</div>
```

`getCssVariables()` emits `--{ext}-full` and `--{ext}-{width}` custom properties (`--jpg-full:url(…)`, `--webp-640:url(…)`, …). The mixin turns them into media queries:

```scss
.hero {
    @include ri.responsive-background-image-from-existing-css-var(
        (full, 880, 640, 320),
        // full first, sizes largest to smallest
        (jpg, webp),
        // must match the extensions passed in PHP
        full // the marker used for the original image
    );
}
```

```css
.hero {
    background-image: var(--jpg-full);
    background-image: image-set(
        var(--jpg-full) type("image/jpeg"),
        var(--webp-full) type("image/webp")
    );
}
@media only screen and (max-width: 879px) {
    .hero {
        background-image: var(--jpg-880);
        background-image: image-set(…);
    }
}
@media only screen and (max-width: 639px) {
    .hero {
        background-image: var(--jpg-640);
        background-image: image-set(…);
    }
}
```

The **first extension in the list** is the plain `background-image` fallback — put the most compatible format first (e.g. `jpg`).

### `media-query()`

A small helper also used internally — handy on its own:

```scss
@include ri.media-query(640px) { … }      // min-width (default)
@include ri.media-query(640px, max) { … } // max-width: 639px
```

### Lower-level functions

`_assets-url-helper.scss` exposes URL helpers under the same namespace if you need them in your own Sass: `construct-image-url()`, `construct-assets-url()`, `generate-image-urls()`, `generate-image-variants()`, `generate-image-set()`, `get-extension()`, `get-mime-type()`, `get-mime-type-from-url()`, `remove-extension()`.

The partials also emit a `.img-container` utility class (`max-width: 100%` with a responsive nested `img`).

## Testing

```bash
composer test        # Pest
composer analyse     # PHPStan (level 8)
composer format      # Pint
composer test-coverage
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Credits

- [Infernal Media](https://infernal.media)
- [Guillaume Ernst](https://github.com/guillaume-infernal)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
