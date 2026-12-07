<?php

namespace JustGeeky\LaravelCybersource\Exceptions;

use CyberSource\ApiException;
use RuntimeException;
use Throwable;

class CybersourceException extends RuntimeException
{
    /**
     * Decoded error body returned by CyberSource, if any.
     */
    protected array $response = [];

    /**
     * Wrap an SDK ApiException (non-2xx response) in a package exception.
     */
    public static function fromApiException(ApiException $e): ApiRequestException
    {
        $body = $e->getResponseBody();

        if (is_string($body)) {
            $body = json_decode($body, true) ?? ['message' => $body];
        } elseif (is_object($body)) {
            $body = json_decode(json_encode($body), true) ?? [];
        }

        $body = is_array($body) ? $body : [];
        $message = $body['message'] ?? $body['response']['rmsg'] ?? $e->getMessage();

        $exception = new ApiRequestException($message ?: 'CyberSource request failed.', (int) $e->getCode(), $e);
        $exception->response = $body;

        return $exception;
    }

    public function response(): array
    {
        return $this->response;
    }

    public static function wrap(Throwable $e): self
    {
        return $e instanceof ApiException
            ? static::fromApiException($e)
            : new self($e->getMessage(), (int) $e->getCode(), $e);
    }
}
