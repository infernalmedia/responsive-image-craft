<?php

namespace Infernalmedia\ResponsiveImageCraft\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Infernalmedia\ResponsiveImageCraft\Events\ResponsiveImageGenerated;
use Infernalmedia\ResponsiveImageCraft\ImageInfoFromString;
use Spatie\Image\Image;
use Spatie\ImageOptimizer\OptimizerChain;
use Spatie\ImageOptimizer\OptimizerChainFactory;
use Spatie\TemporaryDirectory\TemporaryDirectory;

/**
 * Generates the responsive variants for a single source image:
 * the optimized original, one full-size conversion per output format,
 * then every configured size descending — decoding the source only once
 * per format.
 */
final class ImageProcessor
{
    private ?OptimizerChain $optimizerChain = null;

    public function __construct(
        private readonly GenerationOptions $options
    ) {}

    /**
     * @return array{generated: array<string, string[]>, width: int, height: int}
     *                                                                            Generated target paths keyed by extension, plus the source dimensions
     */
    public function process(ImageInfoFromString $image, TemporaryDirectory $temporaryDirectory): array
    {
        $localPath = (new SourceImageResolver($temporaryDirectory))->resolve($image);

        $generated = [];
        $imageWidth = 0;
        $imageHeight = 0;

        $this->optimizeOriginal($image, $localPath, $temporaryDirectory);
        $generated[$image->getFileExtension()][] = $this->targetPath($image, $image->getFilename());

        foreach ($this->outputExtensionsFor($image) as $extension) {
            ['files' => $files, 'width' => $imageWidth, 'height' => $imageHeight] = $this->generateFormat(
                $image,
                $localPath,
                $extension,
                $temporaryDirectory
            );

            foreach ($files as $file) {
                $generated[$extension][] = $file;
            }
        }

        // Every output format skipped: decode once, only for the dimensions.
        if ($imageWidth === 0) {
            [$imageWidth, $imageHeight] = $this->decodeDimensions($localPath);
        }

        ResponsiveImageGenerated::dispatch($image->getRelativePathname(), $generated);

        return ['generated' => $generated, 'width' => $imageWidth, 'height' => $imageHeight];
    }

    /**
     * The target path of the source image itself, without extension —
     * used as the dimensions manifest key.
     */
    public function manifestKey(ImageInfoFromString $image): string
    {
        return $this->targetPath($image, $image->getFilenameWithoutExtension());
    }

    /**
     * Output formats that will be generated for this image, given the
     * configured skip rules for its source extension.
     *
     * @return string[]
     */
    public function outputExtensionsFor(ImageInfoFromString $image): array
    {
        $skipped = Arr::get(PackageConfig::skipFormats(), $image->getFileExtension(), []);

        return array_values(array_diff($this->options->extensions, $skipped));
    }

    /**
     * Full-size target paths (optimized original + one per output format).
     * Deterministic without reading the image — used for skip and clean checks.
     *
     * @return string[]
     */
    public function expectedFullSizePaths(ImageInfoFromString $image): array
    {
        $paths = [$this->targetPath($image, $image->getFilename())];

        foreach ($this->outputExtensionsFor($image) as $extension) {
            $paths[] = $this->targetPath($image, "{$image->getFilenameWithoutExtension()}.{$extension}");
        }

        return array_values(array_unique($paths));
    }

    /**
     * Every variant path the image would produce with the given max width.
     *
     * @return string[]
     */
    public function expectedVariantPaths(ImageInfoFromString $image, int $imageWidth): array
    {
        $paths = $this->expectedFullSizePaths($image);

        foreach ($this->outputExtensionsFor($image) as $extension) {
            foreach ($this->sizesFor($imageWidth) as $width) {
                $paths[] = $this->targetPath(
                    $image,
                    "{$image->getFilenameWithoutExtension()}{$this->options->filenameSpacer}{$width}.{$extension}"
                );
            }
        }

        return array_values(array_unique($paths));
    }

    private function optimizeOriginal(
        ImageInfoFromString $image,
        string $localPath,
        TemporaryDirectory $temporaryDirectory
    ): void {
        $tempPath = $temporaryDirectory->path($image->getFilename());

        if ($this->options->optimize) {
            $this->optimizerChain()->optimize($localPath, $tempPath);
        } else {
            copy($localPath, $tempPath);
        }

        $this->storeToTarget($image, $tempPath, $image->getFilename());
    }

