<?php

namespace Deva7mad\LaravelCybersource;

use Closure;
use CyberSource\ApiClient;
use Deva7mad\LaravelCybersource\SecureAcceptance\SecureAcceptance;

/**
 * Entry point, resolved by the Cybersource facade.
 *
 *   Cybersource::payments()->sale([...]);
 *   Cybersource::captureContext()->unifiedCheckout([...]);
 *   Cybersource::secureAcceptance()->redirect([...]);
 *   Cybersource::api(\CyberSource\Api\TransactionDetailsApi::class)->getTransaction($id);
 */
class Cybersource
{
    private ?Payments $payments = null;

    private ?CaptureContext $captureContext = null;

    private ?Tokens $tokens = null;

    /**
     * @param  Closure(): SecureAcceptance  $secureAcceptance
     */
    public function __construct(
        private readonly ClientFactory $factory,
        private readonly Closure $secureAcceptance,
    ) {
    }

    public function payments(): Payments
    {
        return $this->payments ??= new Payments($this->factory);
    }

    public function captureContext(): CaptureContext
    {
        return $this->captureContext ??= new CaptureContext($this->factory);
    }

    /**
     * Saved customers and cards. Save cards while charging them with
     * Tokens\StoredCredentials::save().
     */
    public function tokens(): Tokens
    {
        return $this->tokens ??= new Tokens($this->factory, $this->factory->tokenProfileId());
    }

    public function secureAcceptance(): SecureAcceptance
    {
        return ($this->secureAcceptance)();
    }

    /**
     * Any SDK API class, already authenticated. Use this for endpoints the
     * package does not wrap (TMS tokens, transaction details, reporting...).
     *
     * @template T of object
     *
     * @param  class-string<T>  $apiClass
     * @return T
     */
    public function api(string $apiClass): object
    {
        return $this->factory->make($apiClass);
    }

    public function apiClient(): ApiClient
    {
        return $this->factory->apiClient();
    }

    public function factory(): ClientFactory
    {
        return $this->factory;
    }
}
