<?php
namespace Tests\NonFunctional\KNF04_MySQLDataIntegrity;

use Illuminate\Support\Facades\DB;
use Tests\NonFunctional\Support\{Environment, Fixtures};

class PersistenceTest extends \Tests\TestCase
{
    public function createApplication() { return Environment::application(); }

    public function test_KNF04_020_persistence_on_new_connection(): void
    {
        Environment::guard(); $user = null;
        try {
            $user = DB::transaction(fn () => Fixtures::user('GO', 'persist_'.bin2hex(random_bytes(5))));
            $c = config('database.connections.mysql');
            $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'].';charset=utf8mb4', $c['username'], $c['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $identity = $pdo->query('SELECT DATABASE() AS db, @@port AS port, VERSION() AS version')->fetch(\PDO::FETCH_ASSOC);
            $this->assertSame(Environment::DATABASE, $identity['db']);
            $query = $pdo->prepare('SELECT username FROM pengguna WHERE id_pengguna = ?');
            $query->execute([$user->id_pengguna]); $read = $query->fetchColumn();
            file_put_contents(Environment::output().'/KNF04_MySQLDataIntegrity/evidence/KNF04-020.json', json_encode([
                'id' => 'KNF04-020', 'database' => $identity, 'observation' => ['commit_completed' => DB::transactionLevel() === 0,
                    'new_pdo_connection' => true, 'username_matches' => $read === $user->username],
                'query' => 'SELECT username FROM pengguna WHERE id_pengguna = ? (bindings redacted)'], JSON_PRETTY_PRINT));
            $this->assertSame($user->username, $read); $this->assertSame(0, DB::transactionLevel());
        } finally {
            Environment::guard();
            if ($user) DB::table('pengguna')->where('id_pengguna', $user->id_pengguna)->delete();
        }
    }
}
