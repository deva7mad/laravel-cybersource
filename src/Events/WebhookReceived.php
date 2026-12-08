<?php

namespace Deva7mad\LaravelCybersource\Events;

use Deva7mad\LaravelCybersource\Webhooks\Notification;

/**
 * Fired for every webhook notification whose signature verified.
 *
 *   Event::listen(function (WebhookReceived $event) {
 *       if ($event->notification->is('payments.refund.status.updated')) { ... }
 *   });
 */
class WebhookReceived
{
    public function __construct(public readonly Notification $notification)
    {
    }
}
