<?php

namespace App\Console\Commands;

use App\Services\Unzip;
use Composer\CaBundle\CaBundle;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

class GenerateVendorMap extends Command
{
    protected $signature = 'plugin:generate-vendor-map
                            {--mirror-base= : Download zips from a mirror, e.g. https://bs-plugins.littleservice.cn (serves name_version.zip)}';

    protected $description = 'Download every registry plugin package and generate the built-in vendor map (sha256 + bundled framework packages)';

    public function handle(Unzip $unzip, Filesystem $filesystem)
    {
        $packages = $this->fetchPackages();
        if ($packages->isEmpty()) {
            $this->error('No packages fetched from the registry.');

            return self::FAILURE;
        }

        $mirror = $this->option('mirror-base');
        $map = [];
        $withVendor = 0;
        $skipped = 0;
        foreach ($packages as $item) {
            $name = $item['name'];
            $version = $item['version'];
            $this->line("Scanning {$name} {$version}...");

            if ($mirror) {
                $url = rtrim($mirror, '/').'/'.rawurlencode("{$name}_{$version}.zip");
            } else {
                $url = $item['dist']['url'];
            }

            $path = tempnam(sys_get_temp_dir(), 'vendor-map-');
            try {
                $response = Http::withOptions([
                    'sink' => $path,
                    'verify' => CaBundle::getSystemCaRootBundlePath(),
                ])->timeout(60)->get($url);
                $failed = !$response->ok();
                if ($failed) {
                    $this->warn("  download failed (HTTP {$response->status()}), skipped");
                }
            } catch (Throwable $e) {
                $failed = true;
                $this->warn("  download failed ({$e->getMessage()}), skipped");
            }

            if ($failed) {
                $skipped++;
                unlink($path);
                continue;
            }

            $vendor = $unzip->frameworkPackagesInArchive($path);
            $sha = hash_file('sha256', $path);
            unlink($path);

            // The registry pins the expected content; a mismatch means the
            // served archive changed since the registry was published.
            $shasum = $item['dist']['shasum'] ?? null;
            if ($shasum && !hash_equals($shasum, $sha)) {
                $this->warn("  sha256 mismatch with registry shasum ({$shasum} vs {$sha})");
            }

            $map[$name][$version] = ['sha256' => $sha, 'vendor' => $vendor];
            if ($vendor !== []) {
                $withVendor++;
                $this->warn('  bundles: '.implode(', ', $vendor));
            }
        }

        if ($skipped > 0) {
            $this->warn("{$skipped} package(s) skipped — the generated map is incomplete.");
        }

        $target = resource_path('plugins/vendor-map.json');
        $filesystem->ensureDirectoryExists(dirname($target));
        $filesystem->put(
            $target,
            json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        $this->info(
            "Vendor map written to {$target} ("
            .count(array_keys($map)).' packages, '.$withVendor.' with bundled vendor).'
        );
    }

    protected function fetchPackages(): Collection
    {
        $lang = in_array(app()->getLocale(), config('plugins.locales'))
            ? app()->getLocale()
            : config('app.fallback_locale');

        return collect(explode(',', config('plugins.registry')))
            ->map(function ($registry) use ($lang) {
                try {
                    $response = Http::withOptions([
                        'verify' => CaBundle::getSystemCaRootBundlePath(),
                    ])->timeout(30)->get(str_replace('{lang}', $lang, trim($registry)));
                } catch (Throwable $e) {
                    $this->error("Registry {$registry} fetch failed ({$e->getMessage()}).");

                    return collect();
                }

                if (!$response->ok()) {
                    $this->error("Registry {$registry} fetch failed (HTTP {$response->status()}).");

                    return collect();
                }

                return collect($response->json('packages') ?? []);
            })
            ->flatten(1)
            ->unique(function ($item) {
                return $item['name'].'@'.$item['version'];
            })
            ->filter(function ($item) {
                return isset($item['dist']['url']);
            })
            ->values();
    }
}
