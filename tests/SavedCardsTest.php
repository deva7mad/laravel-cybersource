<?php

namespace Deva7mad\LaravelCybersource\Tests;

use CyberSource\Api\CustomerApi;
use CyberSource\Api\CustomerPaymentInstrumentApi;
use CyberSource\Api\PaymentsApi;
use CyberSource\ApiException;
use CyberSource\Model\CreatePaymentRequest;
use CyberSource\Model\PatchCustomerPaymentInstrumentRequest;
use CyberSource\Model\PaymentInstrumentList1;
use CyberSource\Model\PostCustomerRequest;
use CyberSource\Model\PtsV2PaymentsPost201Response;
use Deva7mad\LaravelCybersource\ClientFactory;
use Deva7mad\LaravelCybersource\Exceptions\ApiRequestException;
use Deva7mad\LaravelCybersource\Facades\Cybersource;
use Deva7mad\LaravelCybersource\Payments;
use Deva7mad\LaravelCybersource\Support\Model;
use Deva7mad\LaravelCybersource\Testing\FakeResponse;
use Deva7mad\LaravelCybersource\Tokens;
use Deva7mad\LaravelCybersource\Tokens\SavedCard;
use Deva7mad\LaravelCybersource\Tokens\StoredCredentials;
use Mockery;
use PHPUnit\Framework\Attributes\Test;

class SavedCardsTest extends TestCase
{
    private function order(): array
    {
        return [
            'clientReferenceInformation' => ['code' => 'ORDER-1'],
            'paymentInformation' => ['card' => ['number' => '5555555555554444', 'expirationMonth' => '08', 'expirationYear' => '2030']],
            'orderInformation' => ['amountDetails' => ['totalAmount' => '25.00', 'currency' => 'USD']],
        ];
    }

    private function initiator(array $request): array
    {
        return $request['processingInformation']['authorizationOptions']['initiator'];
    }

    // ---- StoredCredentials request builders ---------------------------------------------------

    #[Test]
    public function save_asks_for_customer_and_card_tokens_and_flags_the_card_on_file(): void
    {
        $request = StoredCredentials::save($this->order());

        $this->assertSame(['TOKEN_CREATE'], $request['processingInformation']['actionList']);
        $this->assertSame(['customer', 'paymentInstrument'], $request['processingInformation']['actionTokenTypes']);
        $this->assertSame(['type' => 'customer', 'credentialStoredOnFile' => true], $this->initiator($request));
        $this->assertSame('5555555555554444', $request['paymentInformation']['card']['number'], 'the original request is kept');
    }

    #[Test]
    public function save_for_an_existing_customer_only_adds_a_card(): void
    {
        $request = StoredCredentials::save($this->order() + ['processingInformation' => ['actionList' => ['DECISION_SKIP']]], 'CUST-1');

        $this->assertSame('CUST-1', $request['paymentInformation']['customer']['id']);
        $this->assertSame(['paymentInstrument'], $request['processingInformation']['actionTokenTypes']);
        $this->assertSame(['DECISION_SKIP', 'TOKEN_CREATE'], $request['processingInformation']['actionList'], 'existing actions are kept');
    }

    #[Test]
    public function customer_initiated_charges_use_the_stored_credential(): void
    {
        $request = StoredCredentials::customerInitiated('CUST-1', ['orderInformation' => ['amountDetails' => ['totalAmount' => '9.99', 'currency' => 'USD']]], 'PI-2');

        $this->assertSame('CUST-1', $request['paymentInformation']['customer']['id']);
        $this->assertSame('PI-2', $request['paymentInformation']['paymentInstrument']['id']);
        $this->assertSame(['type' => 'customer', 'storedCredentialUsed' => true], $this->initiator($request));

        $default = StoredCredentials::customerInitiated('CUST-1', []);
        $this->assertArrayNotHasKey('paymentInstrument', $default['paymentInformation'], 'no id charges the default card');
    }

