<?php

use Illuminate\Support\Str;

// 見積用DB。サンエー印刷の見積(estimates)も、専用の設定がなければ同じ DB を使う
$mitsumori = [
    'driver' => env('MITSUMORI_DB_CONNECTION', 'mysql'),
    'host' => env('MITSUMORI_DB_HOST', env('DB_HOST', '127.0.0.1')),
    'port' => env('MITSUMORI_DB_PORT', env('DB_PORT', '3306')),
    'database' => env('MITSUMORI_DB_DATABASE', ''),
    'username' => env('MITSUMORI_DB_USERNAME', env('DB_USERNAME', 'root')),
    'password' => env('MITSUMORI_DB_PASSWORD', env('DB_PASSWORD', '')),
    'unix_socket' => env('MITSUMORI_DB_SOCKET', env('DB_SOCKET', '')),
    'charset' => env('DB_CHARSET', 'utf8mb4'),
    'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
    'prefix' => '',
    'prefix_indexes' => true,
    'strict' => true,
    'engine' => null,
    'options' => extension_loaded('pdo_mysql') ? array_filter([
        PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
    ]) : [],
];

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

    // Use the environment DB_CONNECTION by default; prefer mysql when not set.
    'default' => env('DB_CONNECTION', 'mysql'),

    // オンデマンドの見積・精算の表を置く接続。MITSUMORI_DB_DATABASE がなければ本体と同じDB(null)
    'estimate_connection' => env('MITSUMORI_DB_DATABASE') ? 'mitsumori' : null,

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

        // 見積(サンエー印刷)の実績DB。本体とは別。手元は読み取り専用のユーザーでつなぐ(.env の ESTIMATES_DB_*)。
        // ESTIMATES_DB_DATABASE を書かない環境(本番)は、MITSUMORI_DB_* の DB を使う
        'estimates' => ! env('ESTIMATES_DB_DATABASE') && env('MITSUMORI_DB_DATABASE') ? $mitsumori : [
            'driver' => 'mysql',
            'host' => env('ESTIMATES_DB_HOST', 'host.docker.internal'),
            'port' => env('ESTIMATES_DB_PORT', '3307'),
            'database' => env('ESTIMATES_DB_DATABASE', ''),
            'username' => env('ESTIMATES_DB_USERNAME', ''),
            'password' => env('ESTIMATES_DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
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
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        // 売上分析機能専用の接続。本番sales DBへのアクセスは専用DBユーザーで最小権限運用する。
        'sales' => [
            'driver' => env('SALES_DB_CONNECTION', 'mysql'),
            'host' => env('SALES_DB_HOST', '127.0.0.1'),
            'port' => env('SALES_DB_PORT', '3306'),
            'database' => env('SALES_DB_DATABASE', ''),
            'username' => env('SALES_DB_USERNAME', ''),
            'password' => env('SALES_DB_PASSWORD', ''),
            'unix_socket' => env('SALES_DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        // 銀本制作進行管理専用。SBWork本体DBとは物理的に分離する。
        'mginbon' => [
            'driver' => env('MGINBON_DB_CONNECTION', 'mysql'),
            'host' => env('MGINBON_DB_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('MGINBON_DB_PORT', env('DB_PORT', '3306')),
            'database' => env('MGINBON_DB_DATABASE', ''),
            'username' => env('MGINBON_DB_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('MGINBON_DB_PASSWORD', env('DB_PASSWORD', '')),
            'unix_socket' => env('MGINBON_DB_SOCKET', env('DB_SOCKET', '')),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MGINBON_MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        // 見積・精算(過去の明細を含む)専用。本体DBとは別に持つ。
        'mitsumori' => $mitsumori,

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
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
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
            'sslmode' => 'prefer',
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
            'prefix' => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_') . '_database_'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],

    ],

];
