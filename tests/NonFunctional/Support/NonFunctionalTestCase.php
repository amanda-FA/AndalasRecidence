<?php

namespace Tests\NonFunctional\Support;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

abstract class NonFunctionalTestCase extends \Tests\TestCase
{
    use DatabaseTransactions;

    public function createApplication() { return Environment::application(); }

    protected function setUp(): void
    {
        parent::setUp();
        Environment::guard();
        DB::enableQueryLog();
        $this->seed([\Database\Seeders\RoleSeeder::class, \Database\Seeders\JenisClientSeeder::class, \Database\Seeders\JenisBerkasSeeder::class]);
    }

    protected function evidence(string $id, array $observation): void
    {
        $folder = ['KNF02' => 'KNF02_RolePermission', 'KNF04' => 'KNF04_MySQLDataIntegrity', 'KNF08' => 'KNF08_PasswordProtection'][substr($id, 0, 5)];
        $path = Environment::output().'/'.$folder.'/evidence';
        if (! is_dir($path)) mkdir($path, 0777, true);
        $queries = array_slice(DB::getQueryLog(), -18);
        $queries = array_map(fn ($q) => ['sql' => $q['query'], 'binding_count' => count($q['bindings']), 'time_ms' => $q['time']], $queries);
        file_put_contents($path.'/'.$id.'.json', json_encode(['id' => $id, 'time_wib' => now('Asia/Jakarta')->toIso8601String(),
            'database' => Environment::guard(), 'observation' => $observation, 'queries_bindings_redacted' => $queries], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}