    /**
     * @return array{files: string[], width: int, height: int}
     *                                                         Generated target paths for this format, plus the source dimensions
     *                                                         read from the already-decoded driver — no extra decode needed
     */
    private function generateFormat(
        ImageInfoFromString $image,
        string $localPath,
        string $extension,
        TemporaryDirectory $temporaryDirectory
    ): array {
        $generated = [];
        $name = $image->getFilenameWithoutExtension();

        $driver = Image::load($localPath)->format($extension);
        $imageWidth = $driver->getWidth();
        $imageHeight = $driver->getHeight();

        if ($this->options->optimize) {
            $driver->optimize($this->optimizerChain());
        }

        $quality = $this->options->quality[$extension] ?? null;
        if ($quality !== null) {
            $driver->quality((int) $quality);
        }

        $fileName = "{$name}.{$extension}";

        // A format identical to the source's is already covered by the
        // optimized original — rewriting it would clobber that file.
        if ($fileName !== $image->getFilename()) {
            $driver->save($temporaryDirectory->path($fileName));
            $this->storeToTarget($image, $temporaryDirectory->path($fileName), $fileName);
            $generated[] = $this->targetPath($image, $fileName);
        }

        // Descending order: every resize is a downscale of the previous one,
        // so the source is only decoded once per format.
        foreach ($this->sizesFor($imageWidth) as $width) {
            $fileName = "{$name}{$this->options->filenameSpacer}{$width}.{$extension}";
            $driver->width($width)->save($temporaryDirectory->path($fileName));
            $this->storeToTarget($image, $temporaryDirectory->path($fileName), $fileName);
            $generated[] = $this->targetPath($image, $fileName);
        }

        return ['files' => $generated, 'width' => $imageWidth, 'height' => $imageHeight];
    }

    /**
     * Configured sizes not exceeding the image width, sorted descending.
     *
     * @return int[]
     */
    private function sizesFor(int $imageWidth): array
    {
        $sizes = array_values(array_filter(
            $this->options->sizes,
            fn (int $size) => $size <= $imageWidth
        ));

        rsort($sizes);

        return $sizes;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function decodeDimensions(string $localPath): array
    {
        $driver = Image::load($localPath);

        return [$driver->getWidth(), $driver->getHeight()];
    }

    private function storeToTarget(ImageInfoFromString $image, string $tempFile, string $fileName): void
    {
        Storage::disk($this->options->targetDisk)->putFileAs(
            $this->targetDirectoryFor($image),
            file: $tempFile,
            name: $fileName,
            options: 'public'
        );
    }

    private function targetPath(ImageInfoFromString $image, string $fileName): string
    {
        $directory = $this->targetDirectoryFor($image);

        return $directory === '' ? $fileName : "{$directory}/{$fileName}";
    }

    /**
     * Target directory of a file: its path relative to the source
     * directory, rebased onto the target directory. When both directories
     * share the same name this is a no-op; it is what allows layouts like
     * `img_source` → `img-responsive` on a shared remote disk. Files
     * outside the source directory (explicit `--path`) are mirrored
     * as-is so their variants stay next to the referenced path.
     */
    private function targetDirectoryFor(ImageInfoFromString $image): string
    {
        $relativePath = $image->getRelativePath();
        $sourceDirectory = trim($this->options->sourceDirectory, '/');

        $inside = $sourceDirectory !== ''
            && ($relativePath === $sourceDirectory || str_starts_with($relativePath, "{$sourceDirectory}/"));

        if (! $inside) {
            return $relativePath;
        }

        $subPath = trim(substr($relativePath, strlen($sourceDirectory)), '/');
        $targetDirectory = trim($this->options->targetDirectory, '/');

        return implode('/', array_filter(
            [$targetDirectory, $subPath],
            fn (string $part) => $part !== ''
        ));
    }

    private function optimizerChain(): OptimizerChain
    {
        return $this->optimizerChain ??= OptimizerChainFactory::create();
    }
}
