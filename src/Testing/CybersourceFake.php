<?php

namespace Deva7mad\LaravelCybersource\Testing;

use Closure;
use CyberSource\ApiClient;
use Deva7mad\LaravelCybersource\CaptureContext;
use Deva7mad\LaravelCybersource\ClientFactory;
use Deva7mad\LaravelCybersource\Cybersource;
use Deva7mad\LaravelCybersource\PaymentResult;
use Deva7mad\LaravelCybersource\Payments;
use Deva7mad\LaravelCybersource\Tokens;
use Deva7mad\LaravelCybersource\SecureAcceptance\SecureAcceptance;
use LogicException;
use PHPUnit\Framework\Assert as PHPUnit;
use Throwable;

/**
 * Replaces the Cybersource service in tests: no network calls, canned responses, and a
 * record of every request for assertions. Created by Cybersource::fake().
 *
 * Responses are keyed by operation: authorize, sale, create, capture, refund, refundPayment,
 * reverse, void, unifiedCheckout, microform, or '*' for any of them. Each value may be a
 * FakeResponse, an array of response fields, a PaymentResult, a Throwable to throw, or a
 * Closure receiving (array $request, string $operation, ?string $id) that returns one of those.
 */
class CybersourceFake extends Cybersource
{
    public const OPERATIONS = ['authorize', 'sale', 'create', 'capture', 'refund', 'refundPayment', 'reverse', 'void', 'unifiedCheckout', 'microform',
        'createCustomer', 'customer', 'updateCustomer', 'deleteCustomer', 'cards', 'card', 'makeDefault', 'deleteCard'];

    /** @var array<string, mixed> */
    private array $responses = [];

    /** @var list<array{operation: string, request: array<string, mixed>, id: ?string, result: mixed}> */
    private array $recorded = [];

    private ?FakePayments $fakePayments = null;

    private ?FakeCaptureContext $fakeCaptureContext = null;

    private ?FakeTokens $fakeTokens = null;

    /**
     * @param  array<string, mixed>  $responses
     * @param  Closure(): SecureAcceptance  $secureAcceptance
     */
    public function __construct(array $responses, Closure $secureAcceptance)
    {
        parent::__construct(new ClientFactory([]), $secureAcceptance);
        $this->fake($responses);
    }

    /**
     * Add or replace canned responses.
     *
     * @param  array<string, mixed>  $responses
     */
    public function fake(array $responses): static
    {
        foreach (array_keys($responses) as $operation) {
            if ($operation !== '*' && ! in_array($operation, self::OPERATIONS, true)) {
                throw new LogicException("Unknown Cybersource operation [{$operation}]. Use one of: *, ".implode(', ', self::OPERATIONS).'.');
            }
        }

        $this->responses = array_replace($this->responses, $responses);

        return $this;
    }

    public function payments(): Payments
    {
        return $this->fakePayments ??= new FakePayments($this);
    }

    public function captureContext(): CaptureContext
    {
        return $this->fakeCaptureContext ??= new FakeCaptureContext($this);
    }

    public function tokens(): Tokens
    {
        return $this->fakeTokens ??= new FakeTokens($this);
    }

    /**
     * Not faked: fail loudly rather than call CyberSource from a test.
     */
    public function api(string $apiClass): object
    {
        throw new LogicException("Cybersource::fake() is active, so api({$apiClass}) would call CyberSource for real. Fake that call yourself, e.g. with Mockery.");
    }

    public function apiClient(): ApiClient
    {
        throw new LogicException('Cybersource::fake() is active, so apiClient() would call CyberSource for real.');
    }

    /**
     * @param  array<string, mixed>  $request
     *
     * @internal Called by FakePayments.
     */
    public function respond(string $operation, array $request, ?string $id = null): PaymentResult
    {
        $record = ['operation' => $operation, 'request' => $request, 'id' => $id, 'result' => null];

        try {
            $response = $this->resolve($operation, $request, $id);

            $result = match (true) {
                $response instanceof PaymentResult => $response,
                $response instanceof FakeResponse => $response->toResult($operation, $request, $id),
                is_array($response) => FakeResponse::approved($response)->toResult($operation, $request, $id),
                default => FakeResponse::approved()->toResult($operation, $request, $id),
            };

            if (in_array($operation, ['authorize', 'sale', 'create'], true) && ! $response instanceof PaymentResult) {
                $result = $this->withPaymentExtras($result, $request);
            }
        } finally {
            // Recorded even when the fake throws, so you can assert a failing call was attempted.
            $this->recorded[] = array_replace($record, ['result' => $result ?? null]);
        }

        return $result;
    }

