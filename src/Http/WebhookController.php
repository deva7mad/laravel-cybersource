<?php

namespace Deva7mad\LaravelCybersource\Http;

use Deva7mad\LaravelCybersource\Events\WebhookReceived;
use Deva7mad\LaravelCybersource\Exceptions\InvalidWebhookException;
use Deva7mad\LaravelCybersource\Webhooks\Notification;
use Deva7mad\LaravelCybersource\Webhooks\WebhookVerifier;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;

/**
 * POST {cybersource.webhooks.path}: verifies the v-c-signature header, then fires
 * WebhookReceived. Answers 401 (logged with the reason) when verification fails, so
 * CyberSource retries and nothing unverified reaches your listeners.
 */
class WebhookController
{
    public function __invoke(Request $request, WebhookVerifier $verifier, Dispatcher $events, LoggerInterface $log): JsonResponse
    {
        $body = (string) $request->getContent();

        try {
            $verifier->verify($request->header(WebhookVerifier::HEADER), $body);
        } catch (InvalidWebhookException $e) {
            $log->warning('CyberSource webhook rejected: '.$e->getMessage(), ['reason' => $e->reason()]);

            return new JsonResponse(['error' => $e->reason()], 401);
        }

        $events->dispatch(new WebhookReceived(Notification::fromJson($body)));

        return new JsonResponse(['received' => true]);
    }
}
