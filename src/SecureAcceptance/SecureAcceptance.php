<?php

namespace JustGeeky\LaravelCybersource\SecureAcceptance;

use DateTimeInterface;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use JustGeeky\LaravelCybersource\Exceptions\ConfigurationException;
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
    ) {
    }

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
     * Verify and return a typed response, or throw InvalidSignatureException.
     */
    public function response(array $payload): SecureAcceptanceResponse
    {
        if (! $this->verify($payload)) {
            throw new InvalidSignatureException('Secure Acceptance signature is invalid.');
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
