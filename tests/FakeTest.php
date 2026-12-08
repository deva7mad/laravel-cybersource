<?php

namespace JustGeeky\LaravelCybersource\Tests;

use CyberSource\Api\PaymentsApi;
use CyberSource\Model\CreatePaymentRequest;
use JustGeeky\LaravelCybersource\Cybersource as CybersourceService;
use JustGeeky\LaravelCybersource\Exceptions\ApiRequestException;
use JustGeeky\LaravelCybersource\Facades\Cybersource;
use JustGeeky\LaravelCybersource\PaymentResult;
use JustGeeky\LaravelCybersource\Support\Model;
use JustGeeky\LaravelCybersource\Testing\CybersourceFake;
use JustGeeky\LaravelCybersource\Testing\FakeResponse;
use LogicException;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

class FakeTest extends TestCase
{
    private function order(string $amount = '49.99'): array
    {
        return [
            'clientReferenceInformation' => ['code' => 'ORDER-1001'],
            'tokenInformation' => ['transientTokenJwt' => 'eyJ.transient'],
            'orderInformation' => ['amountDetails' => ['totalAmount' => $amount, 'currency' => 'USD']],
        ];
    }

    #[Test]
    public function everything_is_approved_by_default_without_credentials(): void
    {
        config(['cybersource.merchant_id' => null]); // no credentials needed
        Cybersource::fake();

        $sale = Cybersource::payments()->sale($this->order());

        $this->assertInstanceOf(PaymentResult::class, $sale);
        $this->assertTrue($sale->successful());
        $this->assertSame('AUTHORIZED', $sale->status());
        $this->assertSame('ORDER-1001', $sale->reference());
        $this->assertSame('49.99', $sale->get('orderInformation.amountDetails.authorizedAmount'));
        $this->assertMatchesRegularExpression('/^7\d{21}$/', $sale->id());
        $this->assertSame(201, $sale->statusCode());
    }

    #[Test]
    public function each_operation_gets_a_realistic_default_status(): void
    {
        Cybersource::fake();
        $p = Cybersource::payments();
        $amount = ['orderInformation' => ['amountDetails' => ['totalAmount' => '10.00', 'currency' => 'USD']]];

        $this->assertSame('AUTHORIZED', $p->authorize($this->order())->status());
        $this->assertSame('PENDING', $p->capture('auth-id', $amount)->status());
        $this->assertSame('PENDING', $p->refund('capture-id', $amount)->status());
        $this->assertSame('PENDING', $p->refundPayment('sale-id', $amount)->status());
        $this->assertSame('REVERSED', $p->reverse('auth-id', ['reversalInformation' => ['amountDetails' => ['totalAmount' => '10.00']]])->status());
        $this->assertSame('VOIDED', $p->void('capture-id')->status());
        $this->assertSame('10.00', $p->capture('auth-id', $amount)->get('orderInformation.amountDetails.totalAmount'));
    }

    #[Test]
    public function the_fake_is_what_dependency_injection_gets_too(): void
    {
        $fake = Cybersource::fake();

        $this->assertSame($fake, $this->app->make(CybersourceService::class));
        $this->assertSame($fake, $this->app->make('cybersource'));
    }

    #[Test]
    public function declines_reviews_and_custom_statuses(): void
    {
        Cybersource::fake([
            'sale' => FakeResponse::declined('INSUFFICIENT_FUND'),
            'authorize' => FakeResponse::review(),
            'capture' => FakeResponse::status('TRANSMITTED'),
        ]);

        $sale = Cybersource::payments()->sale($this->order());
        $this->assertTrue($sale->declined());
        $this->assertSame('INSUFFICIENT_FUND', $sale->reason());
        $this->assertSame('Decline - insufficient fund.', $sale->message());

        $this->assertTrue(Cybersource::payments()->authorize($this->order())->requiresReview());
        $this->assertSame('TRANSMITTED', Cybersource::payments()->capture('x', [])->status());
    }

    #[Test]
    public function errors_throw_api_request_exceptions(): void
    {
        Cybersource::fake(['sale' => FakeResponse::error(400, 'MISSING_FIELD', 'Declined - The request is missing one or more fields', [
            ['field' => 'orderInformation.billTo.country', 'reason' => 'MISSING_FIELD'],
        ])]);

        try {
            Cybersource::payments()->sale($this->order());
            $this->fail('Expected ApiRequestException');
        } catch (ApiRequestException $e) {
            $this->assertSame(400, $e->statusCode());
            $this->assertSame('MISSING_FIELD', $e->reason());
            $this->assertSame('orderInformation.billTo.country', $e->details()[0]['field']);
        }

        Cybersource::assertSent('sale'); // failed calls are still recorded
    }

    #[Test]
    public function arrays_closures_results_and_exceptions_are_accepted(): void
    {
        $own = new PaymentResult(['id' => 'mine', 'status' => 'AUTHORIZED']);

        Cybersource::fake([
            'authorize' => ['processorInformation' => ['approvalCode' => '831000']],
            'sale' => fn (array $request) => $request['orderInformation']['amountDetails']['totalAmount'] > 100
                ? FakeResponse::review()
                : FakeResponse::approved(),
            'capture' => $own,
            'void' => new RuntimeException('network down'),
        ]);

        $this->assertSame('831000', Cybersource::payments()->authorize($this->order())->get('processorInformation.approvalCode'));
        $this->assertTrue(Cybersource::payments()->sale($this->order('20.00'))->successful());
        $this->assertTrue(Cybersource::payments()->sale($this->order('500.00'))->requiresReview());
        $this->assertSame($own, Cybersource::payments()->capture('x', []));

        $this->expectException(RuntimeException::class);
        Cybersource::payments()->void('x');
    }

