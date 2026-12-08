<?php

/*
 * Deprecated: the package used the JustGeeky\LaravelCybersource namespace until 2.3.x.
 * Each class that existed then keeps its old name as an alias of the new
 * Deva7mad\LaravelCybersource class, so existing apps keep working. Removed in 3.0.
 *
 * The aliases are registered up front rather than on first use: PHP doesn't autoload
 * for `catch`, `instanceof` or parameter types, so a lazy alias would silently stop
 * old `catch (\JustGeeky\...\ApiRequestException $e)` blocks from matching.
 */
foreach ([
    'CaptureContext',
    'ClientFactory',
    'Cybersource',
    'CybersourceServiceProvider',
    'Exceptions\\ApiRequestException',
    'Exceptions\\ConfigurationException',
    'Exceptions\\CybersourceException',
    'Exceptions\\ExpiredReplyException',
    'Exceptions\\InvalidSignatureException',
    'Facades\\Cybersource',
    'PaymentResult',
    'Payments',
    'SecureAcceptance\\SecureAcceptance',
    'SecureAcceptance\\SecureAcceptanceResponse',
    'SecureAcceptance\\VerifySignature',
    'Support\\Model',
    'Testing\\CybersourceFake',
    'Testing\\FakeCaptureContext',
    'Testing\\FakePayments',
    'Testing\\FakeResponse',
] as $deva7madCybersourceClass) {
    if (! class_exists('JustGeeky\\LaravelCybersource\\'.$deva7madCybersourceClass, false)) {
        class_alias('Deva7mad\\LaravelCybersource\\'.$deva7madCybersourceClass, 'JustGeeky\\LaravelCybersource\\'.$deva7madCybersourceClass);
    }
}

unset($deva7madCybersourceClass);
