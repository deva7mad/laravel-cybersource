<?php

namespace Deva7mad\LaravelCybersource\Http;

use Illuminate\Http\JsonResponse;

/**
 * {cybersource.webhooks.path}/health: answers 200 so CyberSource can activate the
 * subscription and keep it active. Use it as the subscription's healthCheckUrl.
 */
class WebhookHealthController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }
}
