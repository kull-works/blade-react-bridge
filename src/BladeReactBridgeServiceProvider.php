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
        // Register automatically: no manual Kernel edit.
        // Legacy Laravel (<=10) syncs Kernel middleware groups to the router
        // AFTER providers boot, wiping pushMiddlewareToGroup. Push onto the
        // HTTP kernel itself there; the middleware skips excepted paths and
        // non-HTML responses, so global registration is safe.
        $kernel = $this->app->bound(\Illuminate\Contracts\Http\Kernel::class)
            ? $this->app->make(\Illuminate\Contracts\Http\Kernel::class)
            : null;
        if ($kernel && method_exists($kernel, 'pushMiddleware') && class_exists('App\\Http\\Kernel')) {
            $kernel->pushMiddleware(BladeReactBridge::class);
        } else {
            $this->app['router']->pushMiddlewareToGroup('web', BladeReactBridge::class);
        }

        $this->publishes([
            __DIR__.'/../config/blade-react.php' => config_path('blade-react.php'),
        ], 'blade-react-config');

        $this->publishes([
            __DIR__.'/../resources/public/blade-react' => public_path('blade-react'),
        ], 'blade-react-assets');
    }
}
