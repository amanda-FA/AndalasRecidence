<?php
require dirname(__DIR__).'/bootstrap.php';
use Tests\NonFunctional\Support\Environment;
Environment::application(); $identity = Environment::guard();
Illuminate\Support\Facades\DB::connection()->getPdo()->exec('SHUTDOWN');
echo 'Instance MySQL testing port '.$identity['port'].' dihentikan; data utama tidak disentuh.'.PHP_EOL;
