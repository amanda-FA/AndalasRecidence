<?php

require dirname(__DIR__, 3).'/vendor/autoload.php';
require __DIR__.'/Environment.php';

use Tests\NonFunctional\Support\Environment;

$root = Environment::root();
$out = Environment::output();
foreach (['KNF02_RolePermission', 'KNF04_MySQLDataIntegrity', 'KNF07_BrowserCompatibility', 'KNF08_PasswordProtection'] as $folder) {
    foreach (['evidence', 'logs'] as $sub) if (! is_dir($out.'/'.$folder.'/'.$sub)) mkdir($out.'/'.$folder.'/'.$sub, 0777, true);
}
$local = $root.'/tests/NonFunctional/.local';
foreach (['storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/app/public'] as $folder) {
    if (! is_dir($local.'/'.$folder)) mkdir($local.'/'.$folder, 0777, true);
}
$dev = \Dotenv\Dotenv::parse(file_get_contents($root.'/.env'));
$main = new PDO('mysql:host='.($dev['DB_HOST'] ?? '127.0.0.1').';port='.($dev['DB_PORT'] ?? '3306').';dbname='.$dev['DB_DATABASE'].';charset=utf8mb4', $dev['DB_USERNAME'] ?? 'root', $dev['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$snapshot = ['database' => $dev['DB_DATABASE'], 'engine' => $main->query('SELECT VERSION()')->fetchColumn(), 'time_wib' => date('c'), 'tables' => []];
foreach ($main->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
    if (! preg_match('/\A[a-zA-Z0-9_]+\z/', $table)) throw new RuntimeException('Nama tabel tidak aman.');
    $snapshot['tables'][$table] = ['rows' => (int) $main->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn(),
        'checksum' => $main->query('CHECKSUM TABLE `'.$table.'`')->fetch(PDO::FETCH_ASSOC)['Checksum']];
}
$snapPath = $out.'/KNF04_MySQLDataIntegrity/evidence/main_database_before.json';
file_put_contents($snapPath, json_encode($snapshot, JSON_PRETTY_PRINT));

$settingsFile = $local.'/mysql-credentials.json';
$existing = is_file($settingsFile) ? json_decode(file_get_contents($settingsFile), true) : null;
$pass = $existing['password'] ?? '';
$pdo = new PDO('mysql:host=127.0.0.1;port='.Environment::PORT.';charset=utf8mb4', 'root', $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (stripos($version, 'mariadb') !== false) throw new RuntimeException('KNF memerlukan Oracle MySQL.');
if (! $existing) {
    $pass = bin2hex(random_bytes(20));
    $pdo->exec("ALTER USER 'root'@'localhost' IDENTIFIED BY ".$pdo->quote($pass));
    file_put_contents($settingsFile, json_encode(['password' => $pass]));
}
if (Environment::DATABASE === $dev['DB_DATABASE']) throw new RuntimeException('Database testing sama dengan development.');
$pdo->exec('CREATE DATABASE IF NOT EXISTS `'.Environment::DATABASE.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$env = ['APP_NAME' => 'Andalas Residence KNF', 'APP_ENV' => 'testing', 'KNF_TESTING' => '1',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:8766',
    'AUTH_MODEL' => 'App\\Models\\Pengguna', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => Environment::PORT,
    'DB_DATABASE' => Environment::DATABASE, 'DB_USERNAME' => 'root', 'DB_PASSWORD' => $pass, 'DB_URL' => '',
    'SESSION_DRIVER' => 'file', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
    'BCRYPT_ROUNDS' => '12', 'MIDTRANS_IS_PRODUCTION' => 'false', 'MIDTRANS_SERVER_KEY' => '', 'MIDTRANS_SIGNATURE_SECRET_KEY' => '',
    'APP_CONFIG_CACHE' => $local.'/config-unused.php', 'APP_ROUTES_CACHE' => $local.'/routes-unused.php', 'APP_EVENTS_CACHE' => $local.'/events-unused.php'];
if (! is_file($root.'/.env.testing')) {
    file_put_contents($root.'/.env.testing', implode("\n", array_map(fn ($k, $v) => $k.'='.json_encode($v, JSON_UNESCAPED_SLASHES), array_keys($env), $env))."\n");
}
$app = Environment::application();
echo 'Guard verified: '.json_encode(Environment::guard()).PHP_EOL;
\Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
echo \Illuminate\Support\Facades\Artisan::output();
\Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => \Database\Seeders\RoleSeeder::class, '--force' => true]);
\Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => \Database\Seeders\JenisClientSeeder::class, '--force' => true]);
\Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => \Database\Seeders\JenisBerkasSeeder::class, '--force' => true]);
$routes = [];
$app->make(\Illuminate\Contracts\Http\Kernel::class);
foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) $routes[] = ['method' => implode('|', $route->methods()), 'uri' => $route->uri(), 'name' => $route->getName(), 'middleware' => $route->gatherMiddleware(), 'action' => $route->getActionName()];
$db = \Illuminate\Support\Facades\DB::connection();
$inventory = ['time_wib' => now('Asia/Jakarta')->toIso8601String(), 'php' => PHP_VERSION, 'laravel' => app()->version(),
    'database' => Environment::guard(), 'auth_model' => config('auth.providers.users.model'), 'hashing' => ['driver' => config('hashing.driver'), 'bcrypt_rounds' => config('hashing.bcrypt.rounds')],
    'roles' => \App\Models\Role::pluck('nama_role')->all(), 'spatie_installed' => class_exists(\Spatie\Permission\PermissionRegistrar::class),
    'spatie_has_roles_trait' => in_array(\Spatie\Permission\Traits\HasRoles::class, class_uses_recursive(\App\Models\Pengguna::class)),
    'role_middleware' => $app['router']->getMiddleware()['role'] ?? null,
    'tables' => $db->select('SHOW TABLES'), 'foreign_keys' => $db->select('SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [Environment::DATABASE]), 'routes' => $routes];
file_put_contents($out.'/environment_inventory.json', json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo 'Migrations/seeders completed on isolated Oracle MySQL only.'.PHP_EOL;
