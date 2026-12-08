<?php

namespace Deva7mad\LaravelCybersource\Testing;

use Deva7mad\LaravelCybersource\ClientFactory;
use Deva7mad\LaravelCybersource\Tokens;
use Deva7mad\LaravelCybersource\Tokens\SavedCard;

/**
 * An in-memory token vault for Cybersource::fake(). Cards saved by a faked payment
 * (StoredCredentials::save()) show up here, and unknown ids answer 404 like CyberSource.
 */
class FakeTokens extends Tokens
{
    /** @var array<string, array<string, mixed>> customer id => customer */
    private array $customers = [];

    /** @var array<string, array<string, array<string, mixed>>> customer id => payment instrument id => card */
    private array $cards = [];

    public function __construct(private readonly CybersourceFake $fake)
    {
        parent::__construct(new ClientFactory([]));
    }

    public function createCustomer(array $customer = []): array
    {
        return $this->fake->token('createCustomer', $customer, null, function () use ($customer) {
            $id = self::newId();

            return $this->customers[$id] = array_replace($customer, ['id' => $id, 'object' => 'customer']);
        });
    }

    public function customer(string $customerId): array
    {
        return $this->fake->token('customer', [], $customerId, fn () => $this->findCustomer($customerId));
    }

    public function updateCustomer(string $customerId, array $changes): array
    {
        return $this->fake->token('updateCustomer', $changes, $customerId, function () use ($customerId, $changes) {
            $this->findCustomer($customerId);

            return $this->customers[$customerId] = array_replace_recursive($this->customers[$customerId], $changes, ['id' => $customerId]);
        });
    }

    public function deleteCustomer(string $customerId): void
    {
        $this->fake->token('deleteCustomer', [], $customerId, function () use ($customerId) {
            $this->findCustomer($customerId);
            unset($this->customers[$customerId], $this->cards[$customerId]);

            return null;
        });
    }

    public function cards(string $customerId, int $limit = 20, int $offset = 0): array
    {
        return $this->fake->token('cards', ['limit' => $limit, 'offset' => $offset], $customerId, function () use ($customerId, $limit, $offset) {
            $this->findCustomer($customerId);

            return array_map(
                fn (array $card) => new SavedCard($card),
                array_slice(array_values($this->cards[$customerId] ?? []), $offset, $limit),
            );
        });
    }

    public function card(string $customerId, string $paymentInstrumentId): SavedCard
    {
        return $this->fake->token('card', [], $paymentInstrumentId, fn () => new SavedCard($this->findCard($customerId, $paymentInstrumentId)));
    }

    public function makeDefault(string $customerId, string $paymentInstrumentId): SavedCard
    {
        return $this->fake->token('makeDefault', ['default' => true], $paymentInstrumentId, function () use ($customerId, $paymentInstrumentId) {
            $this->findCard($customerId, $paymentInstrumentId);
            foreach ($this->cards[$customerId] as $id => $card) {
                $this->cards[$customerId][$id]['default'] = $id === $paymentInstrumentId;
            }

            return new SavedCard($this->cards[$customerId][$paymentInstrumentId]);
        });
    }

    public function deleteCard(string $customerId, string $paymentInstrumentId): void
    {
        $this->fake->token('deleteCard', [], $paymentInstrumentId, function () use ($customerId, $paymentInstrumentId) {
            $this->findCard($customerId, $paymentInstrumentId);
            unset($this->cards[$customerId][$paymentInstrumentId]);

            return null;
        });
    }

    /**
     * Save the card from a faked payment that asked for TOKEN_CREATE.
     *
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>  the response's tokenInformation
     *
     * @internal Called by CybersourceFake.
     */
    public function saveFromPayment(array $request): array
    {
        $customerId = $request['paymentInformation']['customer']['id'] ?? null;
        if ($customerId === null || ! isset($this->customers[$customerId])) {
            $customerId ??= self::newId();
            $this->customers[$customerId] = ['id' => $customerId, 'object' => 'customer'];
        }

        $card = (array) ($request['paymentInformation']['card'] ?? []);
        $number = preg_replace('/\D/', '', (string) ($card['number'] ?? '')) ?: '4111111111111111';
        $masked = substr($number, 0, 6).str_repeat('X', max(0, strlen($number) - 10)).substr($number, -4);
        $paymentInstrumentId = self::newId();
        $instrumentIdentifierId = strtoupper(substr(hash('sha256', $number), 0, 19));

        $this->cards[$customerId][$paymentInstrumentId] = [
            'id' => $paymentInstrumentId,
            'object' => 'paymentInstrument',
            'default' => empty($this->cards[$customerId]),
            'state' => 'ACTIVE',
            'card' => [
                'expirationMonth' => (string) ($card['expirationMonth'] ?? '12'),
                'expirationYear' => (string) ($card['expirationYear'] ?? (string) ((int) date('Y') + 3)),
                'type' => (string) ($card['type'] ?? self::typeFor($number)),
            ],
            'instrumentIdentifier' => ['id' => $instrumentIdentifierId],
            '_embedded' => ['instrumentIdentifier' => ['id' => $instrumentIdentifierId, 'card' => ['number' => $masked]]],
        ];

        return [
            'customer' => ['id' => $customerId],
            'paymentInstrument' => ['id' => $paymentInstrumentId],
            'instrumentIdentifier' => ['id' => $instrumentIdentifierId, 'state' => 'ACTIVE'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function findCustomer(string $customerId): array
    {
        return $this->customers[$customerId] ?? throw self::notFound("Customer [{$customerId}] not found.");
    }

    /**
     * @return array<string, mixed>
     */
    private function findCard(string $customerId, string $paymentInstrumentId): array
    {
        $this->findCustomer($customerId);

        return $this->cards[$customerId][$paymentInstrumentId] ?? throw self::notFound("Payment instrument [{$paymentInstrumentId}] not found.");
    }

    private static function notFound(string $message): \Throwable
    {
        try {
            FakeResponse::error(404, 'NOT_FOUND', $message)->toResult('tokens', []);
        } catch (\Throwable $e) {
            return $e;
        }

        return new \LogicException($message);
    }

    private static function typeFor(string $number): string
    {
        return match (true) {
            str_starts_with($number, '4') => '001',
            (bool) preg_match('/^(5[1-5]|2[2-7])/', $number) => '002',
            (bool) preg_match('/^3[47]/', $number) => '003',
            default => '001',
        };
    }

    private static function newId(): string
    {
        return strtoupper(bin2hex(random_bytes(16)));
    }
}
