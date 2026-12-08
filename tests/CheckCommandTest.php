<?php

namespace Deva7mad\LaravelCybersource\Tests;

use CyberSource\Api\TransactionDetailsApi;
use CyberSource\ApiException;
use Deva7mad\LaravelCybersource\ClientFactory;
use Deva7mad\LaravelCybersource\Facades\Cybersource;
use Deva7mad\LaravelCybersource\Testing\FakeResponse;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use PHPUnit\Framework\Attributes\Test;

class CheckCommandTest extends TestCase
{
    /**
     * Real ClientFactory, except the transaction lookup answers with $status.
     */
    private function authAnswers(int $status, string $body = '{"message":"Not found"}'): void
    {
        $api = Mockery::mock(TransactionDetailsApi::class);
        $api->shouldReceive('getTransaction')->andThrow(new ApiException("[{$status}] Error", $status, [], json_decode($body)));

        $factory = Mockery::mock(ClientFactory::class, [config('cybersource')])->makePartial();
        $factory->shouldReceive('make')->with(TransactionDetailsApi::class)->andReturn($api);

        $this->app->instance(ClientFactory::class, $factory);
    }

    private function runCheck(array $options = []): array
    {
        $code = Artisan::call('cybersource:check', $options);

        return [$code, Artisan::output()];
    }

    #[Test]
    public function everything_passes_in_sandbox_and_the_test_payment_is_reversed(): void
    {
        $this->authAnswers(404);
        Cybersource::fake();

        [$code, $output] = $this->runCheck();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('apitest.cybersource.com', $output);
        $this->assertStringContainsString('accepted (lookup answered 404, as expected)', $output);
        $this->assertStringContainsString('Authorization of 1.00 USD', $output);
        $this->assertStringContainsString('REVERSED', $output);
        $this->assertStringContainsString('All checks passed', $output);

        Cybersource::assertSent('authorize', fn (array $r) => $r['orderInformation']['amountDetails']['totalAmount'] === '1.00'
            && $r['paymentInformation']['card']['number'] === '4111111111111111');
        Cybersource::assertSent('reverse', fn (array $r, $result, ?string $id) => $id !== null && $r['reversalInformation']['amountDetails']['totalAmount'] === '1.00');
    }

    #[Test]
    public function rejected_credentials_fail_with_hints_and_skip_the_payment(): void
    {
        $this->authAnswers(401, '{"response":{"rmsg":"Authentication Failed"}}');
        Cybersource::fake();

        [$code, $output] = $this->runCheck();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('rejected (401: Authentication Failed)', $output);
        $this->assertStringContainsString('Sandbox keys only work with CYBERSOURCE_ENV=sandbox', $output);
        $this->assertStringContainsString('skipped until authentication works', $output);
        Cybersource::assertNothingSent();
    }

    #[Test]
    public function the_payment_never_runs_against_production(): void
    {
        config(['cybersource.environment' => 'production']);
        $this->authAnswers(404);
        Cybersource::fake();

        [$code, $output] = $this->runCheck();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('api.cybersource.com', $output);
        $this->assertStringContainsString('only runs in sandbox, never against production', $output);
        Cybersource::assertNothingSent();
    }

    #[Test]
    public function a_declined_test_payment_fails_with_a_hint(): void
    {
        $this->authAnswers(404);
        Cybersource::fake(['authorize' => FakeResponse::declined('PROCESSOR_DECLINED')]);

        [$code, $output] = $this->runCheck(['--currency' => 'egp']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Authorization of 1.00 EGP', $output);
        $this->assertStringContainsString('DECLINED (PROCESSOR_DECLINED)', $output);
        $this->assertStringContainsString('try --currency=USD', $output);
        Cybersource::assertNotSent('reverse');
    }

    #[Test]
    public function api_errors_on_the_test_payment_show_the_failing_fields(): void
    {
        $this->authAnswers(404);
        Cybersource::fake(['authorize' => FakeResponse::error(400, 'MISSING_FIELD', 'Declined - missing fields', [
            ['field' => 'orderInformation.billTo.locality', 'reason' => 'MISSING_FIELD'],
        ])]);

        [$code, $output] = $this->runCheck();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('400 MISSING_FIELD', $output);
        $this->assertStringContainsString('orderInformation.billTo.locality: MISSING_FIELD', $output);
    }

    #[Test]
    public function skip_payment_only_checks_configuration_and_authentication(): void
    {
        $this->authAnswers(404);
        Cybersource::fake();

        [$code, $output] = $this->runCheck(['--skip-payment' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('skipped (--skip-payment)', $output);
        Cybersource::assertNothingSent();
    }

    #[Test]
    public function missing_configuration_is_reported_without_calling_cybersource(): void
    {
        config(['cybersource.merchant_id' => null, 'cybersource.auth.http_signature.secret_key' => null]);
        $this->authAnswers(404);

        [$code, $output] = $this->runCheck();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('CYBERSOURCE_MERCHANT_ID is not set', $output);
        $this->assertStringContainsString('CYBERSOURCE_SECRET_KEY is not set', $output);
        $this->assertStringNotContainsString('Signed request', $output, 'no network call when the config is incomplete');
    }

    #[Test]
    public function secrets_are_never_printed(): void
    {
        $this->authAnswers(404);
        Cybersource::fake();

        [, $output] = $this->runCheck(['--skip-payment' => true]);

        $this->assertStringNotContainsString(config('cybersource.auth.http_signature.secret_key'), $output);
        $this->assertStringNotContainsString('08c94330-f618-42a3-b09d-e1e43be5efda', $output);
        $this->assertStringContainsString('08c9••••efda', $output);
        $this->assertStringContainsString('set (24 characters)', $output);
    }

    #[Test]
    public function partial_secure_acceptance_and_keyless_webhooks_are_flagged(): void
    {
        config([
            'cybersource.secure_acceptance.secret_key' => null,
            'cybersource.webhooks.enabled' => true,
            'cybersource.webhooks.keys' => [],
        ]);
        $this->authAnswers(404);

        [$code, $output] = $this->runCheck(['--skip-payment' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('partly configured', $output);
        $this->assertStringContainsString('every notification will be rejected', $output);
    }
}
