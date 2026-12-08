<?php

namespace Deva7mad\LaravelCybersource\Testing;

use Deva7mad\LaravelCybersource\Http\WebhookController;
use Deva7mad\LaravelCybersource\Http\WebhookHealthController;
use Deva7mad\LaravelCybersource\Webhooks\WebhookVerifier;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Send correctly signed CyberSource webhook notifications in your app's tests:
 *
 *   use InteractsWithCybersourceWebhooks;
 *
 *   $this->postCybersourceWebhook('payments.refund.status.updated', ['id' => $refundId])->assertOk();
 *
 * It signs with your configured webhook key, or with a throwaway test key when none is set,
 * and registers the webhook routes for the test if they are disabled.
 */
trait InteractsWithCybersourceWebhooks
{
    /**
     * @param  array<string, mixed>  $data  the payload entry's "data"
     * @param  array<string, mixed>  $overrides  merged over the whole notification body
     */
    protected function postCybersourceWebhook(string $eventType, array $data = [], array $overrides = []): TestResponse
    {
        [$keyId, $secret] = $this->cybersourceWebhookKey();

        $body = (string) json_encode(array_replace_recursive([
            'eventType' => $eventType,
            'webhookId' => 'fake-webhook-'.substr(md5($eventType), 0, 8),
            'notificationId' => (string) Str::uuid(),
            'retryNumber' => 0,
            'eventDate' => gmdate('Y-m-d\TH:i:s\Z'),
            'payload' => [[
                'data' => $data,
                'organizationId' => config('cybersource.merchant_id') ?: 'testrest',
            ]],
        ], $overrides), JSON_UNESCAPED_SLASHES);

        return $this->postCybersourceWebhookBody($body, WebhookVerifier::sign($body, $keyId, $secret));
    }

    /**
     * Post an exact body with an exact v-c-signature header, e.g. to test a forged one.
     */
    protected function postCybersourceWebhookBody(string $body, ?string $signature): TestResponse
    {
        $this->ensureCybersourceWebhookRoutes();

        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($signature !== null) {
            $server['HTTP_V_C_SIGNATURE'] = $signature;
        }

        return $this->call('POST', '/'.$this->cybersourceWebhookPath(), [], [], [], $server, $body);
    }

    /**
     * @return array{0: string, 1: string} key id, base64 secret
     */
    private function cybersourceWebhookKey(): array
    {
        foreach ((array) config('cybersource.webhooks.keys', []) as $key) {
            if (! empty($key['id']) && ! empty($key['secret'])) {
                return [(string) $key['id'], (string) $key['secret']];
            }
        }

        $key = ['id' => 'test-webhook-key', 'secret' => base64_encode(random_bytes(32))];
        config(['cybersource.webhooks.keys' => [$key]]);
        $this->app->forgetInstance(WebhookVerifier::class);

        return [$key['id'], $key['secret']];
    }

    private function cybersourceWebhookPath(): string
    {
        return trim((string) config('cybersource.webhooks.path', 'cybersource/webhook'), '/');
    }

    private function ensureCybersourceWebhookRoutes(): void
    {
        $router = $this->app['router'];

        if ($router->has('cybersource.webhook')) {
            return;
        }

        $path = $this->cybersourceWebhookPath();
        $router->post($path, WebhookController::class)->name('cybersource.webhook');
        $router->match(['GET', 'POST', 'HEAD'], $path.'/health', WebhookHealthController::class)->name('cybersource.webhook.health');
        $router->getRoutes()->refreshNameLookups();
    }
}
