<?php

declare(strict_types=1);

use App\Application\Settings\DurationEnvironment;
use Illuminate\Support\Str;
use Pdo\Mysql;

$gameDatabaseUsesSshTunnel = env('GAME_DB_TRANSPORT', 'direct') === 'ssh_tunnel';

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'app'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'app' => [
            'driver' => env('APP_DB_CONNECTION', 'mariadb'),
            'url' => env('APP_DB_URL'),
            'host' => env('APP_DB_HOST', '127.0.0.1'),
            'port' => env('APP_DB_PORT', '3306'),
            'database' => env('APP_DB_DATABASE', 'laac'),
            'username' => env('APP_DB_USERNAME', 'laac'),
            'password' => env('APP_DB_PASSWORD', ''),
            'unix_socket' => env('APP_DB_SOCKET', ''),
            'charset' => env('APP_DB_CHARSET', 'utf8mb4'),
            'collation' => env('APP_DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('APP_MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'game' => [
            'driver' => env('GAME_DB_CONNECTION', 'mariadb'),
            'url' => $gameDatabaseUsesSshTunnel ? null : env('GAME_DB_URL'),
            'host' => $gameDatabaseUsesSshTunnel ? '127.0.0.1' : env('GAME_DB_HOST', '127.0.0.1'),
            'port' => $gameDatabaseUsesSshTunnel ? env('GAME_DB_SSH_LOCAL_PORT', '3337') : env('GAME_DB_PORT', '3306'),
            'database' => env('GAME_DB_DATABASE', 'tfs'),
            'username' => env('GAME_DB_USERNAME', 'tfs'),
            'password' => env('GAME_DB_PASSWORD', ''),
            'unix_socket' => $gameDatabaseUsesSshTunnel ? '' : env('GAME_DB_SOCKET', ''),
            'charset' => env('GAME_DB_CHARSET', 'utf8mb3'),
            'collation' => env('GAME_DB_COLLATION', 'utf8mb3_general_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('GAME_MYSQL_ATTR_SSL_CA'),
                Mysql::ATTR_TIMEOUT => DurationEnvironment::read('GAME_DB_CONNECT_TIMEOUT_TIME', 5),
            ]) : [],
        ],

        /*
         * Account provisioning uses separate credentials so read synchronization never inherits write access.
         * Both connections may share the same direct endpoint or SSH forward without sharing database privileges.
         */
        'game_runtime' => [
            'driver' => env('GAME_DB_CONNECTION', 'mariadb'),
            'url' => $gameDatabaseUsesSshTunnel ? null : env('GAME_DB_RUNTIME_URL'),
            'host' => $gameDatabaseUsesSshTunnel ? '127.0.0.1' : env('GAME_DB_HOST', '127.0.0.1'),
            'port' => $gameDatabaseUsesSshTunnel ? env('GAME_DB_SSH_LOCAL_PORT', '3337') : env('GAME_DB_PORT', '3306'),
            'database' => env('GAME_DB_DATABASE', 'tfs'),
            'username' => env('GAME_DB_RUNTIME_USERNAME', ''),
            'password' => env('GAME_DB_RUNTIME_PASSWORD', ''),
            'unix_socket' => $gameDatabaseUsesSshTunnel ? '' : env('GAME_DB_SOCKET', ''),
            'charset' => env('GAME_DB_CHARSET', 'utf8mb3'),
            'collation' => env('GAME_DB_COLLATION', 'utf8mb3_general_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('GAME_MYSQL_ATTR_SSL_CA'),
                Mysql::ATTR_TIMEOUT => DurationEnvironment::read('GAME_DB_CONNECT_TIMEOUT_TIME', 5),
            ]) : [],
        ],

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
