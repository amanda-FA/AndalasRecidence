<?php
require dirname(__DIR__).'/bootstrap.php';

use Tests\NonFunctional\Support\{Environment, Fixtures};
use App\Models\{PeriodePendaftaran, PendaftaranHunian, PenempatanKamar};

$app = Environment::application(); Environment::guard();
$run = bin2hex(random_bytes(3));
$period = PeriodePendaftaran::create(['nama_periode' => 'Periode KNF '.$run, 'tahun_akademik' => '2026/2027',
    'tanggal_buka' => today()->subDay(), 'tanggal_tutup' => today()->addMonth(), 'status' => 'dibuka']);
$all = ['run' => $run, 'database' => Environment::guard(), 'browsers' => []];
foreach (['chrome', 'firefox', 'edge', 'webkit'] as $browser) {
    Environment::guard();
    $accounts = [];
    foreach (['admin' => 'Admin Layanan', 'facilitator' => 'Fasilitator', 'leader' => 'Pimpinan', 'client' => 'Client', 'applicant' => 'Client', 'go' => 'GO'] as $key => $role) {
        $user = Fixtures::user($role, $browser.'_'.$key.'_'.$run);
        $accounts[$key] = ['id' => $user->id_pengguna, 'email' => $user->email, 'username' => $user->username];
        if ($key === 'client') $client = $user;
    }
    $h = Fixtures::housing($client, strtoupper($browser).$run);
    $old = PendaftaranHunian::create(['id_client' => $client->client->id_client, 'id_kamar' => $h['room']->id_kamar,
        'id_gedung' => $h['building']->id_gedung, 'id_tipeKamar' => $h['type']->id_tipeKamar,
        'tanggal_daftar' => today()->subYears(2), 'tanggal_masuk' => today()->subYears(2), 'rencana_keluar' => today()->subYear(), 'status_pendaftaran' => 'terverifikasi']);
    PenempatanKamar::create(['id_pendaftaran' => $old->id_pendaftaran, 'id_kamar' => $h['room']->id_kamar,
        'nomor_bed' => 2, 'id_bed' => $h['room']->beds()->where('nomor_bed', 2)->first()->id_bed,
        'tanggal_masuk' => today()->subYears(2), 'rencana_keluar' => today()->subYear(), 'tanggal_keluar' => today()->subYear(), 'status_penempatan' => 'selesai']);
    $all['browsers'][$browser] = ['accounts' => $accounts, 'period_id' => $period->id_periode, 'building_id' => $h['building']->id_gedung,
        'type_id' => $h['type']->id_tipeKamar, 'room_name' => $h['room']->nomor_kamar, 'building_name' => $h['building']->nama_gedung];
}
file_put_contents(dirname(__DIR__).'/.local/browser-fixtures.json', json_encode($all, JSON_PRETTY_PRINT));
echo 'Fixture browser independen siap; database='.Environment::DATABASE.PHP_EOL;
