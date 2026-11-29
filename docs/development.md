# Development

```bash
composer install
composer ci   # PHPUnit, PHPStan, PHP-CS-Fixer check
```

GitHub Actions additionally tests the real HTTP adapter against a deterministic local server for
success, abstention, malformed responses, oversized responses, HTTP failures, and timeout, across
PHP 8.3–8.5. No paid provider key is required.
