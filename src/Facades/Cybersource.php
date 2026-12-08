<?php

namespace JustGeeky\LaravelCybersource\Facades;

use Illuminate\Support\Facades\Facade;
use JustGeeky\LaravelCybersource\SecureAcceptance\SecureAcceptance;
use JustGeeky\LaravelCybersource\Testing\CybersourceFake;

/**
 * @method static \JustGeeky\LaravelCybersource\Payments payments()
 * @method static \JustGeeky\LaravelCybersource\CaptureContext captureContext()
 * @method static \JustGeeky\LaravelCybersource\SecureAcceptance\SecureAcceptance secureAcceptance()
 * @method static object api(string $apiClass)
 * @method static \CyberSource\ApiClient apiClient()
 * @method static \JustGeeky\LaravelCybersource\ClientFactory factory()
 * @method static array recorded(string|null $operation = null)
 * @method static void assertSent(string $operation, callable|null $callback = null)
 * @method static void assertNotSent(string $operation, callable|null $callback = null)
 * @method static void assertSentCount(int $count, string|null $operation = null)
 * @method static void assertNothingSent()
 *
 * @see \JustGeeky\LaravelCybersource\Cybersource
 * @see \JustGeeky\LaravelCybersource\Testing\CybersourceFake
 */
class Cybersource extends Facade
{
    /**
     * Swap in a fake for tests: no network calls, canned responses, recorded requests.
     * Every payment is approved unless you say otherwise.
     *
     *   Cybersource::fake(['sale' => FakeResponse::declined('INSUFFICIENT_FUND')]);
     *
     * @param  array<string, mixed>  $responses  keyed by operation (authorize, sale, capture, …, or '*')
     */
    public static function fake(array $responses = []): CybersourceFake
    {
        $root = static::getFacadeRoot();

        if ($root instanceof CybersourceFake) {
            return $root->fake($responses);
        }

        $app = static::getFacadeApplication();
        $fake = new CybersourceFake($responses, fn () => $app->make(SecureAcceptance::class));
        static::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return \JustGeeky\LaravelCybersource\Cybersource::class;
    }
}
