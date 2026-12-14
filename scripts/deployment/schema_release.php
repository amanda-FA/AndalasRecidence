<?php

require_once __DIR__.'/migration_plan.php';
require_once __DIR__.'/schema_data.php';

function delivery_database(string $base): array
{
    if ($base !== '/home/u977213750/domains/andalasresidence.hannahguesthouse.id'
        || realpath($base) !== $base) throw new RuntimeException('Unexpected release root.');
    $root = $base.'/laravel'; require_once $root.'/vendor/autoload.php';
    $env = Dotenv\Dotenv::parse(file_get_contents($root.'/.env'));
    $cache = $root.'/bootstrap/cache/config.php'; $cfg = is_file($cache) ? require $cache : [];
    $driver = $cfg['database']['default'] ?? $env['DB_CONNECTION'] ?? '';
    $db = $cfg['database']['connections'][$driver] ?? [
        'host' => $env['DB_HOST'] ?? '', 'port' => $env['DB_PORT'] ?? 3306,
        'database' => $env['DB_DATABASE'] ?? '', 'username' => $env['DB_USERNAME'] ?? '',
        'password' => $env['DB_PASSWORD'] ?? '', 'url' => $env['DB_URL'] ?? '',
    ];
    if (($env['APP_ENV'] ?? '') !== 'production' || !in_array($driver, ['mysql','mariadb'], true)
        || !empty($db['url']) || !empty($db['unix_socket']) || !empty($db['prefix'])) {
        throw new RuntimeException('Unsupported production connection.');
    }
    foreach (['host'=>'DB_HOST','port'=>'DB_PORT','database'=>'DB_DATABASE','username'=>'DB_USERNAME','password'=>'DB_PASSWORD'] as $k=>$name) {
        if ((string)($db[$k] ?? '') !== (string)($env[$name] ?? ($k === 'port' ? 3306 : ''))
            || str_contains((string)$db[$k], "\n")) throw new RuntimeException('Cached database configuration differs.');
    }
    foreach (['host','database'] as $k) if (str_contains($db[$k], ';')) throw new RuntimeException('Unsafe database identifier.');
    $pdo = new PDO('mysql:host='.$db['host'].';port='.$db['port'].';dbname='.$db['database'].';charset=utf8mb4',
        $db['username'], $db['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT=>10]);
    if (!str_starts_with($pdo->query('SELECT VERSION()')->fetchColumn(), '12.3.4-MariaDB')) {
        throw new RuntimeException('This database release requires the rehearsed MariaDB 12.3.4.');
    }
    return [$pdo, $db, $env, $driver];
}

function delivery_no_connections(PDO $pdo): bool
{
    // SHOW PROCESSLIST visibility includes all connections of the application account.
    return (int)$pdo->query('SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID()')->fetchColumn() === 0;
}

function delivery_sql_process(array $db, string $file, bool $restore): void
{
    $binary = $restore ? '/usr/bin/mariadb' : '/usr/bin/mariadb-dump';
    if (!is_executable($binary)) throw new RuntimeException('Native MariaDB utility unavailable.');
    $cmd = [$binary, '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], '--default-character-set=utf8mb4'];
    if (!$restore) array_push($cmd, '--single-transaction', '--quick', '--skip-lock-tables', '--skip-add-locks', '--hex-blob');
    $cmd[] = $db['database']; $env = getenv(); $env['MYSQL_PWD'] = $db['password'];
    $handles = $restore
        ? [0=>['file',$file,'r'],1=>['file',$file.'.restore.log','w'],2=>['file',$file.'.restore.error','w']]
        : [0=>['pipe','r'],1=>['file',$file,'w'],2=>['file',$file.'.dump.error','w']];
    $process = proc_open($cmd, $handles, $pipes, null, $env);
    if (!is_resource($process)) throw new RuntimeException('Cannot start native database utility.');
    if (!$restore) fclose($pipes[0]);
    if (proc_close($process) !== 0) throw new RuntimeException('Native database operation failed; inspect private evidence.');
}

function delivery_backup_directory(string $base, string $backup): string
{
    if (is_link($backup) || realpath($backup) !== $backup
        || dirname($backup) !== $base.'/.delivery/backups'
        || !preg_match('/\A[0-9]{8}T[0-9]{6}Z-[a-f0-9]{40}-[0-9]+-[0-9]+\z/', basename($backup))) {
        throw new RuntimeException('Invalid private backup identity.');
    }
    return $backup.'/database';
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    umask(0077);
    try {
        $action = $argv[1] ?? '';
        if ($action === 'verify-restored') {
            $snapshot = delivery_read_snapshot($argv[2]);
            $dsn = getenv('DELIVERY_VALIDATION_DSN');
            if (!preg_match('/\Amysql:host=127\.0\.0\.1;port=[0-9]+;dbname=verification;charset=utf8mb4\z/', $dsn)) {
                throw new RuntimeException('Unsafe verification connection.');
            }
            $pdo = new PDO($dsn, 'root', getenv('DELIVERY_VALIDATION_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            if (!str_starts_with($pdo->query('SELECT VERSION()')->fetchColumn(), '12.3.4-MariaDB')
                || !delivery_snapshot_matches($snapshot, delivery_snapshot($pdo))) throw new RuntimeException('Restored backup differs.');
            echo "Database restore and all table/schema/row fingerprints verified.\n"; exit;
        }
        [, , $base, $stage] = $argv;
        if (is_link($stage) || realpath($stage) !== $stage || dirname($stage) !== $base.'/.delivery/staging') {
            throw new RuntimeException('Invalid staging directory.');
        }
        $metadata = json_decode(file_get_contents($stage.'/metadata.json'), true, 512, JSON_THROW_ON_ERROR);
        $approved = delivery_schema_plan($metadata, $metadata['database_plan']['writers_checked_at'] ?? null);
        if (!$approved) throw new RuntimeException('Database plan not selected.');
        [$pdo, $db, $env, $driver] = delivery_database($base);
        if ($action === 'writers') exit(delivery_no_connections($pdo) ? 0 : 2);
        $backup = trim(file_get_contents($stage.'/schema-backup-path'));
        $dir = delivery_backup_directory($base, $backup);
        if ($action === 'capture') {
            if (!delivery_no_connections($pdo)) throw new RuntimeException('Other application connections remain.');
            foreach (['TRIGGERS'=>'TRIGGER_SCHEMA','ROUTINES'=>'ROUTINE_SCHEMA','EVENTS'=>'EVENT_SCHEMA'] as $table=>$field) {
                if ($pdo->query('SELECT COUNT(*) FROM information_schema.'.$table.' WHERE '.$field.'=DATABASE()')->fetchColumn()) {
                    throw new RuntimeException('Unreviewed database programmability objects.');
                }
            }
            $snapshot = delivery_snapshot($pdo);
            $expected = delivery_expected_housing($pdo, $snapshot, $approved);
            if (is_link($dir) || file_exists($dir)) throw new RuntimeException('Database backup destination already exists.');
            mkdir($dir, 0700);
            $data = ['tables_serialized'=>base64_encode(serialize($snapshot)), 'expected_serialized'=>base64_encode(serialize($expected)),
                'identity'=>hash('sha256',json_encode([$db['host'],$db['port'],$db['database'],$db['username']]))];
            file_put_contents($dir.'/snapshot.json', json_encode($data, JSON_THROW_ON_ERROR));
            delivery_sql_process($db, $dir.'/database.sql', false);
            if (!delivery_no_connections($pdo) || !delivery_snapshot_matches($snapshot, delivery_snapshot($pdo))) {
                throw new RuntimeException('Database changed during frozen backup.');
            }
            file_put_contents($dir.'/digest.json', json_encode(['sql_sha256'=>hash_file('sha256',$dir.'/database.sql'),
                'snapshot_sha256'=>hash_file('sha256',$dir.'/snapshot.json')], JSON_THROW_ON_ERROR));
            echo "Frozen database backup captured; isolated restore verification required.\n";
        } elseif ($action === 'info') {
            $digests = json_decode(file_get_contents($dir.'/digest.json'), true, 512, JSON_THROW_ON_ERROR);
            echo json_encode($digests + ['backup'=>basename($backup)], JSON_THROW_ON_ERROR), "\n";
        } elseif ($action === 'migrate') {
            if (!delivery_no_connections($pdo)) throw new RuntimeException('Writer state changed before migration.');
            $receipt = json_decode(file_get_contents($dir.'/RESTORE_VERIFIED.json'), true, 512, JSON_THROW_ON_ERROR);
            if (($receipt['sql_sha256'] ?? '') !== hash_file('sha256',$dir.'/database.sql')
                || ($receipt['snapshot_sha256'] ?? '') !== hash_file('sha256',$dir.'/snapshot.json')) throw new RuntimeException('Restore receipt differs.');
            foreach ($env as $k=>$v) { putenv($k.'='.$v); $_ENV[$k]=$v; $_SERVER[$k]=$v; }
            foreach (['APP_CONFIG_CACHE'=>'schema-config-unused.php','APP_ROUTES_CACHE'=>'schema-routes-unused.php','APP_EVENTS_CACHE'=>'schema-events-unused.php'] as $k=>$name) {
                putenv($k.'='.$stage.'/control/'.$name); $_ENV[$k]=$stage.'/control/'.$name; $_SERVER[$k]=$stage.'/control/'.$name;
            }
            $app = require $stage.'/laravel/bootstrap/app.php';
            $app->useEnvironmentPath($base.'/laravel'); $app->useStoragePath($base.'/laravel/storage');
            $app->usePublicPath($base.'/public_html');
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
            $connection = $app->make('db')->connection($driver); $connection->setPdo($pdo);
            if ($connection->getDatabaseName() !== $db['database']) throw new RuntimeException('Migration connection mismatch.');
            $pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
            $pending = array_values(array_diff(array_keys($app->make('migrator')->getMigrationFiles($stage.'/laravel/database/migrations')),
                $app->make('migration.repository')->getRan()));
            if ($pending !== array_keys($approved)) throw new RuntimeException('Pending migration set changed.');
            if (!delivery_snapshot_matches(delivery_read_snapshot($dir.'/snapshot.json'), delivery_snapshot($pdo))) {
                throw new RuntimeException('Frozen database changed before migration.');
            }
            file_put_contents($stage.'/DATABASE_CHANGED', 'possible');
            $paths = array_map(fn($name)=>$stage.'/laravel/database/migrations/'.$name.'.php', array_keys($approved));
            try { $code = $kernel->call('migrate', ['--path'=>$paths,'--realpath'=>true,'--force'=>true,'--no-interaction'=>true]); }
            finally { file_put_contents($stage.'/migration.private.log', $kernel->output()); }
            if ($code !== 0) throw new RuntimeException('Approved migration failed.');
            $original = json_decode(file_get_contents($dir.'/snapshot.json'), true, 512, JSON_THROW_ON_ERROR);
            $expected = unserialize(base64_decode($original['expected_serialized'], true), ['allowed_classes'=>false]);
            $after = delivery_snapshot($pdo);
            if (count($after) !== 37 || (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='FOREIGN KEY'")->fetchColumn() !== 41) throw new RuntimeException('Unexpected final schema.');
            if (!delivery_same_table_names($expected, $after)) throw new RuntimeException('Unexpected table set.');
            foreach ($expected as $table=>$rows) if (delivery_rows_hash($rows) !== delivery_rows_hash($after[$table]['rows'])) throw new RuntimeException('Historical data preservation check failed.');
            file_put_contents($stage.'/DATABASE_VERIFIED', hash_file('sha256',$dir.'/snapshot.json'));
            echo "Approved migrations completed; 37 tables, 41 FK and all historical row transforms verified.\n";
        } elseif ($action === 'restore') {
            if (file_exists($stage.'/DATABASE_PUBLISHED')) throw new RuntimeException('Publication occurred; blind snapshot restoration is forbidden.');
            if (!is_file($stage.'/DATABASE_CHANGED')) exit;
            if (!delivery_no_connections($pdo)) throw new RuntimeException('Other writers prevent restoration.');
            $data = json_decode(file_get_contents($dir.'/snapshot.json'), true, 512, JSON_THROW_ON_ERROR);
            $before = delivery_read_snapshot($dir.'/snapshot.json');
            $expected = unserialize(base64_decode($data['expected_serialized'], true), ['allowed_classes'=>false]);
            $current = delivery_snapshot($pdo);
            if (!delivery_restore_safe($before, $expected, $current, is_file($stage.'/DATABASE_RESTORE_STARTED'))) throw new RuntimeException('Unexplained data changes; restore would risk data loss.');
            $receipt = json_decode(file_get_contents($dir.'/RESTORE_VERIFIED.json'), true, 512, JSON_THROW_ON_ERROR);
            if (($receipt['sql_sha256'] ?? '') !== hash_file('sha256',$dir.'/database.sql')
                || ($receipt['snapshot_sha256'] ?? '') !== hash_file('sha256',$dir.'/snapshot.json')) throw new RuntimeException('Backup integrity failure.');
            if (is_file($stage.'/DATABASE_RESTORE_STARTED')
                && trim(file_get_contents($stage.'/DATABASE_RESTORE_STARTED')) !== hash_file('sha256',$dir.'/database.sql')) {
                throw new RuntimeException('Interrupted restore identity differs.');
            }
            file_put_contents($stage.'/DATABASE_RESTORE_STARTED', hash_file('sha256',$dir.'/database.sql'));
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            try { foreach (array_keys($current) as $table) $pdo->exec('DROP TABLE '.delivery_identifier($table)); }
            finally { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); }
            delivery_sql_process($db, $dir.'/database.sql', true);
            if (!delivery_snapshot_matches($before, delivery_snapshot($pdo))) throw new RuntimeException('Restoration mismatch; maintenance retained.');
            file_put_contents($stage.'/DATABASE_RESTORED', 'verified');
            echo "Original database snapshot restored and fully verified.\n";
        } else throw new RuntimeException('Unknown schema action.');
    } catch (Throwable $error) {
        // Full details remain private; never print connection strings or SQL values.
        if (isset($stage) && is_dir($stage)) file_put_contents($stage.'/schema-error.private.log', (string)$error);
        fwrite(STDERR, "Schema operation failed safely; inspect private evidence. Maintenance must remain until compatibility is verified.\n"); exit(1);
    }
}