    #[Test]
    public function merchant_initiated_charges_carry_reason_and_previous_transaction(): void
    {
        $request = StoredCredentials::merchantInitiated('CUST-1', [], StoredCredentials::RECURRING_FIXED, '016153570198200');

        $this->assertSame([
            'type' => 'merchant',
            'storedCredentialUsed' => true,
            'merchantInitiatedTransaction' => ['reason' => '7', 'previousTransactionId' => '016153570198200'],
        ], $this->initiator($request));
        $this->assertSame('10', StoredCredentials::UNSCHEDULED);
    }

    #[Test]
    public function builders_produce_valid_sdk_requests(): void
    {
        foreach ([
            StoredCredentials::save($this->order()),
            StoredCredentials::customerInitiated('C', $this->order(), 'P'),
            StoredCredentials::merchantInitiated('C', $this->order(), StoredCredentials::UNSCHEDULED, '123'),
        ] as $request) {
            $roundTrip = Model::toArray(Model::make($request, CreatePaymentRequest::class));
            // Every field we set must survive the SDK model (the SDK only adds its own defaults,
            // such as capture=false); a dropped field would never reach CyberSource.
            $this->assertEquals($roundTrip, array_replace_recursive($roundTrip, $request), 'a field was dropped by the SDK model');
        }

        $this->assertSame(StoredCredentials::save($this->order()), StoredCredentials::save(Model::make($this->order(), CreatePaymentRequest::class)));
    }

    #[Test]
    public function payment_results_expose_the_saved_tokens(): void
    {
        $api = Mockery::mock(PaymentsApi::class);
        $api->shouldReceive('createPayment')->once()
            ->with(Mockery::on(fn (CreatePaymentRequest $r) => $r->getProcessingInformation()->getActionList() === ['TOKEN_CREATE']
                && $r->getProcessingInformation()->getAuthorizationOptions()->getInitiator()->getCredentialStoredOnFile() === true))
            ->andReturn([Model::make([
                'id' => '1', 'status' => 'AUTHORIZED',
                'processorInformation' => ['networkTransactionId' => '016153570198200'],
                'tokenInformation' => ['customer' => ['id' => 'CUST-9'], 'paymentInstrument' => ['id' => 'PI-9'], 'instrumentIdentifier' => ['id' => 'II-9']],
            ], PtsV2PaymentsPost201Response::class), 201, []]);

        $factory = Mockery::mock(ClientFactory::class);
        $factory->shouldReceive('make')->with(PaymentsApi::class)->andReturn($api);

        $result = (new Payments($factory))->sale(StoredCredentials::save($this->order()));

        $this->assertSame('CUST-9', $result->customerId());
        $this->assertSame('PI-9', $result->paymentInstrumentId());
        $this->assertSame('II-9', $result->instrumentIdentifierId());
        $this->assertSame('016153570198200', $result->networkTransactionId());
    }

    // ---- Tokens service (real, against mocked SDK APIs) ----------------------------------------

    private function tokens(array $apis, ?string $profileId = null): Tokens
    {
        $factory = Mockery::mock(ClientFactory::class);
        foreach ($apis as $class => $api) {
            $factory->shouldReceive('make')->with($class)->andReturn($api);
        }

        return new Tokens($factory, $profileId);
    }

