# Changelog

## 2.7.1 - 2026-12-08

### Fixed
- **Readable JWT authentication errors.** When CyberSource rejects JWT credentials, it nests a JSON string in `response.rmsg`. `ApiRequestException` now shows `UNAUTHORIZED USER` instead of the raw `{"error":"UNAUTHORIZED_USER",…}`, and `reason()` returns `UNAUTHORIZED_USER`. This also affects `php artisan cybersource:check`. Verified against a live sandbox response.

## 2.7.0 - 2026-12-08

### Added
- **`php artisan cybersource:check`** checks your setup in three steps:
  - **Configuration:** what's set, with secrets masked, and whether the SDK accepts it.
  - **Authentication:** one signed, read-only request; 401/403 means wrong credentials, with the usual causes listed.
  - **Test payment, sandbox only:** a 1.00 authorization with the test card, reversed immediately. It never runs against production.

  It also flags half-configured Secure Acceptance and webhooks without a signing key. Options: `--skip-payment` and `--currency=`. It exits 1 on any failure.

### Changed
- `illuminate/console` is now a declared dependency (it was already part of every Laravel app).

## 2.6.0 - 2026-12-08

### Added
- **Saved cards.** `Tokens\StoredCredentials` builds payment requests that save a card (`save()`), charge a saved card with the customer present (`customerInitiated()`), or charge it without them (`merchantInitiated()` with a reason and the first payment's network transaction id). It sets the stored-credential fields card networks require.
- `PaymentResult::customerId()`, `paymentInstrumentId()`, `instrumentIdentifierId()` and `networkTransactionId()`.
- `Cybersource::tokens()`: `cards()`, `card()`, `makeDefault()`, `deleteCard()`, `createCustomer()`, `customer()`, `updateCustomer()` and `deleteCustomer()`. Cards come back as `SavedCard` objects (`brand()`, `last4()`, `expired()`, `isDefault()`…).
- `CYBERSOURCE_TMS_PROFILE_ID` for a non-default TMS profile.
- `Cybersource::fake()` keeps an in-memory card store: saving payments create tokens, `tokens()` reads and changes them, unknown ids answer 404, and token operations are recorded and can be failed on purpose.

## 2.5.0 - 2026-12-08

### Added
- **Webhooks.** With `CYBERSOURCE_WEBHOOKS=true`, `POST /cybersource/webhook` verifies each notification's `v-c-signature` and fires `Deva7mad\LaravelCybersource\Events\WebhookReceived`. `/cybersource/webhook/health` answers CyberSource's health check.
  - `WebhookVerifier` computes HMAC-SHA256 over `t.payload` with the base64-decoded key, accepting a signature over the payload member or the raw body. It compares in constant time and has a 5-minute timestamp window (`CYBERSOURCE_WEBHOOK_TOLERANCE`). It supports two keys for yearly rotation and reads the payload member byte for byte. It verifies CyberSource's documented example.
  - `Notification`: `eventType()`, `is()` with wildcards, `data()`, `payload()`, `id()` for skipping retries, and envelope fields.
  - Rejections answer 401 and are logged with a reason (`InvalidWebhookException::reason()`).
  - `Testing\InteractsWithCybersourceWebhooks`: `postCybersourceWebhook()` and `postCybersourceWebhookBody()` for app tests.
- README "Webhooks" section, including how to create the signing key and the subscription through `Cybersource::api()`.

## 2.4.0 - 2026-12-08

### Changed
- **The PHP namespace is now `Deva7mad\LaravelCybersource`**, matching the package name. It was `JustGeeky\LaravelCybersource`.

### Deprecated
- The `JustGeeky\LaravelCybersource` namespace. Every class from 2.3 keeps working under its old name (including in `catch`, `instanceof` and type hints), and the container resolves the old service names to the same singletons. It will be removed in 3.0. See [UPGRADE.md](UPGRADE.md).

## 2.3.0 - 2026-12-08

### Added
- **`Cybersource::fake()`** for testing your app without network calls or credentials, like Laravel's `Http::fake()`. Every payment is approved unless you say otherwise.
  - Canned responses per operation (or `'*'`): `FakeResponse::approved()`, `declined($reason)`, `review()`, `status($status)`, `error($httpStatus, $reason, $message)`, plus arrays of response fields, closures, `PaymentResult`s and exceptions.
  - Realistic defaults: `AUTHORIZED` / `PENDING` / `REVERSED` / `VOIDED` by operation, 22-digit ids, your reference and amount echoed back.
  - Assertions: `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()` and `recorded()`.
  - Capture contexts return a fake JWT that `parse()` can read.
  - `api()` throws while faked, so an unfaked call can't reach CyberSource. `secureAcceptance()` works normally.
- README: "Testing your app" section.

## 2.2.0 - 2026-12-08

### Added
- **JWT authentication with a shared secret.** Set `CYBERSOURCE_AUTH_TYPE=jwt` and `CYBERSOURCE_JWT_KEY_TYPE=shared_secret` to sign requests as HS256 tokens with your REST shared-secret key (`CYBERSOURCE_KEY_ID` / `CYBERSOURCE_SECRET_KEY`), with no `.p12` certificate needed. Configs published before 2.2.0 work too: the key falls back to the `http_signature` values.
- `CYBERSOURCE_JWT_KEY_TYPE` (`p12` by default, so existing JWT setups are unchanged).
- README section on choosing an authentication method.

## 2.1.1 - 2026-12-08

### Fixed
- **The CyberSource SDK was locked to exactly 0.0.79.** `^0.0.79` only allows that one release, so installs never received SDK fixes. It's now `~0.0.79`, which allows any later 0.0.x release. CI runs weekly to catch a breaking SDK release.
- Generic return types on `api()` / `make()` are now declared as objects, which fixes IDE and static-analysis hints.

### Added
- Optional replay guard for Secure Acceptance: set `CYBERSOURCE_SA_MAX_REPLY_AGE` to reject signed replies older than that many seconds (`ExpiredReplyException`, or 403 from `VerifySignature`). Off by default.
- README section on handling repeated replies.
- `SECURITY.md` with private vulnerability reporting, `CONTRIBUTING.md`, issue and PR templates.
- PHPStan (level 5) in CI, and Dependabot for GitHub Actions.

## 2.1.0 - 2026-12-07

- Added Laravel 10 and 11 support (PHP 8.2+). Both no longer receive security fixes from Laravel; they are supported to ease migration off 1.x.
- CI now tests Laravel 10, 11, 12 and 13.

## 2.0.0 - 2026-12-07

Complete rewrite. See [UPGRADE.md](UPGRADE.md).

- Built on the official `cybersource/rest-client-php` SDK, replacing the SOAP Toolkit client.
- Laravel 12 / 13, PHP 8.2+.
- Payments: authorize, sale, capture, refund, reverse, void.
- Unified Checkout and Microform capture contexts.
- Secure Acceptance: server-side signing of all fields, reply verification, `VerifySignature` middleware.
- Configuration through `.env`; works with `config:cache`.
- No routes registered by default.
- Fixed: amount tampering and unsigned reply acceptance in the 1.x Secure Acceptance flow.
