<?php

namespace JustGeeky\LaravelCybersource\SecureAcceptance;

use DateTimeInterface;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use JustGeeky\LaravelCybersource\Exceptions\ConfigurationException;
use JustGeeky\LaravelCybersource\Exceptions\ExpiredReplyException;
use JustGeeky\LaravelCybersource\Exceptions\InvalidSignatureException;

/**
 * Secure Acceptance Hosted Checkout: build signed form fields on the server,
 * redirect the browser to CyberSource, and verify the signed POST that comes back.
 *
 * Every field you pass to fields()/redirect() is signed, so the customer cannot
 * change the amount, currency or reference number in the browser.
 */
class SecureAcceptance
{
    public const ENDPOINTS = [
        'sandbox' => 'https://testsecureacceptance.cybersource.com/pay',
        'production' => 'https://secureacceptance.cybersource.com/pay',
    ];

    /** Fields CyberSource requires in every request. */
    public const REQUIRED = ['transaction_type', 'reference_number', 'amount', 'currency'];

    public function __construct(
        private readonly ?string $profileId,
        private readonly ?string $accessKey,
        #[\SensitiveParameter] private readonly ?string $secretKey,
        private readonly string $endpoint,
        private readonly string $locale = 'en',
        private readonly ?int $maxReplyAge = null,
    ) {
    }

    /** Allowed clock difference between CyberSource and this server, in seconds. */
    public const CLOCK_SKEW = 300;

    public static function fromConfig(array $config): self
    {
        $sa = $config['secure_acceptance'] ?? [];
        $environment = strtolower((string) ($config['environment'] ?? 'sandbox'));

        return new self(
            $sa['profile_id'] ?? null,
            $sa['access_key'] ?? null,
            $sa['secret_key'] ?? null,
            ($sa['endpoint'] ?? null) ?: (self::ENDPOINTS[$environment] ?? self::ENDPOINTS['sandbox']),
            $sa['locale'] ?? 'en',
            isset($sa['max_reply_age']) && $sa['max_reply_age'] !== '' ? (int) $sa['max_reply_age'] : null,
        );
    }

    public function endpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * Build the complete, signed set of form fields.
     *
     * @param  array  $params  e.g. ['transaction_type' => 'sale', 'reference_number' => $order->id,
     *                         'amount' => '49.99', 'currency' => 'USD', 'bill_to_email' => ...]
     * @param  array  $unsigned  Fields the browser is allowed to fill in itself. Leave empty
     *                           unless you know you need it (e.g. Silent Order POST card fields).
     */
    public function fields(array $params, array $unsigned = []): array
    {
        $this->ensureConfigured();

        $missing = array_diff(self::REQUIRED, array_keys(array_filter($params, fn ($v) => $v !== null && $v !== '')));

        if ($missing !== []) {
            throw new \InvalidArgumentException('Missing Secure Acceptance field(s): '.implode(', ', $missing));
        }

        $fields = array_merge([
            'access_key' => $this->accessKey,
            'profile_id' => $this->profileId,
            'transaction_uuid' => (string) Str::uuid(),
            'signed_date_time' => gmdate('Y-m-d\TH:i:s\Z'),
            'locale' => $this->locale,
        ], array_map(fn ($value) => $this->stringify($value), $params));

        unset($fields['signature'], $fields['signed_field_names'], $fields['unsigned_field_names']);

        $unsigned = array_values(array_unique($unsigned));
        $unsignedValues = array_intersect_key($fields, array_flip($unsigned));
        $signed = array_diff_key($fields, $unsignedValues);

        $signed['unsigned_field_names'] = implode(',', $unsigned);
        $signed['signed_field_names'] = '';
        $signed['signed_field_names'] = implode(',', array_keys($signed));
        $signed['signature'] = $this->sign($signed);

        return $signed + $unsignedValues;
    }

    /**
     * An auto-submitting HTML page that posts the signed fields to CyberSource.
     */
    public function redirect(array $params, array $unsigned = []): Response
    {
        return new Response(view('cybersource::secure-acceptance.redirect', [
            'endpoint' => $this->endpoint(),
            'fields' => $this->fields($params, $unsigned),
        ])->render());
    }

    /**
     * Check the signature on a POST from CyberSource (receipt / cancel / notification URL).
     */
    public function verify(array $payload): bool
    {
        if ($this->secretKey === null || $this->secretKey === '') {
            return false;
        }

        $signature = $payload['signature'] ?? null;
        $names = $payload['signed_field_names'] ?? null;

        if (! is_string($signature) || ! is_string($names) || $names === '') {
            return false;
        }

        foreach (explode(',', $names) as $name) {
            if (! array_key_exists($name, $payload)) {
                return false;
            }
        }

        return hash_equals($this->sign($payload), $signature);
    }

    /**
     * Whether a reply is recent enough. Always true unless secure_acceptance.max_reply_age is set.
     * When it is set, signed_date_time must be one of the signed fields and no older than that many
     * seconds (with CLOCK_SKEW seconds of tolerance for a CyberSource clock that runs ahead).
     */
    public function isFresh(array $payload, ?int $now = null): bool
    {
        if ($this->maxReplyAge === null) {
            return true;
        }

        $signed = explode(',', (string) ($payload['signed_field_names'] ?? ''));
        $value = $payload['signed_date_time'] ?? null;

        if (! in_array('signed_date_time', $signed, true) || ! is_string($value)) {
            return false;
        }

        $time = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));

        if ($time === false) {
            return false;
        }

        $age = ($now ?? time()) - $time->getTimestamp();

        return $age <= $this->maxReplyAge && $age >= -self::CLOCK_SKEW;
    }

    /**
     * Verify and return a typed response. Throws InvalidSignatureException when the signature
     * does not match, or ExpiredReplyException when max_reply_age is set and the reply is too old.
     */
    public function response(array $payload): SecureAcceptanceResponse
    {
        if (! $this->verify($payload)) {
            throw new InvalidSignatureException('Secure Acceptance signature is invalid.');
        }

        if (! $this->isFresh($payload)) {
            throw new ExpiredReplyException('Secure Acceptance reply is older than the allowed max_reply_age.');
        }

        $signed = array_intersect_key($payload, array_flip(explode(',', $payload['signed_field_names'])));

        return new SecureAcceptanceResponse($signed);
    }

    /**
     * HMAC-SHA256 over "name=value" pairs joined by commas, in signed_field_names order.
     */
    public function sign(array $fields): string
    {
        $this->ensureConfigured();

        $pairs = [];
        foreach (explode(',', (string) ($fields['signed_field_names'] ?? '')) as $name) {
            $pairs[] = $name.'='.($fields[$name] ?? '');
        }

        return base64_encode(hash_hmac('sha256', implode(',', $pairs), $this->secretKey, true));
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof DateTimeInterface => $value->format('Y-m-d\TH:i:s\Z'),
            $value instanceof \BackedEnum => (string) $value->value,
            default => (string) $value,
        };
    }

    private function ensureConfigured(): void
    {
        if (empty($this->profileId) || empty($this->accessKey) || empty($this->secretKey)) {
            throw new ConfigurationException('Secure Acceptance is not configured. Set CYBERSOURCE_SA_PROFILE_ID, CYBERSOURCE_SA_ACCESS_KEY and CYBERSOURCE_SA_SECRET_KEY.');
        }
    }
}
