<?php

use Infernalmedia\ResponsiveImageCraft\Support\Paths;

it('accepts relative paths staying inside the disk', function (string $path) {
    expect(Paths::isContained($path))->toBeTrue();
})->with([
    '', // the disk root
    'photo.jpg',
    'images/photo.jpg',
    'a/b/c/file.webp',
    'dir.with.dots/file.jpg',
    'images/.hidden.jpg',
]);

it('rejects paths escaping the disk', function (string $path) {
    expect(Paths::isContained($path))->toBeFalse();
})->with([
    '..',
    '../outside.jpg',
    'images/../../outside.jpg',
    'images/../outside.jpg',
    '/absolute/path.jpg',
    'C:\\windows\\file.jpg',
    "nul\0byte.jpg",
]);