    /**
     * Run a faked token operation: canned Throwables or FakeResponse::error() win,
     * otherwise the in-memory vault answers. Recorded like every other call.
     *
     * @template T
     *
     * @param  array<string, mixed>  $request
     * @param  callable(): T  $handle
     * @return T
     *
     * @internal Called by FakeTokens.
     */
    public function token(string $operation, array $request, ?string $id, callable $handle): mixed
    {
        $record = ['operation' => $operation, 'request' => $request, 'id' => $id, 'result' => null];

        try {
            $response = $this->resolve($operation, $request, $id);
            if ($response instanceof FakeResponse) {
                $response->toResult($operation, $request, $id); // throws for FakeResponse::error()
            }
            $result = $handle();
        } finally {
            $this->recorded[] = array_replace($record, ['result' => $result ?? null]);
        }

        return $result;
    }

    /**
     * A network transaction id on every faked payment, and saved-card tokens when the
     * request asked for TOKEN_CREATE and the payment went through.
     *
     * @param  array<string, mixed>  $request
     */
    private function withPaymentExtras(PaymentResult $result, array $request): PaymentResult
    {
        $data = $result->toArray();
        $data['processorInformation']['networkTransactionId'] ??= (string) random_int(100000000000000, 999999999999999);

        $saving = in_array('TOKEN_CREATE', (array) ($request['processingInformation']['actionList'] ?? []), true);
        if ($saving && $result->successful()) {
            /** @var FakeTokens $tokens */
            $tokens = $this->tokens();
            $data['tokenInformation'] = array_replace_recursive($tokens->saveFromPayment($request), (array) ($data['tokenInformation'] ?? []));
        }

        return new PaymentResult($data, $result->statusCode(), $result->headers());
    }

    /**
     * @param  array<string, mixed>  $request
     *
     * @internal Called by FakeCaptureContext.
     */
    public function captureContextFor(string $operation, array $request): string
    {
        $record = ['operation' => $operation, 'request' => $request, 'id' => null, 'result' => null];

        try {
            $response = $this->resolve($operation, $request, null);
            $jwt = is_string($response) ? $response : self::fakeJwt($operation, $request);
        } finally {
            $this->recorded[] = array_replace($record, ['result' => $jwt ?? null]);
        }

        return $jwt;
    }

    /**
     * Every recorded call, or only those of one operation.
     *
     * @return list<array{operation: string, request: array<string, mixed>, id: ?string, result: PaymentResult|string|null}>
     */
    public function recorded(?string $operation = null): array
    {
        return array_values(array_filter($this->recorded, fn (array $call) => $operation === null || $call['operation'] === $operation));
    }

    /**
     * Assert an operation was called, optionally matching a callback that receives
     * (array $request, PaymentResult|string|null $result, ?string $id).
     */
    public function assertSent(string $operation, ?callable $callback = null): void
    {
        PHPUnit::assertNotEmpty(
            $this->matching($operation, $callback),
            $callback === null
                ? "Expected Cybersource [{$operation}] to be called, but it wasn't."
                : "Expected Cybersource [{$operation}] to be called with matching data, but no call matched.",
        );
    }

    public function assertNotSent(string $operation, ?callable $callback = null): void
    {
        PHPUnit::assertEmpty(
            $this->matching($operation, $callback),
            "Unexpected Cybersource [{$operation}] call.",
        );
    }

    public function assertSentCount(int $count, ?string $operation = null): void
    {
        $actual = count($this->recorded($operation));

        PHPUnit::assertSame($count, $actual, "Expected {$count} Cybersource ".($operation ? "[{$operation}] " : '')."call(s), got {$actual}.");
    }

    public function assertNothingSent(): void
    {
        PHPUnit::assertSame([], $this->recorded, 'Expected no Cybersource calls, got: '.implode(', ', array_column($this->recorded, 'operation')).'.');
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function resolve(string $operation, array $request, ?string $id): mixed
    {
        $response = $this->responses[$operation] ?? $this->responses['*'] ?? null;

        if ($response instanceof Closure) {
            $response = $response($request, $operation, $id);
        }

        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }

    /**
     * @return list<array{operation: string, request: array<string, mixed>, id: ?string, result: PaymentResult|string|null}>
     */
    private function matching(string $operation, ?callable $callback): array
    {
        return array_values(array_filter(
            $this->recorded($operation),
            fn (array $call) => $callback === null || $callback($call['request'], $call['result'], $call['id']),
        ));
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private static function fakeJwt(string $operation, array $request): string
    {
        $encode = fn (array $data) => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');

        return $encode(['alg' => 'none', 'typ' => 'JWT', 'kid' => 'fake'])
            .'.'.$encode(['fake' => true, 'type' => $operation, 'iat' => time(), 'ctx' => [['data' => $request]]])
            .'.fake-signature';
    }
}
