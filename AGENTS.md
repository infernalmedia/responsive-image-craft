# AGENTS

Guidance for coding agents working on `infernalmedia/responsive-image-craft`.

## Project overview

Laravel package that generates responsive image variants (configured sizes × formats) with an Artisan command, then displays them through a Blade component, a `getCssVariables()` facade and publishable SCSS mixins.

- PHP `^8.4`, Laravel `^12|^13` (`illuminate/contracts`), PSR-4 namespace `Infernalmedia\ResponsiveImageCraft`
- Built on `spatie/laravel-package-tools`, `spatie/image`, `spatie/image-optimizer`, `spatie/temporary-directory`
- Tests: Pest 5 (+ arch plugin) on Orchestra Testbench 10–11
- Static analysis: Larastan/PHPStan level 8 — Code style: Laravel Pint

## Setup

```bash
composer install
```

There is no frontend build step: `resources/js` and `resources/scss` are publishable assets for host apps, not compiled in this repo.

## Commands

| Task                | Command                                |
| ------------------- | -------------------------------------- |
| Run tests           | `composer test` (`vendor/bin/pest`)    |
| Tests with coverage | `composer test-coverage`               |
| Static analysis     | `composer analyse` (phpstan.neon.dist) |
| Fix code style      | `composer format` (`vendor/bin/pint`)  |

## Conventions

- All code, comments and documentation in English.
- PSR-4 autoloading: `src/` maps to `Infernalmedia\ResponsiveImageCraft\`, `tests/` to `Infernalmedia\ResponsiveImageCraft\Tests\`.
- Tests use Pest syntax (`test()`/`it()`/`expect()`), not PHPUnit test classes. `tests/TestCase.php` extends Orchestra Testbench and registers the package service provider.
- `tests/ArchTest.php` forbids `dd`, `dump` and `ray` — never use them.
- Run `composer format` before committing; Pint uses its default Laravel preset (no config file).
- `composer analyse` must pass: PHPStan level 8 over `src/`, `config/` and `tests/`.
- Commit messages follow Conventional Commits in English, e.g. `feat:`, `fix(scope):`, `chore:` (see git history).
- Every tunable lives in `config/responsive-image-craft.php`; source/target disks, directories and sizes have env fallbacks. v1 config keys (`enabled`, `output_formats`, `skip_formats`, `ignored_extensions`, `ignored_filenames`, `input_formats`) are read through `Support/PackageConfig`; `Support/LegacyConfig` maps old 0.x keys when a published config still uses them.
- Generated variants are named `filename@{width}.{ext}`; the `filename_spacer` (`@`) is shared by `SrcsetGenerator`, the component, the facade and the SCSS (`$filenameSpacer`) — keep them consistent.
- `responsive-images-dimensions.json` (key `dimensions_manifest`) is a committed lock-file-style manifest feeding `width`/`height` at render time — keep its format sorted, one entry per line, so `git merge` stays clean. Written by generate/job only; `sync` never touches it, `clean`/`delete-source` prune it.
- `sync` is strictly additive and covers `source_directory` + `sync_directories` + `target_directory`; deletions belong to `clean`/`delete-source`. Rclone credentials travel via `RCLONE_CONFIG_*` env vars — never argv.
- User-facing console strings live in `resources/lang/{en,fr}/messages.php` under the `responsive-image-craft::messages.*` namespace — both locales ship and must stay in sync. Commands reach them through `Concerns/TranslatesConsole` (`$this->t()`/`$this->tChoice()`), which resolves the `locale` config key with the app locale as fallback. Countable messages use `trans_choice` pluralization; command signatures, `$description`s, disk names, paths and config keys stay English. The sync command calls the local scratch area a "working copy" — never "staging" (it is not a staging environment).
- The console UX targets an occasional, non-expert operator — `PERSONA.md` details the persona but is gitignored, so it may be absent. Commands prompt for missing values, destructive actions list their targets and confirm with the default on *no*, and `--dry-run` previews everything mutating. Keep new commands consistent with that persona.
- Security baseline: rclone credentials only through `RCLONE_CONFIG_*` env vars (never argv), `sync` stays strictly additive (no remote deletions ever), and user-supplied paths must stay inside their disk via `Support/Paths::isContained`.
- `composer test` must stay at 100% line coverage (Pest `--coverage`).

## Repository layout

- `src/` — service provider, `Commands/` (generate + clean + sync + delete-source + `ric` interactive hub), `Jobs/`, `Support/` (PackageConfig, LegacyConfig, DiskUrlResolver, Disks, Paths, SourceImageResolver, GenerationOptions, SrcsetGenerator, ImageProcessor, DimensionsManifest, SyncListing/SyncDiff/SyncTransport + flysystem/rclone transports), `Events/`, core class, `ImageInfoFromString`, view component, facade, exception
- `config/responsive-image-craft.php` — package configuration
- `resources/views/` — Blade component template
- `resources/scss/` — publishable mixins and helper functions
- `resources/js/` — `AssetsScssFile.js` Vite helper
- `resources/lang/` — `en`/`fr` console translations (`responsive-image-craft::` namespace)
- `resources/boost/` — Laravel Boost skill discovered by host apps
- `resources/boost/skills/` — Laravel Boost skill shipped to host apps (keep in sync with command/config changes)
- `tests/` — Pest suite (`Pest.php` binds `TestCase` to the directory)

## CI (GitHub Actions)

- `run-tests.yml`: Pest on ubuntu, PHP 8.4/8.5 × Laravel 12/13, prefer-lowest/prefer-stable, plus a dedicated coverage job (pcov → Codecov). The test job runs `pest --no-coverage` since the runners have no coverage driver.
- `phpstan.yml`: static analysis
- `fix-php-code-style-issues.yml`: runs Pint and auto-commits fixes
- `update-changelog.yml`, `dependabot-auto-merge.yml`: release/dependency automation
