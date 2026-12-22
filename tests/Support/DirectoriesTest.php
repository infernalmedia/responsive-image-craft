<?php

use Infernalmedia\ResponsiveImageCraft\Support\Directories;

it('detects overlapping directories on the same disk', function () {
    expect(Directories::overlap('do', 'images', 'do', 'images'))->toBeTrue()
        ->and(Directories::overlap('do', 'images', 'do', 'images/variants'))->toBeTrue()
        ->and(Directories::overlap('do', 'images/variants', 'do', 'images'))->toBeTrue()
        ->and(Directories::overlap('do', '', 'do', 'images'))->toBeTrue()
        ->and(Directories::overlap('do', 'images', 'do', ''))->toBeTrue();
});

it('does not overlap across disks or disjoint directories', function () {
    expect(Directories::overlap('do', 'images', 's3', 'images'))->toBeFalse()
        ->and(Directories::overlap('do', 'images', 'do', 'variants'))->toBeFalse()
        ->and(Directories::overlap('do', 'images', 'do', 'images-responsive'))->toBeFalse();
});
