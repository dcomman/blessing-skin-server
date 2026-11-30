<?php

namespace Tests;

use App\Models\User;
use App\Services\Plugin;
use App\Services\PluginManager;
use App\Services\Unzip;
use App\Services\VendorMap;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MarketControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['plugins.bundled_market' => false]);
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    protected function useVendorMap(array $map): void
    {
        $path = sys_get_temp_dir().'/vendor-map-'.uniqid().'.json';
        file_put_contents($path, json_encode($map));
        $this->app->instance(VendorMap::class, new VendorMap($path));
    }

    public function testBundledMarketListUsesLocalRegistry()
    {
        config(['plugins.bundled_market' => true]);
        Http::fake();

        $response = $this->getJson('/admin/plugins/market/list')->assertOk();
        $this->assertCount(39, $response->json());
        $names = array_column($response->json(), 'name');
        $this->assertContains('eruda', $names);
        $this->assertContains('oauth', $names);
        $this->assertContains('trust-proxies', $names);
        $this->assertNotContains('fast-login', $names);
        $this->assertNotContains('yggdrasil-connect', $names);
        $this->assertNotContains('fix-v4-update', $names);
        Http::assertNothingSent();
    }

    public function testBundledArchiveInstallsWithoutHttp()
    {
        config(['plugins.bundled_market' => true]);
        Http::fake();
        $this->mock(Unzip::class, function ($mock) {
            $mock->shouldReceive('frameworkPackagesInArchive')->andReturn([]);
            $mock->shouldReceive('extract')->once();
        });

        $this->postJson('/admin/plugins/market/download', ['name' => 'eruda'])
            ->assertJson(['code' => 0, 'message' => trans('admin.plugins.market.install-success')]);
        Http::assertNothingSent();
    }

    public function testDownload()
    {
        $registryUrl = str_replace('{lang}', 'en', config('plugins.registry'));
        Http::fake([
            $registryUrl => Http::sequence()
                ->push(['version' => 1, 'packages' => []])
                ->push([
                    'version' => 1,
                    'packages' => [
                        [
                            'name' => 'fake',
                            'version' => '0.0.0',
                            'require' => ['a' => '^4.0.0'],
                        ],
                    ],
                ])
                ->whenEmpty([
                    'version' => 1,
                    'packages' => [
                        [
                            'name' => 'fake',
                            'version' => '0.0.0',
                            'dist' => [
                                'url' => 'http://nowhere.test/',
                                'shasum' => 'deadbeef',
                            ],
                        ],
                    ],
                ]),
            'http://nowhere.test/' => Http::sequence()
                ->pushStatus(404)
                ->pushStatus(200),
        ]);

        $this->postJson('/admin/plugins/market/download', ['name' => 'nope'])
            ->assertJson([
                'code' => 1,
                'message' => trans('admin.plugins.market.non-existent', ['plugin' => 'nope']),
            ]);

        // Unresolved plugin.
        $this->postJson('/admin/plugins/market/download', ['name' => 'fake'])
            ->assertJson([
                'message' => trans('admin.plugins.market.unresolved'),
                'code' => 1,
                'data' => [
                    'reason' => [
                        trans('admin.plugins.operations.unsatisfied.disabled', ['name' => 'a']),
                    ],
                ],
            ]);

        // Download
        $this->postJson('/admin/plugins/market/download', ['name' => 'fake'])
            ->assertJson(['code' => 1]);

        $this->mock(Unzip::class, function ($mock) {
            $mock->shouldReceive('frameworkPackagesInArchive')->andReturn([]);
            $mock->shouldReceive('extract')->once();
        });
        $this->postJson('/admin/plugins/market/download', ['name' => 'fake'])
            ->assertJson([
                'code' => 0,
                'message' => trans('admin.plugins.market.install-success'),
            ]);
        // A clean scan is also recorded, so the market list can trust it.
        $this->assertEquals([], Cache::get('market-vendor:fake:0.0.0'));
    }

    public function testDownloadBlockedByBundledVendor()
    {
        $zipPath = sys_get_temp_dir().'/mcss-market-block-'.uniqid().'.zip';
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('p/vendor/symfony/http-foundation/Response.php', '<?php');
        $zip->addFromString('p/package.json', '{}');
        $zip->close();
        $content = file_get_contents($zipPath);
        unlink($zipPath);

        $registryUrl = str_replace('{lang}', 'en', config('plugins.registry'));
        Http::fake([
            $registryUrl => Http::response([
                'version' => 1,
                'packages' => [[
                    'name' => 'bad',
                    'version' => '1.0.0',
                    'dist' => ['url' => 'http://nowhere.test/p.zip', 'shasum' => 'x'],
                ]],
            ]),
            'http://nowhere.test/p.zip' => Http::response($content, 200),
        ]);

        $this->postJson('/admin/plugins/market/download', ['name' => 'bad'])
            ->assertJson([
                'code' => 1,
                'message' => trans('admin.plugins.vendor.blocked', [
                    'packages' => 'symfony/http-foundation',
                ]),
            ]);

        // The scan result is recorded for the market list and future
        // downloads of the same package version.
        $this->assertEquals(
            ['symfony/http-foundation'],
            Cache::get('market-vendor:bad:1.0.0')
        );
    }

    public function testDownloadWithCachedVendorSkipsFetch()
    {
        Cache::forever('market-vendor:bad:1.0.0', ['symfony/http-foundation']);

        $registryUrl = str_replace('{lang}', 'en', config('plugins.registry'));
        Http::fake([
            $registryUrl => Http::response([
                'version' => 1,
                'packages' => [[
                    'name' => 'bad',
                    'version' => '1.0.0',
                    'dist' => ['url' => 'http://nowhere.test/p.zip', 'shasum' => 'x'],
                ]],
            ]),
        ]);

        $this->postJson('/admin/plugins/market/download', ['name' => 'bad'])
            ->assertJson([
                'code' => 1,
                'message' => trans('admin.plugins.vendor.blocked', [
                    'packages' => 'symfony/http-foundation',
                ]),
            ]);

        // The dist archive is not downloaded again.
        Http::assertNotSent(function ($request) {
            return str_contains($request->url(), 'nowhere.test/p.zip');
        });
    }

    public function testMarketDataExposesCachedVendor()
    {
        $registryUrl = str_replace('{lang}', 'en', config('plugins.registry'));
        $registry = [
            'version' => 1,
            'packages' => [
                [
                    'name' => 'bad',
                    'title' => 'Bad',
                    'version' => '1.0.0',
                    'description' => '',
                    'author' => '',
                    'dist' => [],
                    'require' => [],
                ],
                [
                    'name' => 'good',
                    'title' => 'Good',
                    'version' => '2.0.0',
                    'description' => '',
                    'author' => '',
                    'dist' => [],
                    'require' => [],
                ],
            ],
        ];

        Http::fake([$registryUrl => Http::response($registry)]);

        Cache::forever('market-vendor:bad:1.0.0', ['illuminate/http']);

        $this->mock(PluginManager::class, function ($mock) {
            $mock->shouldReceive('get')->andReturn(null);
            $mock->shouldReceive('getUnsatisfied')->atLeast()->once()->andReturn(collect());
        });

        $response = $this->getJson('/admin/plugins/market/list')
            ->assertOk();
        $packages = $response->json();
        $this->assertEquals(['illuminate/http'], $packages[0]['vendor']);
        $this->assertEquals([], $packages[1]['vendor']);
    }

    public function testDownloadRejectsRegisteredVendorBeforeFetching()
    {
        $this->useVendorMap([
            'bad' => ['1.0.0' => ['sha256' => 'abc', 'vendor' => ['illuminate/http']]],
        ]);

        $registryUrl = str_replace('{lang}', 'en', config('plugins.registry'));
        Http::fake([
            $registryUrl => Http::response([
                'version' => 1,
                'packages' => [[
                    'name' => 'bad',
                    'version' => '1.0.0',
                    'dist' => ['url' => 'http://nowhere.test/p.zip', 'shasum' => 'x'],
                ]],
            ]),
        ]);

        $this->postJson('/admin/plugins/market/download', ['name' => 'bad'])
            ->assertJson([
                'code' => 1,
                'message' => trans('admin.plugins.vendor.blocked', [
                    'packages' => 'illuminate/http',
                ]),
            ]);

        // The dist archive is never fetched for a pre-registered verdict.
        Http::assertNotSent(function ($request) {
            return str_contains($request->url(), 'nowhere.test/p.zip');
        });
    }

    public function testDownloadWarnsWhenArchiveDiffersFromRegisteredRelease()
    {
        $this->useVendorMap([
            'fake' => ['0.0.0' => ['sha256' => 'not-the-real-hash', 'vendor' => []]],
        ]);

        $registryUrl = str_replace('{lang}', 'en', config('plugins.registry'));
        Http::fake([
            $registryUrl => Http::response([
                'version' => 1,
                'packages' => [[
                    'name' => 'fake',
                    'version' => '0.0.0',
                    'dist' => ['url' => 'http://nowhere.test/p.zip', 'shasum' => 'x'],
                ]],
            ]),
            'http://nowhere.test/p.zip' => Http::response('archive-bytes', 200),
        ]);
        Log::spy();

        $this->mock(Unzip::class, function ($mock) {
            $mock->shouldReceive('frameworkPackagesInArchive')->andReturn([]);
            $mock->shouldReceive('extract')->once();
        });

        // The scan gate is authoritative: a clean scan still installs,
        // but the content mismatch is reported.
        $this->postJson('/admin/plugins/market/download', ['name' => 'fake'])
            ->assertJson(['code' => 0]);

        Log::shouldHaveReceived('warning')->once()->with(
            'Market archive differs from the registered release.',
            \Mockery::on(function ($context) {
                return ($context['expected'] ?? null) === 'not-the-real-hash'
                    && isset($context['actual']);
            })
        );
    }

    public function testMarketDataExposesRegisteredFlagAndMapVendor()
    {
        $this->useVendorMap([
            'good' => ['2.0.0' => ['sha256' => 'h', 'vendor' => []]],
        ]);

        $registryUrl = str_replace('{lang}', 'en', config('plugins.registry'));
        $registry = [
            'version' => 1,
            'packages' => [
                [
                    'name' => 'unknown',
                    'title' => 'Unknown',
                    'version' => '9.9.9',
                    'description' => '',
                    'author' => '',
                    'dist' => [],
                    'require' => [],
                ],
                [
                    'name' => 'good',
                    'title' => 'Good',
                    'version' => '2.0.0',
                    'description' => '',
                    'author' => '',
                    'dist' => [],
                    'require' => [],
                ],
            ],
        ];

        Http::fake([$registryUrl => Http::response($registry)]);

        $this->mock(PluginManager::class, function ($mock) {
            $mock->shouldReceive('get')->andReturn(null);
            $mock->shouldReceive('getUnsatisfied')->atLeast()->once()->andReturn(collect());
        });

        $packages = $this->getJson('/admin/plugins/market/list')
            ->assertOk()
            ->json();
        $this->assertFalse($packages[0]['registered']);
        $this->assertEquals([], $packages[0]['vendor']);
        $this->assertTrue($packages[1]['registered']);
        $this->assertEquals([], $packages[1]['vendor']);
    }

    public function testMarketDataPrefersRuntimeScanOverCleanMapVerdict()
    {
        $this->useVendorMap([
            'bad' => ['1.0.0' => ['sha256' => 'h', 'vendor' => []]],
        ]);

        $registryUrl = str_replace('{lang}', 'en', config('plugins.registry'));
        Http::fake([$registryUrl => Http::response([
            'version' => 1,
            'packages' => [[
                'name' => 'bad',
                'title' => 'Bad',
                'version' => '1.0.0',
                'description' => '',
                'author' => '',
                'dist' => [],
                'require' => [],
            ]],
        ])]);

        Cache::forever('market-vendor:bad:1.0.0', ['illuminate/http']);

        $this->mock(PluginManager::class, function ($mock) {
            $mock->shouldReceive('get')->andReturn(null);
            $mock->shouldReceive('getUnsatisfied')->atLeast()->once()->andReturn(collect());
        });

        $packages = $this->getJson('/admin/plugins/market/list')
            ->assertOk()
            ->json();
        $this->assertEquals(['illuminate/http'], $packages[0]['vendor']);
    }

    public function testMarketData()
    {
        $registry = [
            'version' => 1,
            'packages' => [
                [
                    'name' => 'fake1',
                    'title' => 'Fake',
                    'version' => '1.0.0',
                    'description' => '',
                    'author' => '',
                    'dist' => [],
                    'require' => [],
                ],
                [
                    'name' => 'fake2',
                    'title' => 'Fake',
                    'version' => '0.0.0',
                    'description' => '',
                    'author' => '',
                    'dist' => [],
                    'require' => [],
                ],
            ],
        ];

        Http::fakeSequence()
            ->pushStatus(404)
            ->push($registry)
            ->push($registry);

        $this->getJson('/admin/plugins/market/list')->assertStatus(500);

        $this->mock(PluginManager::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('fake1')
                ->atLeast()
                ->once()
                ->andReturn(new Plugin('', ['name' => 'fake1', 'version' => '0.0.1']));
            $mock->shouldReceive('get')
                ->with('fake2')
                ->atLeast()
                ->once()
                ->andReturn(null);
            $mock->shouldReceive('getUnsatisfied')->atLeast()->once();
        });
        $this->getJson('/admin/plugins/market/list')
            ->assertJsonStructure([
                [
                    'name',
                    'title',
                    'version',
                    'installed',
                    'description',
                    'author',
                    'dist',
                    'vendor',
                    'registered',
                    'dependencies',
                ],
            ]);

        // with fallback locale
        app()->setLocale('es_ES');
        $this->getJson('/admin/plugins/market/list')
            ->assertJsonStructure([
                [
                    'name',
                    'title',
                    'version',
                    'installed',
                    'description',
                    'author',
                    'dist',
                    'vendor',
                    'registered',
                    'dependencies',
                ],
            ]);
        app()->setLocale('en');
    }
}
