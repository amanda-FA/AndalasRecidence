<?php

namespace Tests\NonFunctional\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class Environment
{
    public const DATABASE = 'andalas_residence_knf_testing';
    public const PORT = '33081';

    public static function root(): string { return dirname(__DIR__, 3); }
    public static function output(): string { return self::root().'/docs/testing/non-functional-security-performance'; }

    public static function load(): void
    {
        $path = self::root().'/.env.testing';
        if (! is_file($path)) throw new RuntimeException('Jalankan setup lingkungan KNF terlebih dahulu; .env.testing belum ada.');
        $values = \Dotenv\Dotenv::parse(file_get_contents($path));
        if (($values['DB_CONNECTION'] ?? '') !== 'mysql' || ($values['DB_DATABASE'] ?? '') !== self::DATABASE
            || ($values['DB_PORT'] ?? '') !== self::PORT || ($values['DB_HOST'] ?? '') !== '127.0.0.1'
            || ($values['KNF_TESTING'] ?? '') !== '1') {
            throw new RuntimeException('SAFETY STOP: lingkungan bukan MySQL KNF khusus testing.');
        }
        foreach ($values as $key => $value) {
            putenv($key.'='.$value); $_ENV[$key] = $value; $_SERVER[$key] = $value;
        }
        putenv('DB_URL='); $_ENV['DB_URL'] = $_SERVER['DB_URL'] = '';
    }

    public static function application(): \Illuminate\Foundation\Application
    {
        self::load();
        $app = require self::root().'/bootstrap/app.php';
        $app->useStoragePath(__DIR__.'/../.local/storage');
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        self::guard();

        return $app;
    }

    public static function guard(): array
    {
        $db = DB::connection();
        $actual = (array) $db->selectOne('SELECT DATABASE() AS db, @@port AS port, VERSION() AS version, @@version_comment AS engine');
        if (! app()->environment('testing') || $db->getDriverName() !== 'mysql'
            || $actual['db'] !== self::DATABASE || (string) $actual['port'] !== self::PORT
            || stripos($actual['version'], 'mariadb') !== false) {
            throw new RuntimeException('SAFETY STOP: koneksi aktual tidak cocok dengan database MySQL KNF testing.');
        }

        return $actual;
    }
}
