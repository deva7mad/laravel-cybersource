<?php

namespace JustGeeky\LaravelCybersource;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use JustGeeky\LaravelCybersource\SecureAcceptance\SecureAcceptance;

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
