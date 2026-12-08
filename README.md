# Laravel CyberSource

[![Latest Version](https://img.shields.io/packagist/v/deva7mad/laravel-cybersource?label=version)](https://packagist.org/packages/deva7mad/laravel-cybersource)
[![Installs](https://img.shields.io/packagist/dt/deva7mad/laravel-cybersource?label=installs)](https://packagist.org/packages/deva7mad/laravel-cybersource/stats)
[![Installs as a17mad](https://img.shields.io/packagist/dt/a17mad/laravel-cybersource?label=installs%20as%20a17mad%2Flaravel-cybersource)](https://packagist.org/packages/a17mad/laravel-cybersource/stats)
[![Tests](https://github.com/deva7mad/laravel-cybersource/actions/workflows/tests.yml/badge.svg?branch=master)](https://github.com/deva7mad/laravel-cybersource/actions/workflows/tests.yml)
[![License](https://img.shields.io/packagist/l/deva7mad/laravel-cybersource)](LICENSE)

> **Renamed:** this package was published as `a17mad/laravel-cybersource` from 2018 to 2026 (7,400+ installs). That name is now abandoned. Install `deva7mad/laravel-cybersource` instead; it's the same repository.

Laravel integration for the [CyberSource REST API](https://developer.cybersource.com/api-reference-assets/index.html), built on the official [`cybersource/rest-client-php`](https://github.com/CyberSource/cybersource-rest-client-php) SDK.

- **Payments**: authorize, sale, capture, refund, reverse, void
- **Unified Checkout / Microform** capture contexts, so card data goes straight from the browser to CyberSource
- **Secure Acceptance Hosted Checkout**: server-side signed redirects and signature-verified receipts
- Escape hatch to **any SDK API** (tokens, transaction details, reporting…) with credentials already wired

Requires PHP 8.2+, Laravel 10, 11, 12 or 13, and the `gmp` PHP extension (required by the SDK).

> Laravel 10 and 11 no longer receive security fixes, and Composer may refuse to install their newer releases because of security advisories. They are supported so you can move off the 1.x SOAP client, but plan your Laravel upgrade too.

> Upgrading from 1.x? See [UPGRADE.md](UPGRADE.md). 2.x is a rewrite. The SOAP client is gone.

## Installation

```bash
composer require deva7mad/laravel-cybersource
php artisan vendor:publish --tag=cybersource-config
```

Add your credentials to `.env`. REST keys come from **Business Center → Payment Configuration → Key Management** (choose a *REST – Shared Secret* key):

```dotenv
CYBERSOURCE_ENV=sandbox            # or production
CYBERSOURCE_MERCHANT_ID=your_mid
CYBERSOURCE_KEY_ID=xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
CYBERSOURCE_SECRET_KEY=base64secret=

# Only if you use Secure Acceptance Hosted Checkout
CYBERSOURCE_SA_PROFILE_ID=
CYBERSOURCE_SA_ACCESS_KEY=
CYBERSOURCE_SA_SECRET_KEY=
```

To authenticate with a `.p12` certificate instead, set `CYBERSOURCE_AUTH_TYPE=jwt`, place the file in `storage/cybersource/{merchant_id}.p12` and set `CYBERSOURCE_KEY_PASSWORD`.

## Payments

Request arrays use the **exact field names from the CyberSource REST API reference**, so you can copy examples from the docs. They are converted to SDK models for you. Unknown keys are ignored by the SDK, so check spelling against the reference.

```php
use JustGeeky\LaravelCybersource\Facades\Cybersource;

$result = Cybersource::payments()->sale([
    'clientReferenceInformation' => ['code' => $order->number],
    'tokenInformation' => ['transientTokenJwt' => $request->input('transient_token')],
    'orderInformation' => [
        'amountDetails' => ['totalAmount' => $order->total, 'currency' => 'USD'],
        'billTo' => [
            'firstName' => 'Jane', 'lastName' => 'Doe', 'email' => 'jane@example.com',
            'address1' => '1 Market St', 'locality' => 'San Francisco',
            'administrativeArea' => 'CA', 'postalCode' => '94105', 'country' => 'US',
        ],
    ],
]);

if ($result->successful()) {
    $order->markPaid($result->id());
} elseif ($result->requiresReview()) {
    $order->holdForReview($result->id());
} else {
    return back()->withErrors($result->message() ?? 'Payment declined.'); // $result->reason(): INSUFFICIENT_FUND, AVS_FAILED, ...
}
```

CyberSource returns **HTTP 201 for declines**, so a decline is a normal `PaymentResult`. Check `successful()`, `requiresReview()` or `declined()`. Validation, authentication and server errors throw `ApiRequestException`:

```php
use JustGeeky\LaravelCybersource\Exceptions\ApiRequestException;

try {
    $result = Cybersource::payments()->sale($payload);
} catch (ApiRequestException $e) {
    $e->statusCode(); // 400, 401, 502...
    $e->reason();     // MISSING_FIELD, INVALID_DATA...
    $e->details();    // [['field' => 'orderInformation.billTo.country', 'reason' => 'MISSING_FIELD']]
}
```

Other operations:

```php
$payments = Cybersource::payments();

$auth    = $payments->authorize($payload);                       // capture later
$capture = $payments->capture($auth->id(), ['orderInformation' => ['amountDetails' => ['totalAmount' => '49.99', 'currency' => 'USD']]]);
$refund  = $payments->refund($capture->id(), [...]);              // refund a capture
$refund  = $payments->refundPayment($sale->id(), [...]);          // refund a sale() by payment id
$payments->reverse($auth->id(), ['reversalInformation' => ['amountDetails' => ['totalAmount' => '49.99'], 'reason' => 'cancelled']]);
$payments->void($capture->id());                                 // before settlement

$result->get('processorInformation.approvalCode');               // any response field, dot notation
$result->toArray();
```

Every method also accepts the SDK model (`CyberSource\Model\CreatePaymentRequest`, etc.) instead of an array.

## Card capture without PCI scope (Unified Checkout / Microform)

Don't post raw card numbers to your server. Create a capture context, let CyberSource's JavaScript collect the card, then charge the transient token it returns:

```php
// 1. Controller: render checkout
$captureContext = Cybersource::captureContext()->unifiedCheckout([
    'clientVersion' => '0.31',
    'targetOrigins' => [config('app.url')],
    'allowedCardNetworks' => ['VISA', 'MASTERCARD', 'AMEX'],
    'allowedPaymentTypes' => ['PANENTRY', 'GOOGLEPAY', 'APPLEPAY'],
    'country' => 'US',
    'locale' => 'en_US',
    'orderInformation' => ['amountDetails' => ['totalAmount' => $order->total, 'currency' => 'USD']],
]);

return view('checkout', compact('captureContext'));

// 2. Front end loads Unified Checkout with $captureContext and posts back the transient token.

// 3. Charge it
Cybersource::payments()->sale([
    'tokenInformation' => ['transientTokenJwt' => $request->input('transient_token')],
    'orderInformation' => ['amountDetails' => ['totalAmount' => $order->total, 'currency' => 'USD']],
]);
```

`captureContext()->microform([...])` does the same for Microform Integration. `captureContext()->parse($jwt)` verifies a capture context against CyberSource's public key and returns its payload.

## Secure Acceptance Hosted Checkout

The package signs **every field** you pass on the server, so the customer can't change the amount in the browser.

```php
use JustGeeky\LaravelCybersource\Facades\Cybersource;

Route::post('/checkout/{order}/pay', function (Order $order) {
    return Cybersource::secureAcceptance()->redirect([
        'transaction_type' => 'sale',
        'reference_number' => $order->number,
        'amount' => $order->total,
        'currency' => 'USD',
        'bill_to_email' => $order->email,
        'override_custom_receipt_page' => route('cybersource.receipt'),
    ]);
});
```

`redirect()` returns an auto-submitting form. Use `fields($params)` and `endpoint()` if you'd rather render your own.

Handle the reply on your receipt URL. CyberSource POSTs from its own domain, so **exclude the route from CSRF**. Because session cookies are usually `SameSite=Lax`, don't rely on the session there: look the order up by reference number.

```php
use JustGeeky\LaravelCybersource\SecureAcceptance\VerifySignature;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

Route::post('/cybersource/receipt', function (Request $request) {
    $reply = Cybersource::secureAcceptance()->response($request->post()); // throws if the signature is invalid
    $order = Order::where('number', $reply->referenceNumber())->firstOrFail();

    // Signed doesn't mean "the amount you expected": always compare.
    // Process each order once: the same reply can arrive twice (browser + notification URL, or a resend).
    if ($reply->accepted() && ! $order->isPaid() && $reply->amount() === $order->total && $reply->currency() === 'USD') {
        $order->markPaid($reply->transactionId());
    }

    return redirect()->route('orders.show', $order);
})->name('cybersource.receipt')
  ->middleware(VerifySignature::class)          // optional: 403 on bad signature
  ->withoutMiddleware(ValidateCsrfToken::class);
```

`response()` keeps only signed fields. It exposes `decision()`, `accepted()`, `requiresReview()`, `cancelled()`, `reasonCode()`, `message()`, `transactionId()`, `referenceNumber()`, `amount()`, `currency()`, `paymentToken()` and `get($field)`.

### Repeated replies

A valid signed reply can reach you more than once. CyberSource may post it to both the receipt page and your notification URL, and anyone who captured it could send it again. The signature stops anyone from changing the order, amount or decision, but not from resending the same reply. So:

- **Handle each order once.** Check the order isn't already paid before acting, or store `transactionId()` in a unique column.
- **Optionally, reject old replies** by setting `CYBERSOURCE_SA_MAX_REPLY_AGE` (seconds, e.g. `3600`). `response()` then throws `ExpiredReplyException` and `VerifySignature` returns 403 when the signed `signed_date_time` is older than that. It's off by default. Before turning it on, test a full checkout on your profile, including a slow one, so real payments aren't rejected.

To customize the redirect page, run `php artisan vendor:publish --tag=cybersource-views`.

## Anything else in the SDK

```php
use CyberSource\Api\TransactionDetailsApi;

[$transaction] = Cybersource::api(TransactionDetailsApi::class)->getTransaction($id);
```

`api()` returns any `CyberSource\Api\*` class wired with your credentials and environment.

## Logging

The SDK writes its own logs. Enable them with `CYBERSOURCE_LOG=true`. Files go to `storage/logs/cybersource-*.log`, and sensitive data is masked.

## Testing

```bash
composer test
```

Live sandbox tests are opt-in and use your own sandbox keys:

```bash
CYBERSOURCE_INTEGRATION=1 CYBERSOURCE_MERCHANT_ID=... CYBERSOURCE_KEY_ID=... CYBERSOURCE_SECRET_KEY=... \
  vendor/bin/phpunit --group integration
```

## License

MIT
