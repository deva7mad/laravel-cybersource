<?php

namespace Deva7mad\LaravelCybersource;

use CyberSource\ApiClient;
use CyberSource\Authentication\Core\MerchantConfiguration;
use CyberSource\Configuration;
use CyberSource\Logging\LogConfiguration;
use Deva7mad\LaravelCybersource\Exceptions\ConfigurationException;

/**
 * Turns the Laravel config array into the SDK's MerchantConfiguration,
 * Configuration and ApiClient, and builds SDK API classes on demand.
 */
class ClientFactory
{
    public const HOSTS = [
        'sandbox' => 'apitest.cybersource.com',
        'production' => 'api.cybersource.com',
    ];

    private ?ApiClient $apiClient = null;

    private ?MerchantConfiguration $merchantConfig = null;

    public function __construct(private readonly array $config)
    {
    }

    /**
     * Build any SDK API class (e.g. \CyberSource\Api\PaymentsApi) wired with credentials.
     *
     * @template T of object
     *
     * @param  class-string<T>  $apiClass
     * @return T
     */
    public function make(string $apiClass): object
    {
        return new $apiClass($this->apiClient());
    }

    public function apiClient(): ApiClient
    {
        return $this->apiClient ??= new ApiClient($this->configuration(), $this->merchantConfiguration());
    }

    public function configuration(): Configuration
    {
        $configuration = new Configuration();
        $configuration->setHost($this->host());

        return $configuration;
    }

    public function merchantConfiguration(): MerchantConfiguration
    {
        if ($this->merchantConfig !== null) {
            return $this->merchantConfig;
        }

        $merchantId = $this->config['merchant_id'] ?? null;

        if (empty($merchantId)) {
            throw new ConfigurationException('CYBERSOURCE_MERCHANT_ID is not set.');
        }

        $merchant = new MerchantConfiguration();
        $merchant->setMerchantID($merchantId);
        $merchant->setRunEnvironment($this->host());
        $merchant->setLogConfiguration($this->logConfiguration());

        $type = strtolower((string) ($this->config['auth']['type'] ?? 'http_signature'));

        match ($type) {
            'http_signature' => $this->configureHttpSignature($merchant),
            'jwt' => $this->configureJwt($merchant),
            default => throw new ConfigurationException("Unsupported CYBERSOURCE_AUTH_TYPE [{$type}]. Use \"http_signature\" or \"jwt\"."),
        };

        $merchant->validateMerchantData();

        return $this->merchantConfig = $merchant;
    }

    public function host(): string
    {
        if (! empty($this->config['host'])) {
            return $this->config['host'];
        }

        $environment = strtolower((string) ($this->config['environment'] ?? 'sandbox'));

        return self::HOSTS[$environment]
            ?? throw new ConfigurationException("Unknown CYBERSOURCE_ENV [{$environment}]. Use \"sandbox\" or \"production\", or set CYBERSOURCE_HOST.");
    }

    /** Optional TMS profile id (cybersource.tokens.profile_id); null uses your default profile. */
    public function tokenProfileId(): ?string
    {
        $profileId = $this->config['tokens']['profile_id'] ?? null;

        return $profileId === null || $profileId === '' ? null : (string) $profileId;
    }

    public function isProduction(): bool
    {
        return $this->host() === self::HOSTS['production'];
    }

    private function configureHttpSignature(MerchantConfiguration $merchant): void
    {
        $auth = $this->config['auth']['http_signature'] ?? [];

        if (empty($auth['key_id']) || empty($auth['secret_key'])) {
            throw new ConfigurationException('CYBERSOURCE_KEY_ID and CYBERSOURCE_SECRET_KEY are required for http_signature authentication.');
        }

        $merchant->setAuthenticationType('HTTP_SIGNATURE');
        $merchant->setApiKeyID($auth['key_id']);
        $merchant->setSecretKey($auth['secret_key']);
    }

    private function configureJwt(MerchantConfiguration $merchant): void
    {
        $auth = $this->config['auth']['jwt'] ?? [];
        $keyType = strtolower(str_replace('-', '_', (string) ($auth['key_type'] ?? 'p12')));

        match ($keyType) {
            'p12' => $this->configureJwtP12($merchant, $auth),
            'shared_secret' => $this->configureJwtSharedSecret($merchant, $auth),
            default => throw new ConfigurationException("Unsupported CYBERSOURCE_JWT_KEY_TYPE [{$keyType}]. Use \"p12\" or \"shared_secret\"."),
        };
    }

    /**
     * @param  array<string, mixed>  $auth
     */
    private function configureJwtSharedSecret(MerchantConfiguration $merchant, array $auth): void
    {
        // Configs published before 2.2.0 have no jwt.key_id / jwt.secret_key: fall back to the
        // http_signature values, which come from the same environment variables.
        $signature = $this->config['auth']['http_signature'] ?? [];
        $keyId = ($auth['key_id'] ?? null) ?: ($signature['key_id'] ?? null);
        $secret = ($auth['secret_key'] ?? null) ?: ($signature['secret_key'] ?? null);

        if (empty($keyId) || empty($secret)) {
            throw new ConfigurationException('CYBERSOURCE_KEY_ID and CYBERSOURCE_SECRET_KEY are required for jwt authentication with a shared secret.');
        }

        $merchant->setAuthenticationType('JWT');
        $merchant->setJwtKeyType('SHARED_SECRET');
        $merchant->setApiKeyID($keyId);
        $merchant->setSecretKey($secret);
    }

    /**
     * @param  array<string, mixed>  $auth
     */
    private function configureJwtP12(MerchantConfiguration $merchant, array $auth): void
    {
        if (empty($auth['key_password'])) {
            throw new ConfigurationException('CYBERSOURCE_KEY_PASSWORD is required for jwt authentication with a .p12 certificate.');
        }

        $merchant->setAuthenticationType('JWT');
        $merchant->setJwtKeyType('P12');
        $merchant->setKeysDirectory($auth['keys_directory'] ?? '');
        $merchant->setKeyFileName(($auth['key_file_name'] ?? null) ?: $merchant->getMerchantID());
        $merchant->setKeyAlias(($auth['key_alias'] ?? null) ?: $merchant->getMerchantID());
        $merchant->setKeyPassword($auth['key_password']);
    }

    private function logConfiguration(): LogConfiguration
    {
        $logging = $this->config['logging'] ?? [];
        $directory = rtrim($logging['directory'] ?? sys_get_temp_dir(), '/\\');

        $log = new LogConfiguration();
        $log->enableLogging((bool) ($logging['enabled'] ?? false));
        $log->setDebugLogFile($directory.DIRECTORY_SEPARATOR.'cybersource-debug.log');
        $log->setErrorLogFile($directory.DIRECTORY_SEPARATOR.'cybersource-error.log');
        $log->setLogLevel($logging['level'] ?? 'info');
        $log->enableMasking((bool) ($logging['masking'] ?? true));

        return $log;
    }
}
