<?php

namespace Infernalmedia\ResponsiveImageCraft\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Infernalmedia\ResponsiveImageCraft\Events\ResponsiveImageGenerationFailed;
use Infernalmedia\ResponsiveImageCraft\ImageInfoFromString;
use Infernalmedia\ResponsiveImageCraft\Support\DimensionsManifest;
use Infernalmedia\ResponsiveImageCraft\Support\GenerationOptions;
use Infernalmedia\ResponsiveImageCraft\Support\ImageProcessor;
use Infernalmedia\ResponsiveImageCraft\Support\PackageConfig;
use Spatie\TemporaryDirectory\TemporaryDirectory;
use Throwable;

final class GenerateResponsiveImageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * @param  array<string, mixed>  $options  Serialized GenerationOptions
     */
    public function __construct(
        public readonly string $file,
        public readonly array $options
    ) {}

    public function handle(): void
    {
        $options = GenerationOptions::fromArray($this->options);
        $image = new ImageInfoFromString($this->file, $options->sourceDisk);
        $temporaryDirectory = (new TemporaryDirectory)->create();

        try {
            $processor = new ImageProcessor($options);
            $result = $processor->process($image, $temporaryDirectory);

            // Best-effort: concurrent workers can overwrite each other's
            // manifest entries. Missing entries self-heal on the next run.
            $manifest = DimensionsManifest::load(PackageConfig::dimensionsManifest());
            $manifest->put($processor->manifestKey($image), $result['width'], $result['height']);
            $manifest->save(PackageConfig::dimensionsManifest());
        } catch (Throwable $exception) {
            ResponsiveImageGenerationFailed::dispatch($this->file, $exception->getMessage());

            throw $exception;
        } finally {
            $temporaryDirectory->delete();
        }
    }
}
