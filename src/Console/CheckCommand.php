<?php

namespace Deva7mad\LaravelCybersource\Console;

use CyberSource\Api\TransactionDetailsApi;
use CyberSource\ApiException;
use Deva7mad\LaravelCybersource\ClientFactory;
use Deva7mad\LaravelCybersource\Cybersource;
use Deva7mad\LaravelCybersource\Exceptions\ApiRequestException;
use Deva7mad\LaravelCybersource\Exceptions\CybersourceException;
use Deva7mad\LaravelCybersource\Webhooks\WebhookVerifier;
use Illuminate\Console\Command;
use Throwable;

/**
 * php artisan cybersource:check
 *
 * 1. Configuration: what is set, and whether the SDK accepts it (no network).
 * 2. Authentication: one signed, read-only request (a lookup of a transaction that doesn't
 *    exist). 401/403 means the credentials are wrong; any other answer means they work.
 * 3. Payment, sandbox only: a 1.00 authorization with CyberSource's test card, then a
 *    reversal. Never runs against production.
 */
class CheckCommand extends Command
{
    protected $signature = 'cybersource:check
        {--skip-payment : Skip the sandbox authorization and reversal}
        {--currency=USD : Currency for the sandbox authorization}';

    protected $description = 'Check your CyberSource configuration and credentials, and run a test payment in sandbox';

    private bool $failed = false;

