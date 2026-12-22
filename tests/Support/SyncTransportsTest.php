<?php

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\Support\FlysystemSyncTransport;
use Infernalmedia\ResponsiveImageCraft\Support\RcloneSyncTransport;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('remote');
});

describe('FlysystemSyncTransport', function () {
    it('copies files between disks preserving the directory structure', function () {
        Storage::disk('local')->put('images/photo.jpg', 'content');
        Storage::disk('local')->put('images/blog/hero.jpg', 'hero');

        $progress = [];

        (new FlysystemSyncTransport)->transfer(
            'local',
            'images',
            'remote',
            'images',
            ['photo.jpg', 'blog/hero.jpg'],
            function (string $file) use (&$progress): void {
                $progress[] = $file;
            }
        );

        expect(Storage::disk('remote')->get('images/photo.jpg'))->toBe('content')
            ->and(Storage::disk('remote')->get('images/blog/hero.jpg'))->toBe('hero')
            ->and($progress)->toBe(['photo.jpg', 'blog/hero.jpg']);
    });

    it('joins paths correctly when the directory is empty', function () {
        Storage::disk('local')->put('photo.jpg', 'content');

        (new FlysystemSyncTransport)->transfer('local', '', 'remote', '', ['photo.jpg']);

        expect(Storage::disk('remote')->get('photo.jpg'))->toBe('content');
    });

    it('throws when the source file cannot be read', function () {
        (new FlysystemSyncTransport)->transfer('local', 'images', 'remote', 'images', ['missing.jpg']);
    })->throws(RuntimeException::class, 'Unable to read');
});

