<?php

namespace JustGeeky\LaravelCybersource\SecureAcceptance;

use Illuminate\Contracts\Support\Arrayable;

/**
 * A verified Secure Acceptance reply. Only signed fields are kept.
 *
 * Always compare amount() / currency() with your own order before fulfilling it.
 */
class SecureAcceptanceResponse implements Arrayable
{
    public function __construct(private readonly array $fields)
    {
    }

    /** ACCEPT, REVIEW, DECLINE, ERROR or CANCEL. */
    public function decision(): ?string
    {
        return $this->fields['decision'] ?? null;
    }

    public function accepted(): bool
    {
        return $this->decision() === 'ACCEPT';
    }

    public function requiresReview(): bool
    {
        return $this->decision() === 'REVIEW';
    }

    public function cancelled(): bool
    {
        return $this->decision() === 'CANCEL';
    }

    public function reasonCode(): ?string
    {
        return $this->fields['reason_code'] ?? null;
    }

    public function message(): ?string
    {
        return $this->fields['message'] ?? null;
    }

    /** CyberSource transaction id. */
    public function transactionId(): ?string
    {
        return $this->fields['transaction_id'] ?? null;
    }

    /** The reference_number you sent (your order id). */
    public function referenceNumber(): ?string
    {
        return $this->fields['req_reference_number'] ?? null;
    }

    public function amount(): ?string
    {
        return $this->fields['auth_amount'] ?? $this->fields['req_amount'] ?? null;
    }

    public function currency(): ?string
    {
        return $this->fields['req_currency'] ?? null;
    }

    /** Payment token, when the profile creates one (payment_token / req_payment_token). */
    public function paymentToken(): ?string
    {
        return $this->fields['payment_token'] ?? $this->fields['req_payment_token'] ?? null;
    }

    public function get(string $field, mixed $default = null): mixed
    {
        return $this->fields[$field] ?? $default;
    }

    public function toArray(): array
    {
        return $this->fields;
    }
}
