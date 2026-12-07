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
