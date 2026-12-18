<?php

use Illuminate\Filesystem\Filesystem;
use Infernalmedia\ResponsiveImageCraft\Support\DimensionsManifest;

beforeEach(function () {
    $this->path = storage_path('framework/testing/disks/manifest.json');
    (new Filesystem)->ensureDirectoryExists(dirname($this->path));
});

it('is empty when no manifest file exists', function () {
    $manifest = DimensionsManifest::load($this->path);

    expect($manifest->isEmpty())->toBeTrue()
        ->and($manifest->dimensions('images/photo'))->toBeNull();
});

it('is empty when the manifest file is corrupt', function () {
    file_put_contents($this->path, 'not json {');

    expect(DimensionsManifest::load($this->path)->isEmpty())->toBeTrue();
});

it('ignores malformed entries when loading', function () {
    file_put_contents($this->path, json_encode([
        'images/ok' => ['width' => 100, 'height' => 50],
        'images/partial' => ['width' => 100],
        'images/string' => 'nope',
    ]));

    $manifest = DimensionsManifest::load($this->path);

    expect($manifest->all())->toBe(['images/ok' => ['width' => 100, 'height' => 50]]);
});

it('saves and reloads dimensions', function () {
    $manifest = new DimensionsManifest;
    $manifest->put('images/photo', 320, 240);
    $manifest->save($this->path);

    $reloaded = DimensionsManifest::load($this->path);

    expect($reloaded->dimensions('images/photo'))->toBe(['width' => 320, 'height' => 240])
        ->and($reloaded->isEmpty())->toBeFalse()
        ->and($reloaded->all())->toBe(['images/photo' => ['width' => 320, 'height' => 240]]);
});

it('forgets entries', function () {
    $manifest = new DimensionsManifest;
    $manifest->put('images/photo', 320, 240);
    $manifest->forget('images/photo');

    expect($manifest->isEmpty())->toBeTrue();
});

it('writes sorted keys, one entry per line, for clean git merges', function () {
    $manifest = new DimensionsManifest;
    $manifest->put('images/zeta', 320, 240);
    $manifest->put('images/alpha', 640, 480);
    $manifest->save($this->path);

    expect(file_get_contents($this->path))->toBe(
        "{\n"
        .'    "images/alpha": {"width":640,"height":480},'."\n"
        .'    "images/zeta": {"width":320,"height":240}'."\n"
        ."}\n"
    );
});

it('writes an empty object when there are no entries', function () {
    (new DimensionsManifest)->save($this->path);

    expect(file_get_contents($this->path))->toBe("{}\n")
        ->and(DimensionsManifest::load($this->path)->isEmpty())->toBeTrue();
});

it('creates the parent directory when saving', function () {
    $path = dirname($this->path).'/nested/deep/manifest.json';

    (new DimensionsManifest)->save($path);

    expect(is_file($path))->toBeTrue();
});
