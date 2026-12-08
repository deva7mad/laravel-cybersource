<?php

namespace Deva7mad\LaravelCybersource;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use JsonSerializable;
use Deva7mad\LaravelCybersource\Support\Model;

/**
 * A 2xx response from the payments endpoints. Note that CyberSource returns
 * HTTP 201 for declines too, so always check status() / successful().
 */
class PaymentResult implements Arrayable, JsonSerializable
{
    /** Statuses that mean the operation went through. */
    public const SUCCESS_STATUSES = [
        'AUTHORIZED',
        'PARTIAL_AUTHORIZED',
        'PENDING',
        'TRANSMITTED',
        'VOIDED',
        'REVERSED',
    ];

    /** Statuses that mean money is held but you must review before fulfilling. */
    public const REVIEW_STATUSES = [
        'AUTHORIZED_PENDING_REVIEW',
        'PENDING_REVIEW',
    ];

    private array $data;

    public function __construct(
        private readonly mixed $model,
        private readonly int $statusCode = 201,
        private readonly array $headers = [],
    ) {
        $this->data = Model::toArray($model);
    }

    public function id(): ?string
    {
        return $this->data['id'] ?? null;
    }

    public function status(): ?string
    {
        return $this->data['status'] ?? null;
    }

    public function successful(): bool
    {
        return in_array($this->status(), self::SUCCESS_STATUSES, true);
    }

    public function requiresReview(): bool
    {
        return in_array($this->status(), self::REVIEW_STATUSES, true);
    }

    public function declined(): bool
    {
        return ! $this->successful() && ! $this->requiresReview();
    }

    /** Decline / error reason, e.g. INSUFFICIENT_FUND, AVS_FAILED, MISSING_FIELD. */
    public function reason(): ?string
    {
        return $this->get('errorInformation.reason');
    }

    public function message(): ?string
    {
        return $this->get('errorInformation.message');
    }

    /** Your own order reference echoed back (clientReferenceInformation.code). */
    public function reference(): ?string
    {
        return $this->get('clientReferenceInformation.code');
    }

    /** The customer token, when the payment saved the card (StoredCredentials::save()). */
    public function customerId(): ?string
    {
        return $this->get('tokenInformation.customer.id');
    }

    /** The saved card's payment instrument token, when the payment saved the card. */
    public function paymentInstrumentId(): ?string
    {
        return $this->get('tokenInformation.paymentInstrument.id');
    }

    /** The instrument identifier token: the same card number always gets the same one. */
    public function instrumentIdentifierId(): ?string
    {
        return $this->get('tokenInformation.instrumentIdentifier.id');
    }

    /**
     * The card network's transaction id. Keep it from the payment that saved the card:
     * merchant-initiated charges need it as previousTransactionId.
     */
    public function networkTransactionId(): ?string
    {
        return $this->get('processorInformation.networkTransactionId');
    }

    /** Read any field using dot notation, e.g. get('processorInformation.approvalCode'). */
    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->data, $key, $default);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    /** The underlying SDK response model. */
    public function model(): mixed
    {
        return $this->model;
    }

    public function toArray(): array
    {
        return $this->data;
    }

    public function jsonSerialize(): array
    {
        return $this->data;
    }
}