    public function handle(ClientFactory $factory, Cybersource $cybersource): int
    {
        $config = (array) config('cybersource', []);

        $this->newLine();
        $this->line('  <options=bold>Configuration</>');
        $configured = $this->checkConfiguration($factory, $config);

        $this->newLine();
        $this->line('  <options=bold>Authentication</>');
        $authenticated = $configured && $this->checkAuthentication($factory);

        $this->newLine();
        $this->line('  <options=bold>Test payment</>');
        $this->checkPayment($factory, $cybersource, $authenticated);

        $this->newLine();
        if ($this->failed) {
            $this->components->error('Some checks failed. See the hints above.');

            return self::FAILURE;
        }

        $this->components->info('All checks passed.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function checkConfiguration(ClientFactory $factory, array $config): bool
    {
        try {
            $host = $factory->host();
            $this->ok('Environment', ($config['environment'] ?? 'sandbox').' → '.$host);
        } catch (Throwable $e) {
            return $this->bad('Environment', $e->getMessage());
        }

        $merchant = (string) ($config['merchant_id'] ?? '');
        $merchant === '' ? $this->bad('Merchant id', 'CYBERSOURCE_MERCHANT_ID is not set.') : $this->ok('Merchant id', $merchant);

        $type = strtolower((string) ($config['auth']['type'] ?? 'http_signature'));
        $keyType = strtolower((string) ($config['auth']['jwt']['key_type'] ?? 'p12'));
        $this->ok('Authentication method', $type === 'jwt' ? "jwt ({$keyType})" : $type);

        if ($type === 'jwt' && $keyType === 'p12') {
            $jwt = (array) ($config['auth']['jwt'] ?? []);
            $file = rtrim((string) ($jwt['keys_directory'] ?? ''), '/\\').DIRECTORY_SEPARATOR.(($jwt['key_file_name'] ?? null) ?: $merchant).'.p12';
            is_file($file) ? $this->ok('Certificate', $file) : $this->bad('Certificate', "{$file} not found.");
        } else {
            $signature = (array) ($config['auth']['http_signature'] ?? []);
            $keyId = (string) (($config['auth']['jwt']['key_id'] ?? null) ?: ($signature['key_id'] ?? ''));
            $secret = (string) (($config['auth']['jwt']['secret_key'] ?? null) ?: ($signature['secret_key'] ?? ''));
            $keyId === '' ? $this->bad('Key id', 'CYBERSOURCE_KEY_ID is not set.') : $this->ok('Key id', self::mask($keyId));
            $secret === '' ? $this->bad('Secret key', 'CYBERSOURCE_SECRET_KEY is not set.') : $this->ok('Secret key', 'set ('.strlen($secret).' characters)');
            if ($secret !== '' && base64_decode($secret, true) === false) {
                $this->bad('Secret key', 'is not valid base64. Copy the shared secret exactly as Business Center shows it.');
            }
        }

        extension_loaded('gmp')
            ? $this->ok('PHP gmp extension', 'loaded')
            : $this->caution('PHP gmp extension', 'not loaded. The CyberSource SDK requires it; some features fail without it.');

        try {
            $factory->merchantConfiguration();
            $this->ok('SDK accepts the configuration');
        } catch (Throwable $e) {
            return $this->bad('SDK accepts the configuration', $e->getMessage());
        }

        $sa = (array) ($config['secure_acceptance'] ?? []);
        $saSet = array_filter([$sa['profile_id'] ?? null, $sa['access_key'] ?? null, $sa['secret_key'] ?? null]);
        match (count($saSet)) {
            0 => $this->note('Secure Acceptance', 'not configured (only needed for Hosted Checkout)'),
            3 => $this->ok('Secure Acceptance', 'profile '.$sa['profile_id']),
            default => $this->bad('Secure Acceptance', 'partly configured: set CYBERSOURCE_SA_PROFILE_ID, CYBERSOURCE_SA_ACCESS_KEY and CYBERSOURCE_SA_SECRET_KEY.'),
        };

        $webhooks = (array) ($config['webhooks'] ?? []);
        if ($webhooks['enabled'] ?? false) {
            try {
                WebhookVerifier::fromConfig($webhooks)->hasKeys()
                    ? $this->ok('Webhooks', 'enabled at /'.trim((string) ($webhooks['path'] ?? ''), '/'))
                    : $this->bad('Webhooks', 'enabled, but CYBERSOURCE_WEBHOOK_KEY_ID / CYBERSOURCE_WEBHOOK_SECRET are not set, so every notification will be rejected.');
            } catch (Throwable $e) {
                $this->bad('Webhooks', $e->getMessage());
            }
        } else {
            $this->note('Webhooks', 'disabled');
        }

        return true;
    }

    private function checkAuthentication(ClientFactory $factory): bool
    {
        try {
            $factory->make(TransactionDetailsApi::class)->getTransaction('0000000000000000000000');
        } catch (ApiException $e) {
            return $this->authResult((int) $e->getCode(), CybersourceException::fromApiException($e)->getMessage());
        } catch (ApiRequestException $e) {
            return $this->authResult($e->statusCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->bad('Signed request', 'could not reach CyberSource: '.$e->getMessage());
        }

        return $this->ok('Signed request', 'accepted');
    }

    private function authResult(int $status, string $message): bool
    {
        if ($status === 401 || $status === 403) {
            return $this->bad('Signed request', "rejected ({$status}: {$message})", [
                'Sandbox keys only work with CYBERSOURCE_ENV=sandbox, production keys only with production.',
                'Use a "REST – Shared Secret" key (or a .p12 certificate with CYBERSOURCE_AUTH_TYPE=jwt), not a SOAP or Secure Acceptance key.',
                'Check that CYBERSOURCE_MERCHANT_ID is the merchant the key belongs to.',
                'Signatures expire quickly: make sure this server\'s clock is correct.',
            ]);
        }

        if ($status === 0 || $status >= 500) {
            return $this->bad('Signed request', "no usable answer from CyberSource ({$status}: {$message})");
        }

        // A 404 (or any other client answer) means CyberSource authenticated the request.
        return $this->ok('Signed request', "accepted (lookup answered {$status}, as expected)");
    }

    private function checkPayment(ClientFactory $factory, Cybersource $cybersource, bool $authenticated): void
    {
        if ($this->option('skip-payment')) {
            $this->note('Authorization and reversal', 'skipped (--skip-payment)');

            return;
        }

        if (! $authenticated) {
            $this->note('Authorization and reversal', 'skipped until authentication works');

            return;
        }

        if ($factory->host() !== ClientFactory::HOSTS['sandbox']) {
            $this->note('Authorization and reversal', 'skipped: only runs in sandbox, never against production');

            return;
        }

        $currency = strtoupper((string) $this->option('currency'));
        $reference = 'cybersource-check-'.date('YmdHis');

        try {
            $auth = $cybersource->payments()->authorize([
                'clientReferenceInformation' => ['code' => $reference],
                'paymentInformation' => ['card' => ['number' => '4111111111111111', 'expirationMonth' => '12', 'expirationYear' => (string) ((int) date('Y') + 3)]],
                'orderInformation' => [
                    'amountDetails' => ['totalAmount' => '1.00', 'currency' => $currency],
                    'billTo' => [
                        'firstName' => 'John', 'lastName' => 'Doe', 'address1' => '1 Market St', 'locality' => 'San Francisco',
                        'administrativeArea' => 'CA', 'postalCode' => '94105', 'country' => 'US',
                        'email' => 'test@cybs.com', 'phoneNumber' => '4158880000',
                    ],
                ],
            ]);
        } catch (ApiRequestException $e) {
            $details = array_map(fn (array $d) => ($d['field'] ?? '?').': '.($d['reason'] ?? '?'), $e->details());
            $this->bad('Authorization of 1.00 '.$currency, "{$e->statusCode()} {$e->reason()}: {$e->getMessage()}", $details);

            return;
        } catch (Throwable $e) {
            $this->bad('Authorization of 1.00 '.$currency, $e->getMessage());

            return;
        }

        if (! $auth->successful()) {
            $this->bad('Authorization of 1.00 '.$currency, ($auth->status() ?? 'no status').($auth->reason() ? ' ('.$auth->reason().')' : ''), [
                'Some sandbox processors only accept certain currencies: try --currency=USD.',
            ]);

            return;
        }

        $this->ok('Authorization of 1.00 '.$currency, "{$auth->status()}, id {$auth->id()}");

        try {
            $reversal = $cybersource->payments()->reverse((string) $auth->id(), [
                'clientReferenceInformation' => ['code' => $reference],
                'reversalInformation' => ['amountDetails' => ['totalAmount' => '1.00'], 'reason' => 'cybersource:check'],
            ]);
            $reversal->successful()
                ? $this->ok('Reversal', (string) $reversal->status())
                : $this->bad('Reversal', ($reversal->status() ?? 'no status').($reversal->reason() ? ' ('.$reversal->reason().')' : ''));
        } catch (Throwable $e) {
            $this->bad('Reversal', $e->getMessage());
        }
    }

    private function ok(string $label, string $detail = ''): bool
    {
        $this->components->twoColumnDetail($label, trim('<fg=green>✓</> '.$detail));

        return true;
    }

    /**
     * @param  list<string>  $hints
     */
    private function bad(string $label, string $detail, array $hints = []): bool
    {
        $this->failed = true;
        $this->components->twoColumnDetail($label, '<fg=red>✗</> '.$detail);
        foreach ($hints as $hint) {
            $this->line('    <fg=gray>→ '.$hint.'</>');
        }

        return false;
    }

    private function caution(string $label, string $detail): void
    {
        $this->components->twoColumnDetail($label, '<fg=yellow>!</> '.$detail);
    }

    private function note(string $label, string $detail): void
    {
        $this->components->twoColumnDetail($label, '<fg=gray>– '.$detail.'</>');
    }

    private static function mask(string $value): string
    {
        return strlen($value) <= 8 ? str_repeat('•', strlen($value)) : substr($value, 0, 4).str_repeat('•', 4).substr($value, -4);
    }
}
