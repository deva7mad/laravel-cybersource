# Contributing

Thanks for helping. Bug fixes and focused improvements are welcome.

1. Fork and create a branch from `master`.
2. Install: `composer install` (the CyberSource SDK needs the `gmp` PHP extension).
3. Make your change with tests, then run:
   ```bash
   composer test
   vendor/bin/phpstan analyse
   ```
4. Open a pull request describing what changed and why.

Request arrays should keep the CyberSource REST API field names, so examples from the API reference keep working.

To run the live sandbox tests, see "Testing" in the README. Never commit real credentials.

Security problems: see [SECURITY.md](SECURITY.md) instead of opening an issue.
