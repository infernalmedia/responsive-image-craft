<?php

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\Support\Disks;

beforeEach(function () {
    Storage::fake('target');
    Storage::fake('remote');

    config()->set('responsive-image-craft.remote_disk', 'remote');
    config()->set('responsive-image-craft.target_directory', 'img-responsive');
    config()->set('responsive-image-craft.source_directory', 'img_source');
});

function putWithMtime(string $disk, string $path, string $content, ?int $mtime = null): void
{
    Storage::disk($disk)->put($path, $content);

    if ($mtime !== null) {
        touch(Storage::disk($disk)->path($path), $mtime);
    }
}

it('pushes missing variants to the remote disk', function () {
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--push' => true])
        ->expectsOutputToContain('Using the flysystem engine')
        ->assertSuccessful();

    expect(Storage::disk('remote')->get('img-responsive/photo@100.webp'))->toBe('variant');
});

it('skips files that are already up to date', function () {
    putWithMtime('target', 'img-responsive/photo.jpg', 'same', 1000);
    putWithMtime('remote', 'img-responsive/photo.jpg', 'same', 2000);

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--push' => true])
        ->expectsOutputToContain('up to date')
        ->assertSuccessful();
});

it('re-uploads files that changed locally', function () {
    putWithMtime('target', 'img-responsive/photo.jpg', 'same', 3000);
    putWithMtime('remote', 'img-responsive/photo.jpg', 'same', 2000);

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--push' => true])
        ->assertSuccessful();

    expect(Storage::disk('remote')->get('img-responsive/photo.jpg'))->toBe('same');
});

it('pulls variants from the remote disk', function () {
    putWithMtime('remote', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--pull' => true])
        ->assertSuccessful();

    expect(Storage::disk('target')->get('img-responsive/photo@100.webp'))->toBe('variant');
});

it('defaults the working copy to the source disk when the target is remote', function () {
    Storage::fake('public');
    config()->set('filesystems.disks.target.driver', 's3');
    putWithMtime('public', 'img_source/photo.jpg', 'source-file');

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--push' => true])
        ->assertSuccessful();

    expect(Storage::disk('remote')->get('img_source/photo.jpg'))->toBe('source-file');
});

it('falls back to the source disk when no candidate is local', function () {
    config()->set('responsive-image-craft.target_disk', 'missing-target');
    config()->set('responsive-image-craft.source_disk', 'missing-source');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--engine' => 'rclone',
    ])->assertFailed();
});

it('pushes the source directory and pulls it back by default', function () {
    putWithMtime('target', 'img_source/photo.jpg', 'source-local');
    putWithMtime('remote', 'img_source/other.jpg', 'source-remote');

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--push' => true])
        ->assertSuccessful();

    expect(Storage::disk('remote')->get('img_source/photo.jpg'))->toBe('source-local');

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--pull' => true])
        ->assertSuccessful();

    expect(Storage::disk('target')->get('img_source/other.jpg'))->toBe('source-remote');
});

it('pulls only the variants directory with --variants-only', function () {
    putWithMtime('remote', 'img-responsive/photo@100.webp', 'variant');
    putWithMtime('remote', 'img_source/other.jpg', 'source-remote');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--pull' => true,
        '--variants-only' => true,
    ])->assertSuccessful();

    expect(Storage::disk('target')->get('img-responsive/photo@100.webp'))->toBe('variant');
    Storage::disk('target')->assertMissing('img_source/other.jpg');
});

it('synchronizes the extra media directories', function () {
    config()->set('responsive-image-craft.sync_directories', ['videos', 'files']);
    putWithMtime('target', 'videos/clip.mp4', 'video');
    putWithMtime('remote', 'files/brochure.pdf', 'pdf');

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--push' => true])
        ->assertSuccessful();

    expect(Storage::disk('remote')->get('videos/clip.mp4'))->toBe('video');

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--pull' => true])
        ->assertSuccessful();

    expect(Storage::disk('target')->get('files/brochure.pdf'))->toBe('pdf');
});

it('excludes the extra media directories with --variants-only', function () {
    config()->set('responsive-image-craft.sync_directories', ['videos']);
    putWithMtime('remote', 'videos/clip.mp4', 'video');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--pull' => true,
        '--variants-only' => true,
    ])->assertSuccessful();

    Storage::disk('target')->assertMissing('videos/clip.mp4');
});

it('lists transfers without copying on --dry-run', function () {
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('photo@100.webp')
        ->expectsOutputToContain('would be transferred')
        ->assertSuccessful();

    Storage::disk('remote')->assertMissing('img-responsive/photo@100.webp');
});

it('re-transfers up-to-date files with --force', function () {
    putWithMtime('target', 'img-responsive/photo.jpg', 'same', 1000);
    putWithMtime('remote', 'img-responsive/photo.jpg', 'same', 2000);

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--force' => true,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('photo.jpg')
        ->assertSuccessful();
});

it('refuses --push and --pull together', function () {
    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--pull' => true,
    ])
        ->expectsOutputToContain('not both')
        ->assertFailed();
});

it('transfers with the flysystem engine when requested explicitly', function () {
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--engine' => 'flysystem',
    ])
        ->expectsOutputToContain('Using the flysystem engine')
        ->assertSuccessful();

    expect(Storage::disk('remote')->get('img-responsive/photo@100.webp'))->toBe('variant');
});

