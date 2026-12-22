<?php

use Infernalmedia\ResponsiveImageCraft\Support\Disks;

it('labels each disk with its location', function () {
    config()->set('filesystems.disks.scratch', [
        'driver' => 'local',
        'root' => '/tmp/scratch',
    ]);
    config()->set('filesystems.disks.inside', [
        'driver' => 'local',
        'root' => storage_path('app/public'),
    ]);
    config()->set('filesystems.disks.spaces', [
        'driver' => 's3',
        'bucket' => 'my-bucket',
        'folder' => 'my-project',
        'root' => 'media',
    ]);

    $options = Disks::options('ghost');

    expect($options['scratch'])->toBe('scratch (/tmp/scratch)')
        ->and($options['inside'])->toBe('inside (storage/app/public)')
        ->and($options['spaces'])->toBe('spaces (my-bucket/my-project/media)')
        ->and($options['ghost'])->toBe('ghost');
});

it('leaves the label bare when the disk exposes no location', function () {
    config()->set('filesystems.disks.empty', ['driver' => 's3']);

    expect(Disks::options()['empty'])->toBe('empty');
});

it('describes a disk as name and location for prompt hints', function () {
    config()->set('filesystems.disks.scratch', [
        'driver' => 'local',
        'root' => '/tmp/scratch',
    ]);
    config()->set('filesystems.disks.empty', ['driver' => 's3']);

    expect(Disks::describe('scratch'))->toBe('scratch (/tmp/scratch)')
        ->and(Disks::describe('empty'))->toBe('empty')
        ->and(Disks::describe('unconfigured'))->toBe('unconfigured');
});
