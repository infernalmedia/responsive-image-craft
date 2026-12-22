<?php

use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\Support\Disks;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('target');
    $this->seedFixtureImage();
});

it('deletes variants whose source no longer exists', function () {
    Storage::disk('target')->put('images/photo@50.webp', 'x');
    Storage::disk('target')->put('images/gone@100.jpg', 'x');
    Storage::disk('target')->put('images/gone.webp', 'x');
    Storage::disk('target')->put('images/images-log.json', '{}');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    Storage::disk('target')->assertExists('images/photo@50.webp');
    Storage::disk('target')->assertMissing('images/gone@100.jpg');
    Storage::disk('target')->assertMissing('images/gone.webp');
    Storage::disk('target')->assertExists('images/images-log.json');
});

it('lists stale files without deleting on --dry-run', function () {
    Storage::disk('target')->put('images/gone@100.jpg', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true, '--dry-run' => true])
        ->expectsOutputToContain('images/gone@100.jpg')
        ->expectsOutputToContain('would be deleted')
        ->assertSuccessful();

    Storage::disk('target')->assertExists('images/gone@100.jpg');
});

it('rejects directories escaping the disk', function () {
    $this->artisan('responsive-image-craft:clean', [
        '--no-interaction' => true,
        '--relative-source-path' => '../outside',
    ])
        ->expectsOutputToContain('must stay inside')
        ->assertFailed();

    $this->artisan('responsive-image-craft:clean', [
        '--no-interaction' => true,
        '--target-directory' => '../outside',
    ])
        ->expectsOutputToContain('must stay inside')
        ->assertFailed();
});

it('reports when nothing is stale', function () {
    Storage::disk('target')->put('images/photo@50.jpg', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])
        ->expectsOutputToContain('No stale variant found')
        ->assertSuccessful();
});

it('ignores files that are not images', function () {
    Storage::disk('target')->put('images/notes.txt', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])
        ->expectsOutputToContain('No stale variant found')
        ->assertSuccessful();

    Storage::disk('target')->assertExists('images/notes.txt');
});

it('asks for missing values and confirmation before deleting', function () {
    Storage::disk('target')->put('images/gone@100.jpg', 'x');
    Storage::disk('target')->put('images/gone.webp', 'x');

    $this->artisan('responsive-image-craft:clean')
        ->expectsChoice('Which disk contains the source images?', 'public', Disks::options())
        ->expectsChoice('Which disk contains the generated variants?', 'target', Disks::options())
        ->expectsQuestion('Which directory on the source disk should be scanned?', 'images')
        ->expectsQuestion('Which directory on the target disk should be scanned?', 'images')
        ->expectsConfirmation('Delete these 2 stale variants?', 'yes')
        ->assertSuccessful();

    Storage::disk('target')->assertMissing('images/gone@100.jpg');
    Storage::disk('target')->assertMissing('images/gone.webp');
});

it('aborts when the deletion is declined interactively', function () {
    Storage::disk('target')->put('images/gone@100.jpg', 'x');

    $this->artisan('responsive-image-craft:clean')
        ->expectsChoice('Which disk contains the source images?', 'public', Disks::options())
        ->expectsChoice('Which disk contains the generated variants?', 'target', Disks::options())
        ->expectsQuestion('Which directory on the source disk should be scanned?', 'images')
        ->expectsQuestion('Which directory on the target disk should be scanned?', 'images')
        ->expectsConfirmation('Delete this stale variant?', 'no')
        ->expectsOutputToContain('Aborted')
        ->assertSuccessful();

    Storage::disk('target')->assertExists('images/gone@100.jpg');
});