    #[Test]
    public function a_wildcard_applies_to_every_operation(): void
    {
        Cybersource::fake(['*' => FakeResponse::declined('PROCESSOR_DECLINED'), 'capture' => FakeResponse::approved()]);

        $this->assertTrue(Cybersource::payments()->sale($this->order())->declined());
        $this->assertTrue(Cybersource::payments()->capture('x', [])->successful());
    }

    #[Test]
    public function calling_fake_again_adds_responses_to_the_same_fake(): void
    {
        $first = Cybersource::fake(['sale' => FakeResponse::declined()]);
        Cybersource::payments()->sale($this->order());

        $second = Cybersource::fake(['sale' => FakeResponse::approved()]);

        $this->assertSame($first, $second);
        $this->assertTrue(Cybersource::payments()->sale($this->order())->successful());
        Cybersource::assertSentCount(2, 'sale');
    }

    #[Test]
    public function unknown_operations_are_rejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unknown Cybersource operation [charge]');

        Cybersource::fake(['charge' => FakeResponse::approved()]);
    }

    #[Test]
    public function requests_are_recorded_as_they_would_be_sent(): void
    {
        Cybersource::fake();

        Cybersource::payments()->sale($this->order());
        Cybersource::payments()->authorize($this->order());
        Cybersource::payments()->create(Model::make($this->order(), CreatePaymentRequest::class));
        Cybersource::payments()->capture('7000000000000000000001', ['orderInformation' => ['amountDetails' => ['totalAmount' => '49.99']]]);

        Cybersource::assertSent('sale', fn (array $request) => $request['processingInformation']['capture'] === true
            && $request['orderInformation']['amountDetails']['totalAmount'] === '49.99');
        Cybersource::assertSent('authorize', fn (array $request) => $request['processingInformation']['capture'] === false);
        Cybersource::assertSent('create', fn (array $request) => $request['clientReferenceInformation']['code'] === 'ORDER-1001');
        Cybersource::assertSent('capture', fn (array $request, PaymentResult $result, ?string $id) => $id === '7000000000000000000001' && $result->successful());
        Cybersource::assertNotSent('refund');
        Cybersource::assertSentCount(4);
        Cybersource::assertSentCount(1, 'sale');
        $this->assertCount(1, Cybersource::recorded('capture'));
    }

    #[Test]
    public function failed_assertions_explain_themselves(): void
    {
        Cybersource::fake();
        Cybersource::payments()->sale($this->order());

        $this->assertAssertionFails(fn () => Cybersource::assertSent('refund'), 'Expected Cybersource [refund] to be called');
        $this->assertAssertionFails(fn () => Cybersource::assertSent('sale', fn ($r) => false), 'no call matched');
        $this->assertAssertionFails(fn () => Cybersource::assertNotSent('sale'), 'Unexpected Cybersource [sale] call');
        $this->assertAssertionFails(fn () => Cybersource::assertSentCount(3), 'Expected 3 Cybersource call(s), got 1');
        $this->assertAssertionFails(fn () => Cybersource::assertNothingSent(), 'got: sale');
    }

    #[Test]
    public function nothing_sent_passes_on_a_fresh_fake(): void
    {
        Cybersource::fake();
        Cybersource::assertNothingSent();
    }

    #[Test]
    public function capture_contexts_are_faked(): void
    {
        Cybersource::fake();

        $jwt = Cybersource::captureContext()->unifiedCheckout(['targetOrigins' => ['https://shop.test'], 'country' => 'US']);

        $this->assertCount(3, explode('.', $jwt));
        $payload = Cybersource::captureContext()->parse($jwt);
        $this->assertTrue($payload['fake']);
        $this->assertSame(['https://shop.test'], $payload['ctx'][0]['data']['targetOrigins']);
        Cybersource::assertSent('unifiedCheckout', fn (array $request) => $request['country'] === 'US');

        Cybersource::fake(['microform' => 'my.fixed.jwt']);
        $this->assertSame('my.fixed.jwt', Cybersource::captureContext()->microform([]));
    }

    #[Test]
    public function unfaked_sdk_calls_fail_loudly(): void
    {
        Cybersource::fake();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('would call CyberSource for real');

        Cybersource::api(PaymentsApi::class);
    }

    #[Test]
    public function secure_acceptance_still_works_while_faked(): void
    {
        Cybersource::fake();

        $fields = Cybersource::secureAcceptance()->fields([
            'transaction_type' => 'sale', 'reference_number' => 'ORDER-1', 'amount' => '1.00', 'currency' => 'USD',
        ]);

        $this->assertTrue(Cybersource::secureAcceptance()->verify($fields));
        Cybersource::assertNothingSent();
    }

    #[Test]
    public function a_fresh_app_is_not_faked(): void
    {
        $this->assertNotInstanceOf(CybersourceFake::class, $this->app->make(CybersourceService::class));
    }

    private function assertAssertionFails(callable $assertion, string $message): void
    {
        try {
            $assertion();
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail('Expected the assertion to fail.');
    }
}