describe('RcloneSyncTransport', function () {
    it('detects supported disk pairs', function () {
        config()->set('filesystems.disks.space', ['driver' => 's3']);
        config()->set('filesystems.disks.localdisk', ['driver' => 'local']);

        expect(RcloneSyncTransport::supports('localdisk', 'space'))->toBeTrue()
            ->and(RcloneSyncTransport::supports('local', 'remote'))->toBeFalse();
    });

    it('guesses the rclone provider from the endpoint', function () {
        expect(RcloneSyncTransport::provider('nyc3.digitaloceanspaces.com'))->toBe('DigitalOcean')
            ->and(RcloneSyncTransport::provider('s3.us-east-1.amazonaws.com'))->toBe('AWS')
            ->and(RcloneSyncTransport::provider('minio.internal'))->toBe('Other');
    });

    it('builds the rclone remote environment without credentials in argv', function () {
        $env = RcloneSyncTransport::remoteEnv([
            'key' => 'the-key',
            'secret' => 'the-secret',
            'endpoint' => 'https://nyc3.digitaloceanspaces.com',
            'region' => 'us-east-1',
        ]);

        expect($env)->toBe([
            'RCLONE_CONFIG_RICSYNC_TYPE' => 's3',
            'RCLONE_CONFIG_RICSYNC_PROVIDER' => 'DigitalOcean',
            'RCLONE_CONFIG_RICSYNC_ACCESS_KEY_ID' => 'the-key',
            'RCLONE_CONFIG_RICSYNC_SECRET_ACCESS_KEY' => 'the-secret',
            'RCLONE_CONFIG_RICSYNC_ENDPOINT' => 'nyc3.digitaloceanspaces.com',
            'RCLONE_CONFIG_RICSYNC_REGION' => 'us-east-1',
            'RCLONE_CONFIG_RICSYNC_ACL' => 'public-read',
        ]);
    });

    it('builds the rclone location with bucket root and directory', function () {
        expect(RcloneSyncTransport::location(['bucket' => 'media'], 'images'))->toBe('ricsync:media/images')
            ->and(RcloneSyncTransport::location(['bucket' => 'media', 'root' => 'sites'], 'images'))
            ->toBe('ricsync:media/sites/images')
            ->and(RcloneSyncTransport::location(['bucket' => 'media'], ''))->toBe('ricsync:media');
    });

    it('runs rclone copy with a files-from list and env credentials', function () {
        Process::fake();
        config()->set('filesystems.disks.space', [
            'driver' => 's3',
            'key' => 'k',
            'secret' => 's',
            'endpoint' => 'https://nyc3.digitaloceanspaces.com',
            'region' => 'us-east-1',
            'bucket' => 'media',
        ]);
        Storage::disk('local')->put('images/photo.jpg', 'x');

        (new RcloneSyncTransport)->transfer('local', 'images', 'space', 'images', ['photo.jpg']);

        Process::assertRan(function ($process): bool {
            $command = implode(' ', $process->command);

            return str_contains($command, 'copy')
                && str_contains($command, 'ricsync:media/images')
                && str_contains($command, '--files-from')
                && $process->environment['RCLONE_CONFIG_RICSYNC_SECRET_ACCESS_KEY'] === 's';
        });
    });

    it('throws when rclone exits with a failure', function () {
        Process::fake(['*' => Process::result(exitCode: 1, errorOutput: 'boom')]);
        config()->set('filesystems.disks.space', [
            'driver' => 's3',
            'key' => 'k',
            'secret' => 's',
            'bucket' => 'media',
        ]);

        (new RcloneSyncTransport)->transfer('local', 'images', 'space', 'images', ['photo.jpg']);
    })->throws(RuntimeException::class, 'boom');

    it('does nothing when there are no files to transfer', function () {
        Process::fake();

        (new RcloneSyncTransport)->transfer('local', 'images', 'remote', 'images', []);

        Process::assertNothingRan();
    });

    it('extracts the copied file from rclone output lines', function () {
        expect(RcloneSyncTransport::copiedFile('2026/12/22 10:00:00 INFO  : a.jpg: Copied (new)'))
            ->toBe('a.jpg')
            ->and(RcloneSyncTransport::copiedFile('2026/12/22 10:00:01 INFO  : sub/dir/b.jpg: Copied (replaced existing)'))
            ->toBe('sub/dir/b.jpg')
            ->and(RcloneSyncTransport::copiedFile('Transferred: 1 / 2, 50%'))
            ->toBeNull()
            ->and(RcloneSyncTransport::copiedFile('2026/12/22 10:00:02 ERROR : a.jpg: Failed to copy'))
            ->toBeNull();
    });

    it('reports files in the order rclone copies them', function () {
        Process::fake(['*' => Process::result(
            errorOutput: "2026/12/22 10:00:00 INFO  : b.jpg: Copied (new)\n"
                ."2026/12/22 10:00:01 INFO  : a.jpg: Copied (new)\n"
        )]);
        config()->set('filesystems.disks.space', [
            'driver' => 's3',
            'key' => 'k',
            'secret' => 's',
            'bucket' => 'media',
        ]);

        $progress = [];

        (new RcloneSyncTransport)->transfer(
            'local',
            'images',
            'space',
            'images',
            ['a.jpg', 'b.jpg'],
            function (string $file) use (&$progress): void {
                $progress[] = $file;
            }
        );

        expect($progress)->toBe(['b.jpg', 'a.jpg']);
    });

    it('still reports files rclone never announced, once each', function () {
        Process::fake(['*' => Process::result(
            errorOutput: "2026/12/22 10:00:00 INFO  : b.jpg: Copied (new)\n"
                ."2026/12/22 10:00:01 INFO  : b.jpg: Copied (new)\n"
        )]);
        config()->set('filesystems.disks.space', [
            'driver' => 's3',
            'key' => 'k',
            'secret' => 's',
            'bucket' => 'media',
        ]);

        $progress = [];

        (new RcloneSyncTransport)->transfer(
            'local',
            'images',
            'space',
            'images',
            ['a.jpg', 'b.jpg', 'c.jpg'],
            function (string $file) use (&$progress): void {
                $progress[] = $file;
            }
        );

        expect($progress)->toBe(['b.jpg', 'a.jpg', 'c.jpg']);
    });

    it('invokes the after-file callback once per file', function () {
        Process::fake();
        config()->set('filesystems.disks.space', [
            'driver' => 's3',
            'key' => 'k',
            'secret' => 's',
            'bucket' => 'media',
        ]);

        $progress = [];

        (new RcloneSyncTransport)->transfer(
            'local',
            'images',
            'space',
            'images',
            ['a.jpg', 'b.jpg'],
            function (string $file) use (&$progress): void {
                $progress[] = $file;
            }
        );

        expect($progress)->toBe(['a.jpg', 'b.jpg']);
    });

    it('resolves the s3 disk as source when pulling', function () {
        Process::fake();
        config()->set('filesystems.disks.space', [
            'driver' => 's3',
            'key' => 'k',
            'secret' => 's',
            'bucket' => 'media',
        ]);

        (new RcloneSyncTransport)->transfer('space', 'images', 'local', 'images', ['photo.jpg']);

        Process::assertRan(function ($process): bool {
            $command = implode(' ', $process->command);

            // rclone copy <source> <destination>: the remote comes first.
            return str_contains($command, 'copy ricsync:media/images');
        });
    });
});
