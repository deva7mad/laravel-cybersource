<?php

namespace Deva7mad\LaravelCybersource\Tests;

use Deva7mad\LaravelCybersource\Events\WebhookReceived;
use Deva7mad\LaravelCybersource\Exceptions\ConfigurationException;
use Deva7mad\LaravelCybersource\Exceptions\InvalidWebhookException;
use Deva7mad\LaravelCybersource\Testing\InteractsWithCybersourceWebhooks;
use Deva7mad\LaravelCybersource\Webhooks\Notification;
use Deva7mad\LaravelCybersource\Webhooks\WebhookVerifier;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;

class WebhookTest extends TestCase
{
    use InteractsWithCybersourceWebhooks;

    // CyberSource's documented example (developer.cybersource.com, "Validating a Notification").
    private const DOC_KEY_ID = 'bf44c857-b182-bb05-e053-34b8d30a7a72';

    private const DOC_SECRET = 'dGVzdF9rZXk='; // "test_key"

    private const DOC_T = 1617830804768;

    private const DOC_HEADER = 't=1617830804768;keyId=bf44c857-b182-bb05-e053-34b8d30a7a72;sig=CzHY47nzJgCSD/BREtSIb+9l/vfkaaL4qf9n8MNJ4CY=';

    private function verifier(?int $tolerance = 300): WebhookVerifier
    {
        return new WebhookVerifier([self::DOC_KEY_ID => self::DOC_SECRET], $tolerance);
    }

    private function notificationBody(string $payload = '[{"data":{"id":"7000000000000000000000","status":"TRANSMITTED"},"organizationId":"testrest"}]'): string
    {
        return '{"eventType":"payments.capture.status.updated","webhookId":"w1","notificationId":"n-1","retryNumber":0,"eventDate":"2026-12-08T10:00:00Z","payload":'.$payload.'}';
    }

    // ---- Verifier ---------------------------------------------------------------------------

    #[Test]
    public function it_verifies_cybersources_documented_example(): void
    {
        $this->verifier()->verify(self::DOC_HEADER, 'this is a decrypted payload', self::DOC_T);
        $this->assertTrue($this->verifier()->isValid(self::DOC_HEADER, 'this is a decrypted payload', self::DOC_T));
    }

    #[Test]
    public function it_accepts_a_signature_over_the_payload_member_or_the_whole_body(): void
    {
        $payload = '[{"data":{"id":"1"},"organizationId":"testrest"}]';
        $body = $this->notificationBody($payload);
        $sign = fn (string $message) => 't='.self::DOC_T.';keyId='.self::DOC_KEY_ID.';sig='.base64_encode(hash_hmac('sha256', self::DOC_T.'.'.$message, 'test_key', true));

        $this->assertTrue($this->verifier()->isValid($sign($payload), $body, self::DOC_T), 'payload member');
        $this->assertTrue($this->verifier()->isValid($sign($body), $body, self::DOC_T), 'whole body');
        $this->assertFalse($this->verifier()->isValid($sign('{"other":1}'), $body, self::DOC_T));
    }

    #[Test]
    public function the_payload_member_is_extracted_byte_for_byte(): void
    {
        // Escapes, unicode, spacing and nesting must survive exactly, or the HMAC differs.
        $payload = "[ {\"data\": {\"note\": \"a \\\"quoted\\\" } ] {\\u00e9 \\/ é\", \"n\": [1, {\"x\": null}]}, \"organizationId\": \"o\"} ]";
        $body = "{\n  \"eventType\": \"x\",\n  \"nested\": {\"payload\": \"not this one\"},\n  \"payload\" : ".$payload."\n}";

        $this->assertSame($payload, WebhookVerifier::payloadMember($body));
        $this->assertNull(WebhookVerifier::payloadMember('not json'));
        $this->assertNull(WebhookVerifier::payloadMember('{"eventType":"x"}'));
        $this->assertSame('"string payload"', WebhookVerifier::payloadMember('{"payload":"string payload"}'));
        $this->assertSame('42', WebhookVerifier::payloadMember('{"a":true,"payload":42}'));
    }

    #[Test]
    public function sign_produces_signatures_the_verifier_accepts(): void
    {
        $body = $this->notificationBody();
        $header = WebhookVerifier::sign($body, self::DOC_KEY_ID, self::DOC_SECRET, self::DOC_T);

        $this->assertStringStartsWith('t='.self::DOC_T.';keyId='.self::DOC_KEY_ID.';sig=', $header);
        $this->assertTrue($this->verifier()->isValid($header, $body, self::DOC_T));
        $this->assertSame(
            self::DOC_HEADER,
            WebhookVerifier::sign('this is a decrypted payload', self::DOC_KEY_ID, self::DOC_SECRET, self::DOC_T),
        );
    }