it('fails clearly when the rclone binary is missing', function () {
    config()->set('responsive-image-craft.rclone_binary', 'definitely-not-an-installed-binary');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--engine' => 'rclone',
    ])
        ->expectsOutputToContain('rclone binary is not installed')
        ->assertFailed();
});

it('uses the rclone engine explicitly when the disk pair supports it', function () {
    // Any installed binary satisfies the detection; --dry-run never runs it.
    config()->set('responsive-image-craft.rclone_binary', 'php');
    config()->set('filesystems.disks.space', [
        'driver' => 's3',
        'key' => 'k',
        'secret' => 's',
        'region' => 'r',
        'bucket' => 'b',
    ]);
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--remote-disk' => 'space',
        '--engine' => 'rclone',
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('Using the rclone engine')
        ->assertSuccessful();
});

it('auto-detects the rclone engine for a local and s3 disk pair', function () {
    config()->set('responsive-image-craft.rclone_binary', 'php');
    config()->set('filesystems.disks.space', [
        'driver' => 's3',
        'key' => 'k',
        'secret' => 's',
        'region' => 'r',
        'bucket' => 'b',
    ]);
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--remote-disk' => 'space',
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('Using the rclone engine')
        ->assertSuccessful();
});

it('rejects an unknown engine', function () {
    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--engine' => 'warp-drive',
    ])
        ->expectsOutputToContain('Unknown engine')
        ->assertFailed();
});

it('refuses the rclone engine for non s3 disk pairs', function () {
    // Any installed binary satisfies the detection; the pair check rejects next.
    config()->set('responsive-image-craft.rclone_binary', 'php');

    $this->artisan('responsive-image-craft:sync', [
        '--no-interaction' => true,
        '--push' => true,
        '--engine' => 'rclone',
    ])
        ->expectsOutputToContain('one local disk and one s3 disk')
        ->assertFailed();
});

it('asks for the direction and disks interactively', function () {
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync')
        ->expectsChoice('Which direction should be synchronized?', 'push', [
            'push' => 'Push — upload the working copy to the remote disk',
            'pull' => 'Pull — download remote files into the working copy',
        ])
        ->expectsChoice('Which local disk holds the working copy?', 'target', Disks::options())
        ->expectsChoice('Which remote disk should be synchronized?', 'remote', Disks::options('remote'))
        ->expectsConfirmation('Transfer this file?', 'yes')
        ->assertSuccessful();

    expect(Storage::disk('remote')->get('img-responsive/photo@100.webp'))->toBe('variant');
});

it('confirms the total file count before transferring', function () {
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');
    putWithMtime('target', 'img-responsive/photo@200.webp', 'variant-2');

    $this->artisan('responsive-image-craft:sync', ['--push' => true])
        ->expectsChoice('Which local disk holds the working copy?', 'target', Disks::options())
        ->expectsChoice('Which remote disk should be synchronized?', 'remote', Disks::options('remote'))
        ->expectsConfirmation('Transfer these 2 files?', 'yes')
        ->assertSuccessful();

    expect(Storage::disk('remote')->get('img-responsive/photo@200.webp'))->toBe('variant-2');
});

it('aborts without transferring when the confirmation is declined', function () {
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync', ['--push' => true])
        ->expectsChoice('Which local disk holds the working copy?', 'target', Disks::options())
        ->expectsChoice('Which remote disk should be synchronized?', 'remote', Disks::options('remote'))
        ->expectsConfirmation('Transfer this file?', 'no')
        ->expectsOutputToContain('Aborted')
        ->assertSuccessful();

    Storage::disk('remote')->assertMissing('img-responsive/photo@100.webp');
});

it('does not ask for confirmation on --dry-run', function () {
    putWithMtime('target', 'img-responsive/photo@100.webp', 'variant');

    $this->artisan('responsive-image-craft:sync', ['--push' => true, '--dry-run' => true])
        ->expectsChoice('Which local disk holds the working copy?', 'target', Disks::options())
        ->expectsChoice('Which remote disk should be synchronized?', 'remote', Disks::options('remote'))
        ->doesntExpectOutputToContain('Transfer this file')
        ->assertSuccessful();

    Storage::disk('remote')->assertMissing('img-responsive/photo@100.webp');
});

it('reports transfer failures without crashing', function () {
    putWithMtime('target', 'img-responsive/photo.jpg', 'x');

    $manager = app('filesystem');

    $adapter = Mockery::mock(FilesystemAdapter::class);
    $adapter->shouldReceive('listContents')->andReturn([]);
    $adapter->shouldReceive('exists')->andReturn(false);
    $adapter->shouldReceive('put')->andReturnTrue();
    $adapter->shouldReceive('writeStream')->andThrow(new RuntimeException('disk full'));

    Storage::shouldReceive('disk')->andReturnUsing(
        fn (?string $name = null) => $name === 'remote' ? $adapter : $manager->disk($name)
    );

    $this->artisan('responsive-image-craft:sync', ['--no-interaction' => true, '--push' => true])
        ->expectsOutputToContain('disk full')
        ->assertFailed();
});
