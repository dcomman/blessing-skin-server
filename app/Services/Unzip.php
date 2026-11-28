<?php

declare(strict_types=1);

namespace App\Services;

use Exception;
use Illuminate\Filesystem\Filesystem;
use ZipArchive;

class Unzip
{
    protected Filesystem $filesystem;

    protected ZipArchive $zipper;

    public function __construct(Filesystem $filesystem, ZipArchive $zipper)
    {
        $this->filesystem = $filesystem;
        $this->zipper = $zipper;
    }

    public function extract(string $file, string $destination): void
    {
        $zip = $this->zipper;
        $resource = $zip->open($file);

        if ($resource === true && $zip->extractTo($destination)) {
            $zip->close();
            $this->filesystem->delete($file);
        } else {
            throw new Exception(trans('admin.download.errors.unzip'));
        }
    }

    /**
     * Detect framework components bundled inside an archive without
     * extracting it, by inspecting entry paths for `vendor/illuminate/*`,
     * `vendor/symfony/*` or `vendor/laravel/*` (optionally below a single
     * top-level directory). Loading such components from a plugin collides
     * with the host application and takes the whole site down, so bundles
     * containing them must not be installed.
     *
     * @return list<string> e.g. ["illuminate/http"]
     */
    public function frameworkPackagesInArchive(string $file): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            return [];
        }

        $packages = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $path = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (preg_match('#(?:^|/)vendor/(illuminate|symfony|laravel)/([^/]+)/#', $path, $matches)) {
                $packages[] = $matches[1].'/'.$matches[2];
            }
        }
        $zip->close();

        return array_values(array_unique($packages));
    }
}
