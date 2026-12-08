<?php

namespace Deva7mad\LaravelCybersource\Tokens;

use CyberSource\Model\CreatePaymentRequest;
use Deva7mad\LaravelCybersource\Support\Model;

/**
 * Adds the saved-card fields to a payment request, including the "stored credential"
 * flags card networks require when a card is kept on file. Pass the result to
 * payments()->sale() or authorize().
 *
 *   // First payment: charge and save the card (customer present, consent given)
 *   $result = Cybersource::payments()->sale(StoredCredentials::save($request));
 *   $result->customerId(); $result->paymentInstrumentId(); $result->networkTransactionId();
 *
 *   // The customer pays again with the saved card
 *   Cybersource::payments()->sale(StoredCredentials::customerInitiated($customerId, $request));
 *
 *   // You charge it without the customer (subscriptions, delayed charges)
 *   Cybersource::payments()->sale(StoredCredentials::merchantInitiated(
 *       $customerId, $request, StoredCredentials::RECURRING_FIXED, $first->networkTransactionId()
 *   ));
 */
final class StoredCredentials
{
    // processingInformation.authorizationOptions.initiator.merchantInitiatedTransaction.reason
    public const RESUBMISSION = '1';

    public const DELAYED_CHARGE = '2';

    public const REAUTHORIZATION_SPLIT_SHIPMENT = '3';

    public const NO_SHOW = '4';

    public const INCREMENTAL_AUTHORIZATION = '5';

    public const PARTIAL_SHIPMENT = '6';

    public const RECURRING_FIXED = '7';

    public const RECURRING_VARIABLE = '8';

    public const INSTALLMENT = '9';

    public const UNSCHEDULED = '10';

    /**
     * Charge (or authorize) and save the card in the same request. Creates a customer token
     * and a payment instrument token, or, when you pass an existing customer id, adds the
     * card to that customer. Only do this with the cardholder's consent to store the card.
     *
     * @param  array<string, mixed>|CreatePaymentRequest  $request  a normal payment request with card or transient token
     * @return array<string, mixed>
     */
    public static function save(array|CreatePaymentRequest $request, ?string $customerId = null): array
    {
        $request = Model::toArray($request);

        $actions = (array) ($request['processingInformation']['actionList'] ?? []);
        $request['processingInformation']['actionList'] = array_values(array_unique([...$actions, 'TOKEN_CREATE']));

        if ($customerId !== null) {
            $request['paymentInformation']['customer']['id'] = $customerId;
            $request['processingInformation']['actionTokenTypes'] = ['paymentInstrument'];
        } else {
            $request['processingInformation']['actionTokenTypes'] = ['customer', 'paymentInstrument'];
        }

        // A customer-initiated payment that puts the card on file.
        $request['processingInformation']['authorizationOptions']['initiator']['type'] = 'customer';
        $request['processingInformation']['authorizationOptions']['initiator']['credentialStoredOnFile'] = true;

        return $request;
    }

    /**
     * The customer is present and pays with a card they saved earlier. Without a payment
     * instrument id, the customer's default card is charged.
     *
     * @param  array<string, mixed>|CreatePaymentRequest  $request  amount, currency, reference… (no card details needed)
     * @return array<string, mixed>
     */
    public static function customerInitiated(string $customerId, array|CreatePaymentRequest $request, ?string $paymentInstrumentId = null): array
    {
        $request = self::withSavedCard(Model::toArray($request), $customerId, $paymentInstrumentId);

        $request['processingInformation']['authorizationOptions']['initiator']['type'] = 'customer';
        $request['processingInformation']['authorizationOptions']['initiator']['storedCredentialUsed'] = true;

        return $request;
    }

    /**
     * You charge a saved card without the customer present: subscriptions, installments,
     * delayed or no-show charges.
     *
     * @param  string  $reason  one of this class's reason constants, e.g. RECURRING_FIXED or UNSCHEDULED
     * @param  string  $previousTransactionId  the networkTransactionId() of the first, customer-initiated payment
     * @param  array<string, mixed>|CreatePaymentRequest  $request
     * @return array<string, mixed>
     */
    public static function merchantInitiated(string $customerId, array|CreatePaymentRequest $request, string $reason, string $previousTransactionId, ?string $paymentInstrumentId = null): array
    {
        $request = self::withSavedCard(Model::toArray($request), $customerId, $paymentInstrumentId);

        $initiator = &$request['processingInformation']['authorizationOptions']['initiator'];
        $initiator['type'] = 'merchant';
        $initiator['storedCredentialUsed'] = true;
        $initiator['merchantInitiatedTransaction']['reason'] = $reason;
        $initiator['merchantInitiatedTransaction']['previousTransactionId'] = $previousTransactionId;

        return $request;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private static function withSavedCard(array $request, string $customerId, ?string $paymentInstrumentId): array
    {
        $request['paymentInformation']['customer']['id'] = $customerId;

        if ($paymentInstrumentId !== null) {
            $request['paymentInformation']['paymentInstrument']['id'] = $paymentInstrumentId;
        }

        return $request;
    }
}
