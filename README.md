<div align="center">

# 💳 Laravel CyberSource

**Take card payments in Laravel with CyberSource: hosted checkout, embedded card fields or direct API calls, behind one facade.**

Built on the official [`cybersource/rest-client-php`](https://github.com/CyberSource/cybersource-rest-client-php) SDK.

[![Latest Version](https://img.shields.io/packagist/v/deva7mad/laravel-cybersource?label=version)](https://packagist.org/packages/deva7mad/laravel-cybersource)
[![Installs](https://img.shields.io/packagist/dt/deva7mad/laravel-cybersource?label=installs)](https://packagist.org/packages/deva7mad/laravel-cybersource/stats)
[![Installs as a17mad](https://img.shields.io/packagist/dt/a17mad/laravel-cybersource?label=installs%20as%20a17mad%2Flaravel-cybersource)](https://packagist.org/packages/a17mad/laravel-cybersource/stats)
[![Tests](https://github.com/deva7mad/laravel-cybersource/actions/workflows/tests.yml/badge.svg?branch=master)](https://github.com/deva7mad/laravel-cybersource/actions/workflows/tests.yml)
[![License](https://img.shields.io/packagist/l/deva7mad/laravel-cybersource)](LICENSE)
[![Docs](https://img.shields.io/badge/docs-site-6366f1)](https://deva7mad.github.io/laravel-cybersource/)

[Quick start](#-quick-start) ·
[Choose a checkout](#-which-checkout-should-i-use) ·
[Payments API](#-payments-api) ·
[Unified Checkout](#-unified-checkout--microform) ·
[Hosted Checkout](#-secure-acceptance-hosted-checkout) ·
[Saved cards](#-saved-cards) ·
[Webhooks](#-webhooks) ·
[Testing](#-testing-your-app) ·
[Configuration](#-configuration) ·
[FAQ](#-faq)

</div>

> [!NOTE]
> **Renamed.** This package was published as `a17mad/laravel-cybersource` from 2018 to 2026 (7,400+ installs). Install `deva7mad/laravel-cybersource` instead; it's the same repository. Since 2.4 the PHP namespace is `Deva7mad\LaravelCybersource` too; the old `JustGeeky\LaravelCybersource` names still work until 3.0. Coming from 1.x (SOAP)? Read [UPGRADE.md](UPGRADE.md).

## ✨ What you get

| | Feature | What it does for you |
|---|---|---|
| 💸 | **Payments API** | Authorize, sale, capture, refund, reverse and void, using the field names from CyberSource's API reference |
| 🛡️ | **Unified Checkout & Microform** | CyberSource's JavaScript collects the card, so card numbers never reach your server |
| 🔁 | **Secure Acceptance Hosted Checkout** | Redirect to CyberSource's payment page. Every field is signed, so customers can't change the amount |
| ✅ | **Verified replies** | Signature checks, a `VerifySignature` middleware and an optional replay guard |
| 🧰 | **Any SDK API** | `Cybersource::api(...)` gives you tokens, transaction details, reporting and more, already authenticated |
| 💾 | **Saved cards** | Save a card while charging it, then charge it again (one-click or subscriptions) with the right stored-credential flags |
| 📬 | **Webhooks** | Verified CyberSource notifications (settlements, refunds, fraud decisions…) as Laravel events |
| 🎭 | **`Cybersource::fake()`** | Test your checkout without network calls: canned approvals, declines and errors, plus assertions |
| 🧪 | **Tested** | PHP 8.2–8.4 × Laravel 10–13 in CI, plus PHPStan and a weekly run against new SDK releases |

## 🚀 Quick start

**1. Install**

```bash
composer require deva7mad/laravel-cybersource
php artisan vendor:publish --tag=cybersource-config
```

**2. Add your REST keys to `.env`.** Get them from **Business Center → Payment Configuration → Key Management** (choose a *REST – Shared Secret* key).

```dotenv
CYBERSOURCE_ENV=sandbox            # or production
CYBERSOURCE_MERCHANT_ID=your_mid
CYBERSOURCE_KEY_ID=xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
CYBERSOURCE_SECRET_KEY=base64secret=
```

**3. Take a payment**

```php
use Deva7mad\LaravelCybersource\Facades\Cybersource;

$result = Cybersource::payments()->sale([
    'clientReferenceInformation' => ['code' => $order->number],
    'tokenInformation' => ['transientTokenJwt' => $request->input('transient_token')],
    'orderInformation' => [
        'amountDetails' => ['totalAmount' => $order->total, 'currency' => 'USD'],
    ],
]);

$result->successful(); // true when the payment went through
```

**4. Check your setup** (optional, but quick):

```bash
php artisan cybersource:check
```

<details>
<summary><b>What it checks</b></summary>

```text
  Configuration
  Environment .................................. ✓ sandbox → apitest.cybersource.com
  Merchant id ............................................................ ✓ my_shop
  Authentication method ........................................... ✓ http_signature
  Key id ............................................................ ✓ 08c9••••efda
  Secret key ................................................. ✓ set (44 characters)
  SDK accepts the configuration .................................................. ✓
  Secure Acceptance ............................................ ✓ profile PROFILE-1
  Webhooks .............................................................. – disabled

  Authentication
  Signed request ..................... ✓ accepted (lookup answered 404, as expected)

  Test payment
  Authorization of 1.00 USD ................ ✓ AUTHORIZED, id 7001019712573664272300
  Reversal .............................................................. ✓ REVERSED

   INFO  All checks passed.
```

1. **Configuration:** what's set, with secrets masked, and whether the SDK accepts it. No network calls.
2. **Authentication:** one signed, read-only request (a lookup of a transaction that doesn't exist). A 401 or 403 means the credentials are wrong, and the command lists the usual causes.
3. **Test payment, sandbox only:** a 1.00 authorization with CyberSource's test card, reversed immediately. It **never runs against production**. Use `--skip-payment` to skip it and `--currency=EGP` to test another currency.

It also flags half-configured Secure Acceptance and webhooks enabled without a signing key. It exits with code 1 when anything fails, so you can run it in CI or a deploy script.

</details>

> [!TIP]
> Requires **PHP 8.2+** with the **`gmp`** extension (the CyberSource SDK needs it), and **Laravel 10, 11, 12 or 13**. Laravel 10 and 11 no longer get security fixes; they're supported so you can move off the 1.x SOAP client.

## 🧭 Which checkout should I use?

| You want… | Use | Card data touches your server? | Effort |
|---|---|---|---|
| The simplest setup: send customers to a CyberSource-hosted page | [Secure Acceptance Hosted Checkout](#-secure-acceptance-hosted-checkout) | ❌ No | ⭐ Low |
| Card fields and wallets (Apple Pay, Google Pay) inside your own page | [Unified Checkout](#-unified-checkout--microform) | ❌ No | ⭐⭐ Medium |
| Full control of a custom card form | [Microform](#-unified-checkout--microform) | ❌ No | ⭐⭐⭐ Higher |
| Charge a saved card, capture, refund or void from your backend | [Payments API](#-payments-api) | Only tokens | ⭐ Low |

<details>
<summary><b>📊 Show this as a diagram</b></summary>

```mermaid
flowchart TD
    A[Customer pays] --> B{Hosted page OK?}
    B -- Yes --> SA[Secure Acceptance<br/>Hosted Checkout]
    B -- No, keep them on my site --> C{Need wallets or a<br/>ready-made form?}
    C -- Yes --> UC[Unified Checkout]
    C -- No, fully custom form --> MF[Microform]
    UC --> P[Payments API<br/>charges the transient token]
    MF --> P
    SA --> R[Signed reply to your<br/>receipt URL]
```

</details>

## 💸 Payments API

Request arrays use the **exact field names from the [CyberSource REST API reference](https://developer.cybersource.com/api-reference-assets/index.html)**, so you can copy examples straight from the docs. They're converted to SDK models for you. Unknown keys are ignored by the SDK, so check spelling against the reference.

```php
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
    return back()->withErrors($result->message() ?? 'Payment declined.');
}
```

> [!IMPORTANT]
> CyberSource returns **HTTP 201 for declines**, so a decline is a normal `PaymentResult`, not an exception. Always check `successful()`, `requiresReview()` or `declined()`.

<details>
<summary><b>📋 All operations</b>: authorize, capture, refund, reverse, void</summary>

```php
$payments = Cybersource::payments();

$auth    = $payments->authorize($payload);                       // hold the money, capture later
$capture = $payments->capture($auth->id(), [
    'orderInformation' => ['amountDetails' => ['totalAmount' => '49.99', 'currency' => 'USD']],
]);
$refund  = $payments->refund($capture->id(), [...]);              // refund a capture
$refund  = $payments->refundPayment($sale->id(), [...]);          // refund a sale() by its payment id
$payments->reverse($auth->id(), [                                // release an uncaptured authorization
    'reversalInformation' => ['amountDetails' => ['totalAmount' => '49.99'], 'reason' => 'cancelled'],
]);
$payments->void($capture->id());                                 // cancel before settlement
```

Every method also accepts the SDK model (`CyberSource\Model\CreatePaymentRequest`, etc.) instead of an array.

</details>

<details>
<summary><b>🔄 Payment lifecycle diagram</b></summary>

```mermaid
stateDiagram-v2
    [*] --> Authorized: authorize()
    [*] --> Captured: sale()
    Authorized --> Captured: capture()
    Authorized --> Reversed: reverse()
    Captured --> Voided: void() before settlement
    Captured --> Refunded: refund()
    Reversed --> [*]
    Voided --> [*]
    Refunded --> [*]
```

</details>

<details>
<summary><b>🔎 Reading results and statuses</b></summary>

```php
$result->id();          // CyberSource payment id: pass it to capture(), refund(), void()
$result->status();      // e.g. AUTHORIZED
$result->reason();      // e.g. INSUFFICIENT_FUND, AVS_FAILED
$result->message();     // human-readable decline message
$result->reference();   // your clientReferenceInformation.code
$result->get('processorInformation.approvalCode'); // any field, dot notation
$result->toArray();
```

| Method | `true` when status is |
|---|---|
| `successful()` | `AUTHORIZED`, `PARTIAL_AUTHORIZED`, `PENDING`, `TRANSMITTED`, `VOIDED`, `REVERSED` |
| `requiresReview()` | `AUTHORIZED_PENDING_REVIEW`, `PENDING_REVIEW` |
| `declined()` | anything else, e.g. `DECLINED`, `AUTHORIZED_RISK_DECLINED`, `INVALID_REQUEST` |

</details>

<details>
<summary><b>⚠️ Handling errors</b></summary>

Validation, authentication and server errors throw `ApiRequestException`:

```php
use Deva7mad\LaravelCybersource\Exceptions\ApiRequestException;

try {
    $result = Cybersource::payments()->sale($payload);
} catch (ApiRequestException $e) {
    $e->statusCode(); // 400, 401, 502...
    $e->reason();     // MISSING_FIELD, INVALID_DATA...
    $e->details();    // [['field' => 'orderInformation.billTo.country', 'reason' => 'MISSING_FIELD']]
}
```

| Exception | When |
|---|---|
| `ApiRequestException` | CyberSource answered with a non-2xx status |
| `ConfigurationException` | Missing or invalid credentials or environment in config |
| `InvalidSignatureException` | A Secure Acceptance reply's signature doesn't match |
| `ExpiredReplyException` | A signed reply is older than `max_reply_age` (only if you enable it) |

All of them extend `CybersourceException`.

</details>

## 🔒 Unified Checkout & Microform

Keep card numbers off your server. Create a **capture context**, let CyberSource's JavaScript collect the card, then charge the **transient token** it gives you.

```php
// 1. Controller: create a capture context for the page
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

// 2. Front end: load Unified Checkout with $captureContext; it posts back a transient token.

// 3. Charge the token
Cybersource::payments()->sale([
    'tokenInformation' => ['transientTokenJwt' => $request->input('transient_token')],
    'orderInformation' => ['amountDetails' => ['totalAmount' => $order->total, 'currency' => 'USD']],
]);
```

<details>
<summary><b>🔄 How the flow works</b></summary>

```mermaid
sequenceDiagram
    participant B as Browser
    participant L as Your Laravel app
    participant C as CyberSource
    L->>C: captureContext()->unifiedCheckout()
    C-->>L: capture context (JWT)
    L-->>B: checkout page + capture context
    B->>C: card details (CyberSource's own fields)
    C-->>B: transient token
    B->>L: POST transient token
    L->>C: payments()->sale(transientTokenJwt)
    C-->>L: PaymentResult
```

</details>

<details>
<summary><b>🧩 Microform and verifying a capture context</b></summary>

```php
$context = Cybersource::captureContext()->microform([...]);   // same idea, for Microform Integration
$payload = Cybersource::captureContext()->parse($jwt);        // verify a capture context against CyberSource's public key
```

</details>

## 🔁 Secure Acceptance Hosted Checkout

Send the customer to CyberSource's payment page. The package signs **every field** on your server, so nobody can change the amount in the browser.

```php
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

`redirect()` returns an auto-submitting form. Use `fields($params)` and `endpoint()` to render your own, or `php artisan vendor:publish --tag=cybersource-views` to customize the page.

Then handle the signed reply on your receipt URL:

```php
use Deva7mad\LaravelCybersource\SecureAcceptance\VerifySignature;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

Route::post('/cybersource/receipt', function (Request $request) {
    $reply = Cybersource::secureAcceptance()->response($request->post()); // throws if the signature is invalid
    $order = Order::where('number', $reply->referenceNumber())->firstOrFail();

    // Signed doesn't mean "the amount you expected": always compare.
    // Process each order once: the same reply can arrive twice.
    if ($reply->accepted() && ! $order->isPaid() && $reply->amount() === $order->total && $reply->currency() === 'USD') {
        $order->markPaid($reply->transactionId());
    }

    return redirect()->route('orders.show', $order);
})->name('cybersource.receipt')
  ->middleware(VerifySignature::class)          // optional: 403 on a bad signature
  ->withoutMiddleware(ValidateCsrfToken::class);
```

> [!WARNING]
> CyberSource POSTs to your receipt URL from its own domain. **Exclude that route from CSRF**, and don't rely on the session there (session cookies are usually `SameSite=Lax`): look the order up by its reference number. On Laravel 10, add the route to `$except` in `app/Http/Middleware/VerifyCsrfToken.php` instead.

<details>
<summary><b>🔄 How the flow works</b></summary>

```mermaid
sequenceDiagram
    participant B as Browser
    participant L as Your Laravel app
    participant C as CyberSource hosted page
    B->>L: POST /checkout/{order}/pay
    L-->>B: auto-submitting form, every field signed
    B->>C: signed fields
    Note over B,C: customer enters card details on CyberSource
    C-->>B: redirect with signed reply
    B->>L: POST /cybersource/receipt
    L->>L: verify signature, compare amount, mark paid once
```

</details>

<details>
<summary><b>📋 What a verified reply gives you</b></summary>

`response()` keeps only signed fields and exposes:

| Method | Returns |
|---|---|
| `decision()` | `ACCEPT`, `REVIEW`, `DECLINE`, `ERROR` or `CANCEL` |
| `accepted()` / `requiresReview()` / `cancelled()` | shortcuts for the decision |
| `transactionId()` | CyberSource transaction id |
| `referenceNumber()` | the `reference_number` you sent (your order) |
| `amount()` / `currency()` | what was actually charged |
| `reasonCode()` / `message()` | why, for declines and errors |
| `paymentToken()` | the saved-card token, if your profile creates one |
| `get($field)` | any other signed field |

</details>

<details>
<summary><b>🔂 Repeated replies and the optional replay guard</b></summary>

A valid signed reply can reach you more than once. CyberSource may post it to both the receipt page and your notification URL, and anyone who captured it could send it again. The signature stops anyone from changing the order, amount or decision, but not from resending the same reply. So:

- **Handle each order once.** Check the order isn't already paid before acting, or store `transactionId()` in a unique column.
- **Optionally, reject old replies** by setting `CYBERSOURCE_SA_MAX_REPLY_AGE` (seconds, e.g. `3600`). `response()` then throws `ExpiredReplyException` and `VerifySignature` returns 403 when the signed `signed_date_time` is older than that. It's off by default. Before turning it on, test a full checkout on your profile, including a slow one, so real payments aren't rejected.

</details>

## 💾 Saved cards

Save a customer's card while charging it, then charge it again later: one-click checkout, subscriptions, or charging a no-show. CyberSource keeps the card; you store only its tokens.

**1. Save the card on a payment**, with the customer's consent:

```php
use Deva7mad\LaravelCybersource\Tokens\StoredCredentials;

$result = Cybersource::payments()->sale(StoredCredentials::save([
    'clientReferenceInformation' => ['code' => $order->number],
    'tokenInformation' => ['transientTokenJwt' => $request->input('transient_token')],
    'orderInformation' => ['amountDetails' => ['totalAmount' => $order->total, 'currency' => 'USD']],
]));

if ($result->successful()) {
    $user->update([
        'cybersource_customer_id' => $result->customerId(),
        'first_card_transaction_id' => $result->networkTransactionId(), // needed for merchant-initiated charges
    ]);
}
```

Pass an existing customer id as the second argument (`StoredCredentials::save($request, $user->cybersource_customer_id)`) to add the card to that customer instead of creating a new one.

**2. Charge a saved card:**

```php
// The customer is present (one-click checkout). Without a card id, their default card is charged.
Cybersource::payments()->sale(StoredCredentials::customerInitiated($user->cybersource_customer_id, [
    'orderInformation' => ['amountDetails' => ['totalAmount' => '19.99', 'currency' => 'USD']],
], $cardId));

// You charge without the customer (a subscription renewal, a delayed charge…)
Cybersource::payments()->sale(StoredCredentials::merchantInitiated(
    $user->cybersource_customer_id,
    ['orderInformation' => ['amountDetails' => ['totalAmount' => '19.99', 'currency' => 'USD']]],
    reason: StoredCredentials::RECURRING_FIXED,
    previousTransactionId: $user->first_card_transaction_id,
));
```

**3. Let customers manage their cards:**

```php
foreach (Cybersource::tokens()->cards($user->cybersource_customer_id) as $card) {
    echo "{$card->brand()} •••• {$card->last4()} {$card->expirationMonth()}/{$card->expirationYear()}";
    // $card->id(), $card->isDefault(), $card->expired()
}

Cybersource::tokens()->makeDefault($customerId, $cardId);
Cybersource::tokens()->deleteCard($customerId, $cardId);
Cybersource::tokens()->deleteCustomer($customerId);   // the customer and all their cards
```

<details>
<summary><b>🏷️ Why the stored-credential flags matter</b></summary>

Card networks need to know whether a card is being saved or reused, and who started the payment. Getting it wrong can lead to declines. The helpers set these fields for you:

| Helper | Sets |
|---|---|
| `save()` | `actionList: TOKEN_CREATE`, `actionTokenTypes`, `initiator.type: customer`, `initiator.credentialStoredOnFile: true` |
| `customerInitiated()` | `paymentInformation.customer.id` (and `paymentInstrument.id`), `initiator.type: customer`, `initiator.storedCredentialUsed: true` |
| `merchantInitiated()` | The same card fields, plus `initiator.type: merchant`, `storedCredentialUsed: true`, `merchantInitiatedTransaction.reason` and `previousTransactionId` |

Reasons for merchant-initiated charges: `RESUBMISSION` (1), `DELAYED_CHARGE` (2), `REAUTHORIZATION_SPLIT_SHIPMENT` (3), `NO_SHOW` (4), `INCREMENTAL_AUTHORIZATION` (5), `PARTIAL_SHIPMENT` (6), `RECURRING_FIXED` (7), `RECURRING_VARIABLE` (8), `INSTALLMENT` (9) and `UNSCHEDULED` (10). `previousTransactionId` is the `networkTransactionId()` of the first, customer-initiated payment.

Everything else in the request (amount, billing address, Decision Manager actions…) is kept as you wrote it. Use `authorize()` instead of `sale()` with any helper to capture later.

</details>

<details>
<summary><b>📋 Tokens API</b></summary>

| Method | Does |
|---|---|
| `cards($customerId, $limit = 20, $offset = 0)` | The customer's saved cards, as `SavedCard` objects |
| `card($customerId, $cardId)` | One saved card |
| `makeDefault($customerId, $cardId)` | The card charged when no card id is given |
| `deleteCard($customerId, $cardId)` | Remove one card |
| `createCustomer([...])` / `customer($id)` / `updateCustomer($id, [...])` / `deleteCustomer($id)` | Manage the customer token |

`SavedCard` has `id()`, `isDefault()`, `brand()` ("Visa", "Mastercard"…), `type()` (CyberSource's code, e.g. `001`), `last4()`, `maskedNumber()`, `expirationMonth()`, `expirationYear()`, `expired()`, `instrumentIdentifierId()` and `get()`.

To use a TMS profile other than your account's default, set `CYBERSOURCE_TMS_PROFILE_ID`.

</details>

## 📬 Webhooks

CyberSource can notify your app about what happens after checkout: captures settling, refunds completing, fraud review decisions, network token updates and more. The package verifies each notification's signature and turns it into a Laravel event.

**1. Enable the routes** in `.env`, with your webhook signing key (step 3 shows how to create one):

```dotenv
CYBERSOURCE_WEBHOOKS=true
CYBERSOURCE_WEBHOOK_KEY_ID=bdc0fe52-091e-b0d6-e053-34b8d30a0504
CYBERSOURCE_WEBHOOK_SECRET=u3qgvoaJ73rLJdPLTU3moxrXyNZA4eo5dklKtIXhsAE=
```

That registers `POST /cybersource/webhook` for notifications and `/cybersource/webhook/health` for CyberSource's health check. Neither is in the `web` middleware group, so no CSRF exclusion is needed.

**2. Listen for the event:**

```php
use Deva7mad\LaravelCybersource\Events\WebhookReceived;
use Illuminate\Support\Facades\Event;

Event::listen(function (WebhookReceived $event) {
    $notification = $event->notification;

    if ($notification->is('payments.refund.status.updated')) {
        Refund::where('cybersource_id', $notification->data('id'))->update(['status' => 'settled']);
    }

    if ($notification->is('risk.casemanagement.decision.*')) {
        // fraud review finished: accept or reject the held order
    }
});
```

Unsigned, forged or stale notifications get a 401 and never reach your listeners. Each rejection is logged with its reason.

> [!IMPORTANT]
> CyberSource retries a notification if your app doesn't answer 2xx, so the same event can arrive more than once. Store `$notification->id()` (it stays the same across retries) and skip ones you've already handled. For slow work, dispatch a queued job from the listener so the response stays fast.

<details>
<summary><b>3. Create the signing key and the subscription</b></summary>

You need two things from CyberSource: a **digital signature key**, which signs notifications, and a **subscription** that says which events to send where. Both are created through CyberSource's REST API, which `Cybersource::api()` gives you already authenticated. These calls follow CyberSource's [webhooks guide](https://developer.cybersource.com/docs/cybs/en-us/webhooks/implementation/all/rest/webhooks.html); they aren't covered by this package's tests.

```php
use CyberSource\Api\CreateNewWebhooksApi;
use CyberSource\Model\CreateWebhook;
use CyberSource\Model\SaveSymEgressKey;
use Deva7mad\LaravelCybersource\Support\Model;

$webhooks = Cybersource::api(CreateNewWebhooksApi::class);
$merchant = config('cybersource.merchant_id');

// The key: put keyInformation.keyId and keyInformation.key in .env (step 1). It expires after a year.
[$key] = $webhooks->saveSymEgressKey(null, null, null, Model::make([
    'clientRequestAction' => 'CREATE',
    'keyInformation' => [
        'provider' => $merchant, 'tenant' => 'nrtd', 'keyType' => 'sharedSecret',
        'organizationId' => $merchant, 'expiryDuration' => '365',
    ],
], SaveSymEgressKey::class));

// The subscription: the health check URL activates it automatically.
[$subscription] = $webhooks->createWebhookSubscription(Model::make([
    'name' => config('app.name'),
    'organizationId' => $merchant,
    'products' => [['productId' => 'payments', 'eventTypes' => [
        'payments.capture.status.updated', 'payments.refund.status.updated',
    ]]],
    'webhookUrl' => route('cybersource.webhook'),
    'healthCheckUrl' => route('cybersource.webhook.health'),
    'securityPolicy' => ['securityType' => 'KEY'],
], CreateWebhook::class));
```

Event types are listed per product in CyberSource's guide, for example `payments.authorization.status.reviewed`, `payments.void.status.accepted`, `risk.casemanagement.decision.accept` and `tms.networktoken.updated`.

</details>

<details>
<summary><b>📋 Reading a notification</b></summary>

| Method | Returns |
|---|---|
| `eventType()` | e.g. `payments.capture.status.updated` |
| `is('payments.refund.*', ...)` | Whether the event type matches any name or wildcard pattern |
| `data()` / `data('id')` | The payload's `data`, or one field of it in dot notation. For payment events, `id` is the transaction id |
| `id()` | A stable id for skipping retries: the notification id, or a hash of the body without the retry counter |
| `retryNumber()` | `0` for the first delivery |
| `webhookId()`, `notificationId()`, `eventDate()`, `organizationId()` | Envelope fields |
| `payload()` | Every payload entry, always as a list |
| `get('any.field')`, `toArray()`, `raw()` | Anything else, or the exact body |

</details>

<details>
<summary><b>🔐 How verification works, and rotating keys</b></summary>

CyberSource sends `v-c-signature: t=<ms>;keyId=<id>;sig=<base64>`. The package checks that `sig` is the HMAC-SHA256 of `t + "." + payload`, keyed with your base64-decoded secret, and compares in constant time. CyberSource's docs sign the notification's `payload` member and some of its integrations sign the whole body, so a signature over either is accepted. The `payload` member is read byte for byte from the original body, because re-encoding the JSON could change it.

The signature time must be within 5 minutes of your server's clock (`CYBERSOURCE_WEBHOOK_TOLERANCE`), which stops old notifications from being replayed. If *every* notification is rejected as `expired`, check your server's clock.

Signing keys expire after a year. To rotate, create the new key, move the old values to `CYBERSOURCE_WEBHOOK_PREVIOUS_KEY_ID` / `CYBERSOURCE_WEBHOOK_PREVIOUS_SECRET`, and put the new ones in the main variables. Notifications signed with either key verify until you remove the old one.

Notifications that use CyberSource's message-level encryption arrive with an encrypted payload. The signature still verifies, but decrypting the payload is up to you.

</details>

<details>
<summary><b>🧪 Testing your webhook handling</b></summary>

`InteractsWithCybersourceWebhooks` posts correctly signed notifications through the real route. It uses your configured key, or a throwaway one, and registers the routes in tests even when `CYBERSOURCE_WEBHOOKS` is off.

```php
use Deva7mad\LaravelCybersource\Testing\InteractsWithCybersourceWebhooks;

class RefundWebhookTest extends TestCase
{
    use InteractsWithCybersourceWebhooks;

    public function test_settled_refunds_are_marked(): void
    {
        $refund = Refund::factory()->create(['cybersource_id' => '7000000000000000000001']);

        $this->postCybersourceWebhook('payments.refund.status.updated', ['id' => '7000000000000000000001'])
            ->assertOk();

        $this->assertSame('settled', $refund->fresh()->status);
    }

    public function test_forged_notifications_are_rejected(): void
    {
        $this->postCybersourceWebhookBody('{"eventType":"payments.refund.status.updated"}', 't=1;keyId=x;sig=AAAA')
            ->assertUnauthorized();
    }
}
```

</details>

## 🧰 Anything else in the SDK

`api()` returns any `CyberSource\Api\*` class with your credentials and environment already set:

```php
use CyberSource\Api\TransactionDetailsApi;

[$transaction] = Cybersource::api(TransactionDetailsApi::class)->getTransaction($id);
```

## 🎭 Testing your app

`Cybersource::fake()` swaps the package for a fake in your tests, like Laravel's `Http::fake()`. Nothing reaches CyberSource, no credentials are needed, and every payment is approved unless you say otherwise:

```php
use Deva7mad\LaravelCybersource\Facades\Cybersource;
use Deva7mad\LaravelCybersource\Testing\FakeResponse;

public function test_checkout_charges_the_order_total(): void
{
    Cybersource::fake();

    $this->post('/checkout', ['transient_token' => 'eyJ...'])->assertRedirect('/thanks');

    Cybersource::assertSent('sale', fn (array $request) =>
        $request['orderInformation']['amountDetails']['totalAmount'] === '49.99'
    );
}

public function test_declined_card_shows_an_error(): void
{
    Cybersource::fake(['sale' => FakeResponse::declined('INSUFFICIENT_FUND')]);

    $this->post('/checkout', ['transient_token' => 'eyJ...'])->assertSessionHasErrors();

    Cybersource::assertNotSent('capture');
}
```

<details>
<summary><b>📋 Canned responses</b></summary>

Key responses by operation: `authorize`, `sale`, `create`, `capture`, `refund`, `refundPayment`, `reverse`, `void`, `unifiedCheckout`, `microform`, or `'*'` for all of them.

**Saved cards are faked too.** The fake keeps an in-memory card store: `sale(StoredCredentials::save(...))` returns token ids and a `networkTransactionId()`, and the card then shows up in `Cybersource::tokens()->cards()`. Declined payments save nothing, and unknown customer or card ids throw a 404 `ApiRequestException`, like CyberSource. Token operations (`createCustomer`, `customer`, `updateCustomer`, `deleteCustomer`, `cards`, `card`, `makeDefault`, `deleteCard`) are recorded for `assertSent()`. To simulate a failure, pass an exception or `FakeResponse::error()` for any of them.

| Response | Result |
|---|---|
| *(nothing)* or `FakeResponse::approved()` | `AUTHORIZED` for payments, `PENDING` for captures and refunds, `REVERSED`, `VOIDED` |
| `FakeResponse::declined('INSUFFICIENT_FUND')` | `DECLINED` with that reason, returned normally, like a real decline |
| `FakeResponse::review()` | `AUTHORIZED_PENDING_REVIEW` |
| `FakeResponse::status('PARTIAL_AUTHORIZED')` | Any status |
| `FakeResponse::error(400, 'MISSING_FIELD', '...')` | Throws `ApiRequestException`, like a real validation, auth or server error |
| `['processorInformation' => ['approvalCode' => '831000']]` | Approved, with these fields added to the response |
| `fn (array $request, string $operation, ?string $id) => ...` | Decide per request: return any of the above |
| `new \RuntimeException(...)` | Thrown, e.g. to simulate a network failure |
| A string, for `unifiedCheckout` / `microform` | Returned as the capture context. By default you get a fake JWT whose payload holds your request |

```php
Cybersource::fake([
    'sale' => fn (array $request) => $request['orderInformation']['amountDetails']['totalAmount'] > 1000
        ? FakeResponse::review()
        : FakeResponse::approved(),
    'refund' => FakeResponse::error(502, 'SERVER_ERROR', 'Processor timeout'),
]);
```

Responses echo your `clientReferenceInformation.code` and amount, and get a 22-digit id shaped like CyberSource's, so code that stores `$result->id()` works unchanged.

</details>

<details>
<summary><b>✅ Assertions</b></summary>

```php
Cybersource::assertSent('capture');
Cybersource::assertSent('capture', fn (array $request, PaymentResult $result, ?string $id) => $id === $order->payment_id);
Cybersource::assertNotSent('refund');
Cybersource::assertSentCount(2);            // all operations
Cybersource::assertSentCount(1, 'sale');    // one operation
Cybersource::assertNothingSent();
Cybersource::recorded('sale');              // [['operation', 'request', 'id', 'result'], ...]
```

Requests are recorded as they would be sent: `sale()` sets `processingInformation.capture = true`, and SDK models are converted to arrays. Calls that throw are recorded too.

</details>

> [!NOTE]
> While faked, `Cybersource::api(...)` throws instead of calling CyberSource for real. Mock those calls yourself. `secureAcceptance()` keeps working normally, because it only signs locally.

## 🔧 Configuration

<details>
<summary><b>All <code>.env</code> settings</b></summary>

| Variable | Default | Purpose |
|---|---|---|
| `CYBERSOURCE_ENV` | `sandbox` | `sandbox` or `production` |
| `CYBERSOURCE_HOST` | — | Override the API host, e.g. a regional endpoint |
| `CYBERSOURCE_MERCHANT_ID` | — | Your merchant id |
| `CYBERSOURCE_AUTH_TYPE` | `http_signature` | `http_signature` or `jwt` |
| `CYBERSOURCE_JWT_KEY_TYPE` | `p12` | With `jwt`: `p12` (certificate) or `shared_secret` (REST shared-secret key) |
| `CYBERSOURCE_KEY_ID` | — | REST shared-secret key id (`http_signature`, or `jwt` + `shared_secret`) |
| `CYBERSOURCE_SECRET_KEY` | — | REST shared secret (`http_signature`, or `jwt` + `shared_secret`) |
| `CYBERSOURCE_KEYS_DIRECTORY` | `storage/cybersource` | Folder with the `.p12` file (JWT auth) |
| `CYBERSOURCE_KEY_FILE_NAME` | merchant id | `.p12` file name without the extension |
| `CYBERSOURCE_KEY_ALIAS` | merchant id | Key alias inside the `.p12` |
| `CYBERSOURCE_KEY_PASSWORD` | — | `.p12` password (required for JWT auth) |
| `CYBERSOURCE_LOG` | `false` | Write SDK logs to `storage/logs/cybersource-*.log` (sensitive data masked) |
| `CYBERSOURCE_LOG_LEVEL` | `info` | SDK log level |
| `CYBERSOURCE_SA_PROFILE_ID` | — | Secure Acceptance profile id |
| `CYBERSOURCE_SA_ACCESS_KEY` | — | Secure Acceptance access key |
| `CYBERSOURCE_SA_SECRET_KEY` | — | Secure Acceptance secret key |
| `CYBERSOURCE_SA_LOCALE` | `en` | Hosted page language |
| `CYBERSOURCE_SA_ENDPOINT` | from `CYBERSOURCE_ENV` | Override the hosted checkout URL |
| `CYBERSOURCE_SA_MAX_REPLY_AGE` | off | Reject signed replies older than this many seconds |
| `CYBERSOURCE_TMS_PROFILE_ID` | your default | Token Management Service profile for saved cards |
| `CYBERSOURCE_WEBHOOKS` | `false` | Register the webhook and health check routes |
| `CYBERSOURCE_WEBHOOK_PATH` | `cybersource/webhook` | Webhook route path (the health check is `{path}/health`) |
| `CYBERSOURCE_WEBHOOK_KEY_ID` | — | Webhook digital signature key id |
| `CYBERSOURCE_WEBHOOK_SECRET` | — | Webhook digital signature key (base64) |
| `CYBERSOURCE_WEBHOOK_PREVIOUS_KEY_ID` / `_SECRET` | — | The old key while rotating (keys expire yearly) |
| `CYBERSOURCE_WEBHOOK_TOLERANCE` | `300` | Seconds a signature time may differ from now; empty disables |

Secure Acceptance keys come from **Business Center → Payment Configuration → Secure Acceptance Settings**. They're separate from the REST keys.

</details>

<details>
<summary><b>🔑 Choosing an authentication method</b></summary>

| Method | `.env` | Key from Business Center |
|---|---|---|
| **HTTP signature** (default) | `CYBERSOURCE_AUTH_TYPE=http_signature` | REST – Shared Secret |
| **JWT with shared secret** | `CYBERSOURCE_AUTH_TYPE=jwt`<br>`CYBERSOURCE_JWT_KEY_TYPE=shared_secret` | REST – Shared Secret (the same key) |
| **JWT with certificate** | `CYBERSOURCE_AUTH_TYPE=jwt`<br>`CYBERSOURCE_KEY_PASSWORD=...` | REST – Certificate (`.p12`) |

Both shared-secret methods use `CYBERSOURCE_KEY_ID` and `CYBERSOURCE_SECRET_KEY`, so switching between them only takes changing `.env`. JWT with a shared secret signs each request as an HS256 token. With a certificate, put the file at `storage/cybersource/{merchant_id}.p12`, or point `CYBERSOURCE_KEYS_DIRECTORY` and `CYBERSOURCE_KEY_FILE_NAME` at it.

</details>

## 🧪 Compatibility

Tested in CI on every push:

| | PHP 8.2 | PHP 8.3 | PHP 8.4 |
|---|:---:|:---:|:---:|
| **Laravel 13** | — | ✅ | ✅ |
| **Laravel 12** | ✅ | — | ✅ |
| **Laravel 11** | ✅ | — | ✅ |
| **Laravel 10** | ✅ | ✅ | — |

Laravel 13 needs PHP 8.3+. The other gaps are combinations CI skips to stay fast; they're expected to work.

## ❓ FAQ

<details>
<summary><b>I get <code>401 Authentication Failed</code></b></summary>

Run `php artisan cybersource:check`: it shows what's configured and tests the credentials with one read-only request. The usual causes are:

- `CYBERSOURCE_ENV` doesn't match where the keys were created (sandbox keys don't work in production).
- The key isn't a **REST – Shared Secret** key.
- `CYBERSOURCE_MERCHANT_ID` isn't the merchant the key belongs to.
- HTTP-signature auth also fails if your server clock is more than a few minutes off.

</details>

<details>
<summary><b>Composer says <code>ext-gmp</code> is missing</b></summary>

The official CyberSource SDK requires the PHP `gmp` extension. Install it (e.g. `apt install php8.3-gmp`, or enable `extension=gmp` in `php.ini` on Windows) and run Composer again.

</details>

<details>
<summary><b>My receipt route returns 419</b></summary>

That's Laravel's CSRF protection. CyberSource can't send your CSRF token, so exclude the receipt route (see the warning in [Hosted Checkout](#-secure-acceptance-hosted-checkout)). The signature check replaces CSRF protection there.

</details>

<details>
<summary><b>A declined card didn't throw an exception</b></summary>

That's expected. CyberSource answers declines with HTTP 201 and `status: DECLINED`, so you get a normal `PaymentResult`. Check `$result->successful()` or `$result->declined()`.

</details>

<details>
<summary><b>How do I test without real money?</b></summary>

In automated tests, use [`Cybersource::fake()`](#-testing-your-app): no network and no credentials. To try the real thing, use `CYBERSOURCE_ENV=sandbox` with sandbox keys from a free account at [developer.cybersource.com](https://developer.cybersource.com/), and CyberSource's test card numbers (e.g. `4111 1111 1111 1111`).

</details>

## 💻 Development

```bash
composer test                  # unit tests
vendor/bin/phpstan analyse     # static analysis
```

Live sandbox tests are opt-in and use your own sandbox keys:

```bash
CYBERSOURCE_INTEGRATION=1 CYBERSOURCE_MERCHANT_ID=... CYBERSOURCE_KEY_ID=... CYBERSOURCE_SECRET_KEY=... \
  vendor/bin/phpunit --group integration
```

Add `CYBERSOURCE_AUTH_TYPE=jwt CYBERSOURCE_JWT_KEY_TYPE=shared_secret` to run them with JWT auth.

## 🤝 Contributing & security

Contributions are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). Found a vulnerability? Please report it privately as described in [SECURITY.md](SECURITY.md), not in a public issue.

See [CHANGELOG.md](CHANGELOG.md) for release notes and [UPGRADE.md](UPGRADE.md) for upgrading from 1.x.

## 📄 License

MIT © [Ahmad Elkenany](https://github.com/deva7mad)
