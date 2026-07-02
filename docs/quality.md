# Code Quality

Milestone 1 configures the baseline quality tools:

- Laravel Pint for code style.
- PHPStan with Larastan for static analysis.
- PHPMD for maintainability checks.
- PHPUnit through Laravel's test runner.

Run all checks:

```bash
docker compose exec php-fpm composer quality
```

Run individual checks:

```bash
docker compose exec php-fpm composer lint
docker compose exec php-fpm composer analyse
docker compose exec php-fpm composer mess
docker compose exec php-fpm composer test
```

Format code:

```bash
docker compose exec php-fpm composer format
```
