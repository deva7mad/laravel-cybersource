# Changelog

## 2.0.0 - Unreleased

Complete rewrite. See [UPGRADE.md](UPGRADE.md).

- Built on the official `cybersource/rest-client-php` SDK, replacing the SOAP Toolkit client.
- Laravel 12 / 13, PHP 8.2+.
- Payments: authorize, sale, capture, refund, reverse, void.
- Unified Checkout and Microform capture contexts.
- Secure Acceptance: server-side signing of all fields, reply verification, `VerifySignature` middleware.
- Configuration through `.env`; works with `config:cache`.
- No routes registered by default.
- Fixed: amount tampering and unsigned reply acceptance in the 1.x Secure Acceptance flow.
