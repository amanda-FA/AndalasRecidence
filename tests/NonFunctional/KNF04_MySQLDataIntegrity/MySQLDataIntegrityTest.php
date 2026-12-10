<?php
namespace Tests\NonFunctional\KNF04_MySQLDataIntegrity;

use App\Models\{Pengguna, Gedung, PendaftaranHunian, Pembayaran, LaporanKerusakan, PeriodePendaftaran, JenisBerkas};
use App\Services\PaymentClearanceService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\NonFunctional\Support\{Environment, NonFunctionalTestCase, Registry, Fixtures};

class MySQLDataIntegrityTest extends NonFunctionalTestCase
{
    public static function cases(): array
    {
        return array_filter(Registry::cases('KNF04'), fn ($row) => $row[0]['group'] !== 'persistence');
    }

    #[DataProvider('cases')]
    public function test_mysql_integrity(array $case): void
    {
        $id = $case['id']; $kind = $case['group']; $observed = [];
        if ($kind === 'engine') {
            $actual = Environment::guard(); $this->evidence($id, $actual);
            $this->assertSame(Environment::DATABASE, $actual['db']);
            $this->assertStringNotContainsString('MariaDB', $actual['version']); return;
        }
        if (in_array($kind, ['user_create', 'user_update', 'employee_delete', 'fk_invalid', 'unique', 'required', 'rollback'])) {
            $user = Fixtures::user('GO', 'integrity');
            if ($kind === 'user_create') {
                $observed = ['id' => $user->id_pengguna, 'role_match' => $user->role->nama_role === 'GO'];
                $this->assertDatabaseHas('pengguna', ['id_pengguna' => $user->id_pengguna, 'id_role' => $user->id_role]);
            } elseif ($kind === 'user_update') {
                $user->update(['nama_lengkap' => 'Nama Baru KNF']); $observed = ['stored_name' => $user->fresh()->nama_lengkap];
                $this->assertDatabaseHas('pengguna', ['id_pengguna' => $user->id_pengguna, 'nama_lengkap' => 'Nama Baru KNF']);
            } elseif ($kind === 'employee_delete') {
                $response = $this->actingAs(Fixtures::user('Admin Layanan', 'admin'))->deleteJson(route('accounts.destroy', $user));
                $observed = ['http' => $response->status(), 'row_preserved' => $user->fresh() !== null, 'active' => (bool) $user->fresh()?->status_aktif];
                $response->assertOk(); $this->assertFalse((bool) $user->fresh()->status_aktif);
            } else {
                $state = null;
                try {
                    DB::transaction(function () use ($kind, $user) {
                        if ($kind === 'rollback') {
                            Fixtures::user('GO', 'rollback');
                            DB::table('pengguna')->where('id_pengguna', $user->id_pengguna)->update(['id_role' => 2147483647]);
                        } elseif ($kind === 'fk_invalid') {
                            DB::table('pengguna')->where('id_pengguna', $user->id_pengguna)->update(['id_role' => 2147483647]);
                        } elseif ($kind === 'required') {
                            DB::table('pengguna')->where('id_pengguna', $user->id_pengguna)->update(['email' => null]);
                        } else {
                            DB::table('pengguna')->insert(['id_role' => $user->id_role, 'nama_lengkap' => 'Duplikat KNF',
                                'username' => $user->username, 'email' => 'different@example.test', 'password' => '[TEST VALUE]', 'status_aktif' => 1]);
                        }
                    });
                } catch (QueryException $exception) { $state = $exception->errorInfo[0] ?? $exception->getCode(); }
                $observed = ['sqlstate' => $state, 'rejected' => $state !== null];
                if ($kind === 'rollback') {
                    $observed['rollback_row_absent'] = ! Pengguna::where('username', 'knf_rollback')->exists();
                    $this->assertTrue($observed['rollback_row_absent']);
                }
                $this->evidence($id, $observed); $this->assertSame('23000', (string) $state); return;
            }
        } elseif (str_starts_with($kind, 'building_')) {
            $user = Fixtures::user('Fasilitator', 'facilitator');
            $building = Gedung::create(['nama_gedung' => 'Gedung Data KNF', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 2]);
            if ($kind === 'building_delete') {
                $response = $this->actingAs($user)->delete(route('gedung.destroy', $building));
                $observed = ['http' => $response->status(), 'row_absent' => ! Gedung::whereKey($building->id_gedung)->exists()];
                $response->assertRedirect(); $this->assertDatabaseMissing('gedung', ['id_gedung' => $building->id_gedung]);
            } else {
                if ($kind === 'building_update') $building->update(['nama_gedung' => 'Gedung KNF Diperbarui']);
                $response = $this->actingAs($user)->get(route('gedung.index'));
                $observed = ['http' => $response->status(), 'stored_name' => $building->fresh()->nama_gedung,
                    'ui_contains_stored_name' => str_contains($response->getContent(), $building->nama_gedung)];
                $response->assertOk()->assertSee($building->nama_gedung);
                $this->assertDatabaseHas('gedung', ['id_gedung' => $building->id_gedung, 'nama_gedung' => $building->nama_gedung]);
            }
        } elseif ($kind === 'invalid') {
            $response = $this->post('/register', ['name' => 'Identitas Tidak Valid KNF', 'identity_number' => '12345678901234567',
                'applicant_category' => 'reguler', 'email' => 'knf_invalid@example.test', 'phone' => '081234567890',
                'password' => Fixtures::PASSWORD, 'password_confirmation' => Fixtures::PASSWORD]);
            $observed = ['http' => $response->status(), 'account_absent' => ! Pengguna::where('email', 'knf_invalid@example.test')->exists()];
            $response->assertSessionHasErrors('identity_number'); $this->assertTrue($observed['account_absent']);
        } else {
            $client = Fixtures::user('Client', 'integrity_client'); $h = Fixtures::housing($client, 'DATA');
            switch ($kind) {
                case 'fk_restrict':
                    $state = null;
                    try { DB::table('gedung')->where('id_gedung', $h['building']->id_gedung)->delete(); }
                    catch (QueryException $exception) { $state = $exception->errorInfo[0]; }
                    $observed = ['sqlstate' => $state, 'parent_exists' => $h['building']->fresh() !== null];
                    $this->evidence($id, $observed); $this->assertSame('23000', $state); return;
                case 'room_beds':
                    $observed = ['room_id' => $h['room']->id_kamar, 'capacity' => $h['type']->kapasitas, 'bed_count' => $h['room']->beds()->count()];
                    $this->assertSame(2, $observed['bed_count']); break;
                case 'registration':
                    Storage::fake('local');
                    $applicant = Fixtures::user('Client', 'applicant');
                    $period = PeriodePendaftaran::create(['nama_periode' => 'KNF Periode', 'tahun_akademik' => '2026/2027',
                        'tanggal_buka' => today()->subDay(), 'tanggal_tutup' => today()->addMonth(), 'status' => 'dibuka']);
                    $types = JenisBerkas::pluck('id_jenis_berkas')->all();
                    $files = array_map(fn () => UploadedFile::fake()->createWithContent('knf.png', file_get_contents(public_path('images/logo_unand.png'))), $types);
                    $response = $this->actingAs($applicant)->post(route('pendaftaran.store'), [
                        'id_periode' => $period->id_periode, 'id_gedung' => $h['building']->id_gedung, 'id_tipeKamar' => $h['type']->id_tipeKamar,
                        'jenis_kelamin' => 'perempuan', 'alamat_asal' => 'Alamat testing KNF', 'persetujuan' => 1,
                        'id_jenis_berkas' => $types, 'berkas' => $files]);
                    $record = PendaftaranHunian::where('id_client', $applicant->client->id_client)->first();
                    $observed = ['http' => $response->status(), 'registration_created' => $record !== null,
                        'document_count' => $record?->berkasPendaftarans()->count() ?? 0];
                    $this->evidence($id, $observed); $response->assertSessionHasNoErrors()->assertRedirect(route('pembayaran.index'));
                    $this->assertSame(count($types), $observed['document_count']);
                    foreach ($record->berkasPendaftarans as $document) Storage::disk('local')->assertExists($document->path_file);
                    return;
                case 'payment':
                    $bill = Pembayaran::create(['id_pendaftaran' => $h['registration']->id_pendaftaran, 'jumlah' => 1000000,
                        'metode_bayar' => 'bank_transfer', 'status_pembayaran' => 'menunggu']);
                    $summary = app(PaymentClearanceService::class)->summary($h['registration']);
                    $observed = ['registration_matches' => $bill->pendaftaranHunian->id_pendaftaran === $h['registration']->id_pendaftaran,
                        'total' => $summary['total'], 'due' => $summary['due'], 'paid' => $summary['paid']];
                    $this->assertSame(1000000.0, $summary['total']); $this->assertSame(1000000.0, $summary['due']); break;
                case 'placement':
                    $placement = $h['placement']->fresh();
                    $observed = ['registration_id' => $placement->id_pendaftaran, 'room_id' => $placement->id_kamar,
                        'bed_id' => $placement->id_bed, 'client_id' => $placement->pendaftaranHunian->id_client];
                    $this->assertSame($h['registration']->id_pendaftaran, $placement->id_pendaftaran);
                    $this->assertSame($h['room']->beds()->first()->id_bed, $placement->id_bed);
                    $this->assertSame($client->client->id_client, $observed['client_id']); break;
                case 'damage':
                    $report = LaporanKerusakan::create(['id_pengguna' => $client->id_pengguna, 'id_fasilitas' => $h['facility']->id_fasilitas,
                        'deskripsi' => 'Lampu testing rusak', 'tanggal_lapor' => now(), 'status_perbaikan' => 'diajukan']);
                    $observed = ['report_id' => $report->id_laporan, 'user_matches' => $report->pengguna->is($client),
                        'facility_matches' => $report->fasilitas->is($h['facility'])];
                    $this->assertTrue($observed['user_matches']); $this->assertTrue($observed['facility_matches']); break;
                case 'ui':
                    $response = $this->actingAs($client)->get(route('penempatan.index'));
                    $observed = ['http' => $response->status(), 'room' => $h['room']->nomor_kamar, 'building' => $h['building']->nama_gedung];
                    $response->assertOk()->assertSee($observed['room'])->assertSee($observed['building']); break;
            }
        }
        $this->evidence($id, $observed);
    }
}