    #[Test]
    public function it_lists_cards_as_saved_card_objects(): void
    {
        $list = Model::make(['_embedded' => ['paymentInstruments' => [
            ['id' => 'PI-1', 'default' => true, 'card' => ['type' => '001', 'expirationMonth' => '12', 'expirationYear' => '2031'],
                '_embedded' => ['instrumentIdentifier' => ['id' => 'II-1', 'card' => ['number' => '411111XXXXXX1111']]]],
            ['id' => 'PI-2', 'default' => false, 'card' => ['type' => '002', 'expirationMonth' => '01', 'expirationYear' => '2020']],
        ]]], PaymentInstrumentList1::class);

        $api = Mockery::mock(CustomerPaymentInstrumentApi::class);
        $api->shouldReceive('getCustomerPaymentInstrumentsList')->once()->with('CUST-1', 'TMS-PROFILE', 0, 20)->andReturn([$list, 200, []]);

        $cards = $this->tokens([CustomerPaymentInstrumentApi::class => $api], 'TMS-PROFILE')->cards('CUST-1');

        $this->assertCount(2, $cards);
        $this->assertContainsOnlyInstancesOf(SavedCard::class, $cards);
        $this->assertSame('PI-1', $cards[0]->id());
        $this->assertTrue($cards[0]->isDefault());
        $this->assertSame('Visa', $cards[0]->brand());
        $this->assertSame('1111', $cards[0]->last4());
        $this->assertSame('II-1', $cards[0]->instrumentIdentifierId());
        $this->assertFalse($cards[0]->expired(new \DateTimeImmutable('2026-12-08')));
        $this->assertSame('Mastercard', $cards[1]->brand());
        $this->assertNull($cards[1]->last4());
        $this->assertTrue($cards[1]->expired(new \DateTimeImmutable('2026-12-08')));
    }

    #[Test]
    public function it_creates_customers_and_manages_cards(): void
    {
        $customers = Mockery::mock(CustomerApi::class);
        $customers->shouldReceive('postCustomer')->once()
            ->with(Mockery::on(fn (PostCustomerRequest $r) => $r->getBuyerInformation()->getMerchantCustomerID() === 'user-42'), null)
            ->andReturn([Model::make(['id' => 'CUST-NEW'], PostCustomerRequest::class), 201, []]);
        $customers->shouldReceive('deleteCustomer')->once()->with('CUST-NEW', null)->andReturn([null, 204, []]);

        $cards = Mockery::mock(CustomerPaymentInstrumentApi::class);
        $cards->shouldReceive('patchCustomersPaymentInstrument')->once()
            ->with('CUST-NEW', 'PI-2', Mockery::on(fn (PatchCustomerPaymentInstrumentRequest $r) => $r->getDefault() === true), null)
            ->andReturn([Model::make(['id' => 'PI-2', 'default' => true], PatchCustomerPaymentInstrumentRequest::class), 200, []]);
        $cards->shouldReceive('deleteCustomerPaymentInstrument')->once()->with('CUST-NEW', 'PI-1', null)->andReturn([null, 204, []]);

        $tokens = $this->tokens([CustomerApi::class => $customers, CustomerPaymentInstrumentApi::class => $cards]);

        $this->assertSame('CUST-NEW', $tokens->createCustomer(['buyerInformation' => ['merchantCustomerID' => 'user-42']])['id']);
        $this->assertTrue($tokens->makeDefault('CUST-NEW', 'PI-2')->isDefault());
        $tokens->deleteCard('CUST-NEW', 'PI-1');
        $tokens->deleteCustomer('CUST-NEW');
    }

    #[Test]
    public function token_api_errors_are_wrapped(): void
    {
        $api = Mockery::mock(CustomerApi::class);
        $api->shouldReceive('getCustomer')->andThrow(new ApiException('[404] Error', 404, [], json_decode('{"errors":[{"type":"notFound"}],"message":"Token not found"}')));

        $this->expectException(ApiRequestException::class);
        $this->tokens([CustomerApi::class => $api])->customer('nope');
    }

    #[Test]
    public function the_tms_profile_comes_from_config(): void
    {
        $this->assertNull($this->app->make(ClientFactory::class)->tokenProfileId());
        $this->assertSame('P-1', (new ClientFactory(['tokens' => ['profile_id' => 'P-1']]))->tokenProfileId());
        $this->assertInstanceOf(Tokens::class, Cybersource::tokens());
    }

    // ---- Fake -----------------------------------------------------------------------------------

