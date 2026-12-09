<?php
require dirname(__DIR__).'/bootstrap.php';
use Tests\NonFunctional\Support\Environment;
use App\Models\{Pengguna, PendaftaranHunian};
Environment::application(); Environment::guard();
$fixtures = json_decode(file_get_contents(dirname(__DIR__).'/.local/browser-fixtures.json'), true);
$rows = [];
foreach ($fixtures['browsers'] as $browser => $data) {
    $suffix = $browser.'_'.$fixtures['run'];
    $new = Pengguna::where('email', 'knf_new_'.$suffix.'@example.test')->first();
    $staff = Pengguna::where('username', 'knf_added_'.$suffix)->first();
    $applicant = Pengguna::findOrFail($data['accounts']['applicant']['id']);
    $record = PendaftaranHunian::where('id_client', $applicant->client->id_client)->first();
    $rows[$browser] = ['registered_client_exists' => $new !== null, 'staff_exists' => $staff !== null,
        'registration_exists' => $record !== null, 'registration_document_count' => $record?->berkasPendaftarans()->count() ?? 0,
        'building_matches' => $record?->id_gedung === $data['building_id'], 'database' => Environment::guard()];
}
file_put_contents(Environment::output().'/KNF07_BrowserCompatibility/evidence/browser_database_assertions.json', json_encode($rows, JSON_PRETTY_PRINT));
echo json_encode($rows, JSON_PRETTY_PRINT).PHP_EOL;
