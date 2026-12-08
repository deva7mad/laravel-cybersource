<?php

namespace Deva7mad\LaravelCybersource\Tests;

use Deva7mad\LaravelCybersource\Events\WebhookReceived;
use Deva7mad\LaravelCybersource\Webhooks\WebhookVerifier;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

/**
 * The real, config-driven route registration (CYBERSOURCE_WEBHOOKS=true).
 */
class WebhookRoutesEnabledTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('cybersource.webhooks.enabled', true);
        $app['config']->set('cybersource.webhooks.keys', [['id' => 'k1', 'secret' => base64_encode('secret-one')]]);
        $app['config']->set('cybersource.webhooks.middleware', ['throttle:5,1']);
    }

    #[Test]
    public function routes_are_registered_outside_the_web_group(): void
    {
        $router = $this->app['router'];
        $this->assertTrue($router->has('cybersource.webhook'));
        $this->assertTrue($router->has('cybersource.webhook.health'));

        $route = $router->getRoutes()->getByName('cybersource.webhook');
        $this->assertSame(['POST'], $route->methods());
        $this->assertSame('cybersource/webhook', $route->uri());
        $this->assertNotContains('web', $route->gatherMiddleware(), 'CyberSource cannot send a CSRF token');
        $this->assertContains('throttle:5,1', $route->gatherMiddleware());
    }

    #[Test]
    public function a_notification_posted_like_cybersource_does_is_accepted(): void
    {
        Event::fake([WebhookReceived::class]);
        $body = '{"eventType":"payments.void.status.accepted","webhookId":"w","retryNumber":0,"payload":[{"data":{"id":"123"},"organizationId":"test_merchant"}]}';

        $this->call('POST', '/cybersource/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_V_C_SIGNATURE' => WebhookVerifier::sign($body, 'k1', base64_encode('secret-one')),
        ], $body)->assertOk();

        Event::assertDispatched(WebhookReceived::class, fn ($e) => $e->notification->is('payments.void.*'));
    }
}