it('handles a target directory at the disk root', function () {
    config()->set('responsive-image-craft.target_directory', '');
    Storage::disk('target')->put('gone@100.jpg', 'x');
    Storage::disk('target')->put('photo@100.jpg', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    Storage::disk('target')->assertMissing('gone@100.jpg');
    Storage::disk('target')->assertExists('photo@100.jpg');
});

it('supports different source and target directories', function () {
    config()->set('responsive-image-craft.source_directory', 'img_source');
    config()->set('responsive-image-craft.target_directory', 'img-responsive');
    Storage::disk('public')->move('images/photo.jpg', 'img_source/photo.jpg');
    Storage::disk('target')->put('img-responsive/photo@100.webp', 'x');
    Storage::disk('target')->put('img-responsive/gone@100.webp', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    Storage::disk('target')->assertExists('img-responsive/photo@100.webp');
    Storage::disk('target')->assertMissing('img-responsive/gone@100.webp');
});

it('deletes variants whose width is no longer in the configured sizes', function () {
    Storage::disk('target')->put('images/photo@999.jpg', 'x');
    Storage::disk('target')->put('images/photo@100.jpg', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    Storage::disk('target')->assertMissing('images/photo@999.jpg');
    Storage::disk('target')->assertExists('images/photo@100.jpg');
});

it('deletes variants whose format is no longer in the output formats', function () {
    Storage::disk('target')->put('images/photo@100.avif', 'x');
    Storage::disk('target')->put('images/photo@100.webp', 'x');
    config()->set('responsive-image-craft.output_formats', ['webp']);

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    Storage::disk('target')->assertMissing('images/photo@100.avif');
    Storage::disk('target')->assertExists('images/photo@100.webp');
});

it('deletes variants skipped by the source format rules', function () {
    // png variants are never generated for a jpg source (skip_formats).
    Storage::disk('target')->put('images/photo@100.png', 'x');
    Storage::disk('target')->put('images/photo.png', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    Storage::disk('target')->assertMissing('images/photo@100.png');
    Storage::disk('target')->assertMissing('images/photo.png');
});

it('keeps full size copies in the source format', function () {
    Storage::disk('target')->put('images/photo.jpg', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])
        ->expectsOutputToContain('No stale variant found')
        ->assertSuccessful();
});

it('never touches foreign files on the target disk', function () {
    Storage::disk('target')->put('images/manual-upload.bmp', 'x');
    Storage::disk('target')->put('images/document.pdf', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])
        ->expectsOutputToContain('No stale variant found')
        ->assertSuccessful();
});

it('deletes full-size files whose format is no longer generated', function () {
    Storage::disk('target')->put('images/photo.gif', 'x');
    Storage::disk('target')->put('images/photo.webp', 'x');

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    Storage::disk('target')->assertMissing('images/photo.gif');
    Storage::disk('target')->assertExists('images/photo.webp');
});

it('prunes the manifest entries of orphaned sources', function () {
    Storage::disk('target')->put('images/gone@100.jpg', 'x');
    file_put_contents($this->manifestPath(), json_encode([
        'images/gone' => ['width' => 100, 'height' => 100],
        'images/photo' => ['width' => 320, 'height' => 240],
    ]));

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    $manifest = json_decode(file_get_contents($this->manifestPath()), true);

    expect($manifest)->not->toHaveKey('images/gone')
        ->and($manifest)->toHaveKey('images/photo');
});

it('keeps the manifest entry when only outdated variants are deleted', function () {
    Storage::disk('target')->put('images/photo@999.jpg', 'x');
    file_put_contents($this->manifestPath(), json_encode([
        'images/photo' => ['width' => 320, 'height' => 240],
    ]));

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true])->assertSuccessful();

    $manifest = json_decode(file_get_contents($this->manifestPath()), true);

    expect($manifest)->toHaveKey('images/photo');
});

it('does not touch the manifest on --dry-run', function () {
    Storage::disk('target')->put('images/gone@100.jpg', 'x');
    file_put_contents($this->manifestPath(), json_encode([
        'images/gone' => ['width' => 100, 'height' => 100],
    ]));

    $this->artisan('responsive-image-craft:clean', ['--no-interaction' => true, '--dry-run' => true])
        ->assertSuccessful();

    $manifest = json_decode(file_get_contents($this->manifestPath()), true);

    expect($manifest)->toHaveKey('images/gone');
});
