<?php

namespace JustGeeky\LaravelCybersource\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \JustGeeky\LaravelCybersource\Payments payments()
 * @method static \JustGeeky\LaravelCybersource\CaptureContext captureContext()
 * @method static \JustGeeky\LaravelCybersource\SecureAcceptance\SecureAcceptance secureAcceptance()
 * @method static object api(string $apiClass)
 * @method static \CyberSource\ApiClient apiClient()
 * @method static \JustGeeky\LaravelCybersource\ClientFactory factory()
 *
 * @see \JustGeeky\LaravelCybersource\Cybersource
 */
class Cybersource extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \JustGeeky\LaravelCybersource\Cybersource::class;
    }
}
