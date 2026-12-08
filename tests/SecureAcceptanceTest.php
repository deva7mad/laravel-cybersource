<?php

namespace JustGeeky\LaravelCybersource\Tests;

use Illuminate\Support\Facades\Route;
use JustGeeky\LaravelCybersource\Exceptions\ConfigurationException;
use JustGeeky\LaravelCybersource\Exceptions\ExpiredReplyException;
use JustGeeky\LaravelCybersource\Exceptions\InvalidSignatureException;
use JustGeeky\LaravelCybersource\Facades\Cybersource;
use JustGeeky\LaravelCybersource\SecureAcceptance\SecureAcceptance;
use JustGeeky\LaravelCybersource\SecureAcceptance\VerifySignature;
use PHPUnit\Framework\Attributes\Test;

class SecureAcceptanceTest extends TestCase
{
    private function sa(): SecureAcceptance
    {
        return Cybersource::secureAcceptance();
    }

    private function params(): array
    {
        return [
            'transaction_type' => 'sale',
            'reference_number' => 'ORDER-1001',
            'amount' => '49.99',
            'currency' => 'USD',
            'bill_to_email' => 'jane@example.com',
        ];
    }

    /** Simulates the signed POST CyberSource sends back to the receipt URL. */
    private function reply(array $overrides = []): array
    {
        $fields = array_merge([
            'decision' => 'ACCEPT',
            'reason_code' => '100',
            'transaction_id' => '7000000000000000000000',
            'req_reference_number' => 'ORDER-1001',
            'req_amount' => '49.99',
            'req_currency' => 'USD',
            'auth_amount' => '49.99',
            'signed_date_time' => '2026-12-07T10:00:00Z',
        ], $overrides);
        $fields['signed_field_names'] = implode(',', array_merge(array_keys($fields), ['signed_field_names']));
        $fields['signature'] = base64_encode(hash_hmac('sha256', collect(explode(',', $fields['signed_field_names']))
            ->map(fn ($n) => $n.'='.$fields[$n])->implode(','), 'sa-secret-key', true));

        return $fields;
    }

    #[Test]
    public function it_signs_every_field_including_the_amount(): void
    {
        $fields = $this->sa()->fields($this->params());

        $this->assertSame('ACCESS-1', $fields['access_key']);
        $this->assertSame('PROFILE-1', $fields['profile_id']);
        $this->assertSame('', $fields['unsigned_field_names']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $fields['signed_date_time']);

        $signed = explode(',', $fields['signed_field_names']);
        foreach (array_keys($this->params()) as $name) {
            $this->assertContains($name, $signed);
        }
        $this->assertContains('signed_field_names', $signed);
        $this->assertNotContains('signature', $signed);

        $expected = base64_encode(hash_hmac('sha256', collect($signed)->map(fn ($n) => $n.'='.$fields[$n])->implode(','), 'sa-secret-key', true));
        $this->assertSame($expected, $fields['signature']);
        $this->assertTrue($this->sa()->verify($fields));
    }

    #[Test]
    public function tampering_with_the_amount_breaks_the_signature(): void
    {
        $fields = $this->sa()->fields($this->params());
        $fields['amount'] = '0.01';

        $this->assertFalse($this->sa()->verify($fields));
    }

    #[Test]
    public function caller_cannot_override_signature_fields(): void
    {
        $fields = $this->sa()->fields($this->params() + ['signature' => 'x', 'signed_field_names' => 'amount']);

        $this->assertNotSame('x', $fields['signature']);
        $this->assertStringContainsString('reference_number', $fields['signed_field_names']);
    }

    #[Test]
    public function unsigned_fields_are_listed_but_not_signed(): void
    {
        $fields = $this->sa()->fields($this->params() + ['card_type' => '001'], ['card_type', 'card_number']);

        $this->assertSame('card_type,card_number', $fields['unsigned_field_names']);
        $this->assertSame('001', $fields['card_type']);
        $this->assertStringNotContainsString('card_type', $fields['signed_field_names']);

        $fields['card_type'] = '002';
        $this->assertTrue($this->sa()->verify($fields));
    }

    #[Test]
    public function it_requires_the_core_fields(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('amount');

        $params = $this->params();
        unset($params['amount']);
        $this->sa()->fields($params);
    }

    #[Test]
    public function it_requires_credentials(): void
    {
        $this->expectException(ConfigurationException::class);

        (new SecureAcceptance(null, null, null, SecureAcceptance::ENDPOINTS['sandbox']))->fields($this->params());
    }

    #[Test]
    public function it_picks_the_endpoint_from_the_environment(): void
    {
        $this->assertSame(SecureAcceptance::ENDPOINTS['sandbox'], $this->sa()->endpoint());
        $this->assertSame(SecureAcceptance::ENDPOINTS['production'], SecureAcceptance::fromConfig(['environment' => 'production'])->endpoint());
        $this->assertSame('https://example.test/pay', SecureAcceptance::fromConfig(['secure_acceptance' => ['endpoint' => 'https://example.test/pay']])->endpoint());
    }

