<?php

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\Support\Disks;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('target');
});

it('deletes the source, its variants, full-size conversions and manifest entry', function () {
    Storage::disk('public')->put('images/photo.jpg', 'source');
    Storage::disk('target')->put('images/photo.jpg', 'original');
    Storage::disk('target')->put('images/photo.webp', 'converted');
    Storage::disk('target')->put('images/photo@100.webp', 'variant');
    Storage::disk('target')->put('images/photo@200.avif', 'variant');
    Storage::disk('target')->put('images/other.jpg', 'other');
    Storage::disk('target')->put('images/photo.pdf', 'foreign');
    file_put_contents($this->manifestPath(), json_encode([
        'images/photo' => ['width' => 320, 'height' => 240],
        'images/other' => ['width' => 100, 'height' => 100],
    ]));

    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'images/photo.jpg',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('[target] images/photo@100.webp')
        ->expectsOutputToContain('5 files deleted')
        ->assertSuccessful();

    Storage::disk('public')->assertMissing('images/photo.jpg');
    Storage::disk('target')->assertMissing('images/photo.jpg');
    Storage::disk('target')->assertMissing('images/photo.webp');
    Storage::disk('target')->assertMissing('images/photo@100.webp');
    Storage::disk('target')->assertMissing('images/photo@200.avif');
    Storage::disk('target')->assertExists('images/other.jpg');
    Storage::disk('target')->assertExists('images/photo.pdf');

    $manifest = json_decode(file_get_contents($this->manifestPath()), true);

    expect($manifest)->not->toHaveKey('images/photo')
        ->and($manifest)->toHaveKey('images/other');
});

it('rebases the variant paths onto the target directory', function () {
    config()->set('responsive-image-craft.source_directory', 'img_source');
    config()->set('responsive-image-craft.target_directory', 'img-responsive');
    Storage::disk('public')->put('img_source/blog/photo.jpg', 'source');
    Storage::disk('target')->put('img-responsive/blog/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'img_source/blog/photo.jpg',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('2 files deleted')
        ->assertSuccessful();

    Storage::disk('public')->assertMissing('img_source/blog/photo.jpg');
    Storage::disk('target')->assertMissing('img-responsive/blog/photo@100.webp');
});

it('does not delete files of a source sharing the same prefix', function () {
    Storage::disk('public')->put('images/photo.jpg', 'source');
    Storage::disk('target')->put('images/photo-2@100.webp', 'keep');
    Storage::disk('target')->put('images/photography@100.webp', 'keep');

    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'images/photo.jpg',
        '--no-interaction' => true,
    ])->assertSuccessful();

    Storage::disk('target')->assertExists('images/photo-2@100.webp');
    Storage::disk('target')->assertExists('images/photography@100.webp');
});

it('lists the targets without deleting on --dry-run', function () {
    Storage::disk('public')->put('images/photo.jpg', 'source');
    Storage::disk('target')->put('images/photo@100.webp', 'variant');
    file_put_contents($this->manifestPath(), json_encode([
        'images/photo' => ['width' => 320, 'height' => 240],
    ]));

    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'images/photo.jpg',
        '--no-interaction' => true,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('dimensions manifest entry')
        ->expectsOutputToContain('would be deleted')
        ->assertSuccessful();

    Storage::disk('public')->assertExists('images/photo.jpg');
    Storage::disk('target')->assertExists('images/photo@100.webp');
    expect(json_decode(file_get_contents($this->manifestPath()), true))->toHaveKey('images/photo');
});

it('deletes even without a manifest entry', function () {
    Storage::disk('public')->put('images/photo.jpg', 'source');
    Storage::disk('target')->put('images/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'images/photo.jpg',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('2 files deleted')
        ->assertSuccessful();

    Storage::disk('public')->assertMissing('images/photo.jpg');
});

it('rejects a path escaping the disk', function () {
    $this->artisan('responsive-image-craft:delete-source', [
        'path' => '../secret.jpg',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('must stay inside')
        ->assertFailed();
});

it('reports when nothing is found for the path', function () {
    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'images/missing.jpg',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('Nothing found')
        ->assertSuccessful();
});

it('refuses a file that is not a supported source image', function () {
    Storage::disk('public')->put('images/icon.svg', '<svg/>');

    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'images/icon.svg',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('not a supported source image')
        ->assertFailed();

    Storage::disk('public')->assertExists('images/icon.svg');
});

it('asks for the disks and confirmation interactively', function () {
    Storage::disk('public')->put('images/photo.jpg', 'source');
    Storage::disk('target')->put('images/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:delete-source', ['path' => 'images/photo.jpg'])
        ->expectsChoice('Which disk contains the source image?', 'public', Disks::options())
        ->expectsChoice('Which disk contains the generated variants?', 'target', Disks::options())
        ->expectsConfirmation('Delete the source image and 2 related files?', 'yes')
        ->assertSuccessful();

    Storage::disk('public')->assertMissing('images/photo.jpg');
});

it('aborts when the deletion is declined interactively', function () {
    Storage::disk('public')->put('images/photo.jpg', 'source');
    Storage::disk('target')->put('images/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:delete-source', ['path' => 'images/photo.jpg'])
        ->expectsChoice('Which disk contains the source image?', 'public', Disks::options())
        ->expectsChoice('Which disk contains the generated variants?', 'target', Disks::options())
        ->expectsConfirmation('Delete the source image and 2 related files?', 'no')
        ->expectsOutputToContain('Aborted')
        ->assertSuccessful();

    Storage::disk('public')->assertExists('images/photo.jpg');
    Storage::disk('target')->assertExists('images/photo@100.webp');
});

it('requires a path when not interactive', function () {
    $this->artisan('responsive-image-craft:delete-source', ['--no-interaction' => true])
        ->expectsOutputToContain('A source image path is required')
        ->assertFailed();
});

it('warns and continues when a deletion fails', function () {
    $manager = app('filesystem');

    $source = Mockery::mock(FilesystemAdapter::class);
    $source->shouldReceive('exists')->andReturn(true);
    $source->shouldReceive('delete')->andThrow(new RuntimeException('denied'));

    $target = Mockery::mock(FilesystemAdapter::class);
    $target->shouldReceive('allFiles')->andReturn([]);

    Storage::shouldReceive('disk')->andReturnUsing(
        fn (?string $name = null) => match ($name) {
            'public' => $source,
            'target' => $target,
            default => $manager->disk($name),
        }
    );

    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'images/photo.jpg',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('denied')
        ->assertSuccessful();
});

it('skips the confirmation with --force', function () {
    Storage::disk('public')->put('images/photo.jpg', 'source');

    $this->artisan('responsive-image-craft:delete-source', [
        'path' => 'images/photo.jpg',
        '--force' => true,
    ])
        ->expectsChoice('Which disk contains the source image?', 'public', Disks::options())
        ->expectsChoice('Which disk contains the generated variants?', 'target', Disks::options())
        ->assertSuccessful();

    Storage::disk('public')->assertMissing('images/photo.jpg');
});
