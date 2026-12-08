<?php

namespace Deva7mad\LaravelCybersource\Tests;

use Deva7mad\LaravelCybersource\Cybersource;
use Deva7mad\LaravelCybersource\Exceptions\ApiRequestException;
use Deva7mad\LaravelCybersource\SecureAcceptance\SecureAcceptance;
use Deva7mad\LaravelCybersource\Testing\FakeResponse;
use PHPUnit\Framework\Attributes\Test;

/**
 * Apps written against the pre-2.4 JustGeeky\LaravelCybersource namespace must keep working.
 */
class DeprecatedNamespaceTest extends TestCase
{
    #[Test]
    public function old_class_names_are_aliases_of_the_new_ones(): void
    {
        $this->assertTrue(class_exists('JustGeeky\LaravelCybersource\Cybersource'));
        $this->assertSame(
            (new \ReflectionClass('JustGeeky\LaravelCybersource\PaymentResult'))->getName(),
            \Deva7mad\LaravelCybersource\PaymentResult::class,
        );
        $this->assertFalse(class_exists('JustGeeky\LaravelCybersource\DoesNotExist'));
        $this->assertFalse(class_exists('JustGeeky\Other\Cybersource'));
    }

    #[Test]
    public function every_class_from_2_3_has_its_old_name_registered_up_front(): void
    {
        // class_exists(..., false) does not autoload: the alias must already exist.
        foreach (['Cybersource', 'Payments', 'PaymentResult', 'Exceptions\ApiRequestException', 'Exceptions\CybersourceException',
            'SecureAcceptance\VerifySignature', 'Facades\Cybersource', 'Testing\FakeResponse'] as $class) {
            $this->assertTrue(class_exists('JustGeeky\LaravelCybersource\\'.$class, false), "{$class} has no old-name alias");
        }
    }

    #[Test]
    public function old_names_work_in_type_hints_and_instanceof(): void
    {
        $typed = fn (\JustGeeky\LaravelCybersource\PaymentResult $result) => $result->status();
        $result = new \Deva7mad\LaravelCybersource\PaymentResult(['status' => 'AUTHORIZED']);

        $this->assertSame('AUTHORIZED', $typed($result));
        $this->assertInstanceOf(\JustGeeky\LaravelCybersource\PaymentResult::class, $result);
    }

    #[Test]
    public function the_container_resolves_old_names_to_the_same_services(): void
    {
        $this->assertSame($this->app->make(Cybersource::class), $this->app->make('JustGeeky\LaravelCybersource\Cybersource'));
        $this->assertSame($this->app->make(SecureAcceptance::class), $this->app->make('JustGeeky\LaravelCybersource\SecureAcceptance\SecureAcceptance'));
    }

    #[Test]
    public function the_old_facade_and_exceptions_still_work(): void
    {
        $facade = 'JustGeeky\LaravelCybersource\Facades\Cybersource';
        $facade::fake(['sale' => FakeResponse::error(400, 'MISSING_FIELD')]);

        try {
            $facade::payments()->sale(['orderInformation' => ['amountDetails' => ['totalAmount' => '1.00', 'currency' => 'USD']]]);
            $this->fail('Expected an exception');
        } catch (\JustGeeky\LaravelCybersource\Exceptions\ApiRequestException $e) {
            $this->assertInstanceOf(ApiRequestException::class, $e);
        }

        $facade::assertSent('sale');
    }
}