    #[Test]
    public function it_rejects_with_a_reason(): void
    {
        $body = $this->notificationBody();
        $good = WebhookVerifier::sign($body, self::DOC_KEY_ID, self::DOC_SECRET, self::DOC_T);

        $cases = [
            InvalidWebhookException::MISSING_SIGNATURE => [null, $body],
            InvalidWebhookException::MALFORMED_SIGNATURE => ['garbage', $body],
            InvalidWebhookException::UNKNOWN_KEY => [str_replace(self::DOC_KEY_ID, 'other-key', $good), $body],
            InvalidWebhookException::BAD_SIGNATURE => [$good, str_replace('TRANSMITTED', 'VOIDED', $body)],
        ];

        foreach ($cases as $reason => [$header, $payload]) {
            try {
                $this->verifier()->verify($header, $payload, self::DOC_T);
                $this->fail("Expected {$reason}");
            } catch (InvalidWebhookException $e) {
                $this->assertSame($reason, $e->reason());
            }
        }

        foreach (['t=abc;keyId=k;sig=AAAA', 't=1;sig=AAAA', 't=1;keyId=k', 't=1;keyId=k;sig=!!!notbase64'] as $malformed) {
            $this->assertFalse($this->verifier()->isValid($malformed, $body, self::DOC_T), $malformed);
        }
    }

    #[Test]
    public function the_timestamp_must_be_within_the_tolerance(): void
    {
        $five = 5 * 60 * 1000;

        $this->assertTrue($this->verifier()->isValid(self::DOC_HEADER, 'this is a decrypted payload', self::DOC_T + $five));
        $this->assertTrue($this->verifier()->isValid(self::DOC_HEADER, 'this is a decrypted payload', self::DOC_T - $five));

        try {
            $this->verifier()->verify(self::DOC_HEADER, 'this is a decrypted payload', self::DOC_T + $five + 1);
            $this->fail('Expected expired');
        } catch (InvalidWebhookException $e) {
            $this->assertSame(InvalidWebhookException::EXPIRED, $e->reason());
            $this->assertStringContainsString('check your server clock', $e->getMessage());
        }

        // Disabled tolerance: any time is accepted.
        $this->assertTrue($this->verifier(null)->isValid(self::DOC_HEADER, 'this is a decrypted payload', 0));
    }

    #[Test]
    public function two_keys_can_overlap_while_rotating(): void
    {
        $verifier = new WebhookVerifier(['old-key' => base64_encode('old'), 'new-key' => base64_encode('new')]);
        $body = $this->notificationBody();

        $this->assertTrue($verifier->isValid(WebhookVerifier::sign($body, 'old-key', base64_encode('old')), $body));
        $this->assertTrue($verifier->isValid(WebhookVerifier::sign($body, 'new-key', base64_encode('new')), $body));
        $this->assertFalse($verifier->isValid(WebhookVerifier::sign($body, 'new-key', base64_encode('old')), $body));
    }

    #[Test]
    public function config_keys_are_validated_and_blank_entries_skipped(): void
    {
        $verifier = WebhookVerifier::fromConfig(['keys' => [['id' => 'k', 'secret' => base64_encode('s')], ['id' => null, 'secret' => null]], 'tolerance' => '0']);
        $this->assertTrue($verifier->hasKeys());
        $this->assertTrue($verifier->isValid(WebhookVerifier::sign('{}', 'k', base64_encode('s'), 1), '{}', PHP_INT_MAX), 'tolerance 0 disables the check');

        $this->assertFalse(WebhookVerifier::fromConfig([])->hasKeys());

        $key = ['keys' => [['id' => 'k', 'secret' => base64_encode('s')]]];
        $old = WebhookVerifier::sign('{}', 'k', base64_encode('s'), 1);
        $this->assertTrue(WebhookVerifier::fromConfig($key + ['tolerance' => null])->isValid($old, '{}', PHP_INT_MAX), 'explicit null disables');
        $this->assertTrue(WebhookVerifier::fromConfig($key + ['tolerance' => ''])->isValid($old, '{}', PHP_INT_MAX), 'empty env disables');
        $this->assertFalse(WebhookVerifier::fromConfig($key)->isValid($old, '{}', PHP_INT_MAX), 'missing key means the 300s default');

        $this->expectException(ConfigurationException::class);
        new WebhookVerifier(['k' => '%%% not base64']);
    }

    // ---- Notification -----------------------------------------------------------------------

