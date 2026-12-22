# Architecture

Overview of how `responsive-image-craft` is organized and how images flow from a source disk to the browser.

## Layout

```
config/responsive-image-craft.php           Package configuration (env-driven)
src/
  ResponsiveImageCraftServiceProvider.php   Package wiring (spatie/laravel-package-tools)
  ResponsiveImageCraft.php                  Core class: getCssVariables()
  ImageInfoFromString.php                   Path parsing + filtering rules (disk-aware)
  Commands/GenerateResponsiveImages.php     Artisan command (orchestration only)
  Commands/CleanResponsiveImages.php        `responsive-image-craft:clean`
  Commands/SyncResponsiveImages.php         `responsive-image-craft:sync` (local ↔ remote)
  Commands/DeleteSourceImage.php            `responsive-image-craft:delete-source`
  Commands/InteractiveMenu.php              `ric` interactive hub + config check
  Jobs/GenerateResponsiveImageJob.php       Per-image job for --queue
  Events/ResponsiveImageGenerated.php       Success event
  Events/ResponsiveImageGenerationFailed.php Failure event
  Support/PackageConfig.php                 Typed accessors over config
  Support/LegacyConfig.php                  0.x config key → v1 key fallback
  Support/DiskUrlResolver.php               Disk url + local-driver helpers
  Support/Disks.php                         Configured disk names for prompts
  Support/Paths.php                         User-path containment (traversal rejection)
  Support/SourceImageResolver.php           Local path or remote → temp copy
  Support/GenerationOptions.php             Normalized generation settings
  Support/SrcsetGenerator.php               Variant names, urls and srcset
  Support/ImageProcessor.php                Optimize/convert/resize pipeline
  Support/DimensionsManifest.php            Committed width/height manifest (JSON file)
  Support/SyncTransport.php                 Transfer engine contract
  Support/FlysystemSyncTransport.php        Streams through Laravel disks
  Support/RcloneSyncTransport.php           rclone wrapper for local ↔ s3 pairs
  Support/SyncListing.php                   Recursive file listing + metadata
  Support/SyncDiff.php                      Missing/outdated file selection
  View/Components/ResponsiveImg.php         Blade component class
  Facades/ResponsiveImageCraft.php          Laravel facade
  Exceptions/InvalidDiskException.php       Disk url validation errors
resources/
  views/components/responsive-img.blade.php <picture> markup template
  scss/_responsive-background-images.scss   background-image mixins
  scss/_assets-url-helper.scss              url / image-set() helper functions
  js/AssetsScssFile.js                      writes _assets.scss from Vite env
tests/                                      Pest tests (Orchestra Testbench)
```

The package has four pillars: **generation** (Artisan command + `ImageProcessor`), **rendering** (Blade component + dimensions manifest), **CSS variables + SCSS** (facade and publishable assets) and **synchronization** (`sync` command over a transport, `clean`/`delete-source` for removals).

## Intended user

The console UX targets an occasional operator — a developer or integrator who manages a site's media a few times a year, is not assumed to know the disk topology or the option flags, and may work in French. That shapes every command the same way: prompts for missing values (any option skips its own prompt, `--no-interaction` disables them all), disk pickers that show where each disk points, `--dry-run` previews, listing-and-confirm with the default on *no* before anything destructive, translated en/fr strings and plain "working copy" vocabulary. `ric` adds a guided menu, a configuration check and a post-generation push offer on top.

## Security model

- Credentials never reach argv: the s3 disk is described to rclone through `RCLONE_CONFIG_*` environment variables — process lists are readable.
- No shell anywhere: `Process::start`/`run` receive argument arrays; the binary lookup escapes its input.
- `sync` is strictly additive — it can never delete remote data; removals go through `clean`/`delete-source`, whose source-based semantics stay safe in multi-developer workflows, and `clean` never touches extensions it does not recognize (shared-bucket safe).
- Destructive commands list their targets and require interactive confirmation (default: no); `--dry-run` is the non-destructive preview and non-interactive runs proceed for CI.
- User-supplied paths (`--path`, `delete-source {path}`, scanned directories) must stay inside their disk — `Support/Paths` rejects traversal segments, absolute paths and drive prefixes.
- `img-attributes` renders raw by design: it is trusted developer input, treat it as such.
- The dimensions manifest is a committed artifact: `load` is defensive (corrupt → empty manifest, entries validated) and writes are sorted one entry per line so merges stay trivial.

## 1. Generation — `responsive-image-craft:generate`

`src/Commands/GenerateResponsiveImages.php` orchestrates; `Support/ImageProcessor` does the work. When run interactively, missing values are asked through Laravel Prompts (`select`/`text`/`confirm`) — every option still overrides its prompt, and `--no-interaction` disables prompting:

