<?php

namespace JustGeeky\LaravelCybersource\Exceptions;

/**
 * A correctly signed Secure Acceptance reply that is older than secure_acceptance.max_reply_age.
 */
class ExpiredReplyException extends InvalidSignatureException
{
}
