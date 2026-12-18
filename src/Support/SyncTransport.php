<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

use Closure;

interface SyncTransport
{
    /**
     * Copy the given files (paths relative to the directories) from the
     * source disk/directory to the destination disk/directory.
     *
     * @param  string[]  $files
     * @param  Closure(string): void|null  $afterFile  Called after each file, when supported
     */
    public function transfer(
        string $sourceDisk,
        string $sourceDirectory,
        string $destinationDisk,
        string $destinationDirectory,
        array $files,
        ?Closure $afterFile = null
    ): void;
}
