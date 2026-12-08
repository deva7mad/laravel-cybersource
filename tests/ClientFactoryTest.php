<?php

namespace JustGeeky\LaravelCybersource\Tests;

use CyberSource\Api\PaymentsApi;
use CyberSource\ApiClient;
use JustGeeky\LaravelCybersource\ClientFactory;
use JustGeeky\LaravelCybersource\Cybersource;
use JustGeeky\LaravelCybersource\Exceptions\ConfigurationException;
use JustGeeky\LaravelCybersource\Facades\Cybersource as CybersourceFacade;
use PHPUnit\Framework\Attributes\Test;

class ClientFactoryTest extends TestCase
{
    #[Test]
    public function it_registers_the_manager_and_facade(): void
    {
        $this->assertInstanceOf(Cybersource::class, $this->app->make('cybersource'));
        $this->assertSame($this->app->make(Cybersource::class), CybersourceFacade::getFacadeRoot());
        $this->assertSame('sandbox', config('cybersource.environment'));
    }

    #[Test]
    public function it_maps_environments_to_hosts(): void
    {
        $this->assertSame('apitest.cybersource.com', (new ClientFactory(['environment' => 'sandbox']))->host());
        $this->assertSame('api.cybersource.com', (new ClientFactory(['environment' => 'production']))->host());
        $this->assertSame('api.in.cybersource.com', (new ClientFactory(['environment' => 'production', 'host' => 'api.in.cybersource.com']))->host());
        $this->assertTrue((new ClientFactory(['environment' => 'PRODUCTION']))->isProduction());
    }

    #[Test]
    public function it_rejects_unknown_environments(): void
    {
        $this->expectException(ConfigurationException::class);

        (new ClientFactory(['environment' => 'staging']))->host();
    }

    #[Test]
    public function it_builds_an_http_signature_merchant_configuration(): void
    {
        $merchant = $this->app->make(ClientFactory::class)->merchantConfiguration();

        $this->assertSame('HTTP_SIGNATURE', $merchant->getAuthenticationType());
        $this->assertSame('test_merchant', $merchant->getMerchantID());
        $this->assertSame('apitest.cybersource.com', $merchant->getRunEnvironment());
        $this->assertSame('08c94330-f618-42a3-b09d-e1e43be5efda', $merchant->getApiKeyID());
        $this->assertFalse($merchant->getLogConfiguration()->isLoggingEnabled());
    }

    #[Test]
    public function it_builds_a_jwt_merchant_configuration(): void
    {
        $merchant = (new ClientFactory([
            'merchant_id' => 'test_merchant',
            'auth' => ['type' => 'jwt', 'jwt' => ['keys_directory' => '/keys', 'key_password' => 'secret']],
        ]))->merchantConfiguration();

        $this->assertSame('JWT', $merchant->getAuthenticationType());
        $this->assertSame('test_merchant', $merchant->getKeyFileName());
        $this->assertSame('test_merchant', $merchant->getKeyAlias());
        $this->assertSame('/keys', $merchant->getKeysDirectory());
        $this->assertFalse($merchant->isSharedSecretKeyType());
    }

    private const KEY_ID = '08c94330-f618-42a3-b09d-e1e43be5efda';

    private function sharedSecretFactory(array $jwt, array $httpSignature = []): ClientFactory
    {
        return new ClientFactory([
            'merchant_id' => 'test_merchant',
            'auth' => ['type' => 'jwt', 'jwt' => $jwt, 'http_signature' => $httpSignature],
        ]);
    }

    #[Test]
    public function it_builds_a_jwt_shared_secret_merchant_configuration(): void
    {
        $merchant = $this->sharedSecretFactory([
            'key_type' => 'shared_secret',
            'key_id' => self::KEY_ID,
            'secret_key' => base64_encode('rest-shared-secret'),
        ])->merchantConfiguration();

        $this->assertSame('JWT', $merchant->getAuthenticationType());
        $this->assertTrue($merchant->isSharedSecretKeyType());
        $this->assertSame(self::KEY_ID, $merchant->getApiKeyID());
    }

