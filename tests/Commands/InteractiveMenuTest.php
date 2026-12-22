<?php

use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\Support\Disks;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('target');
});

$menu = [
    'generate' => 'Generate responsive image variants',
    'sync' => 'Synchronize media with a remote disk',
    'clean' => 'Clean up stale variants',
    'delete-source' => 'Delete a source image and its variants',
    'check' => 'Check configuration',
    'quit' => 'Quit',
];

it('lists the tasks when not interactive', function () {
    $this->artisan('ric', ['--no-interaction' => true])
        ->expectsOutputToContain('ric generate')
        ->expectsOutputToContain('ric sync')
        ->expectsOutputToContain('ric clean')
        ->expectsOutputToContain('ric delete-source')
        ->expectsOutputToContain('ric check')
        ->assertSuccessful();
});

it('accepts quit as a direct task', function () {
    $this->artisan('ric', ['task' => 'quit'])->assertSuccessful();
});

it('rejects an unknown task', function () {
    $this->artisan('ric', ['task' => 'bogus'])
        ->expectsOutputToContain('Unknown task [bogus]')
        ->assertFailed();
});

it('jumps straight to a task', function () {
    $this->artisan('ric', ['task' => 'check'])
        ->expectsOutputToContain('Checking configuration')
        ->assertSuccessful();
});

it('runs tasks from the menu until quit', function () use ($menu) {
    $this->artisan('ric')
        ->expectsChoice('What do you want to do?', 'check', $menu)
        ->expectsOutputToContain('Checking configuration')
        ->expectsChoice('What do you want to do?', 'quit', $menu)
        ->assertSuccessful();
});

it('routes the choice to the delegated command prompts', function () use ($menu) {
    Storage::disk('public')->put('images/photo.jpg', 'source');

    $this->artisan('ric')
        ->expectsChoice('What do you want to do?', 'delete-source', $menu)
        ->expectsChoice('Which disk contains the source image?', 'public', Disks::options())
        ->expectsChoice('Which disk contains the generated variants?', 'target', Disks::options())
        ->expectsQuestion('Path to the source image on the source disk', 'images/photo.jpg')
        ->expectsConfirmation('Delete the source image and 1 related file?', 'yes')
        ->expectsChoice('What do you want to do?', 'quit', $menu)
        ->assertSuccessful();

    Storage::disk('public')->assertMissing('images/photo.jpg');
});

it('keeps running the menu after a failing task', function () use ($menu) {
    $this->artisan('ric')
        ->expectsChoice('What do you want to do?', 'delete-source', $menu)
        ->expectsChoice('Which disk contains the source image?', 'public', Disks::options())
        ->expectsChoice('Which disk contains the generated variants?', 'target', Disks::options())
        ->expectsQuestion('Path to the source image on the source disk', 'images/icon.svg')
        ->expectsOutputToContain('not a supported source image')
        ->expectsChoice('What do you want to do?', 'quit', $menu)
        ->assertSuccessful();
});

it('offers to sync after a successful generation', function () use ($menu) {
    $this->seedFixtureImage();
    Storage::fake('remote');
    config()->set('responsive-image-craft.remote_disk', 'remote');

    $this->artisan('ric')
        ->expectsChoice('What do you want to do?', 'generate', $menu)
        ->expectsChoice('How should the images be processed?', 'process', [
            'process' => 'Process them now',
            'dry-run' => 'Dry run — list the files that would be generated',
        ])
        ->expectsChoice('Which disk contains the source images?', 'public', Disks::options())
        ->expectsChoice('What should be generated?', 'directory', [
            'directory' => 'Every supported image in a directory',
            'file' => 'A single file',
        ])
        ->expectsQuestion('Which directory on the source disk should be scanned?', 'images')
        ->expectsQuestion('Widths to generate, comma-separated', '50')
        ->expectsQuestion('Output formats to generate, comma-separated', 'webp')
        ->expectsConfirmation('Regenerate variants that already exist on the target disk?', 'no')
        ->expectsConfirmation('Push the files to the remote disk?', 'yes')
        ->expectsChoice('Which local disk holds the working copy?', 'target', Disks::options())
        ->expectsChoice('Which remote disk should be synchronized?', 'remote', Disks::options('remote'))
        ->expectsConfirmation('Transfer these 4 files?', 'yes')
        ->expectsChoice('What do you want to do?', 'quit', $menu)
        ->assertSuccessful();

    Storage::disk('remote')->assertExists('images/photo@50.webp');
});

