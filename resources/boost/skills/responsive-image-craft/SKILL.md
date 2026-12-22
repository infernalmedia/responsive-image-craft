---
name: responsive-image-craft
description: Generate, display, sync and clean up responsive image variants in a Laravel app using infernalmedia/responsive-image-craft — Artisan commands, the x-infernal-responsive-img Blade component, the ResponsiveImageCraft facade, the committed dimensions manifest and the remote-disk sync workflow.
---

# Responsive Image Craft

Laravel package that generates responsive image variants (`name@width.ext`) from a source disk onto a target disk, then renders them through a Blade component, CSS variables and SCSS mixins. All configuration lives in `config/responsive-image-craft.php` (published via `php artisan vendor:publish --tag=responsive-image-craft-config`).

## Displaying images

```blade
<x-infernal-responsive-img
    src="images/photo.jpg"
    alt="A photo"
    loading="lazy"
    sizes="(min-width: 1200px) 50vw, 100vw"
/>
```

- `src` is relative to `source_disk`. `width`/`height` are auto-detected from the source file (local disks) or the dimensions manifest (remote disks); pass them explicitly to override.
- `skip-responsive` (or `enabled=false`) renders a plain `<img>` pointing at the source disk.
- Any extra attribute (`class`, `id`, `img-attributes`, `fetch-priority`…) is merged onto `<img>`.

CSS variables for `background-image` usage:

```php
ResponsiveImageCraft::getCssVariables('images/photo.jpg'); // '--jpg-880:url(…)', …
ResponsiveImageCraft::mediaUrl('videos/clip.mp4');         // non-image file URL on the source disk
```

Both prefix with the **target** disk `url` when `enabled` (source disk otherwise) — every disk used for rendering needs a `url` in `config/filesystems.php`.

## Commands

| Command | Purpose |
| --- | --- |
| `php artisan ric` | Interactive hub — menu routing to every command plus a config check (`ric {task}` jumps straight to one). |
| `responsive-image-craft:generate` | Generate variants for every source image (`--path`, `--sizes`, `--extensions`, `--force`, `--dry-run`, `--queue`). |
| `responsive-image-craft:clean` | Delete stale variants: orphaned sources OR config-mismatched sizes/formats. Foreign extensions untouched. Prunes manifest entries (`--dry-run`). |
| `responsive-image-craft:sync` | Additive local↔remote sync of media + variant dirs (`--push`/`--pull`, `--variants-only`, `--dry-run`, `--engine=rclone\|flysystem`); recaps the count and confirms before transferring interactively. |
| `responsive-image-craft:delete-source {path}` | Delete a source image, all its variants and its manifest entry (`--dry-run`, `--force`). |

All commands prompt for missing values interactively; `--no-interaction` disables prompting for CI/scripts.

## Dimensions manifest — commit it

`responsive-images-dimensions.json` (`dimensions_manifest` config) records each source's `width`/`height` at generation time. It is **a lock-file-style artifact: commit it, don't gitignore it**. Without it committed, pages on a fresh checkout lose `width`/`height` attributes on remote sources. Sorted one-entry-per-line JSON so `git merge` resolves concurrent generations cleanly.

## Remote-first workflow

Typical production setup: `source_disk` and `target_disk` point at an S3-compatible bucket; checkouts hold code only.

- Generate works end-to-end remote (sources are streamed to a temp dir).
- `sync --pull` stages media on a local disk for curation; `sync --push` sends curated files back. Sync is **strictly additive** — deletions only through `clean`/`delete-source`.
- rclone is auto-detected for local↔S3 pairs (credentials via `RCLONE_CONFIG_*` env); `--engine=` overrides.
- Extra non-image media dirs (videos, PDFs) go in `sync_directories` and are reachable via `mediaUrl()`.
- Removing an original is `delete-source`, never a manual delete + sync push.

## Conventions to respect

- Variants are named `filename{filename_spacer}{width}.{ext}` (`@` by default) — the spacer is shared with the SCSS `$filenameSpacer`.
- `images-log.json` on the target disk records the last generation summary; don't rely on it for logic.
- `clean` never touches files whose extension isn't a configured input/output format — safe on shared buckets.
- User-supplied paths must stay inside their disk — traversal (`..`) and absolute paths are rejected.