    #[Test]
    public function redirect_renders_an_auto_submitting_form(): void
    {
        $html = $this->sa()->redirect($this->params())->getContent();

        $this->assertStringContainsString('action="https://testsecureacceptance.cybersource.com/pay"', $html);
        $this->assertStringContainsString('name="amount" value="49.99"', $html);
        $this->assertStringContainsString('name="signature"', $html);
        $this->assertStringContainsString('.submit()', $html);
    }

    #[Test]
    public function redirect_escapes_values(): void
    {
        $html = $this->sa()->redirect($this->params() + ['bill_to_forename' => '"><script>alert(1)</script>'])->getContent();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    #[Test]
    public function it_verifies_and_reads_a_reply(): void
    {
        $response = $this->sa()->response($this->reply());

        $this->assertTrue($response->accepted());
        $this->assertSame('ORDER-1001', $response->referenceNumber());
        $this->assertSame('49.99', $response->amount());
        $this->assertSame('USD', $response->currency());
        $this->assertSame('7000000000000000000000', $response->transactionId());
    }

    #[Test]
    public function forged_replies_are_rejected(): void
    {
        $reply = $this->reply(['decision' => 'DECLINE']);
        $reply['decision'] = 'ACCEPT';
        $this->assertFalse($this->sa()->verify($reply));

        $this->assertFalse($this->sa()->verify(['decision' => 'ACCEPT']));

        $missing = $this->reply();
        unset($missing['req_amount']);
        $this->assertFalse($this->sa()->verify($missing));

        $this->expectException(InvalidSignatureException::class);
        $this->sa()->response($reply);
    }

    #[Test]
    public function unsigned_reply_fields_are_dropped(): void
    {
        $reply = $this->reply() + ['injected' => 'value'];

        $this->assertTrue($this->sa()->verify($reply));
        $this->assertNull($this->sa()->response($reply)->get('injected'));
    }

    #[Test]
    public function middleware_blocks_bad_signatures(): void
    {
        Route::post('/receipt', fn () => 'ok')->middleware(VerifySignature::class);

        $this->post('/receipt', $this->reply())->assertOk()->assertSee('ok');
        $this->post('/receipt', ['decision' => 'ACCEPT'] + $this->reply(['decision' => 'DECLINE']))->assertForbidden();
        $this->post('/receipt', [])->assertForbidden();
    }

    private function withMaxAge(?int $seconds): SecureAcceptance
    {
        config(['cybersource.secure_acceptance.max_reply_age' => $seconds]);
        $this->app->forgetInstance(SecureAcceptance::class);

        return $this->app->make(SecureAcceptance::class);
    }

    #[Test]
    public function age_check_is_off_by_default(): void
    {
        $old = $this->reply(['signed_date_time' => '2001-01-01T00:00:00Z']);

        $this->assertTrue($this->sa()->isFresh($old));
        $this->assertTrue($this->sa()->response($old)->accepted());
    }

    #[Test]
    public function age_check_accepts_recent_and_rejects_old_replies(): void
    {
        $sa = $this->withMaxAge(900);
        $now = strtotime('2026-12-08T12:00:00Z');

        $this->assertTrue($sa->isFresh($this->reply(['signed_date_time' => '2026-12-08T11:50:00Z']), $now));
        $this->assertTrue($sa->isFresh($this->reply(['signed_date_time' => '2026-12-08T12:04:00Z']), $now), 'small clock skew is tolerated');
        $this->assertFalse($sa->isFresh($this->reply(['signed_date_time' => '2026-12-08T11:44:59Z']), $now));
        $this->assertFalse($sa->isFresh($this->reply(['signed_date_time' => '2026-12-08T12:10:00Z']), $now), 'far future is rejected');
        $this->assertFalse($sa->isFresh($this->reply(['signed_date_time' => 'not-a-date']), $now));
    }

    #[Test]
    public function age_check_requires_signed_date_time_to_be_signed(): void
    {
        $sa = $this->withMaxAge(900);
        $reply = $this->reply();
        unset($reply['signed_date_time']);
        $reply['signed_field_names'] = str_replace('signed_date_time,', '', $reply['signed_field_names']);
        $reply['signed_date_time'] = gmdate('Y-m-d\TH:i:s\Z');

        $this->assertFalse($sa->isFresh($reply));
    }

    #[Test]
    public function expired_replies_throw_and_are_blocked_by_middleware(): void
    {
        $sa = $this->withMaxAge(900);
        $old = $this->reply(['signed_date_time' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600)]);
        $fresh = $this->reply(['signed_date_time' => gmdate('Y-m-d\TH:i:s\Z')]);

        $this->assertTrue($sa->response($fresh)->accepted());

        Route::post('/receipt', fn () => 'ok')->middleware(VerifySignature::class);
        $this->post('/receipt', $fresh)->assertOk();
        $this->post('/receipt', $old)->assertForbidden();

        $this->expectException(ExpiredReplyException::class);
        $sa->response($old);
    }

    #[Test]
    public function max_reply_age_reads_env_strings(): void
    {
        $this->assertTrue(SecureAcceptance::fromConfig(['secure_acceptance' => ['max_reply_age' => '']])->isFresh([]));
        $this->assertFalse(SecureAcceptance::fromConfig(['secure_acceptance' => ['max_reply_age' => '60']])->isFresh([]));
    }
}
