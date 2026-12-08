<?php

namespace JustGeeky\LaravelCybersource\Testing;

use CyberSource\ApiException;
use JustGeeky\LaravelCybersource\Exceptions\CybersourceException;
use JustGeeky\LaravelCybersource\PaymentResult;

/**
 * A canned CyberSource answer for Cybersource::fake().
 *
 *   FakeResponse::approved()                          // the default for every operation
 *   FakeResponse::declined('INSUFFICIENT_FUND')       // HTTP 201, status DECLINED
 *   FakeResponse::review()                            // AUTHORIZED_PENDING_REVIEW
 *   FakeResponse::error(400, 'MISSING_FIELD', '...')  // throws ApiRequestException
 */
final class FakeResponse
{
    /**
     * @param  array<string, mixed>  $data  response fields merged over the defaults
     */
    private function __construct(
        private readonly ?string $status,
        private readonly array $data = [],
        private readonly ?int $errorStatus = null,
    ) {
    }

    /**
     * The operation went through: AUTHORIZED for a payment, PENDING for a capture or
     * refund, REVERSED for a reversal, VOIDED for a void.
     *
     * @param  array<string, mixed>  $data  extra or overriding response fields
     */
    public static function approved(array $data = []): self
    {
        return new self(null, $data);
    }

    /**
     * CyberSource returns declines with HTTP 201, so this is a normal PaymentResult.
     *
     * @param  array<string, mixed>  $data
     */
    public static function declined(string $reason = 'PROCESSOR_DECLINED', ?string $message = null, array $data = []): self
    {
        return new self('DECLINED', array_replace_recursive([
            'errorInformation' => ['reason' => $reason, 'message' => $message ?? 'Decline - '.str_replace('_', ' ', strtolower($reason)).'.'],
        ], $data));
    }

    /**
     * Authorized, but held for review (Decision Manager).
     *
     * @param  array<string, mixed>  $data
     */
    public static function review(array $data = []): self
    {
        return new self('AUTHORIZED_PENDING_REVIEW', $data);
    }

    /**
     * Any status you like, e.g. PARTIAL_AUTHORIZED or AUTHORIZED_RISK_DECLINED.
     *
     * @param  array<string, mixed>  $data
     */
    public static function status(string $status, array $data = []): self
    {
        return new self($status, $data);
    }

    /**
     * A non-2xx answer: the call throws ApiRequestException, like a real validation,
     * authentication or server error.
     *
     * @param  list<array{field: string, reason: string}>  $details
     */
    public static function error(int $httpStatus = 400, string $reason = 'INVALID_DATA', string $message = 'Declined - One or more fields in the request contains invalid data', array $details = []): self
    {
        return new self(null, array_filter([
            'status' => 'INVALID_REQUEST',
            'reason' => $reason,
            'message' => $message,
            'details' => $details,
        ]), $httpStatus);
    }

    /**
     * Build the result for one call.
     *
     * @param  array<string, mixed>  $request
     */
    public function toResult(string $operation, array $request, ?string $id = null): PaymentResult
    {
        if ($this->errorStatus !== null) {
            throw CybersourceException::fromApiException(new ApiException(
                "[{$this->errorStatus}] Error connecting to the API (fake)",
                $this->errorStatus,
                [],
                json_decode((string) json_encode($this->data)),
            ));
        }

        $body = array_replace_recursive([
            'id' => self::fakeId(),
            'status' => $this->status ?? self::defaultStatus($operation),
            'submitTimeUtc' => gmdate('Y-m-d\TH:i:s\Z'),
            'clientReferenceInformation' => array_filter(['code' => $request['clientReferenceInformation']['code'] ?? null]),
        ], self::echoAmount($operation, $request), $this->data);

        if ($id !== null) {
            $body['_links']['self']['href'] = '/pts/v2/'.$operation.'/'.$id;
        }

        return new PaymentResult(self::withoutEmpty($body), 201, ['v-c-correlation-id' => 'fake-'.bin2hex(random_bytes(8))]);
    }

    public static function defaultStatus(string $operation): string
    {
        return match ($operation) {
            'capture', 'refund', 'refundPayment' => 'PENDING',
            'reverse' => 'REVERSED',
            'void' => 'VOIDED',
            default => 'AUTHORIZED',
        };
    }

    /** A 22-digit id shaped like CyberSource's. */
    public static function fakeId(): string
    {
        return '7'.str_pad((string) random_int(0, PHP_INT_MAX), 21, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private static function echoAmount(string $operation, array $request): array
    {
        $amount = $request['orderInformation']['amountDetails'] ?? $request['reversalInformation']['amountDetails'] ?? null;

        if (! is_array($amount) || ! isset($amount['totalAmount'])) {
            return [];
        }

        return match ($operation) {
            'authorize', 'sale', 'create' => ['orderInformation' => ['amountDetails' => array_filter([
                'authorizedAmount' => $amount['totalAmount'],
                'currency' => $amount['currency'] ?? null,
            ])]],
            'capture', 'refund', 'refundPayment' => ['orderInformation' => ['amountDetails' => array_filter([
                'totalAmount' => $amount['totalAmount'],
                'currency' => $amount['currency'] ?? null,
            ])]],
            'reverse' => ['reversalAmountDetails' => ['reversedAmount' => $amount['totalAmount']]],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function withoutEmpty(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::withoutEmpty($value);
            }
            if ($data[$key] === [] || $data[$key] === null) {
                unset($data[$key]);
            }
        }

        return $data;
    }
}
