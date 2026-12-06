<?php

namespace App\Console;

use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        \Laravel\Passport\Console\KeysCommand::class,
        Commands\BsInstallCommand::class,
        Commands\GenerateVendorMap::class,
        Commands\OptionsCacheCommand::class,
        Commands\PluginDisableCommand::class,
        Commands\PluginEnableCommand::class,
        Commands\PruneAuditLogs::class,
        Commands\SaltRandomCommand::class,
        Commands\UpdateCommand::class,
    ];

    /**
     * Laravel 11.x (>= 11.44) resolves commands via ContainerCommandLoader,
     * which skips setLaravel(); framework commands (about, package:discover)
     * then fail under the legacy 10.x skeleton with "make() on null". The
     * new 11.x skeleton avoids it via Application::configure()->withCommands().
     * Keep the old skeleton but replicate the effect: eagerly instantiate
     * every mapped command through the container and set the Laravel app on
     * it, exactly like Console\Application::add() does.
     */
    protected function getArtisan()
    {
        if (is_null($this->artisan)) {
            $artisan = (new \Illuminate\Console\Application(
                $this->app, $this->events, $this->app->version()
            ))->resolveCommands($this->commands);

            $ref = new \ReflectionClass($artisan);
            $mapProp = $ref->getProperty('commandMap');
            $mapProp->setAccessible(true);
            $commandMap = $mapProp->getValue($artisan);
            foreach (array_values(array_unique($commandMap)) as $class) {
                $cmd = $this->app->make($class);
                if ($cmd instanceof \Illuminate\Console\Command) {
                    $cmd->setLaravel($this->app);
                }
                $artisan->add($cmd);
            }
            $this->artisan = $artisan;

            if ($this->symfonyDispatcher instanceof \Symfony\Component\EventDispatcher\EventDispatcher) {
                $this->artisan->setDispatcher($this->symfonyDispatcher);
                $this->artisan->setSignalsToDispatchEvent();
            }
        }

        return $this->artisan;
    }
}
