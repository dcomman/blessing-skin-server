<?php

namespace Tests;

use App\Events;
use App\Services\Option;
use App\Services\Plugin;
use App\Services\PluginManager;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Event;
use ReflectionClass;

class PluginManagerTest extends TestCase
{
    public function testPreventBootingAgain()
    {
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')->times(0);
        });
        resolve(PluginManager::class)->boot();
    }

    public function testNotLoadDisabled()
    {
        $dir = config('plugins.directory');
        config(['plugins.directory' => base_path('tests/__mocks__')]);

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
        $this->assertFalse(class_exists('Fake\Faker'));

        config(['plugins.directory' => $dir]);
    }

    public function testNotLoadUnsatisfied()
    {
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')->with('plugins_enabled', '[]')->andReturn('[]');
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/nano']));

            $mock->shouldReceive('exists')
                ->with('/nano'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/nano'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'fake',
                    'version' => '0.0.0',
                    'require' => ['blessing-skin-server' => '0.0.0'],
                ]));

            $mock->shouldNotReceive('getRequire');
        });

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
    }

    public function testReportDuplicatedPlugins()
    {
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')->with('plugins_enabled', '[]')->andReturn('[]');
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/nano', '/yuko']));

            $mock->shouldReceive('exists')
                ->with('/nano'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/nano'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'fake',
                    'version' => '0.0.0',
                ]));

            $mock->shouldReceive('exists')
                ->with('/yuko'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/yuko'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'fake',
                    'version' => '0.0.0',
                ]));
        });

        $this->expectExceptionMessage(trans('errors.plugins.duplicate', [
            'dir1' => '/nano',
            'dir2' => '/yuko',
        ]));
        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
    }

    public function testSkipBrokenManifest()
    {
        Event::fake();
        app()->forgetInstance(PluginManager::class);

        // A broken manifest must be reported, not thrown.
        $this->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, \Mockery::mock(\Illuminate\Contracts\Debug\ExceptionHandler::class, function ($mock) {
            $mock->shouldReceive('report')->twice();
        }));

        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')->with('plugins_enabled', '[]')->andReturn('[]');
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/broken', '/noname', '/good']));

            foreach (['/broken', '/noname', '/good'] as $dir) {
                $mock->shouldReceive('exists')
                    ->with($dir.DIRECTORY_SEPARATOR.'package.json')
                    ->once()
                    ->andReturn(true);
            }

            $mock->shouldReceive('get')
                ->with('/broken'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn('{ invalid json');

            $mock->shouldReceive('get')
                ->with('/noname'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode(['version' => '1.0.0']));

            $mock->shouldReceive('get')
                ->with('/good'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode(['name' => 'good', 'version' => '1.0.0']));
        });

        resolve(PluginManager::class)->boot();

        $plugins = resolve(PluginManager::class)->all();
        $this->assertCount(1, $plugins);
        $this->assertEquals('good', $plugins->keys()->first());
    }

    public function testEnabledPluginWithMissingVersionDoesNotCrash()
    {
        Event::fake();
        app()->forgetInstance(PluginManager::class);

        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'mayaka', 'version' => '0.0.0']]));
            // Without a version in the manifest there is no version change,
            // so plugins_enabled must stay untouched.
            $mock->shouldNotReceive('set');
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/mayaka']));

            $mock->shouldReceive('exists')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode(['name' => 'mayaka']));

            $mock->shouldReceive('exists')
                ->with('/mayaka/vendor/autoload.php')
                ->once()
                ->andReturn(false);
            $mock->shouldReceive('exists')
                ->with('/mayaka/bootstrap.php')
                ->once()
                ->andReturn(false);
        });

        resolve(PluginManager::class)->boot();
        Event::assertNotDispatched('plugin.versionChanged');
        $this->assertTrue(resolve(PluginManager::class)->getEnabledPlugins()->has('mayaka'));
    }

    public function testDetectVersionChanged()
    {
        Event::fake();
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'mayaka', 'version' => '0.0.0']]));
            $mock->shouldReceive('set')
                ->with(
                    'plugins_enabled',
                    json_encode([['name' => 'mayaka', 'version' => '0.1.0']])
                )
                ->once();
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/mayaka']));

            $mock->shouldReceive('exists')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'mayaka',
                    'version' => '0.1.0',
                ]));

            $mock->shouldReceive('exists')
                ->with('/mayaka/vendor/autoload.php')
                ->once()
                ->andReturn(false);
            $mock->shouldReceive('exists')
                ->with('/mayaka/bootstrap.php')
                ->once()
                ->andReturn(false);
        });

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
        Event::assertDispatched('plugin.versionChanged', function ($eventName, $payload) {
            $this->assertEquals('0.1.0', $payload[0]->version);

            return true;
        });
    }

    public function testLoadComposer()
    {
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'mayaka', 'version' => '0.0.0']]));
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/mayaka']));

            $mock->shouldReceive('exists')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'mayaka',
                    'version' => '0.0.0',
                ]));

            $mock->shouldReceive('exists')
                ->with('/mayaka/vendor/autoload.php')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('getRequire')
                ->with('/mayaka/vendor/autoload.php')
                ->once();

            $mock->shouldReceive('exists')
                ->with('/mayaka/bootstrap.php')
                ->once()
                ->andReturn(false);
        });

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
    }

    public function testLoadViews()
    {
        $dir = config('plugins.directory');
        config(['plugins.directory' => base_path('tests/__mocks__')]);
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([
                    ['name' => 'fake-with-views', 'version' => '0.0.0'],
                ]));
        });

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
        $this->assertTrue(view()->exists('FakeWithViews::example'));

        config(['plugins.directory' => $dir]);
    }

    public function testLoadTranslations()
    {
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'mayaka', 'version' => '0.0.0']]));
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/mayaka', '/chitanda']));

            $mock->shouldReceive('exists')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'mayaka',
                    'version' => '0.0.0',
                    'namespace' => 'Mayaka',
                ]));

            $mock->shouldReceive('exists')
                ->with('/mayaka/vendor/autoload.php')
                ->once()
                ->andReturn(false);
            $mock->shouldReceive('exists')
                ->with('/mayaka/bootstrap.php')
                ->once()
                ->andReturn(false);

            $mock->shouldReceive('exists')
                ->with('/chitanda'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/chitanda'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'chitanda',
                    'version' => '0.0.0',
                    'namespace' => 'Chitanda',
                ]));
        });
        $this->instance('translation.loader', \Mockery::mock(\App\Services\Translations\Loader::class, function ($mock) {
            $mock->shouldReceive('addNamespace')
                ->withArgs(['Mayaka', '/mayaka/lang'])
                ->once();

            $mock->shouldReceive('addNamespace')
                ->withArgs(['Chitanda', '/chitanda/lang'])
                ->once();
        }));

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
    }

    public function testLoadBootstrapper()
    {
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'mayaka', 'version' => '0.0.0']]));
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/mayaka']));

            $mock->shouldReceive('exists')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'mayaka',
                    'version' => '0.0.0',
                ]));

            $mock->shouldReceive('exists')
                ->with('/mayaka/vendor/autoload.php')
                ->once()
                ->andReturn(false);

            $mock->shouldReceive('exists')
                ->with('/mayaka/bootstrap.php')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('getRequire')
                ->with('/mayaka/bootstrap.php')
                ->once()
                ->andReturn(function (\Illuminate\Contracts\Events\Dispatcher $events, Plugin $plugin) {
                    $this->assertTrue(method_exists($events, 'listen'));
                    $this->assertEquals('mayaka', $plugin->name);
                });
        });

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
    }

    public function testHandleBootstrapperExceptions()
    {
        Event::fake();
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'mayaka', 'version' => '0.0.0']]));
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->andReturn(collect(['/mayaka']));

            $mock->shouldReceive('exists')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->andReturn(json_encode([
                    'name' => 'mayaka',
                    'version' => '0.0.0',
                ]));

            $mock->shouldReceive('exists')
                ->with('/mayaka/vendor/autoload.php')
                ->andReturn(false);

            $mock->shouldReceive('exists')
                ->with('/mayaka/bootstrap.php')
                ->andReturn(true);

            $mock->shouldReceive('getRequire')
                ->with('/mayaka/bootstrap.php')
                ->andReturn(function () {
                    throw new \Exception();
                }, fn () => abort(500));
        });

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
        Event::assertDispatched(Events\PluginBootFailed::class, function ($event) {
            $this->assertEquals('mayaka', $event->plugin->name);

            return true;
        });

        app()->forgetInstance(PluginManager::class);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        resolve(PluginManager::class)->boot();
    }

    public function testLifecycleHooks()
    {
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')->with('plugins_enabled', '[]')->andReturn('[]');
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with(base_path('plugins'))
                ->once()
                ->andReturn(collect(['/mayaka']));

            $mock->shouldReceive('exists')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('get')
                ->with('/mayaka'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(json_encode([
                    'name' => 'mayaka',
                    'version' => '0.0.0',
                    'namespace' => 'Mayaka',
                ]));

            $mock->shouldReceive('exists')
                ->with('/mayaka/callbacks.php')
                ->once()
                ->andReturn(true);

            $mock->shouldReceive('getRequire')
                ->with('/mayaka/callbacks.php')
                ->once()
                ->andReturn([
                    Events\PluginWasDeleted::class => function ($plugin) {
                        $this->assertInstanceOf(Plugin::class, $plugin);
                        $this->assertEquals('mayaka', $plugin->name);
                    },
                ]);
        });

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
        event(new Events\PluginWasDeleted(new Plugin('/mayaka', ['name' => 'mayaka'])));
    }

    public function testRegisterAutoload()
    {
        $dir = config('plugins.directory');
        config(['plugins.directory' => base_path('tests/__mocks__')]);
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'fake', 'version' => '0.0.0']]));
        });

        $this->assertFalse(class_exists('Fake\Faker'));
        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
        $this->assertTrue(class_exists('Fake\FakeServiceProvider'));

        config(['plugins.directory' => $dir]);
    }

    public function testRegisterServiceProviders()
    {
        Event::fake();

        $dir = config('plugins.directory');
        config(['plugins.directory' => base_path('tests/__mocks__')]);
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'fake', 'version' => '0.0.0']]));
        });

        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->boot();
        Event::assertDispatched('provider.loaded');

        config(['plugins.directory' => $dir]);
    }

    public function testGetUnsatisfied()
    {
        $manager = resolve(PluginManager::class);

        $plugin = new Plugin('', ['require' => ['blessing-skin-server' => '^0.0.0']]);
        $info = $manager->getUnsatisfied($plugin)->get('blessing-skin-server');
        $this->assertEquals(config('app.version'), $info['version']);
        $this->assertEquals('^0.0.0', $info['constraint']);

        preg_match('/(\d+\.\d+\.\d+)/', PHP_VERSION, $matches);
        $version = $matches[1];
        $plugin = new Plugin('', ['require' => ['php' => '^0.0.0']]);
        $info = $manager->getUnsatisfied($plugin)->get('php');
        $this->assertEquals($version, $info['version']);
        $this->assertEquals('^0.0.0', $info['constraint']);

        $plugin = new Plugin('', ['require' => ['another-plugin' => '0.0.*']]);
        $info = $manager->getUnsatisfied($plugin)->get('another-plugin');
        $this->assertNull($info['version']);
        $this->assertEquals('0.0.*', $info['constraint']);

        $reflection = new ReflectionClass($manager);
        $property = $reflection->getProperty('enabled');
        $property->setAccessible(true);
        $property->setValue($manager, collect(['another-plugin' => ['version' => '1.2.3']]));
        $info = $manager->getUnsatisfied($plugin)->get('another-plugin');
        $this->assertEquals('1.2.3', $info['version']);
        $this->assertEquals('0.0.*', $info['constraint']);

        $plugin = new Plugin('', ['require' => ['another-plugin' => '^1.0.0']]);
        $this->assertFalse($manager->getUnsatisfied($plugin)->has('another-plugin'));
    }

    public function testGetConflicts()
    {
        $manager = resolve(PluginManager::class);

        $plugin = new Plugin('/', ['enchants' => ['conflicts' => ['a' => '*', 'b' => '^1.2.0']]]);
        $reflection = new ReflectionClass($manager);
        $property = $reflection->getProperty('enabled');
        $property->setAccessible(true);
        $property->setValue($manager, collect(['b' => ['version' => '1.2.3']]));

        $conflicts = $manager->getConflicts($plugin);
        $this->assertNull($conflicts->get('a'));
        $info = $conflicts->get('b');
        $this->assertEquals('1.2.3', $info['version']);
        $this->assertEquals('^1.2.0', $info['constraint']);

        $plugin = new Plugin('/', ['enchants' => ['conflicts' => ['b' => '^0.0.0']]]);
        $this->assertNull($manager->getConflicts($plugin)->get('b'));
    }

    public function testGetConflictsIsSymmetric()
    {
        app()->forgetInstance(PluginManager::class);
        $manager = resolve(PluginManager::class);
        $reflection = new ReflectionClass($manager);

        // "a" is enabled and declares a conflict with "b"; "b" declares nothing.
        $a = new Plugin('/a', [
            'name' => 'a',
            'version' => '1.0.0',
            'enchants' => ['conflicts' => ['b' => '*']],
        ]);
        $b = new Plugin('/b', ['name' => 'b', 'version' => '2.0.0']);

        $enabled = $reflection->getProperty('enabled');
        $enabled->setAccessible(true);
        $enabled->setValue($manager, collect(['a' => ['version' => '1.0.0']]));

        $plugins = $reflection->getProperty('plugins');
        $plugins->setAccessible(true);
        $plugins->setValue($manager, collect(['a' => $a, 'b' => $b]));

        // Forward: b (candidate) conflicts with the enabled a.
        $conflicts = $manager->getConflicts($b);
        $this->assertEquals('1.0.0', $conflicts->get('a')['version']);
        $this->assertEquals('*', $conflicts->get('a')['constraint']);

        // Reverse: a (candidate) also conflicts with the enabled b.
        $enabled->setValue($manager, collect(['b' => ['version' => '2.0.0']]));
        $conflicts = $manager->getConflicts($a);
        $this->assertEquals('2.0.0', $conflicts->get('b')['version']);
        $this->assertEquals('*', $conflicts->get('b')['constraint']);

        // A constraint that the candidate's version does not satisfy is ignored.
        $a = new Plugin('/a', [
            'name' => 'a',
            'version' => '1.0.0',
            'enchants' => ['conflicts' => ['b' => '^3.0.0']],
        ]);
        $plugins->setValue($manager, collect(['a' => $a, 'b' => $b]));
        $this->assertNull($manager->getConflicts($b)->get('a'));

        // enable() must reject both orders: A declares a conflict with B.
        $a = new Plugin('/a', [
            'name' => 'a',
            'version' => '1.0.0',
            'enchants' => ['conflicts' => ['b' => '*']],
        ]);
        $plugins->setValue($manager, collect(['a' => $a, 'b' => $b]));

        // "先 B 后 A": B already enabled, enabling A is blocked.
        $enabled->setValue($manager, collect(['b' => ['version' => '2.0.0']]));
        $result = $manager->enable($a);
        $this->assertIsArray($result);
        $this->assertTrue($result['conflicts']->has('b'));

        // "先 A 后 B": A already enabled, enabling B is blocked too.
        $enabled->setValue($manager, collect(['a' => ['version' => '1.0.0']]));
        $result = $manager->enable($b);
        $this->assertIsArray($result);
        $this->assertTrue($result['conflicts']->has('a'));
    }

    public function testFormatUnresolved()
    {
        app()->forgetInstance(PluginManager::class);
        $manager = resolve(PluginManager::class);
        $reflection = new ReflectionClass($manager);
        $property = $reflection->getProperty('plugins');
        $property->setAccessible(true);
        $property->setValue($manager, collect([
            'dep' => new Plugin('', ['title' => 'dep', 'version' => '0.0.0']),
            'conf' => new Plugin('', ['title' => 'conf', 'version' => '1.2.3']),
        ]));

        $unsatisfied = collect([
            'blessing-skin-server' => ['version' => '4.0.0', 'constraint' => '^5.0.0'],
            'php' => ['version' => '7.2.0', 'constraint' => '^7.3.0'],
            'dep' => ['version' => '0.0.0', 'constraint' => '^6.6.6'],
            'whatever' => ['version' => null, 'constraint' => '^1.2.3'],
        ]);
        $conflicts = collect([
            'conf' => ['version' => '1.2.3', 'constraint' => '^1.0.0'],
        ]);

        $received = $manager->formatUnresolved($unsatisfied, $conflicts);
        $expected = [
            trans('admin.plugins.operations.unsatisfied.version', [
                'title' => 'Blessing Skin Server',
                'constraint' => '^5.0.0',
            ]),
            trans('admin.plugins.operations.unsatisfied.version', [
                'title' => 'PHP',
                'constraint' => '^7.3.0',
            ]),
            trans('admin.plugins.operations.unsatisfied.version', [
                'title' => 'dep',
                'constraint' => '^6.6.6',
            ]),
            trans('admin.plugins.operations.unsatisfied.disabled', ['name' => 'whatever']),
            trans('admin.plugins.operations.unsatisfied.conflict', ['title' => 'conf']),
        ];
        $this->assertEquals($expected, $received);
    }

    public function testLegacyVersionBridge()
    {
        $manager = resolve(PluginManager::class);

        // A 6.x-era constraint matches the legacy target, so it is treated
        // as satisfied on 7.x — compatibility is enforced by the vendor
        // check instead of the version wall.
        config(['plugins.legacy_target' => '6.0.2']);

        $plugin = new Plugin('', ['require' => ['blessing-skin-server' => '^5|^6']]);
        $this->assertFalse($manager->getUnsatisfied($plugin)->has('blessing-skin-server'));

        $plugin = new Plugin('', ['require' => ['blessing-skin-server' => '^6']]);
        $this->assertFalse($manager->getUnsatisfied($plugin)->has('blessing-skin-server'));

        // Constraints that exclude the legacy target stay unsatisfied.
        $plugin = new Plugin('', ['require' => ['blessing-skin-server' => '~6.1.0']]);
        $this->assertTrue($manager->getUnsatisfied($plugin)->has('blessing-skin-server'));

        // Disabling the bridge restores strict checking.
        config(['plugins.legacy_target' => null]);
        $plugin = new Plugin('', ['require' => ['blessing-skin-server' => '^5|^6']]);
        $this->assertTrue($manager->getUnsatisfied($plugin)->has('blessing-skin-server'));

        // But the real version always satisfies itself.
        $version = config('app.version');
        $plugin = new Plugin('', ['require' => ['blessing-skin-server' => $version]]);
        $this->assertFalse($manager->getUnsatisfied($plugin)->has('blessing-skin-server'));
    }

    public function testVendorConflictsBlockEnable()
    {
        Event::fake();
        app()->forgetInstance(PluginManager::class);

        $dir = sys_get_temp_dir().'/mcss-vendor-test-'.uniqid();
        mkdir("$dir/vendor/illuminate/http", 0777, true);
        $plugin = new Plugin($dir, ['name' => 'bad', 'version' => '1.0.0']);

        $this->assertEquals(['illuminate/http'], $plugin->bundledVendorPackages());
        $this->assertTrue($plugin->hasBundledVendor());

        $manager = resolve(PluginManager::class);
        $reflection = new ReflectionClass($manager);
        $property = $reflection->getProperty('plugins');
        $property->setAccessible(true);
        $property->setValue($manager, collect(['bad' => $plugin]));

        $result = $manager->enable('bad');
        $this->assertIsArray($result);
        $this->assertEquals(['illuminate/http'], $result['vendor']->all());

        $reason = $manager->formatUnresolved($result['unsatisfied'], $result['conflicts'], $result['vendor']);
        $this->assertEquals([
            trans('admin.plugins.vendor.blocked', ['packages' => 'illuminate/http']),
        ], $reason);

        // Plugins without a vendor directory are unaffected.
        $clean = new Plugin($dir, ['name' => 'clean', 'version' => '1.0.0']);
        rmdir("$dir/vendor/illuminate/http");
        rmdir("$dir/vendor/illuminate");
        $this->assertEquals([], $manager->getVendorConflicts($clean)->all());
        $this->assertTrue($manager->enable($clean));
        Event::assertDispatched(Events\PluginWasEnabled::class);

        (new Filesystem())->deleteDirectory($dir);
    }

    public function testEnable()
    {
        Event::fake();

        app()->forgetInstance(PluginManager::class);
        $manager = resolve(PluginManager::class);
        $reflection = new ReflectionClass($manager);
        $property = $reflection->getProperty('plugins');
        $property->setAccessible(true);
        $property->setValue($manager, collect([
            'fake' => new Plugin('', ['name' => 'fake']),
            'dep' => new Plugin('', ['name' => 'dep', 'require' => ['a' => '*']]),
        ]));

        $this->assertFalse($manager->enable('nope'));

        $this->assertTrue($manager->enable('fake'));

        // re-enable should be allowed
        $this->assertTrue($manager->enable('fake'));

        Event::assertDispatched(Events\PluginWasEnabled::class, function ($event) {
            $this->assertEquals('fake', $event->plugin->name);

            return true;
        });
        $this->assertTrue($manager->getEnabledPlugins()->has('fake'));
        $this->assertEquals(
            'fake',
            json_decode(resolve(Option::class)->get('plugins_enabled'), true)[0]['name']
        );

        $this->assertTrue($manager->enable('dep')['unsatisfied']->isNotEmpty());
    }

    public function testDisable()
    {
        Event::fake();

        app()->forgetInstance(PluginManager::class);
        $manager = resolve(PluginManager::class);
        $reflection = new ReflectionClass($manager);
        $property = $reflection->getProperty('plugins');
        $property->setAccessible(true);
        $plugin = new Plugin('', ['name' => 'fake']);
        $plugin->setEnabled(true);
        $property->setValue($manager, collect(['fake' => $plugin]));

        $manager->disable('fake');
        Event::assertDispatched(Events\PluginWasDisabled::class, function ($event) {
            $this->assertEquals('fake', $event->plugin->name);

            return true;
        });
        $this->assertFalse($manager->getEnabledPlugins()->has('fake'));
        $this->assertCount(0, json_decode(resolve(Option::class)->get('plugins_enabled'), true));
    }

    public function testDelete()
    {
        Event::fake();
        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')
                ->with('plugins_enabled', '[]')
                ->andReturn(json_encode([['name' => 'fake', 'version' => '0.0.0']]));
            $mock->shouldReceive('set')
                ->with('plugins_enabled', '[]');
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')->andReturn(collect([]));
            $mock->shouldReceive('deleteDirectory')->with('/fake')->once();
        });

        app()->forgetInstance(PluginManager::class);
        $manager = resolve(PluginManager::class);
        $reflection = new ReflectionClass($manager);
        $property = $reflection->getProperty('plugins');
        $property->setAccessible(true);
        $plugin = new Plugin('/fake', ['name' => 'fake']);
        $plugin->setEnabled(true);
        $property->setValue($manager, collect(['fake' => $plugin]));

        $manager->delete('fake');
        Event::assertDispatched(Events\PluginWasDisabled::class, function ($event) {
            $this->assertEquals('fake', $event->plugin->name);

            return true;
        });
        Event::assertDispatched(Events\PluginWasDeleted::class, function ($event) {
            $this->assertEquals('fake', $event->plugin->name);

            return true;
        });
        $this->assertFalse($manager->getEnabledPlugins()->has('fake'));
        $this->assertTrue($manager->all()->isEmpty());
    }

    public function testHelpers()
    {
        $manager = app('plugins');
        $reflection = new ReflectionClass($manager);
        $property = $reflection->getProperty('plugins');
        $property->setAccessible(true);
        $property->setValue($manager, collect(['fake' => new Plugin('', ['name' => 'fake', 'version' => '1'])]));

        $this->assertNull(plugin('nope'));
        $this->assertInstanceOf(Plugin::class, plugin('fake'));

        $this->assertEquals(
            url('plugins').'/fake/assets/relative?v=1',
            plugin_assets('fake', 'relative')
        );

        $this->expectExceptionMessage('No such plugin.');
        plugin_assets('nope', 'relative');
    }

    public function testDefaultPluginsDirectory()
    {
        $old = config('plugins.directory');
        config(['plugins.directory' => null]);

        $directories = app('plugins')->getPluginsDirs();
        $this->assertEquals(1, $directories->count());
        $this->assertEquals(base_path('plugins'), $directories->first());

        config(['plugins.directory' => $old]);
    }

    public function testReadMultipleDirectories()
    {
        $old = config('plugins.directory');
        config(['plugins.directory' => '/kumiko,/reina']);

        $this->mock(Option::class, function ($mock) {
            $mock->shouldReceive('get')->with('plugins_enabled', '[]')->andReturn('[]');
        });
        $this->mock(Filesystem::class, function ($mock) {
            $mock->shouldReceive('directories')
                ->with('/kumiko')
                ->once()
                ->andReturn(collect(['/a', '/b']));
            $mock->shouldReceive('directories')
                ->with('/reina')
                ->once()
                ->andReturn(collect(['/b', '/c']));

            $mock->shouldReceive('exists')
                ->with('/a'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(false);
            $mock->shouldReceive('exists')
                ->with('/b'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(false);
            $mock->shouldReceive('exists')
                ->with('/c'.DIRECTORY_SEPARATOR.'package.json')
                ->once()
                ->andReturn(false);
        });
        app()->forgetInstance(PluginManager::class);
        resolve(PluginManager::class)->all();

        config(['plugins.directory' => $old]);
    }
}
