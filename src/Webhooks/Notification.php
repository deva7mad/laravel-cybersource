<?php

namespace Deva7mad\LaravelCybersource\Webhooks;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * A verified CyberSource webhook notification.
 *
 *   $notification->eventType();                 // payments.capture.status.updated
 *   $notification->is('payments.refund.*');     // wildcard match
 *   $notification->data('id');                  // the transaction id, for payment events
 */
class Notification implements Arrayable
{
    /**
     * @param  array<string, mixed>  $body
     */
    public function __construct(private readonly array $body, private readonly string $raw = '')
    {
    }

    public static function fromJson(string $json): self
    {
        $decoded = json_decode($json, true);

        return new self(is_array($decoded) ? $decoded : [], $json);
    }

    /** e.g. payments.capture.status.updated, risk.casemanagement.decision.accept */
    public function eventType(): ?string
    {
        return $this->body['eventType'] ?? null;
    }

    /**
     * Whether the event type matches any of the given names or wildcard patterns.
     */
    public function is(string ...$patterns): bool
    {
        return $this->eventType() !== null && Str::is($patterns, $this->eventType());
    }

    public function webhookId(): ?string
    {
        return $this->body['webhookId'] ?? null;
    }

    public function notificationId(): ?string
    {
        return $this->body['notificationId'] ?? null;
    }

    /** 0 for the first delivery, higher for CyberSource's retries. */
    public function retryNumber(): int
    {
        return (int) ($this->body['retryNumber'] ?? 0);
    }

    public function eventDate(): ?string
    {
        return $this->body['eventDate'] ?? null;
    }

    /**
     * A stable id for de-duplicating retries: the notification id when present,
     * otherwise a hash of the body without the retry counter.
     */
    public function id(): string
    {
        if ($this->notificationId() !== null) {
            return $this->notificationId();
        }

        return hash('sha256', (string) json_encode(Arr::except($this->body, ['retryNumber'])));
    }

    /**
     * The notification's payload. CyberSource sends a list of entries, each with
     * "data" and "organizationId"; this always returns a list.
     *
     * @return list<array<string, mixed>>
     */
    public function payload(): array
    {
        $payload = $this->body['payload'] ?? [];

        if (! is_array($payload)) {
            return [];
        }

        return array_is_list($payload) ? array_values(array_filter($payload, 'is_array')) : [$payload];
    }

    /**
     * The first payload entry's "data", or one field of it using dot notation.
     */
    public function data(?string $key = null, mixed $default = null): mixed
    {
        $data = $this->payload()[0]['data'] ?? [];

        return $key === null ? $data : Arr::get((array) $data, $key, $default);
    }

    public function organizationId(): ?string
    {
        return $this->payload()[0]['organizationId'] ?? null;
    }

    /** Any field of the notification, using dot notation. */
    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->body, $key, $default);
    }

    /** The exact body CyberSource sent. */
    public function raw(): string
    {
        return $this->raw;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->body;
    }
}
