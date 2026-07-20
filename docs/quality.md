# Code Quality

The project quality pipeline uses:

- Laravel Pint for code style.
- PHPStan with Larastan for static analysis.
- PHPMD for maintainability checks.
- PHPUnit through Laravel's test runner.

Run all checks:

```bash
bin/quality
```

Run individual checks:

```bash
bin/composer lint
bin/composer analyse
bin/composer mess
bin/test
```

Format code:

```bash
bin/format
```

The current PHPUnit suite includes feature coverage for public authentication, recovery keys, consent, support,
content, admin ACL/resources, scheduler operations, and activity logging. Unit tests cover admin-path normalization,
public-content configuration bounds, sanitized Body previews, managed-media normalization, sitemap configuration,
scheduled-publication configuration, theme fallback and path safety, and security-ticket domain rules. Content
publication feature coverage verifies due-date filtering, bounded batches, idempotent transitions, event dispatch, and
operational logging. Sitemap feature coverage verifies catalog filtering, localized XML, atomic replacement,
same-origin failure handling, and `robots.txt` discovery. Default-configuration tests explicitly isolate themselves
from local `.env` overrides.

PHP classes, tests, configuration files, and project scripts have a hard 120-character line-length limit. Blade files
may exceed it only where the longer line is a deliberate readability exception.
