<?php

namespace Deva7mad\LaravelCybersource\Exceptions;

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

        // Authentication failures put the error in response.rmsg. With JWT auth that is itself
        // a JSON string ({"error":"UNAUTHORIZED_USER","error_description":"UNAUTHORIZED USER"}).
        $rmsg = $body['response']['rmsg'] ?? null;
        if (is_string($rmsg) && is_array($nested = json_decode($rmsg, true))) {
            $rmsg = $nested['error_description'] ?? $nested['message'] ?? $nested['error'] ?? $rmsg;
            if (isset($nested['error']) && is_string($nested['error'])) {
                $body['reason'] ??= $nested['error'];
            }
        }

        $message = $body['message'] ?? $rmsg ?? $e->getMessage();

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
