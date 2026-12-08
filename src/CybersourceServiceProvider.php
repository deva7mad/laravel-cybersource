<?php

namespace Deva7mad\LaravelCybersource;

use Deva7mad\LaravelCybersource\Console\CheckCommand;
use Deva7mad\LaravelCybersource\Http\WebhookController;
use Deva7mad\LaravelCybersource\Http\WebhookHealthController;
use Deva7mad\LaravelCybersource\SecureAcceptance\SecureAcceptance;
use Deva7mad\LaravelCybersource\Webhooks\WebhookVerifier;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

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

        $this->app->singleton(WebhookVerifier::class, fn (Application $app) => WebhookVerifier::fromConfig(
            (array) $app['config']->get('cybersource.webhooks', [])
        ));

        // Deprecated (removed in 3.0): resolving services by their pre-2.4 JustGeeky class
        // names returns the same singletons. See src/deprecated-namespace.php.
        foreach ([Cybersource::class, ClientFactory::class, SecureAcceptance::class] as $service) {
            $this->app->alias($service, 'JustGeeky\\LaravelCybersource\\'.substr($service, strlen('Deva7mad\\LaravelCybersource\\')));
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'cybersource');

        $webhooks = (array) $this->app['config']->get('cybersource.webhooks', []);
        if ($webhooks['enabled'] ?? false) {
            $path = trim((string) ($webhooks['path'] ?? 'cybersource/webhook'), '/');
            $router = $this->app['router'];

            // Not in the "web" group: CyberSource can't send a CSRF token or session cookie.
            $router->post($path, WebhookController::class)
                ->middleware((array) ($webhooks['middleware'] ?? []))
                ->name('cybersource.webhook');

            $router->match(['GET', 'POST', 'HEAD'], $path.'/health', WebhookHealthController::class)
                ->middleware((array) ($webhooks['middleware'] ?? []))
                ->name('cybersource.webhook.health');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CheckCommand::class]);

            $this->publishes([
                __DIR__.'/../config/cybersource.php' => config_path('cybersource.php'),
            ], 'cybersource-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/cybersource'),
            ], 'cybersource-views');
        }
    }
}
