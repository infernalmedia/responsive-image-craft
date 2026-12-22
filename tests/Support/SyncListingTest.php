<?php

use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\Support\SyncListing;

beforeEach(function () {
    Storage::fake('local');
});

it('lists files with size and mtime keyed by relative path', function () {
    Storage::disk('local')->put('images/photo.jpg', '12345');
    Storage::disk('local')->put('images/blog/hero.jpg', '123');

    $listing = SyncListing::files('local', 'images');

    expect($listing)->toHaveKeys(['photo.jpg', 'blog/hero.jpg'])
        ->and($listing['photo.jpg']['size'])->toBe(5)
        ->and($listing['blog/hero.jpg']['size'])->toBe(3)
        ->and($listing['photo.jpg']['mtime'])->toBeInt();
});

it('yields an empty listing for a missing directory', function () {
    expect(SyncListing::files('local', 'nowhere'))->toBe([]);
});

it('handles the disk root as directory', function () {
    Storage::disk('local')->put('photo.jpg', '12');

    $listing = SyncListing::files('local', '');

    expect($listing)->toHaveKey('photo.jpg');
});

it('yields an empty listing when the directory cannot be read', function () {
    Storage::disk('local')->put('images/photo.jpg', '12');
    chmod(Storage::disk('local')->path('images'), 0000);

    try {
        expect(SyncListing::files('local', 'images'))->toBe([]);
    } finally {
        chmod(Storage::disk('local')->path('images'), 0755);
    }
});
