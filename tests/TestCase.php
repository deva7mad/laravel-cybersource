<?php

namespace JustGeeky\LaravelCybersource\Tests;

use JustGeeky\LaravelCybersource\CybersourceServiceProvider;
use JustGeeky\LaravelCybersource\Facades\Cybersource;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [CybersourceServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Cybersource' => Cybersource::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cybersource.merchant_id', 'test_merchant');
        $app['config']->set('cybersource.auth.http_signature.key_id', '08c94330-f618-42a3-b09d-e1e43be5efda');
        $app['config']->set('cybersource.auth.http_signature.secret_key', base64_encode('rest-shared-secret'));
        $app['config']->set('cybersource.secure_acceptance.profile_id', 'PROFILE-1');
        $app['config']->set('cybersource.secure_acceptance.access_key', 'ACCESS-1');
        $app['config']->set('cybersource.secure_acceptance.secret_key', 'sa-secret-key');
    }
}
