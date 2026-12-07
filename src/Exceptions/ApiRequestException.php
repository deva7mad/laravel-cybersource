<?php

namespace JustGeeky\LaravelCybersource\Exceptions;

/**
 * CyberSource answered with a non-2xx status (400 invalid request, 401 auth, 502 etc).
 */
class ApiRequestException extends CybersourceException
{
    public function statusCode(): int
    {
        return $this->getCode();
    }

    /**
     * CyberSource "reason" code, e.g. MISSING_FIELD, INVALID_DATA.
     */
    public function reason(): ?string
    {
        return $this->response['reason'] ?? null;
    }

    /**
     * Field-level errors: [['field' => ..., 'reason' => ...], ...]
     */
    public function details(): array
    {
        return $this->response['details'] ?? [];
    }
}
