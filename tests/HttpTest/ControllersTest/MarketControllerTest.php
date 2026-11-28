<?php

namespace Tests;

use App\Models\User;
use App\Services\Plugin;
use App\Services\PluginManager;
use App\Services\Unzip;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class MarketControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->superAdmin()->create());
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
                    'dependencies',
                ],
            ]);
        app()->setLocale('en');
    }
}
