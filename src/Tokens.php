<?php

namespace Deva7mad\LaravelCybersource;

use CyberSource\Api\CustomerApi;
use CyberSource\Api\CustomerPaymentInstrumentApi;
use CyberSource\Model\PatchCustomerPaymentInstrumentRequest;
use CyberSource\Model\PatchCustomerRequest;
use CyberSource\Model\PostCustomerRequest;
use Deva7mad\LaravelCybersource\Exceptions\CybersourceException;
use Deva7mad\LaravelCybersource\Support\Model;
use Deva7mad\LaravelCybersource\Tokens\SavedCard;
use Throwable;

/**
 * Saved customers and cards (CyberSource Token Management Service).
 *
 * Cards are usually saved while charging them: see Tokens\StoredCredentials::save().
 * This service lists, updates and removes what's saved.
 */
class Tokens
{
    public function __construct(
        private readonly ClientFactory $factory,
        private readonly ?string $profileId = null,
    ) {
    }

    /**
     * Create a customer token without charging anything.
     *
     * @param  array<string, mixed>  $customer  e.g. ['buyerInformation' => ['merchantCustomerID' => $user->id, 'email' => $user->email]]
     * @return array<string, mixed>  the customer, including its "id"
     */
    public function createCustomer(array $customer = []): array
    {
        return $this->call(fn () => $this->factory->make(CustomerApi::class)
            ->postCustomer(Model::make($customer, PostCustomerRequest::class), $this->profileId));
    }

    /**
     * @return array<string, mixed>
     */
    public function customer(string $customerId): array
    {
        return $this->call(fn () => $this->factory->make(CustomerApi::class)->getCustomer($customerId, $this->profileId));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function updateCustomer(string $customerId, array $changes): array
    {
        return $this->call(fn () => $this->factory->make(CustomerApi::class)
            ->patchCustomer($customerId, Model::make($changes, PatchCustomerRequest::class), $this->profileId));
    }

    /** Delete the customer and every card saved on it. */
    public function deleteCustomer(string $customerId): void
    {
        $this->call(fn () => $this->factory->make(CustomerApi::class)->deleteCustomer($customerId, $this->profileId));
    }

    /**
     * The customer's saved cards.
     *
     * @return list<SavedCard>
     */
    public function cards(string $customerId, int $limit = 20, int $offset = 0): array
    {
        $list = $this->call(fn () => $this->factory->make(CustomerPaymentInstrumentApi::class)
            ->getCustomerPaymentInstrumentsList($customerId, $this->profileId, $offset, $limit));

        return array_map(fn (array $card) => new SavedCard($card), array_values((array) ($list['_embedded']['paymentInstruments'] ?? [])));
    }

    public function card(string $customerId, string $paymentInstrumentId): SavedCard
    {
        return new SavedCard($this->call(fn () => $this->factory->make(CustomerPaymentInstrumentApi::class)
            ->getCustomerPaymentInstrument($customerId, $paymentInstrumentId, $this->profileId)));
    }

    /** Make this card the one charged when no payment instrument id is given. */
    public function makeDefault(string $customerId, string $paymentInstrumentId): SavedCard
    {
        return new SavedCard($this->call(fn () => $this->factory->make(CustomerPaymentInstrumentApi::class)
            ->patchCustomersPaymentInstrument($customerId, $paymentInstrumentId, Model::make(['default' => true], PatchCustomerPaymentInstrumentRequest::class), $this->profileId)));
    }

    public function deleteCard(string $customerId, string $paymentInstrumentId): void
    {
        $this->call(fn () => $this->factory->make(CustomerPaymentInstrumentApi::class)
            ->deleteCustomerPaymentInstrument($customerId, $paymentInstrumentId, $this->profileId));
    }

    /**
     * @return array<string, mixed>
     */
    private function call(callable $send): array
    {
        try {
            $response = $send();
        } catch (CybersourceException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw CybersourceException::wrap($e);
        }

        // SDK operations return [model, status, headers]; deletes return [null, 204, headers].
        return Model::toArray(is_array($response) ? ($response[0] ?? null) : $response);
    }
}