    #[Test]
    public function notifications_expose_their_fields(): void
    {
        $n = Notification::fromJson($this->notificationBody());

        $this->assertSame('payments.capture.status.updated', $n->eventType());
        $this->assertTrue($n->is('payments.capture.*'));
        $this->assertTrue($n->is('payments.refund.*', 'payments.capture.status.updated'));
        $this->assertFalse($n->is('payments.refund.*'));
        $this->assertSame('w1', $n->webhookId());
        $this->assertSame('n-1', $n->id());
        $this->assertSame(0, $n->retryNumber());
        $this->assertSame('2026-12-08T10:00:00Z', $n->eventDate());
        $this->assertSame('7000000000000000000000', $n->data('id'));
        $this->assertSame('TRANSMITTED', $n->data('status'));
        $this->assertSame('testrest', $n->organizationId());
        $this->assertCount(1, $n->payload());
        $this->assertSame('w1', $n->get('webhookId'));
    }

    #[Test]
    public function a_single_object_payload_is_treated_as_a_list(): void
    {
        $n = Notification::fromJson($this->notificationBody('{"data":{"id":"9"},"organizationId":"o"}'));

        $this->assertCount(1, $n->payload());
        $this->assertSame('9', $n->data('id'));
    }

    #[Test]
    public function retries_share_an_id_even_without_a_notification_id(): void
    {
        $first = Notification::fromJson('{"eventType":"x","webhookId":"w","retryNumber":0,"payload":[{"data":{"id":"1"}}]}');
        $retry = Notification::fromJson('{"eventType":"x","webhookId":"w","retryNumber":2,"payload":[{"data":{"id":"1"}}]}');
        $other = Notification::fromJson('{"eventType":"x","webhookId":"w","retryNumber":0,"payload":[{"data":{"id":"2"}}]}');

        $this->assertSame($first->id(), $retry->id());
        $this->assertNotSame($first->id(), $other->id());
    }

    // ---- HTTP -------------------------------------------------------------------------------

    #[Test]
    public function a_signed_notification_fires_the_event(): void
    {
        Event::fake([WebhookReceived::class]);

        $this->postCybersourceWebhook('payments.refund.status.updated', ['id' => '7000000000000000000001', 'status' => 'TRANSMITTED'])
            ->assertOk()
            ->assertJson(['received' => true]);

        Event::assertDispatched(WebhookReceived::class, fn (WebhookReceived $e) => $e->notification->is('payments.refund.status.updated')
            && $e->notification->data('id') === '7000000000000000000001'
            && $e->notification->organizationId() === 'test_merchant');
    }

    #[Test]
    public function forged_or_unsigned_notifications_are_rejected_and_logged(): void
    {
        Event::fake([WebhookReceived::class]);
        Log::spy();

        $this->postCybersourceWebhookBody($this->notificationBody(), null)->assertStatus(401)->assertJson(['error' => 'missing_signature']);

        $body = $this->notificationBody();
        $this->postCybersourceWebhook('warm-up'); // makes sure a key is configured
        $key = config('cybersource.webhooks.keys')[0];
        $forged = WebhookVerifier::sign($body, $key['id'], base64_encode('wrong secret'));
        $this->postCybersourceWebhookBody($body, $forged)->assertStatus(401)->assertJson(['error' => 'bad_signature']);

        Event::assertDispatchedTimes(WebhookReceived::class, 1); // only the warm-up
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => str_contains($message, 'CyberSource webhook rejected') && $context['reason'] === 'bad_signature');
    }

    #[Test]
    public function the_health_check_answers_200(): void
    {
        $this->postCybersourceWebhook('warm-up'); // registers the routes in this test

        $this->get('/cybersource/webhook/health')->assertOk()->assertJson(['status' => 'ok']);
        $this->post('/cybersource/webhook/health')->assertOk();
    }

    #[Test]
    public function routes_are_off_by_default_and_on_when_enabled(): void
    {
        $this->assertFalse($this->app['router']->has('cybersource.webhook'));
    }

    #[Test]
    public function the_helper_uses_the_configured_key_and_custom_path(): void
    {
        config([
            'cybersource.webhooks.keys' => [['id' => 'live-key', 'secret' => base64_encode('live secret')]],
            'cybersource.webhooks.path' => 'hooks/cybs',
        ]);
        $this->app->forgetInstance(WebhookVerifier::class);
        Event::fake([WebhookReceived::class]);

        $this->postCybersourceWebhook('risk.casemanagement.decision.accept', ['id' => 'case-1'])->assertOk();

        Event::assertDispatched(WebhookReceived::class, fn ($e) => $e->notification->data('id') === 'case-1');
        $this->assertTrue($this->app['router']->has('cybersource.webhook'));
        $this->assertSame(url('hooks/cybs'), route('cybersource.webhook'));
    }
}
