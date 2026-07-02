# Deployment Notes

Production is assumed to run on Ubuntu with Nginx, PHP-FPM, Redis, and MariaDB. Production Docker is not assumed at this stage.

Typical deployment commands:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

The queue worker should run under a process supervisor:

```bash
php artisan queue:work
```

The scheduler needs a single cron entry:

```cron
* * * * * cd /path/to/laacApp && php artisan schedule:run >> /dev/null 2>&1
```

Game database credentials should be configured through environment variables and may point to a separate MariaDB server.