1. Build a `GenerationOptions` from `PackageConfig`, then apply CLI overrides or interactive answers (`--sizes`, `--extensions`, `--force`, `--dry-run`, `--queue`, `--path`, `--relative-source-path`). `--source-disk` overrides the disk used for **both** listing and reading.
2. List files on the resolved source disk (`allFiles`, or the single `--path`), wrap each in `ImageInfoFromString` and keep only supported files:
    - extension is in `input_formats`
    - extension is not in `ignored_extensions`
    - filename is not in `ignored_filenames`
3. Skip already-generated images (incremental mode): a file is fully generated when every expected full-size output exists on the target disk — unless `--force`.
4. For each accepted image:
    - `SourceImageResolver` returns the local path directly for local disks, or streams remote files into a `TemporaryDirectory`
    - `ImageProcessor` optimizes the original once (unless `optimize=false`), then decodes the source **once per output format** and resizes descending through `sizes <= width`, saving `filename{spacer}{width}.{ext}` — all stored publicly on `target_disk`
5. `--queue` dispatches one `GenerateResponsiveImageJob` per file instead; each job re-runs steps 4 and writes its own log entry.
6. Write `images-log.json` (timestamp, per-file generated variants, per-file errors, skipped files) into `target_directory` on `target_disk`, and record each source's `width`/`height` in the dimensions manifest.

Failures are caught per file, logged, echoed and surfaced through `ResponsiveImageGenerationFailed`; successes dispatch `ResponsiveImageGenerated`.

`responsive-image-craft:clean` lists `target_directory` and deletes what no longer matches reality: variants whose source disappeared (`REASON_ORPHAN`) and variants that contradict the current sizes/formats configuration (`REASON_OUTDATED` — removed width, skipped format, dropped `output_formats` entry). Files with foreign extensions are ignored so the target disk can share a bucket. After deleting files it prunes the orphaned manifest entries (`--dry-run` touches nothing).

`responsive-image-craft:delete-source {path}` is the only way to remove an **original**: it deletes the source file, every matching variant and full-size conversion on the target disk (matched on the manifest key, so the `photo`/`photo-2` prefix trap can't happen), and the manifest entry. Interactive confirmation, `--dry-run`, `--force`.

## 1b. Dimensions manifest — `Support/DimensionsManifest`

A committed JSON file (`dimensions_manifest`, default `base_path('responsive-images-dimensions.json')`) mapping a source key (`source_directory`-relative path without extension, rebased onto the target directory layout) to `{width, height}`.

- Written by `generate` and `GenerateResponsiveImageJob` (entry per processed source); pruned by `clean` (orphans) and `delete-source`.
- Read by the `ResponsiveImg` component and by `ResponsiveImageCraft` as the dimension fallback for remote source disks — this is what makes remote-first rendering work without HTTP calls.
- **Format matters**: keys sorted, one entry per line, so `git merge` unions concurrent generations instead of conflicting. Treat it like a lock file: commit it, don't hand-edit it.
- Registered as a container singleton (`DimensionsManifest::load(path)`); under classic PHP-FPM that's one small file read per request.

## 1c. Synchronization — `responsive-image-craft:sync`

Topology assumption: production disks are remote-first (sources and variants on a Space/bucket); a checkout holds code only. `sync` mirrors the media directories between a **local working-copy disk** (`--local-disk`, defaults to `target_disk`) and **`remote_disk`** — pull assembles a working copy for curation, push sends curated content back. "Working copy" means a scratch area on a local disk, unrelated to any staging environment.

- Directories synced: `source_directory` + `sync_directories` (the "media directories") and `target_directory`; `--variants-only` restricts to the variants directory.
- `SyncListing` enumerates files with size+mtime, `SyncDiff::transfers()` selects missing or newer files (`--force` overrides). **Additive only** — deletions go through `clean`/`delete-source` because their source-based semantics are safe in multi-developer workflows.
    - The comparison is *strictly newer* `mtime` on purpose: after a push, the remote copy's `mtime` is the upload time (newer than the local file's), so `!=` would re-push everything every run. Trade-off accepted: a same-sized replacement carrying an older `mtime` (restored backup) is skipped — `--force` is the documented escape hatch, a `--checksum` mode is a known non-goal.
