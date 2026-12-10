<?php
require dirname(__DIR__, 3).'/vendor/autoload.php'; require __DIR__.'/Environment.php';
use Tests\NonFunctional\Support\Environment;
$dev = Dotenv\Dotenv::parse(file_get_contents(Environment::root().'/.env'));
$pdo = new PDO('mysql:host='.($dev['DB_HOST'] ?? '127.0.0.1').';port='.($dev['DB_PORT'] ?? '3306').';dbname='.$dev['DB_DATABASE'].';charset=utf8mb4', $dev['DB_USERNAME'] ?? 'root', $dev['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$snapshot = ['database' => $dev['DB_DATABASE'], 'engine' => $pdo->query('SELECT VERSION()')->fetchColumn(), 'time_wib' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format(DATE_ATOM), 'tables' => []];
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
    if (! preg_match('/\A[a-zA-Z0-9_]+\z/', $table)) throw new RuntimeException('Nama tabel tidak aman.');
    $snapshot['tables'][$table] = ['rows' => (int) $pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn(),
        'checksum' => $pdo->query('CHECKSUM TABLE `'.$table.'`')->fetch(PDO::FETCH_ASSOC)['Checksum']];
}
$dir = Environment::output().'/KNF04_MySQLDataIntegrity/evidence';
file_put_contents($dir.'/main_database_after.json', json_encode($snapshot, JSON_PRETTY_PRINT));
$before = json_decode(file_get_contents($dir.'/main_database_before.json'), true);
$changed = [];
foreach ($snapshot['tables'] as $table => $stats) {
    $old = $before['tables'][$table] ?? null;
    if (! $old || $old['rows'] !== $stats['rows'] || (string) $old['checksum'] !== (string) $stats['checksum']) $changed[$table] = ['before' => $old, 'after' => $stats];
}
$runtime = ['cache', 'cache_locks', 'sessions', 'failed_jobs', 'jobs', 'job_batches', 'migrations', 'password_reset_tokens'];
$businessChanges = array_diff(array_keys($changed), $runtime);
$comparison = ['database' => $snapshot['database'], 'tables_compared' => count($snapshot['tables']),
    'unchanged' => $changed === [], 'changed_tables' => $changed, 'business_data_unchanged' => $businessChanges === [],
    'runtime_tables' => $runtime, 'note' => 'Snapshot tidak menetapkan proses penyebab perubahan cache/sesi. Semua operasi tulis pengujian diverifikasi hanya ke MySQL KNF port 33081.',
    'method' => 'SELECT COUNT(*) dan CHECKSUM TABLE; tidak membaca isi baris.'];
file_put_contents($dir.'/main_database_comparison.json', json_encode($comparison, JSON_PRETTY_PRINT));
echo json_encode($comparison).PHP_EOL;
if (! $comparison['unchanged']) exit(1);
