<?php

namespace Deva7mad\LaravelCybersource\Webhooks;

use Deva7mad\LaravelCybersource\Exceptions\ConfigurationException;
use Deva7mad\LaravelCybersource\Exceptions\InvalidWebhookException;

/**
 * Verifies the signature CyberSource puts on webhook notifications:
 *
 *   v-c-signature: t=<unix ms>;keyId=<key id>;sig=<base64 HMAC-SHA256>
 *
 * The HMAC key is the base64-decoded secret of your webhook "digital signature key"
 * (created with POST /kms/egress/v2/keys-sym), and the message is "<t>.<payload>".
 * CyberSource's documentation signs the notification's top-level "payload" member,
 * while some of its integrations sign the raw body, so a signature over either is
 * accepted. Both are keyed with your secret.
 */
class WebhookVerifier
{
    public const HEADER = 'v-c-signature';

    /** @var array<string, string> key id => decoded secret */
    private array $keys = [];

    /**
     * @param  array<string, string>  $keys  key id => base64 secret. Two keys let you rotate (CyberSource keys expire yearly).
     * @param  int|null  $toleranceSeconds  how far the signature time may be from now, either way; null disables the check
     */
    public function __construct(array $keys, private readonly ?int $toleranceSeconds = 300)
    {
        foreach ($keys as $id => $secret) {
            $decoded = base64_decode(trim((string) $secret), true);

            if ($id === '' || $decoded === false || $decoded === '') {
                throw new ConfigurationException("Webhook key [{$id}] must have an id and a base64 secret.");
            }

            $this->keys[(string) $id] = $decoded;
        }
    }

    /**
     * @param  array<string, mixed>  $config  the cybersource.webhooks config
     */
    public static function fromConfig(array $config): self
    {
        $keys = [];
        foreach ((array) ($config['keys'] ?? []) as $key) {
            if (! empty($key['id']) && ! empty($key['secret'])) {
                $keys[(string) $key['id']] = (string) $key['secret'];
            }
        }

        // array_key_exists, not ??: an explicit null means "disabled", not "use the default".
        $tolerance = array_key_exists('tolerance', $config) ? $config['tolerance'] : 300;

        return new self($keys, $tolerance === null || $tolerance === '' || (int) $tolerance <= 0 ? null : (int) $tolerance);
    }

    public function hasKeys(): bool
    {
        return $this->keys !== [];
    }

    /**
     * @throws InvalidWebhookException
     */
    public function verify(?string $signatureHeader, string $body, ?int $nowMs = null): void
    {
        if ($signatureHeader === null || trim($signatureHeader) === '') {
            throw new InvalidWebhookException('The v-c-signature header is missing.', InvalidWebhookException::MISSING_SIGNATURE);
        }

        [$timestamp, $keyId, $signature] = self::parseHeader($signatureHeader);

        if (! isset($this->keys[$keyId])) {
            throw new InvalidWebhookException("Unknown webhook signing key [{$keyId}].", InvalidWebhookException::UNKNOWN_KEY);
        }

        if ($this->toleranceSeconds !== null) {
            $now = $nowMs ?? (int) floor(microtime(true) * 1000);
            if (abs($now - $timestamp) > $this->toleranceSeconds * 1000) {
                throw new InvalidWebhookException(
                    "The webhook signature time ({$timestamp} ms) is more than {$this->toleranceSeconds}s from now. If this happens for every notification, check your server clock or set cybersource.webhooks.tolerance.",
                    InvalidWebhookException::EXPIRED,
                );
            }
        }

        $matched = false;
        foreach (array_unique(array_filter([self::payloadMember($body), $body], 'is_string')) as $message) {
            $expected = hash_hmac('sha256', $timestamp.'.'.$message, $this->keys[$keyId], true);
            // Check every candidate, so timing doesn't reveal which one matched.
            $matched = hash_equals($expected, $signature) || $matched;
        }

        if (! $matched) {
            throw new InvalidWebhookException('The webhook signature does not match.', InvalidWebhookException::BAD_SIGNATURE);
        }
    }

    public function isValid(?string $signatureHeader, string $body, ?int $nowMs = null): bool
    {
        try {
            $this->verify($signatureHeader, $body, $nowMs);

            return true;
        } catch (InvalidWebhookException) {
            return false;
        }
    }

