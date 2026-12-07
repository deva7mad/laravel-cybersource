# Upgrading from 1.x to 2.0

2.0 is a rewrite on top of the official CyberSource REST SDK. The SOAP Toolkit client, `besimple/soap-client` and the bundled demo pages are gone.

## Requirements

- PHP 8.2+ with the `gmp` extension
- Laravel 10, 11, 12 or 13 (since 2.1.0; 2.0.0 required 12+)

## Credentials

1.x used SOAP transaction keys. 2.0 needs a **REST shared-secret key** (Business Center → Payment Configuration → Key Management). Move all credentials to `.env` (see README) and re-publish the config:

```bash
rm config/cybersource.php config/cybersource-profiles.php
php artisan vendor:publish --tag=cybersource-config
```

`config/cybersource-profiles.php` and its global constants (`SECRET_KEY`, `PROFILE_ID`, …) are removed. Secure Acceptance settings now live under `cybersource.secure_acceptance`.

## Removed

| 1.x | 2.0 |
|---|---|
| `LaravelCybersourceServiceProvider` | `CybersourceServiceProvider` (auto-discovered) |
| SOAP methods on the facade (`createSubscription`, …) | `Cybersource::payments()`, or `Cybersource::api(...)` for tokens (TMS) and other APIs |
| `CybersourceResponse` / result-code table | `PaymentResult` (`successful()`, `reason()`, `get()`) and `ApiRequestException` |
| Routes `cybersource/payment/form`, `/confirm`, `/response`, `/cancel` | None registered. Define your own (see README) |
| Published views and jQuery assets under `public/cybersource` | `cybersource::secure-acceptance.redirect` (auto-submit form only) |
| `CybersourceHelper::sign()` | `Cybersource::secureAcceptance()->fields()` / `verify()` |

## Security fixes

- The 1.x confirm route signed whatever the browser posted, **including the amount**. In 2.0 your code supplies the fields and all of them are signed.
- The 1.x response route accepted unsigned replies. Use `secureAcceptance()->response()` or the `VerifySignature` middleware.

After upgrading, delete the old published files: `resources/views/cybersource/` and `public/cybersource/`.