    #[Test]
    public function jwt_shared_secret_produces_a_valid_hs256_token(): void
    {
        $secret = base64_encode(random_bytes(32));
        $merchant = $this->sharedSecretFactory([
            'key_type' => 'SHARED-SECRET',
            'key_id' => self::KEY_ID,
            'secret_key' => $secret,
        ])->merchantConfiguration();

        $token = (new \CyberSource\Authentication\Jwt\JsonWebTokenGenerator($merchant->getLogConfiguration()))
            ->generateToken('/pts/v2/payments', '{"amount":"10.00"}', 'post', $merchant, gmdate(DATE_RFC7231));
        $jwt = preg_replace('/^Bearer\s+/i', '', (string) $token);

        [$header] = explode('.', $jwt);
        $header = json_decode(base64_decode(strtr($header, '-_', '+/')), true);
        $this->assertSame('HS256', $header['alg']);
        $this->assertSame(self::KEY_ID, $header['kid']);

        // Verify the signature independently, with the base64-decoded shared secret.
        $claims = \Firebase\JWT\JWT::decode($jwt, new \Firebase\JWT\Key(base64_decode($secret), 'HS256'));
        $this->assertSame('test_merchant', $claims->{'v-c-merchant-id'} ?? null);

        $this->expectException(\Firebase\JWT\SignatureInvalidException::class);
        \Firebase\JWT\JWT::decode($jwt, new \Firebase\JWT\Key(base64_decode(base64_encode(random_bytes(32))), 'HS256'));
    }

    #[Test]
    public function jwt_shared_secret_falls_back_to_http_signature_keys(): void
    {
        // Configs published before 2.2.0 have no jwt.key_id / jwt.secret_key.
        $merchant = $this->sharedSecretFactory(
            ['key_type' => 'shared_secret'],
            ['key_id' => self::KEY_ID, 'secret_key' => base64_encode('rest-shared-secret')],
        )->merchantConfiguration();

        $this->assertTrue($merchant->isSharedSecretKeyType());
        $this->assertSame(self::KEY_ID, $merchant->getApiKeyID());
    }

    #[Test]
    public function jwt_shared_secret_requires_the_key(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('shared secret');

        $this->sharedSecretFactory(['key_type' => 'shared_secret'])->merchantConfiguration();
    }

    #[Test]
    public function it_rejects_unknown_jwt_key_types(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('CYBERSOURCE_JWT_KEY_TYPE');

        $this->sharedSecretFactory(['key_type' => 'rsa'])->merchantConfiguration();
    }

    #[Test]
    public function the_published_config_supports_shared_secret_jwt(): void
    {
        config([
            'cybersource.auth.type' => 'jwt',
            'cybersource.auth.jwt.key_type' => 'shared_secret',
            'cybersource.auth.jwt.key_id' => self::KEY_ID,
            'cybersource.auth.jwt.secret_key' => base64_encode('rest-shared-secret'),
        ]);
        $this->app->forgetInstance(ClientFactory::class);

        $this->assertTrue($this->app->make(ClientFactory::class)->merchantConfiguration()->isSharedSecretKeyType());
    }

    #[Test]
    public function it_requires_credentials(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('CYBERSOURCE_KEY_ID');

        (new ClientFactory(['merchant_id' => 'm', 'auth' => ['type' => 'http_signature']]))->merchantConfiguration();
    }

    #[Test]
    public function it_requires_a_merchant_id(): void
    {
        $this->expectException(ConfigurationException::class);

        (new ClientFactory([]))->merchantConfiguration();
    }

    #[Test]
    public function it_rejects_unknown_auth_types(): void
    {
        $this->expectException(ConfigurationException::class);

        (new ClientFactory(['merchant_id' => 'm', 'auth' => ['type' => 'oauth']]))->merchantConfiguration();
    }

    #[Test]
    public function it_makes_authenticated_sdk_api_classes(): void
    {
        $factory = $this->app->make(ClientFactory::class);

        $this->assertInstanceOf(PaymentsApi::class, $api = CybersourceFacade::api(PaymentsApi::class));
        $this->assertInstanceOf(ApiClient::class, $api->getApiClient());
        $this->assertSame($factory->apiClient(), $factory->apiClient());
    }
}
