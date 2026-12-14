<?php

// Never invoke Artisan here: even migration:status can bootstrap providers/caches.
// This probe reads existing configuration and uses a read-only PDO transaction.
try {
    [$script, $base, $encoded, $webPhp, $mode] = $argv;
    $metadata = json_decode(base64_decode($encoded, true), true, 512, JSON_THROW_ON_ERROR);
    $root = $base.'/laravel';
    require $root.'/vendor/autoload.php';
    $env = Dotenv\Dotenv::parse(file_get_contents($root.'/.env'));
    $cache = $root.'/bootstrap/cache/config.php';
    $config = is_file($cache) ? require $cache : [];
    $appEnv = $config['app']['env'] ?? $env['APP_ENV'] ?? null;
    $appKey = $config['app']['key'] ?? $env['APP_KEY'] ?? null;
    $maintenance = $config['app']['maintenance']['driver'] ?? $env['APP_MAINTENANCE_DRIVER'] ?? 'file';
    $session = $config['session']['driver'] ?? $env['SESSION_DRIVER'] ?? 'database';
    $url = $config['app']['url'] ?? $env['APP_URL'] ?? '';
    if ($appEnv !== 'production' || ($env['APP_ENV'] ?? null) !== 'production'
        || ! $appKey || $appKey !== ($env['APP_KEY'] ?? null) || $maintenance !== 'file'
        || $maintenance !== ($env['APP_MAINTENANCE_DRIVER'] ?? 'file')
        || rtrim($url, '/') !== 'https://andalasresidence.hannahguesthouse.id'
        || rtrim($env['APP_URL'] ?? '', '/') !== rtrim($url, '/')) {
        throw new RuntimeException('Production environment, APP_URL, APP_KEY or file maintenance driver could not be verified.');
    }
    if (! hash_equals($metadata['midtrans_config_hash'], hash_file('sha256', $root.'/config/midtrans.php'))) {
        throw new RuntimeException('Midtrans configuration differs from the target source; review separately.');
    }
    if (isset($config['midtrans'])) {
        $expected = ['server_key' => $env['MIDTRANS_SERVER_KEY'] ?? null,
            'signature_secret_key' => $env['MIDTRANS_SIGNATURE_SECRET_KEY'] ?? null,
            'is_production' => filter_var($env['MIDTRANS_IS_PRODUCTION'] ?? 'false', FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)];
        foreach ($expected as $key => $value) {
            if ($value !== ($config['midtrans'][$key] ?? null)) {
                throw new RuntimeException('Cached Midtrans settings differ from the environment; review separately.');
            }
        }
    }
    if ($session !== ($env['SESSION_DRIVER'] ?? 'database')) {
        throw new RuntimeException('Cached session settings differ from the environment; review separately.');
    }
    $actualPhp = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
    foreach ($metadata['required_extensions'] as $extension) {
        if (! extension_loaded($extension)) {
            throw new RuntimeException('A production extension required by the target lockfile is unavailable: '.$extension);
        }
    }
    if ($actualPhp !== $webPhp || version_compare(PHP_VERSION, '8.2.0', '<')
        || version_compare($actualPhp, $metadata['php_baseline'], '<')) {
        throw new RuntimeException('CLI/web PHP baseline mismatch; no hosting PHP version will be changed automatically.');
    }
    $driver = $config['database']['default'] ?? $env['DB_CONNECTION'] ?? null;
    $db = $config['database']['connections'][$driver ?? ''] ?? [
        'host' => $env['DB_HOST'] ?? '127.0.0.1', 'port' => $env['DB_PORT'] ?? '3306',
        'database' => $env['DB_DATABASE'] ?? '', 'username' => $env['DB_USERNAME'] ?? '',
        'password' => $env['DB_PASSWORD'] ?? '', 'url' => $env['DB_URL'] ?? '', 'prefix' => '',
    ];
    if (! in_array($driver, ['mysql', 'mariadb'], true) || $driver !== ($env['DB_CONNECTION'] ?? null) || ! empty($db['url']) || ! empty($env['DB_URL'])
        || ! empty($db['unix_socket']) || ! empty($env['DB_SOCKET']) || empty($db['database']) || empty($db['username'])
        || ! ctype_digit((string) $db['port']) || str_contains($db['host'], ';')
        || str_contains($db['database'], ';')) {
        throw new RuntimeException('Unsupported database configuration; read-only inspection requires review.');
    }
    foreach (['host' => 'DB_HOST', 'port' => 'DB_PORT', 'database' => 'DB_DATABASE',
        'username' => 'DB_USERNAME', 'password' => 'DB_PASSWORD'] as $key => $variable) {
        $default = $key === 'host' ? '127.0.0.1' : ($key === 'port' ? '3306' : '');
        if ((string) ($db[$key] ?? '') !== (string) ($env[$variable] ?? $default)) {
            throw new RuntimeException('Cached database configuration differs from the environment; review separately.');
        }
    }
    $table = $config['database']['migrations']['table'] ?? 'migrations';
    $table = ($db['prefix'] ?? '').$table;
    if (! preg_match('/\A[A-Za-z0-9_]+\z/', $table)) {
        throw new RuntimeException('Unsupported migration table name.');
    }
    $options = $db['options'] ?? [];
    if (! empty($env['MYSQL_ATTR_SSL_CA'])) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $env['MYSQL_ATTR_SSL_CA'];
    }
    $options[PDO::ATTR_ERRMODE] = PDO::ERRMODE_EXCEPTION;
    $options[PDO::ATTR_TIMEOUT] = 10;
    $pdo = new PDO('mysql:host='.$db['host'].';port='.$db['port'].';dbname='.$db['database'].';charset=utf8mb4',
        $db['username'], $db['password'], $options);
    $pdo->exec('SET TRANSACTION READ ONLY');
    $pdo->beginTransaction();
    try {
        $pdo->query('SELECT 1')->fetchColumn();
        $applied = $pdo->query('SELECT migration FROM `'.$table.'`')->fetchAll(PDO::FETCH_COLUMN);
    } finally {
        $pdo->rollBack();
    }
    $pending = array_values(array_diff(array_keys($metadata['migration_hashes']), $applied));
    if ($pending || (in_array($mode, ['inspect','estimate'], true) && isset($metadata['database_plan']))) {
        $approved = [];
        if (in_array($mode, ['inspect','estimate'], true) && isset($metadata['database_plan'])) {
            if (is_file(__DIR__.'/migration_plan.php')) require_once __DIR__.'/migration_plan.php';
            elseif (getenv('DELIVERY_PLAN_PHP')) eval('?>'.base64_decode(getenv('DELIVERY_PLAN_PHP'), true));
            else throw new RuntimeException('Trusted migration plan validator unavailable.');
            $approved = array_keys(delivery_schema_plan($metadata));
            if (!str_starts_with($pdo->query('SELECT VERSION()')->fetchColumn(), '12.3.4-MariaDB')
                || !is_executable('/usr/bin/mariadb') || !is_executable('/usr/bin/mariadb-dump')
                || !function_exists('posix_geteuid') || !is_readable('/proc/self/stat')) {
                throw new RuntimeException('Reviewed MariaDB utilities/process visibility unavailable.');
            }
        }
        sort($approved); $actualPending = $pending; sort($actualPending);
        if (!$approved || $actualPending !== $approved) {
            throw new RuntimeException('Pending migrations require separate approval: '.implode(', ', $pending));
        }
    }
    foreach (glob($root.'/database/migrations/*.php') as $file) {
        $name = pathinfo($file, PATHINFO_FILENAME);
        if (! isset($metadata['migration_hashes'][$name])
            || ! hash_equals($metadata['migration_hashes'][$name], hash_file('sha256', $file))) {
            throw new RuntimeException('Existing migration was changed or removed; separate approval required: '.$name);
        }
    }
    if ($mode === 'estimate') {
        $bytes = (int)$pdo->query('SELECT COALESCE(SUM(DATA_LENGTH+INDEX_LENGTH),0) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn();
        echo (8 * $bytes + 67108864).PHP_EOL;
        exit;
    }
    if ($mode === 'health') {
        $app = require $root.'/bootstrap/app.php';
        $app->usePublicPath($base.'/public_html');
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (! $app->environment('production')) {
            throw new RuntimeException('Laravel did not bootstrap in production mode.');
        }
        $request = Illuminate\Http\Request::create('/up', 'GET');
        $route = $app['router']->getRoutes()->match($request);
        $middleware = $app['router']->gatherRouteMiddleware($route);
        $middleware = array_merge($middleware, $app->make(Illuminate\Contracts\Http\Kernel::class)->getGlobalMiddleware());
        if (ltrim($route->uri(), '/') !== 'up'
            || in_array(Illuminate\Session\Middleware\StartSession::class, $middleware, true)) {
            throw new RuntimeException('The existing /up route is not stateless; HTTP checks are blocked.');
        }
        $connection = Illuminate\Support\Facades\DB::connection();
        $connection->statement('SET TRANSACTION READ ONLY');
        $connection->beginTransaction();
        try {
            $connection->select('SELECT 1');
        } finally {
            $connection->rollBack();
        }
    }
    echo 'Verified PHP '.$actualPhp.', read-only database connectivity and reviewed migration inventory.'.PHP_EOL;
    if ($session === 'database') {
        echo "Database session driver retained. Default /up checks do not invoke web/session middleware.\n";
    }
} catch (Throwable $error) {
    // PDO messages/DSNs/configuration must never disclose production credentials.
    fwrite(STDERR, $error instanceof RuntimeException && ! $error instanceof PDOException
        ? $error->getMessage().PHP_EOL : "Read-only production inspection failed; inspect server configuration privately.\n");
    exit(1);
}
