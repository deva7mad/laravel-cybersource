<?php

namespace Deva7mad\LaravelCybersource\Tokens;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use JsonSerializable;

/**
 * A card saved on a CyberSource customer (a TMS payment instrument), ready to show on a
 * "My cards" page. Only masked data: CyberSource never returns the full number.
 */
class SavedCard implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $data  the payment instrument as CyberSource returns it
     */
    public function __construct(private readonly array $data)
    {
    }

    /** The payment instrument id: pass it to customerInitiated() or merchantInitiated(). */
    public function id(): ?string
    {
        return $this->data['id'] ?? null;
    }

    public function isDefault(): bool
    {
        return (bool) ($this->data['default'] ?? false);
    }

    /** CyberSource's card type, e.g. "001" (Visa), "002" (Mastercard), "003" (Amex). */
    public function type(): ?string
    {
        return $this->data['card']['type'] ?? null;
    }

    /** "Visa", "Mastercard"… for the common types, or the raw type. */
    public function brand(): ?string
    {
        return match ($this->type()) {
            '001', 'visa' => 'Visa',
            '002', 'mastercard' => 'Mastercard',
            '003', 'american express', 'amex' => 'American Express',
            '004', 'discover' => 'Discover',
            '005' => 'Diners Club',
            '007' => 'JCB',
            '042' => 'Maestro',
            '062' => 'China UnionPay',
            default => $this->type(),
        };
    }

    /** The masked number, e.g. "411111XXXXXX1111", when CyberSource includes it. */
    public function maskedNumber(): ?string
    {
        return $this->data['_embedded']['instrumentIdentifier']['card']['number'] ?? null;
    }

    public function last4(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->maskedNumber());

        return strlen((string) $digits) >= 4 ? substr((string) $digits, -4) : null;
    }

    public function expirationMonth(): ?string
    {
        return $this->data['card']['expirationMonth'] ?? null;
    }

    public function expirationYear(): ?string
    {
        return $this->data['card']['expirationYear'] ?? null;
    }

    /** Whether the card's expiry month has passed. */
    public function expired(?\DateTimeInterface $now = null): bool
    {
        if ($this->expirationMonth() === null || $this->expirationYear() === null) {
            return false;
        }

        $now ??= new \DateTimeImmutable();
        $expiry = (int) $this->expirationYear() * 12 + (int) $this->expirationMonth();

        return $expiry < (int) $now->format('Y') * 12 + (int) $now->format('n');
    }

    /** The instrument identifier: the same card number always maps to the same one. */
    public function instrumentIdentifierId(): ?string
    {
        return $this->data['instrumentIdentifier']['id'] ?? $this->data['_embedded']['instrumentIdentifier']['id'] ?? null;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->data, $key, $default);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->data;
    }
}