    /**
     * Sign a body the way CyberSource does (over the payload member, or the whole body
     * when there is none). Useful for tests.
     */
    public static function sign(string $body, string $keyId, string $base64Secret, ?int $timestampMs = null): string
    {
        $timestampMs ??= (int) floor(microtime(true) * 1000);
        $message = self::payloadMember($body) ?? $body;
        $signature = base64_encode(hash_hmac('sha256', $timestampMs.'.'.$message, (string) base64_decode($base64Secret), true));

        return "t={$timestampMs};keyId={$keyId};sig={$signature}";
    }

    /**
     * @return array{0: int, 1: string, 2: string} timestamp ms, key id, raw signature bytes
     */
    private static function parseHeader(string $header): array
    {
        $values = [];
        foreach (explode(';', $header) as $part) {
            $part = trim($part);
            if ($part === '' || ! str_contains($part, '=')) {
                continue;
            }
            // Split at the first "=": base64 padding contains "=" too.
            [$name, $value] = explode('=', $part, 2);
            $values[trim($name)] = trim($value, " \t\"");
        }

        $signature = isset($values['sig']) ? base64_decode($values['sig'], true) : false;

        if (! isset($values['t'], $values['keyId']) || ! ctype_digit($values['t']) || $values['keyId'] === '' || $signature === false || $signature === '') {
            throw new InvalidWebhookException('The v-c-signature header is not "t=…;keyId=…;sig=…".', InvalidWebhookException::MALFORMED_SIGNATURE);
        }

        return [(int) $values['t'], $values['keyId'], $signature];
    }

    /**
     * The exact text of the body's top-level "payload" member, if the body is a JSON object
     * that has one. Re-encoding would change escaping or spacing and break the signature,
     * so this scans the original bytes.
     */
    public static function payloadMember(string $body): ?string
    {
        $length = strlen($body);
        $i = self::skipWhitespace($body, 0);
        if ($i >= $length || $body[$i] !== '{') {
            return null;
        }
        $i++;

        while (true) {
            $i = self::skipWhitespace($body, $i);
            if ($i >= $length || $body[$i] === '}') {
                return null;
            }
            if ($body[$i] !== '"') {
                return null;
            }
            $keyEnd = self::endOfString($body, $i);
            if ($keyEnd === null) {
                return null;
            }
            $key = json_decode(substr($body, $i, $keyEnd - $i + 1));

            $i = self::skipWhitespace($body, $keyEnd + 1);
            if ($i >= $length || $body[$i] !== ':') {
                return null;
            }
            $valueStart = self::skipWhitespace($body, $i + 1);
            $valueEnd = self::endOfValue($body, $valueStart);
            if ($valueEnd === null) {
                return null;
            }

            if ($key === 'payload') {
                return substr($body, $valueStart, $valueEnd - $valueStart + 1);
            }

            $i = self::skipWhitespace($body, $valueEnd + 1);
            if ($i < $length && $body[$i] === ',') {
                $i++;

                continue;
            }

            return null;
        }
    }

    private static function skipWhitespace(string $s, int $i): int
    {
        $length = strlen($s);
        while ($i < $length && str_contains(" \t\r\n", $s[$i])) {
            $i++;
        }

        return $i;
    }

    /** Index of the closing quote of the string starting at $i. */
    private static function endOfString(string $s, int $i): ?int
    {
        $length = strlen($s);
        for ($j = $i + 1; $j < $length; $j++) {
            if ($s[$j] === '\\') {
                $j++;
            } elseif ($s[$j] === '"') {
                return $j;
            }
        }

        return null;
    }

    /** Index of the last character of the JSON value starting at $i. */
    private static function endOfValue(string $s, int $i): ?int
    {
        $length = strlen($s);
        if ($i >= $length) {
            return null;
        }

        if ($s[$i] === '"') {
            return self::endOfString($s, $i);
        }

        if ($s[$i] === '{' || $s[$i] === '[') {
            $depth = 0;
            for ($j = $i; $j < $length; $j++) {
                $c = $s[$j];
                if ($c === '"') {
                    $j = self::endOfString($s, $j);
                    if ($j === null) {
                        return null;
                    }
                } elseif ($c === '{' || $c === '[') {
                    $depth++;
                } elseif ($c === '}' || $c === ']') {
                    $depth--;
                    if ($depth === 0) {
                        return $j;
                    }
                }
            }

            return null;
        }

        // number, true, false, null
        $j = $i;
        while ($j < $length && ! str_contains(",}] \t\r\n", $s[$j])) {
            $j++;
        }

        return $j > $i ? $j - 1 : null;
    }
}
