<?php

namespace Deva7mad\LaravelCybersource;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Deva7mad\LaravelCybersource\SecureAcceptance\SecureAcceptance;

class CybersourceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cybersource.php', 'cybersource');

        $this->app->singleton(ClientFactory::class, fn (Application $app) => new ClientFactory(
            $app['config']->get('cybersource', [])
        ));

        $this->app->singleton(SecureAcceptance::class, fn (Application $app) => SecureAcceptance::fromConfig(
            $app['config']->get('cybersource', [])
        ));

        $this->app->singleton(Cybersource::class, fn (Application $app) => new Cybersource(
            $app->make(ClientFactory::class),
            fn () => $app->make(SecureAcceptance::class),
        ));

        $this->app->alias(Cybersource::class, 'cybersource');

        // Deprecated (removed in 3.0): resolving services by their pre-2.4 JustGeeky class
        // names returns the same singletons. See src/deprecated-namespace.php.
        foreach ([Cybersource::class, ClientFactory::class, SecureAcceptance::class] as $service) {
            $this->app->alias($service, 'JustGeeky\\LaravelCybersource\\'.substr($service, strlen('Deva7mad\\LaravelCybersource\\')));
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'cybersource');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/cybersource.php' => config_path('cybersource.php'),
            ], 'cybersource-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/cybersource'),
            ], 'cybersource-views');
        }
    }
}