    #[Test]
    public function the_fake_saves_lists_charges_and_deletes_cards(): void
    {
        Cybersource::fake();

        $first = Cybersource::payments()->sale(StoredCredentials::save($this->order()));
        $customerId = $first->customerId();

        $this->assertNotNull($customerId);
        $this->assertNotNull($first->paymentInstrumentId());
        $this->assertMatchesRegularExpression('/^\d{15}$/', $first->networkTransactionId());

        $cards = Cybersource::tokens()->cards($customerId);
        $this->assertCount(1, $cards);
        $this->assertSame($first->paymentInstrumentId(), $cards[0]->id());
        $this->assertSame('4444', $cards[0]->last4());
        $this->assertSame('Mastercard', $cards[0]->brand());
        $this->assertTrue($cards[0]->isDefault());

        // A second card for the same customer, then make it the default.
        $second = Cybersource::payments()->sale(StoredCredentials::save(array_replace_recursive($this->order(), ['paymentInformation' => ['card' => ['number' => '4111111111111111']]]), $customerId));
        $this->assertSame($customerId, $second->customerId());
        $this->assertFalse(Cybersource::tokens()->card($customerId, $second->paymentInstrumentId())->isDefault());
        Cybersource::tokens()->makeDefault($customerId, $second->paymentInstrumentId());
        $this->assertTrue(Cybersource::tokens()->card($customerId, $second->paymentInstrumentId())->isDefault());
        $this->assertFalse(Cybersource::tokens()->card($customerId, $first->paymentInstrumentId())->isDefault());

        // Charge the saved card later.
        $again = Cybersource::payments()->sale(StoredCredentials::merchantInitiated($customerId, $this->order(), StoredCredentials::UNSCHEDULED, $first->networkTransactionId()));
        $this->assertTrue($again->successful());
        $this->assertNull($again->customerId(), 'charging a saved card creates no new tokens');

        Cybersource::tokens()->deleteCard($customerId, $first->paymentInstrumentId());
        $this->assertCount(1, Cybersource::tokens()->cards($customerId));

        Cybersource::assertSent('sale', fn (array $r) => ($r['processingInformation']['authorizationOptions']['initiator']['type'] ?? null) === 'merchant');
        Cybersource::assertSent('deleteCard', fn (array $r, $result, ?string $id) => $id === $first->paymentInstrumentId());
        Cybersource::assertSentCount(3, 'sale');
    }

    #[Test]
    public function the_fake_does_not_save_cards_on_declines(): void
    {
        Cybersource::fake(['sale' => FakeResponse::declined('INSUFFICIENT_FUND')]);

        $result = Cybersource::payments()->sale(StoredCredentials::save($this->order()));

        $this->assertTrue($result->declined());
        $this->assertNull($result->customerId());
    }

    #[Test]
    public function the_fake_answers_404_for_unknown_tokens_and_accepts_canned_errors(): void
    {
        Cybersource::fake(['createCustomer' => FakeResponse::error(400, 'INVALID_DATA')]);

        try {
            Cybersource::tokens()->cards('NOPE');
            $this->fail('Expected 404');
        } catch (ApiRequestException $e) {
            $this->assertSame(404, $e->statusCode());
            $this->assertSame('NOT_FOUND', $e->reason());
        }

        $this->expectException(ApiRequestException::class);
        Cybersource::tokens()->createCustomer(['buyerInformation' => ['email' => 'a@b.test']]);
    }

    #[Test]
    public function the_fake_manages_customers_created_directly(): void
    {
        Cybersource::fake();

        $customer = Cybersource::tokens()->createCustomer(['buyerInformation' => ['merchantCustomerID' => 'user-1']]);
        $this->assertSame('user-1', Cybersource::tokens()->customer($customer['id'])['buyerInformation']['merchantCustomerID']);

        Cybersource::tokens()->updateCustomer($customer['id'], ['buyerInformation' => ['email' => 'new@shop.test']]);
        $this->assertSame('new@shop.test', Cybersource::tokens()->customer($customer['id'])['buyerInformation']['email']);
        $this->assertSame([], Cybersource::tokens()->cards($customer['id']));

        Cybersource::tokens()->deleteCustomer($customer['id']);
        $this->expectException(ApiRequestException::class);
        Cybersource::tokens()->customer($customer['id']);
    }
}
