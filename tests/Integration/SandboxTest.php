<?php

namespace JustGeeky\LaravelCybersource\Tests\Integration;

use JustGeeky\LaravelCybersource\Facades\Cybersource;
use JustGeeky\LaravelCybersource\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Real calls to apitest.cybersource.com. Skipped unless CYBERSOURCE_INTEGRATION=1
 * and sandbox credentials are present in the environment:
 *
 *   CYBERSOURCE_INTEGRATION=1 CYBERSOURCE_MERCHANT_ID=... CYBERSOURCE_KEY_ID=... \
 *   CYBERSOURCE_SECRET_KEY=... vendor/bin/phpunit --group integration
 */
#[Group('integration')]
class SandboxTest extends TestCase
{
    protected function setUp(): void
    {
        if (! getenv('CYBERSOURCE_INTEGRATION')) {
            $this->markTestSkipped('Set CYBERSOURCE_INTEGRATION=1 to run sandbox tests.');
        }

        parent::setUp();
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cybersource.environment', 'sandbox');
        $app['config']->set('cybersource.merchant_id', getenv('CYBERSOURCE_MERCHANT_ID'));
        $app['config']->set('cybersource.auth.http_signature.key_id', getenv('CYBERSOURCE_KEY_ID'));
        $app['config']->set('cybersource.auth.http_signature.secret_key', getenv('CYBERSOURCE_SECRET_KEY'));
        // Optional: CYBERSOURCE_AUTH_TYPE=jwt CYBERSOURCE_JWT_KEY_TYPE=shared_secret to test JWT auth.
        $app['config']->set('cybersource.auth.type', getenv('CYBERSOURCE_AUTH_TYPE') ?: 'http_signature');
        $app['config']->set('cybersource.auth.jwt.key_type', getenv('CYBERSOURCE_JWT_KEY_TYPE') ?: 'p12');
        $app['config']->set('cybersource.auth.jwt.key_id', getenv('CYBERSOURCE_KEY_ID'));
        $app['config']->set('cybersource.auth.jwt.secret_key', getenv('CYBERSOURCE_SECRET_KEY'));
    }

    #[Test]
    public function authorize_capture_and_refund_a_test_card(): void
    {
        $payments = Cybersource::payments();
        $reference = 'pkg-test-'.uniqid();

        $auth = $payments->authorize([
            'clientReferenceInformation' => ['code' => $reference],
            'paymentInformation' => ['card' => [
                'number' => '4111111111111111',
                'expirationMonth' => '12',
                'expirationYear' => (string) (date('Y') + 3),
            ]],
            'orderInformation' => [
                'amountDetails' => ['totalAmount' => '10.00', 'currency' => 'USD'],
                'billTo' => [
                    'firstName' => 'John', 'lastName' => 'Doe', 'address1' => '1 Market St',
                    'locality' => 'san francisco', 'administrativeArea' => 'CA', 'postalCode' => '94105',
                    'country' => 'US', 'email' => 'test@cybs.com', 'phoneNumber' => '4158880000',
                ],
            ],
        ]);

        $this->assertSame('AUTHORIZED', $auth->status(), json_encode($auth->toArray()));
        $this->assertSame($reference, $auth->reference());

        $amount = ['clientReferenceInformation' => ['code' => $reference], 'orderInformation' => ['amountDetails' => ['totalAmount' => '10.00', 'currency' => 'USD']]];

        $capture = $payments->capture($auth->id(), $amount);
        $this->assertTrue($capture->successful(), json_encode($capture->toArray()));

        $refund = $payments->refund($capture->id(), $amount);
        $this->assertTrue($refund->successful(), json_encode($refund->toArray()));
    }

    #[Test]
    public function it_generates_a_unified_checkout_capture_context(): void
    {
        $jwt = Cybersource::captureContext()->unifiedCheckout([
            'clientVersion' => '0.31',
            'targetOrigins' => ['https://example.com'],
            'allowedCardNetworks' => ['VISA', 'MASTERCARD'],
            'allowedPaymentTypes' => ['PANENTRY'],
            'country' => 'US',
            'locale' => 'en_US',
            'captureMandate' => ['billingType' => 'NONE', 'requestEmail' => false, 'requestPhone' => false, 'requestShipping' => false, 'showAcceptedNetworkIcons' => true],
            'orderInformation' => ['amountDetails' => ['totalAmount' => '10.00', 'currency' => 'USD']],
        ]);

        $this->assertCount(3, explode('.', $jwt), 'Expected a JWT, got: '.$jwt);
    }
}
