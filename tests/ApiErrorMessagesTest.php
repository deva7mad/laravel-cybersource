<?php

namespace Deva7mad\LaravelCybersource\Tests;

use CyberSource\ApiException;
use Deva7mad\LaravelCybersource\Exceptions\CybersourceException;
use PHPUnit\Framework\Attributes\Test;

class ApiErrorMessagesTest extends TestCase
{
    private function wrap(int $status, mixed $body): \Deva7mad\LaravelCybersource\Exceptions\ApiRequestException
    {
        return CybersourceException::fromApiException(new ApiException("[{$status}] Error connecting to the API", $status, [], $body));
    }

    #[Test]
    public function jwt_auth_failures_get_a_readable_message_and_reason(): void
    {
        // The exact body the CyberSource sandbox returned for a rejected JWT (2026-12-08).
        $e = $this->wrap(401, json_decode('{"response":{"rmsg":"{\"error\":\"UNAUTHORIZED_USER\",\"error_description\":\"UNAUTHORIZED USER\"}"}}'));

        $this->assertSame('UNAUTHORIZED USER', $e->getMessage());
        $this->assertSame('UNAUTHORIZED_USER', $e->reason());
        $this->assertSame(401, $e->statusCode());
    }

    #[Test]
    public function http_signature_auth_failures_keep_their_plain_message(): void
    {
        // The exact body the CyberSource sandbox returned for a rejected HTTP signature.
        $e = $this->wrap(401, json_decode('{"response":{"rmsg":"Authentication Failed"}}'));

        $this->assertSame('Authentication Failed', $e->getMessage());
        $this->assertNull($e->reason());
    }

    #[Test]
    public function validation_errors_use_message_and_reason_from_the_body(): void
    {
        $e = $this->wrap(400, json_decode('{"status":"INVALID_REQUEST","reason":"MISSING_FIELD","message":"Declined - The request is missing one or more fields","details":[{"field":"orderInformation.billTo.country","reason":"MISSING_FIELD"}]}'));

        $this->assertSame('Declined - The request is missing one or more fields', $e->getMessage());
        $this->assertSame('MISSING_FIELD', $e->reason());
        $this->assertSame('orderInformation.billTo.country', $e->details()[0]['field']);
    }

    #[Test]
    public function a_body_reason_is_not_overwritten_by_the_nested_error(): void
    {
        $e = $this->wrap(401, json_decode('{"reason":"OWN_REASON","response":{"rmsg":"{\"error\":\"UNAUTHORIZED_USER\"}"}}'));

        $this->assertSame('OWN_REASON', $e->reason());
        $this->assertSame('UNAUTHORIZED_USER', $e->getMessage(), 'no description: falls back to the error code');
    }

    #[Test]
    public function odd_bodies_still_produce_a_message(): void
    {
        $this->assertSame('Bad Gateway', $this->wrap(502, 'Bad Gateway')->getMessage());
        $this->assertSame('[500] Error connecting to the API', $this->wrap(500, null)->getMessage());
        $this->assertSame('{not json', $this->wrap(401, json_decode('{"response":{"rmsg":"{not json"}}'))->getMessage());
    }
}
