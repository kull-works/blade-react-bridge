<?php
namespace KullWorks\BladeReactBridge;

use Illuminate\Support\ServiceProvider;
use KullWorks\BladeReactBridge\Middleware\BladeReactBridge;

class BladeReactBridgeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/blade-react.php', 'blade-react');
    }

    public function boot(): void
    {
        // Register in the web group automatically: no manual Kernel edit.
        $this->app['router']->pushMiddlewareToGroup('web', BladeReactBridge::class);

        $this->publishes([
            __DIR__.'/../config/blade-react.php' => config_path('blade-react.php'),
        ], 'blade-react-config');

        $this->publishes([
            __DIR__.'/../resources/public/blade-react' => public_path('blade-react'),
        ], 'blade-react-assets');
    }
}
