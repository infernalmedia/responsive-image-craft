<?php

use Infernalmedia\ResponsiveImageCraft\Support\SyncDiff;

it('transfers files missing on the destination', function () {
    $transfers = SyncDiff::transfers(
        ['a.jpg' => ['size' => 100, 'mtime' => 1000]],
        []
    );

    expect($transfers)->toBe(['a.jpg']);
});

it('skips identical files', function () {
    $transfers = SyncDiff::transfers(
        ['a.jpg' => ['size' => 100, 'mtime' => 1000]],
        ['a.jpg' => ['size' => 100, 'mtime' => 2000]]
    );

    expect($transfers)->toBe([]);
});

it('transfers files whose size differs', function () {
    $transfers = SyncDiff::transfers(
        ['a.jpg' => ['size' => 200, 'mtime' => 1000]],
        ['a.jpg' => ['size' => 100, 'mtime' => 2000]]
    );

    expect($transfers)->toBe(['a.jpg']);
});

it('transfers files newer on the source', function () {
    $transfers = SyncDiff::transfers(
        ['a.jpg' => ['size' => 100, 'mtime' => 3000]],
        ['a.jpg' => ['size' => 100, 'mtime' => 2000]]
    );

    expect($transfers)->toBe(['a.jpg']);
});

it('ignores files only present on the destination', function () {
    $transfers = SyncDiff::transfers(
        ['a.jpg' => ['size' => 100, 'mtime' => 1000]],
        [
            'a.jpg' => ['size' => 100, 'mtime' => 2000],
            'b.jpg' => ['size' => 100, 'mtime' => 1000],
        ]
    );

    expect($transfers)->toBe([]);
});

it('transfers everything when forced', function () {
    $transfers = SyncDiff::transfers(
        ['a.jpg' => ['size' => 100, 'mtime' => 1000]],
        ['a.jpg' => ['size' => 100, 'mtime' => 2000]],
        force: true
    );

    expect($transfers)->toBe(['a.jpg']);
});

it('returns paths sorted for determinism', function () {
    $transfers = SyncDiff::transfers(
        [
            'z.jpg' => ['size' => 1, 'mtime' => 1],
            'a.jpg' => ['size' => 1, 'mtime' => 1],
        ],
        []
    );

    expect($transfers)->toBe(['a.jpg', 'z.jpg']);
});