- Interactive runs recap the total transfer count and ask for confirmation before copying; `--dry-run` lists files without prompting and non-interactive runs proceed directly.
- Transports: `FlysystemSyncTransport` streams through Laravel disks (any pair); `RcloneSyncTransport` shells out to `rclone copy` for local↔s3 pairs — auto-detected when the `rclone_binary` exists and the pair qualifies, overridable via `--engine`. S3 credentials are passed to rclone as `RCLONE_CONFIG_*` environment variables — never on argv (process lists are readable). Per-file progress is parsed live from rclone's `-v` output.
- The command itself never writes the manifest — it only moves bytes; dimensions require decoding the image, which only generation does.

## 1d. Interactive hub — `ric`

`Commands/InteractiveMenu` is a thin interactive front-end over the other commands: a `select` menu loops until Quit, each choice runs `$this->call('responsive-image-craft:<task>')` so the delegated command keeps its own prompts (interactivity propagates through `call`). `ric {task}` jumps straight to a task; non-interactive invocation prints the task list and exits. Two behaviours live in the hub itself because they span commands: a **configuration check** (disks configured, `url` present on source/target, manifest path writable, rclone presence — informational) and a **post-generation offer** to chain `sync --push`.

## 2. Rendering — `<x-infernal-responsive-img>`

`src/View/Components/ResponsiveImg.php` is registered with the `infernal` prefix by the service provider and renders `resources/views/components/responsive-img.blade.php`.

- Base URL resolution: `filesystems.disks.{target_disk}.url` when `enabled` is true, otherwise `source_disk`. Throws `InvalidDiskException` when the key is missing or empty.
- When `width`/`height` are omitted, they are detected via `getimagesize()` on local source disks, falling back to the `DimensionsManifest` (which remote-only topologies rely on). When neither knows them they stay unset.
- `SrcsetGenerator` builds `{base}/{path}/{name}{spacer}{size}.{ext} {size}w` entries for each filtered size (`sizes <= width`, or all sizes when no `width` is given) and appends the original at `{width}w`.
- The template emits one `<source type="{mime}" srcset sizes>` per output format (config `output_formats` minus `skip_formats` minus formats without a known mime type), then an `<img>` fallback with `alt` (falls back to `app.name`), `loading` (`lazy`/`eager`), `decoding` (`async`/`auto`), `fetchpriority` (`high`/`low`/`auto`), `width`/`height`, `sizes` and raw `img-attributes`.
- `skip-responsive` renders a bare `<img>`; all extra attributes are merged onto `<img>` in both modes; `container-class` augments the configured wrapper class (`container_css_class_name`, default `img-container`).

## 3. CSS variables + SCSS

- `ResponsiveImageCraft::getCssVariables($file, $maxWidth, $extensions)` — exposed through the `ResponsiveImageCraft` facade — returns inline CSS custom properties: `--{ext}-full:url(...)` plus one `--{ext}-{width}:url(...)` per configured size `<= $maxWidth`. Paths are prefixed with the **target** disk `url` when `enabled` (source disk otherwise); absolute URLs are left untouched.
- `resources/scss/_responsive-background-images.scss` provides:
    - `media-query($width, $type)` — min/max media query helper
    - `responsive-background-image-from-existing-css-var($sizes, $extensions, $full)` — consumes the generated `--{ext}-{size}` variables; the `full` rules are emitted first so sized `max-width` media queries can override them
    - `responsive-background-image($base-relative-path, $extensions, $breakpoints, $file-name-spacer)` — builds variant urls directly; same original-first ordering
    - the `.img-container` styles used by the Blade component
    - both mixins emit breakpoints in list order — callers pass them largest to smallest so the smallest matching variant wins the `max-width` cascade
- `resources/scss/_assets-url-helper.scss` provides pure functions: `construct-image-url`, `construct-assets-url`, `generate-image-urls`, `generate-image-variants`, `generate-image-set`, `get-extension`, `get-mime-type`, `get-mime-type-from-url`, `remove-extension`. MIME types are emitted through `type("#{get-mime-type(...)}")` interpolation — plain `type(fn())` would leak the unevaluated Sass call into the CSS.
- `resources/js/AssetsScssFile.js` is imported in the host app's `vite.config.js`; `createSCSSFile()` writes `resources/scss/_assets.scss` containing `$assetsUrl` and `$filenameSpacer` from env (`VITE_ASSETS_URL`, `VITE_RESPONSIVE_IMAGES_FILENAME_SPACER`), with a configurable destination path. Both SCSS files `@use "../assets"` to read them.
- SCSS and JS folders are published together via `php artisan vendor:publish --tag=responsive-image-craft-scss` into `scss_path` and `js_path`.

## Service provider

`ResponsiveImageCraftServiceProvider` extends `PackageServiceProvider` and declares: the config file, views, the `ResponsiveImg` component (`infernal` prefix), the `GenerateResponsiveImages`, `CleanResponsiveImages`, `SyncResponsiveImages` and `DeleteSourceImage` commands, and an install command that publishes the config. `packageBooted()` additionally registers the `DimensionsManifest` singleton and the SCSS/JS publish group with configurable target paths (`scss_path`, `js_path`).

