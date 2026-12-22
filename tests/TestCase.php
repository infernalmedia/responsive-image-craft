<?php

namespace Infernalmedia\ResponsiveImageCraft\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\ResponsiveImageCraftServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    /**
     * Storage::fake() reuses the same directory for a given disk across
     * tests, leaking files (generated variants, manifests) between them.
     * Wipe the testing disks before every test for full isolation.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $path = storage_path('framework/testing/disks');

        if (is_dir($path)) {
            (new Filesystem)->deleteDirectory($path);
        }

        if (is_file($this->manifestPath())) {
            unlink($this->manifestPath());
        }
    }

    protected function getPackageProviders($app)
    {
        return [
            ResponsiveImageCraftServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');
        config()->set('queue.default', 'sync');

        config()->set('filesystems.disks.public.url', 'https://source.test');
        config()->set('filesystems.disks.target', [
            'driver' => 'local',
            'root' => storage_path('framework/testing/disks/target'),
            'url' => 'https://target.test',
            'throw' => false,
        ]);

        config()->set('responsive-image-craft.source_disk', 'public');
        config()->set('responsive-image-craft.target_disk', 'target');
        config()->set('responsive-image-craft.source_directory', 'images');
        config()->set('responsive-image-craft.target_directory', 'images');
        config()->set('responsive-image-craft.sizes', [50, 100, 200]);
        config()->set('responsive-image-craft.output_formats', ['webp', 'avif', 'jpg', 'png']);
        config()->set('responsive-image-craft.skip_formats', [
            'jpg' => ['png'],
            'png' => ['jpg'],
            'webp' => [],
            'avif' => [],
        ]);
        config()->set('responsive-image-craft.input_formats', ['jpg', 'webp', 'png', 'avif', 'gif']);
        config()->set('responsive-image-craft.ignored_extensions', ['svg']);
        config()->set('responsive-image-craft.ignored_filenames', ['favicon']);
        config()->set('responsive-image-craft.optimize', false);
        config()->set('responsive-image-craft.quality', []);
        config()->set('responsive-image-craft.dimensions_manifest', $this->manifestPath());
    }

    /**
     * Committed-manifest location used in tests — wiped between tests.
     */
    protected function manifestPath(): string
    {
        return storage_path('framework/testing/responsive-images-dimensions.json');
    }

    /**
     * Copies the bundled fixture image onto the given fake disk.
     */
    protected function seedFixtureImage(string $disk = 'public', string $path = 'images/photo.jpg'): void
    {
        Storage::disk($disk)->put(
            $path,
            file_get_contents(__DIR__.'/Fixtures/photo.jpg')
        );
    }
}
