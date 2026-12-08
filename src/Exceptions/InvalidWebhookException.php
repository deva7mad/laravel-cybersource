<?php

namespace Deva7mad\LaravelCybersource\Exceptions;

/**
 * A webhook notification failed verification. reason() says why:
 * missing_signature, malformed_signature, unknown_key, expired or bad_signature.
 */
class InvalidWebhookException extends InvalidSignatureException
{
    public const MISSING_SIGNATURE = 'missing_signature';

    public const MALFORMED_SIGNATURE = 'malformed_signature';

    public const UNKNOWN_KEY = 'unknown_key';

    public const EXPIRED = 'expired';

    public const BAD_SIGNATURE = 'bad_signature';

    public function __construct(string $message, private readonly string $reason)
    {
        parent::__construct($message);
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