## Data flow

```
source disk (source_directory/)
        │  php artisan responsive-image-craft:generate
        │  (local: path() · remote: stream → TemporaryDirectory)
        ▼
ImageInfoFromString filtering ──► ImageProcessor
                                  ├─ spatie/image-optimizer (original, once)
                                  └─ spatie/image: 1 decode per format,
                                     sizes resized descending
        │  stored publicly · skipped when already generated (--force overrides)
        ▼
target disk   {name}@{width}.{ext}  +  {name}.{ext}  +  images-log.json
        │  repo         responsive-images-dimensions.json (committed)
        │
        ├─► <x-infernal-responsive-img> ──► <picture><source srcset>…<img srcset>
        └─► ResponsiveImageCraft::getCssVariables() ──► --ext-width vars
                  └─► SCSS mixins ──► background-image / image-set() media queries

local working-copy disk ⇄ responsive-image-craft:sync ⇄ remote disk (bucket)
        (media dirs + variants; additive — rclone or flysystem engine)
```

## Configuration reference

| Key                        | Env                                  | Default                            | Purpose                                       |
| -------------------------- | ------------------------------------ | ---------------------------------- | --------------------------------------------- |
| `enabled`                  | `USE_RESPONSIVE_IMAGES`              | `true`                             | Toggle srcset / CSS vars vs. original image   |
| `source_disk`              | `RESPONSIVE_IMAGES_SOURCE_DISK`      | `public`                           | Disk scanned by the command                   |
| `target_disk`              | `RESPONSIVE_IMAGES_TARGET_DISK`      | `s3`                               | Disk receiving generated files                |
| `source_directory`         | `RESPONSIVE_IMAGES_SOURCE_DIRECTORY` | `images`                           | Root directory scanned                        |
| `target_directory`         | `RESPONSIVE_IMAGES_TARGET_DIRECTORY` | `images`                           | Directory for `images-log.json`               |
| `remote_disk`              | `RESPONSIVE_IMAGES_REMOTE_DISK`      | `s3`                               | Bucket synchronized by `sync`                 |
| `rclone_binary`            | `RESPONSIVE_IMAGES_RCLONE_BINARY`    | `rclone`                           | rclone binary name/path for the sync engine   |
| `sync_directories`         | `RESPONSIVE_IMAGES_SYNC_DIRECTORIES` | `[]`                               | Extra media dirs synced (comma-separated)     |
| `dimensions_manifest`      | `RESPONSIVE_IMAGES_DIMENSIONS_MANIFEST` | `base_path('responsive-images-dimensions.json')` | Committed width/height manifest path |
| `sizes`                    | `RESPONSIVE_IMAGES_SIZES`            | `320,640,880,1024,1200,1760,2100`  | Widths to generate (comma-separated)          |
| `output_formats`           | —                                    | `[jpg, png, avif, webp]`           | Output formats                                |
| `skip_formats`             | —                                    | `jpg→[png]`, `png→[jpg]`           | Output formats skipped per source extension   |
| `ignored_extensions`       | —                                    | `[svg]`                            | Source extensions never processed             |
| `ignored_filenames`        | —                                    | `[favicon]`                        | Filenames never processed                     |
| `input_formats`            | —                                    | `[jpg, webp, png, avif, gif]`      | Accepted source formats                       |
| `filename_spacer`          | —                                    | `@`                                | Separator before width in generated filenames |
| `container_css_class_name` | —                                    | `img-container`                    | Wrapper class used by the Blade component     |
| `optimize`                 | `RESPONSIVE_IMAGES_OPTIMIZE`         | `true`                             | Run the optimizer chain on generated files    |
| `quality`                  | —                                    | `[]`                               | Compression quality per output format         |
| `scss_path`                | —                                    | `resource_path('/scss/utilities')` | Publish target for SCSS files                 |
| `js_path`                  | —                                    | `resource_path('/js')`             | Publish target for JS files                   |

0.x key names (`use_responsive_images`, `extensions`, `extensions_filters_rules`, `extensions_to_ignore`, `filename_to_ignore`, `supported_file_extensions`) still work in published configs — `Support/LegacyConfig` translates them.

## Naming convention

`{name}{filename_spacer}{width}.{ext}` — e.g. `hero@1200.avif` with the default `@` spacer. The spacer is shared by the generation command, the Blade component, `getCssVariables()` and the SCSS `$filenameSpacer` variable, so changing it requires keeping all consumers in sync.
