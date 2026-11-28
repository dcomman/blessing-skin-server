<?php

namespace App\Http\Controllers;

use App\Services\Plugin;
use App\Services\PluginManager;
use App\Services\Unzip;
use App\Services\VendorMap;
use Composer\CaBundle\CaBundle;
use Composer\Semver\Comparator;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MarketController extends Controller
{
    public function marketData(PluginManager $manager, VendorMap $vendorMap)
    {
        $plugins = $this->fetch()->map(function ($item) use ($manager, $vendorMap) {
            $plugin = $manager->get($item['name']);

            if ($plugin) {
                $item['installed'] = $plugin->version;
                $item['can_update'] = Comparator::greaterThan($item['version'], $item['installed']);
            } else {
                $item['installed'] = false;
            }

            $registered = $vendorMap->for($item['name'], $item['version']);
            $item['registered'] = $registered !== null;

            // A verdict from the built-in vendor map (generated when the
            // release was prepared) wins, unless a runtime scan of the
            // downloaded archive has already flagged bundled components.
            $cached = Cache::get(
                $this->marketVendorCacheKey($item['name'], $item['version']),
                []
            );
            $item['vendor'] = is_array($cached) && $cached !== []
                ? $cached
                : ($registered['vendor'] ?? []);

            $requirements = Arr::get($item, 'require', []);
            unset($item['require']);
            $item['dependencies'] = [
                'all' => $requirements,
                'unsatisfied' => $manager->getUnsatisfied(new Plugin('', $item)),
            ];

            return $item;
        });

        return $plugins;
    }

    public function download(Request $request, PluginManager $manager, Unzip $unzip, VendorMap $vendorMap)
    {
        $name = $request->input('name');
        $plugins = $this->fetch();
        $metadata = $plugins->firstWhere('name', $name);

        if (!$metadata) {
            return json(trans('admin.plugins.market.non-existent', ['plugin' => $name]), 1);
        }

        $fakePlugin = new Plugin('', $metadata);
        $unsatisfied = $manager->getUnsatisfied($fakePlugin);
        $conflicts = $manager->getConflicts($fakePlugin);
        if ($unsatisfied->isNotEmpty() || $conflicts->isNotEmpty()) {
            $reason = $manager->formatUnresolved($unsatisfied, $conflicts);

            return json(trans('admin.plugins.market.unresolved'), 1, compact('reason'));
        }

        // A previously recorded scan of this exact package already found
        // bundled framework components — reject without downloading again.
        $cached = Cache::get($this->marketVendorCacheKey($name, $metadata['version']));
        if (is_array($cached) && $cached !== []) {
            return json(trans('admin.plugins.vendor.blocked', [
                'packages' => implode(', ', $cached),
            ]), 1);
        }

        // The built-in vendor map pins registered releases: a package known
        // to bundle framework components is rejected before any download.
        $registered = $vendorMap->for($name, $metadata['version']);
        if ($registered !== null && ($registered['vendor'] ?? []) !== []) {
            return json(trans('admin.plugins.vendor.blocked', [
                'packages' => implode(', ', $registered['vendor']),
            ]), 1);
        }

        $path = tempnam(sys_get_temp_dir(), $name);
        $response = Http::withOptions([
            'sink' => $path,
            'verify' => CaBundle::getSystemCaRootBundlePath(),
        ])->get($metadata['dist']['url']);

        if ($response->ok()) {
            // Tamper check: the archive of a registered release should match
            // the pinned content. A mismatch only warns — the scan below is
            // the authoritative safety gate.
            $sha = hash_file('sha256', $path);
            if ($registered !== null
                && isset($registered['sha256'])
                && !hash_equals($registered['sha256'], $sha)
            ) {
                Log::warning('Market archive differs from the registered release.', [
                    'name' => $name,
                    'version' => $metadata['version'],
                    'expected' => $registered['sha256'],
                    'actual' => $sha,
                ]);
            }

            $packages = $unzip->frameworkPackagesInArchive($path);
            Cache::forever($this->marketVendorCacheKey($name, $metadata['version']), $packages);
            if ($packages !== []) {
                unlink($path);

                return json(trans('admin.plugins.vendor.blocked', [
                    'packages' => implode(', ', $packages),
                ]), 1);
            }

            $unzip->extract($path, $manager->getPluginsDirs()->first());

            return json(trans('admin.plugins.market.install-success'), 0);
        }

        return json(trans('admin.download.errors.download', ['error' => $response->status()]), 1);
    }

    protected function marketVendorCacheKey(string $name, string $version): string
    {
        return "market-vendor:$name:$version";
    }

    protected function fetch(): Collection
    {
        $lang = in_array(app()->getLocale(), config('plugins.locales'))
            ? app()->getLocale()
            : config('app.fallback_locale');

        $plugins = collect(explode(',', config('plugins.registry')))
            ->map(function ($registry) use ($lang) {
                $registry = str_replace('{lang}', $lang, $registry);
                $response = Http::withOptions([
                    'verify' => CaBundle::getSystemCaRootBundlePath(),
                ])->get(trim($registry));

                if ($response->ok()) {
                    return $response->json()['packages'];
                }
                throw new Exception(trans('admin.plugins.market.connection-error', ['error' => $response->status()]));
            })
            ->flatten(1);

        return $plugins;
    }
}