it('does not offer to sync when the generation fails', function () {
    Storage::disk('public')->put('images/broken.jpg', 'not-an-image');

    $this->artisan('ric', ['task' => 'generate'])
        ->expectsChoice('How should the images be processed?', 'process', [
            'process' => 'Process them now',
            'dry-run' => 'Dry run — list the files that would be generated',
        ])
        ->expectsChoice('Which disk contains the source images?', 'public', Disks::options())
        ->expectsChoice('What should be generated?', 'directory', [
            'directory' => 'Every supported image in a directory',
            'file' => 'A single file',
        ])
        ->expectsQuestion('Which directory on the source disk should be scanned?', 'images')
        ->expectsQuestion('Widths to generate, comma-separated', '50')
        ->expectsQuestion('Output formats to generate, comma-separated', 'webp')
        ->expectsConfirmation('Regenerate variants that already exist on the target disk?', 'no')
        ->assertFailed();
});

it('does not offer to sync when declined', function () {
    $this->seedFixtureImage();

    $this->artisan('ric', ['task' => 'generate'])
        ->expectsChoice('How should the images be processed?', 'process', [
            'process' => 'Process them now',
            'dry-run' => 'Dry run — list the files that would be generated',
        ])
        ->expectsChoice('Which disk contains the source images?', 'public', Disks::options())
        ->expectsChoice('What should be generated?', 'directory', [
            'directory' => 'Every supported image in a directory',
            'file' => 'A single file',
        ])
        ->expectsQuestion('Which directory on the source disk should be scanned?', 'images')
        ->expectsQuestion('Widths to generate, comma-separated', '50')
        ->expectsQuestion('Output formats to generate, comma-separated', 'webp')
        ->expectsConfirmation('Regenerate variants that already exist on the target disk?', 'no')
        ->expectsConfirmation('Push the files to the remote disk?', 'no')
        ->assertSuccessful();
});

it('warns in the check when source and target directories overlap', function () {
    config()->set('responsive-image-craft.target_disk', 'public');

    $this->artisan('ric', ['task' => 'check'])
        ->expectsOutputToContain('overlap')
        ->assertSuccessful();
});

it('fails the check when a configured disk does not exist', function () {
    config()->set('responsive-image-craft.remote_disk', 'ghost');

    $this->artisan('ric', ['task' => 'check'])
        ->expectsOutputToContain('remote_disk [ghost] is not a configured filesystem disk')
        ->assertFailed();
});

it('fails the check when a disk has no url', function () {
    config()->set('filesystems.disks.public', ['driver' => 'local']);

    $this->artisan('ric', ['task' => 'check'])
        ->expectsOutputToContain('source_disk [public] has no url')
        ->assertFailed();
});

it('fails the check when the manifest location is not writable', function () {
    config()->set(
        'responsive-image-craft.dimensions_manifest',
        '/nonexistent-directory-ric/manifest.json'
    );

    $this->artisan('ric', ['task' => 'check'])
        ->expectsOutputToContain('is not writable')
        ->assertFailed();
});

it('translates the console output to the app locale', function () {
    app()->setLocale('fr');

    $this->artisan('ric')
        ->expectsChoice('Que voulez-vous faire ?', 'quit', [
            'generate' => 'Générer les variantes d’images responsives',
            'sync' => 'Synchroniser les médias avec un disque distant',
            'clean' => 'Nettoyer les variantes désuètes',
            'delete-source' => 'Supprimer une image source et ses variantes',
            'check' => 'Vérifier la configuration',
            'quit' => 'Quitter',
        ])
        ->assertSuccessful();

    $this->artisan('ric', ['task' => 'bogus'])
        ->expectsOutputToContain('Tâche inconnue [bogus]')
        ->assertFailed();
});

it('honours the configured locale over the app locale', function () {
    config()->set('responsive-image-craft.locale', 'fr');

    $this->artisan('ric', ['task' => 'bogus'])
        ->expectsOutputToContain('Tâche inconnue [bogus]')
        ->assertFailed();
});

it('reports the rclone binary informationally', function () {
    config()->set('responsive-image-craft.rclone_binary', 'php');

    $this->artisan('ric', ['task' => 'check'])
        ->expectsOutputToContain('rclone binary found')
        ->assertSuccessful();
});
