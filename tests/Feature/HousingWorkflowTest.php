<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gedung;
use App\Models\JenisBerkas;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Models\PenempatanKamar;
use App\Models\Pengguna;
use App\Models\PeriodePendaftaran;
use App\Models\Role;
use App\Models\TipeKamar;
use App\Services\PembayaranService;
use Database\Seeders\DataAsramaSeeder;
use Database\Seeders\JenisBerkasSeeder;
use Database\Seeders\JenisClientSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HousingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Gedung $female;

    private Gedung $male;

    private TipeKamar $type;

    private PeriodePendaftaran $period;

    private Pengguna $admin;

    private Pengguna $facilitator;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([JenisClientSeeder::class, JenisBerkasSeeder::class]);
        $this->admin = $this->user('Admin Layanan');
        $this->facilitator = $this->user('Fasilitator');
        $this->type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 2, 'tarif' => 1000000, 'satuan_tarif' => 'tahun']);
        $this->female = Gedung::create(['nama_gedung' => 'Gedung (A)', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 2, 'lokasi_pengambilan_kunci' => 'Pos Gedung A']);
        $this->male = Gedung::create(['nama_gedung' => 'Gedung (F)', 'jenis_penghuni' => 'putra', 'jumlah_lantai' => 3]);
        foreach ([$this->female, $this->male] as $building) {
            $building->eligibleJenisClients()->sync(JenisClient::pluck('id_jenis_client'));
        }
        $this->room($this->female);
        $this->room($this->male);
        $this->period = PeriodePendaftaran::create(['nama_periode' => 'Penerimaan', 'tahun_akademik' => '2026/2027', 'tanggal_buka' => today()->subDay(), 'tanggal_tutup' => today()->addMonth(), 'status' => 'dibuka']);
    }

    private function user(string $role = 'Client', string $category = 'reguler', string $gender = 'perempuan'): Pengguna
    {
        $number = Pengguna::count() + 1;
        $user = Pengguna::create(['id_role' => Role::firstOrCreate(['nama_role' => $role])->id_role, 'nama_lengkap' => 'Penghuni '.$number, 'username' => 'housing'.$number, 'email' => 'housing'.$number.'@example.test', 'password' => 'Password123!', 'status_aktif' => 1]);
        if ($role === 'Client') {
            Client::create(['id_pengguna' => $user->id_pengguna, 'id_jenis_client' => JenisClient::where('jenis', JenisClient::CATEGORIES[$category])->value('id_jenis_client'), 'jenis_kelamin' => $gender, 'nomor_identitas' => '00123456789']);
        }

        return $user;
    }

    private function room(Gedung $building): Kamar
    {
        return \Tests\Support\HousingPriceFixture::room(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $this->type->id_tipeKamar, 'nomor_kamar' => 'ROOM-'.(Kamar::count() + 1), 'lantai' => 1, 'status_kamar' => 'tersedia']);
    }

    private function application(string $category = 'reguler'): array
    {
        $data = ['nomor_identitas' => '00123456789', 'jenis_kelamin' => 'perempuan', 'alamat_asal' => 'Padang', 'persetujuan' => 1, 'berkas' => [], 'id_jenis_berkas' => []];
        if (in_array($category, JenisClient::PERIOD_REQUIRED_CATEGORIES, true)) {
            $data['id_periode'] = $this->period->id_periode;
        }
        if (! in_array($category, JenisClient::ADMIN_PLACEMENT_CATEGORIES, true)) {
            $data += ['id_gedung' => $this->female->id_gedung, 'id_tipeKamar' => $this->type->id_tipeKamar];
        }
        foreach (JenisBerkas::all() as $type) {
            $data['berkas'][$type->id_jenis_berkas] = UploadedFile::fake()->createWithContent('dokumen.png', file_get_contents(public_path('images/logo_andalasresidence.png')));
            $data['id_jenis_berkas'][$type->id_jenis_berkas] = $type->id_jenis_berkas;
        }

        return $data;
    }

    private function assignment(Kamar $room): array
    {
        return ['id_gedung' => $room->id_gedung, 'id_kamar' => $room->id_kamar, 'nomor_bed' => 1, 'tanggal_masuk' => today()->toDateString(), 'rencana_keluar' => today()->addYear()->toDateString(), 'jadwal_kunci_mulai' => today()->format('Y-m-d').'T09:00', 'jadwal_kunci_selesai' => today()->format('Y-m-d').'T12:00', 'lokasi_kunci' => 'Lokasi manipulasi', 'penanggung_jawab' => 'Petugas', 'kontak_penanggung_jawab' => '081234567890'];
    }

    private function register(string $category = 'reguler'): PendaftaranHunian
    {
        $user = $this->user(category: $category);
        $this->actingAs($user)->post(route('pendaftaran.store'), $this->application($category))->assertSessionHasNoErrors()->assertRedirect(route('pembayaran.index'));

        return $user->client->pendaftaranHunians()->sole();
    }

    private function pay(PendaftaranHunian $record): Pembayaran
    {
        $payment = app(PembayaranService::class)->terbitkanTagihan($record);
        $payment->update(['status_pembayaran' => 'lunas', 'tanggal_bayar' => today()]);

        return $payment;
    }

    public function test_daily_registration_uses_requested_start_and_duration_without_allocating_a_bed(): void
    {
        $user = $this->user();
        $this->type->update(['satuan_tarif' => 'hari']);
        $this->type->tarifHunians()->update(['satuan_tarif' => 'hari']);
        $start = today()->addDays(2);
        $payload = $this->application() + ['tanggal_masuk' => $start->toDateString(), 'durasi_hari' => 3];
        $this->actingAs($user)->post(route('pendaftaran.store'), $payload)->assertSessionHasNoErrors();
        $record = PendaftaranHunian::sole();
        $this->assertSame($start->toDateString(), $record->rencana_masuk->toDateString());
        $this->assertSame($start->copy()->addDays(3)->toDateString(), $record->rencana_keluar->toDateString());
        $this->assertNull($record->kamar);
        $this->assertDatabaseCount('penempatan_kamar', 0);
    }

    public function test_registration_rejects_past_start_and_invalid_daily_duration(): void
    {
        $user = $this->user();
        $this->type->update(['satuan_tarif' => 'hari']);
        $this->type->tarifHunians()->update(['satuan_tarif' => 'hari']);
        $this->actingAs($user);
        foreach ([['tanggal_masuk' => today()->subDay()->toDateString()], ['durasi_hari' => 0], ['durasi_hari' => 366], ['durasi_hari' => 'abc']] as $invalid) {
            $this->post(route('pendaftaran.store'), array_replace($this->application(), $invalid))->assertSessionHasErrors(array_keys($invalid));
        }
        $this->assertDatabaseCount('pendaftaran_hunian', 0);
    }

    public function test_client_can_only_choose_building_and_type_matching_gender_and_category(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get(route('pendaftaran.create'))->assertOk()->assertSee('name="id_tipeKamar"', false)->assertDontSee('name="id_kamar"', false)->assertDontSee('name="nomor_bed"', false)->assertSee('name="rencana_masuk"', false)->assertDontSee('name="rencana_keluar"', false)->assertDontSee($this->male->nama_gedung);
        $this->post(route('pendaftaran.store'), $this->application() + ['id_kamar' => Kamar::first()->id_kamar, 'nomor_bed' => 1, 'id_bed' => $this->female->kamars()->first()->beds()->first()->id_bed])->assertSessionHasErrors(['id_kamar', 'nomor_bed', 'id_bed']);
        $bad = $this->application();
        $bad['id_gedung'] = $this->male->id_gedung;
        $this->post(route('pendaftaran.store'), $bad)->assertSessionHasErrors('id_tipeKamar');
        $bad = $this->application();
        $bad['jenis_kelamin'] = 'laki-laki';
        $this->post(route('pendaftaran.store'), $bad)->assertSessionHasErrors('jenis_kelamin');
        $this->female->eligibleJenisClients()->detach($user->client->id_jenis_client);
        $this->post(route('pendaftaran.store'), $this->application())->assertSessionHasErrors('id_tipeKamar');
        $this->assertDatabaseCount('pendaftaran_hunian', 0);
    }

    public function test_all_seven_categories_are_placed_by_admin_with_a_real_bed_and_automatic_key_location(): void
    {
        foreach (array_keys(JenisClient::CATEGORIES) as $category) {
            $record = $this->register($category);
            $this->assertNull($record->kamar);
            if ($record->client->canChooseRoom()) {
                $this->pay($record);
            }
            $room = $this->room($this->female);
            $this->actingAs($this->admin)->post(route('verifikasi-pendaftaran.verify', $record))->assertRedirect(route('verifikasi-pendaftaran.penempatan', $record));
            $this->get(route('verifikasi-pendaftaran.penempatan', $record))->assertOk()->assertSee('Pos Gedung A');
            $this->post(route('verifikasi-pendaftaran.assign', $record), $this->assignment($room))->assertSessionHasNoErrors();
            $record->refresh();
            $this->assertSame('terverifikasi', $record->status_pendaftaran);
            $this->assertSame($room->id_kamar, $record->kamar?->id_kamar);
            $this->assertSame(1, $record->penempatanKamars()->sole()->nomor_bed);
            $this->assertSame($room->beds()->where('nomor_bed', 1)->value('id_bed'), $record->penempatanKamars()->sole()->id_bed);
            $this->assertSame('Pos Gedung A', $record->penempatanKamars()->sole()->lokasi_kunci);
        }
    }

    public function test_invoice_exists_before_verification_and_unpaid_requests_cannot_bypass_payment_gate(): void
    {
        $record = $this->register();
        $payment = app(PembayaranService::class)->terbitkanTagihan($record);
        $this->assertSame('1000000.00', $payment->jumlah);
        $this->assertSame('menunggu_pembayaran', $record->fresh()->status_pendaftaran);
        $room = $this->room($this->female);
        $this->actingAs($this->admin)->post(route('verifikasi-pendaftaran.verify', $record))->assertSessionHasErrors('pembayaran');
        $this->post(route('verifikasi-pendaftaran.assign', $record), $this->assignment($room))->assertSessionHasErrors('pembayaran');
        $payment->update(['status_pembayaran' => 'simulasi_lunas']);
        $this->post(route('verifikasi-pendaftaran.assign', $record), $this->assignment($room))->assertSessionHasErrors('pembayaran');
        $payment->update(['status_pembayaran' => 'lunas', 'tanggal_bayar' => today()]);
        $this->post(route('verifikasi-pendaftaran.assign', $record), $this->assignment($room))->assertSessionHasNoErrors();
    }

    public function test_admin_cannot_change_client_choices_use_occupied_beds_or_enter_letters_in_contact(): void
    {
        $record = $this->register();
        $this->pay($record);
        $this->actingAs($this->admin);
        $bad = $this->assignment($this->male->kamars()->first());
        $this->post(route('verifikasi-pendaftaran.assign', $record), $bad)->assertSessionHasErrors('id_kamar');
        $room = $this->room($this->female);
        $bad = $this->assignment($room);
        $bad['kontak_penanggung_jawab'] = '0812abc456789';
        $this->post(route('verifikasi-pendaftaran.assign', $record), $bad)->assertSessionHasErrors('kontak_penanggung_jawab');
        $other = $this->register('kipk');
        $this->actingAs($this->admin)->post(route('verifikasi-pendaftaran.assign', $other), $this->assignment($room))->assertSessionHasNoErrors();
        $this->post(route('verifikasi-pendaftaran.assign', $record), $this->assignment($room))->assertSessionHasErrors('nomor_bed');
    }

    public function test_admin_can_edit_automatic_annual_dates_during_verification(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2028-02-29 10:00:00'));
        $this->period->update(['tanggal_buka' => today()->subDay(), 'tanggal_tutup' => today()->addMonth()]);
        $record = $this->register();
        $this->assertSame('2028-02-29', $record->rencana_masuk->toDateString());
        $this->assertSame('2029-02-28', $record->rencana_keluar->toDateString());
        $this->pay($record);
        $paidAmount = $record->pembayarans()->sum('jumlah');
        $this->actingAs($this->admin)->get(route('verifikasi-pendaftaran.penempatan', $record))
            ->assertOk()->assertViewHas('end', '2029-02-28')->assertSee('data-registration-schedule', false);
        $this->get(route('verifikasi-pendaftaran.penempatan', [$record, 'tanggal_masuk' => '2028-03-01', 'rencana_keluar' => '2029-03-10']))
            ->assertOk()->assertViewHas('start', '2028-03-01')->assertViewHas('end', '2029-03-10');
        $assignment = $this->assignment($this->room($this->female));
        $assignment['tanggal_masuk'] = '2028-03-01';
        $assignment['rencana_keluar'] = '2029-03-10';
        $assignment['jadwal_kunci_mulai'] = '2028-03-01T09:00';
        $assignment['jadwal_kunci_selesai'] = '2028-03-01T12:00';
        $this->post(route('verifikasi-pendaftaran.assign', $record), $assignment)->assertSessionHasNoErrors();
        $record->refresh();
        $this->assertSame('2028-02-29', $record->rencana_masuk->toDateString());
        $this->assertSame('2029-02-28', $record->rencana_keluar->toDateString());
        $this->assertSame('2029-03-10', $record->penempatanKamars()->sole()->batas_akhir_hunian->toDateString());
        $this->assertEquals($paidAmount, $record->pembayarans()->sum('jumlah'));
        $this->assertSame('2028-03-01', $record->penempatanKamars()->sole()->tanggal_masuk->toDateString());
    }

    public function test_document_preview_download_and_correction_keep_ownership_and_history(): void
    {
        $record = $this->register();
        $this->pay($record);
        $owner = auth()->user();
        $doc = $record->berkasPendaftarans()->first();
        $this->get(route('pendaftaran.document', [$record, $doc]))->assertOk();
        $this->actingAs($this->user())->get(route('pendaftaran.document', [$record, $doc]))->assertNotFound();
        $this->actingAs($this->admin)->get(route('verifikasi-pendaftaran.berkas', [$record, $doc, 'download' => 1]))->assertOk()->assertHeader('content-disposition');
        $this->post(route('verifikasi-pendaftaran.decision', $record), ['status' => 'ditolak', 'catatan' => 'Ditolak'])->assertSessionHasErrors('status');
        $this->post(route('verifikasi-pendaftaran.decision', $record), ['status' => 'perlu_perbaikan', 'catatan' => 'KTP belum jelas'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->get(route('pendaftaran.documents.edit', $record))->assertOk()->assertSee('KTP belum jelas');
        $this->put(route('pendaftaran.documents.update', $record), ['berkas' => [$doc->id_jenis_berkas => UploadedFile::fake()->createWithContent('baru.png', file_get_contents(public_path('images/logo_andalasresidence.png')))]])->assertSessionHasNoErrors();
        $this->assertSame('menunggu_verifikasi', $record->fresh()->status_pendaftaran);
        $this->assertSame(4, $record->berkasPendaftarans()->count());
        Storage::disk('local')->assertExists($doc->path_file);
        $this->get(route('penempatan.index'))->assertOk()->assertSee('Riwayat Penempatan Kamar')->assertDontSee('Riwayat Pendaftaran')->assertSee('Menunggu Verifikasi');
    }

    public function test_facilitator_room_form_locks_building_validates_floor_and_saves_capacity_and_price(): void
    {
        $room = $this->female->kamars()->first();
        $fields = ['gedung_id' => $this->female->id_gedung, 'nomor_kamar' => $room->nomor_kamar, 'lantai' => 2, 'tipe_kamar' => 'Premium', 'kapasitas_bed' => 3, 'tarif' => 2000000, 'satuan_tarif' => 'tahun', 'status' => 'tersedia'];
        $this->actingAs($this->facilitator)->get(route('kamar.create', ['gedung_id' => $this->female->id_gedung]))->assertOk()->assertSee('readonly', false)->assertDontSee('Sayap / Zona')->assertDontSee('Catatan Teknis');
        $this->put(route('kamar.update', $room), array_replace($fields, ['gedung_id' => $this->male->id_gedung]))->assertSessionHasErrors('gedung_id');
        $this->put(route('kamar.update', $room), array_replace($fields, ['lantai' => 3]))->assertSessionHasErrors('lantai');
        $this->put(route('kamar.update', $room), $fields)->assertSessionHasNoErrors();
        $this->assertSame(3, $room->fresh()->kapasitas_bed);
        $this->assertSame([1, 2, 3], $room->beds()->pluck('nomor_bed')->all());
        $this->assertSame(2000000.0, $room->fresh()->tarif);
        $this->assertSame(1000000.0, $this->male->kamars()->first()->tarif);
    }

    public function test_maps_and_room_details_show_live_data_and_protect_resident_names(): void
    {
        $fields = ['nama' => $this->female->nama_gedung, 'peruntukan' => 'putri', 'jumlah_lantai' => 2, 'latitude' => '-0.9141234', 'longitude' => '100.4661234'];
        $this->actingAs($this->facilitator)->put(route('gedung.update', $this->female), array_replace($fields, ['latitude' => 91]))->assertSessionHasErrors('latitude');
        $this->put(route('gedung.update', $this->female), $fields)->assertSessionHasNoErrors();
        $this->get(route('gedung.show', $this->female))->assertOk()->assertSee('Google Maps')->assertSee('ROOM-1')->assertSee('data-room-detail', false)->assertDontSee('Tambah Kamar');
        $room = $this->female->kamars()->first();
        $this->get(route('kamar.show', $room))->assertOk()->assertSee('Daftar Bed')->assertSee('Bed A')->assertDontSee('Edit Kamar');
        $this->get(route('kamar.index', ['gedung_id' => $this->female->id_gedung]))->assertOk()->assertSee('data-room-detail-dialog', false);
        $this->get(route('kamar.show', [$room, 'modal' => 1]))->assertOk()->assertSee('Bed A')->assertDontSee('<html', false)->assertDontSee('Edit Kamar');
        $this->get(route('hunian.show', $this->female))->assertOk()->assertSee('maps?q=')->assertSee('Harga per Pendaftar');
        $this->actingAs($this->user())->get(route('kamar.show', [$room, 'modal' => 1]))->assertForbidden();
    }

    public function test_building_coordinates_accept_a_google_maps_pair_and_reject_invalid_points(): void
    {
        $this->actingAs($this->facilitator);
        $fields = ['nama' => $this->female->nama_gedung, 'peruntukan' => 'putri', 'jumlah_lantai' => 2];
        $this->get(route('gedung.edit', $this->female))->assertOk()->assertSee('name="koordinat"', false)->assertDontSee('name="latitude"', false)->assertDontSee('name="longitude"', false);
        foreach (['91, 100', '-0.91, 181', '-0.91', 'bukan koordinat'] as $bad) {
            $this->put(route('gedung.update', $this->female), $fields + ['koordinat' => $bad])->assertSessionHasErrors('koordinat');
        }
        $this->put(route('gedung.update', $this->female), $fields + ['koordinat' => ' -0.9175531783646158, 100.45330081273018 '])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(-0.9175531783646158, (float) $this->female->fresh()->latitude, 0.0000001);
        $this->assertEqualsWithDelta(100.45330081273018, (float) $this->female->fresh()->longitude, 0.0000001);
        $this->get(route('hunian.show', $this->female))->assertOk()->assertSee('maps?q=');
        $this->put(route('gedung.update', $this->female), $fields + ['koordinat' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->female->fresh()->latitude);
        $this->assertNull($this->female->fresh()->longitude);
    }

    public function test_registration_uses_the_profile_identity_even_if_the_submitted_identity_is_changed(): void
    {
        $owner = $this->user();
        $this->actingAs($owner)->get(route('pendaftaran.create'))->assertOk();
        $payload = $this->application();
        $payload['nomor_identitas'] = '9999999999999999';
        $this->post(route('pendaftaran.store'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('pembayaran.index'));
        $this->assertSame('00123456789', $owner->client->fresh()->nomor_identitas);
        $this->assertSame(1, $owner->client->pendaftaranHunians()->count());
        $missing = $this->user();
        $missing->client->update(['nomor_identitas' => null]);
        $this->actingAs($missing)->post(route('pendaftaran.store'), $this->application())->assertSessionHasErrors('nomor_identitas');
        $this->assertNull($missing->client->fresh()->nomor_identitas);
    }

    public function test_seeders_use_the_requested_building_genders_and_five_room_type_names(): void
    {
        $this->seed(DataAsramaSeeder::class);
        foreach (Gedung::all() as $building) {
            if (preg_match('/\(([A-H])\)/', $building->nama_gedung, $match)) {
                $this->assertSame($match[1] <= 'E' ? 'putri' : 'putra', $building->jenis_penghuni);
            }
            if (preg_match('/Nakes|ASN/', $building->nama_gedung)) {
                $this->assertSame('campuran', $building->jenis_penghuni);
            }
        }
        $this->assertSame([], TipeKamar::whereNotIn('nama_tipe', TipeKamar::NAMES)->pluck('nama_tipe')->all());
        $this->assertDatabaseHas('jenis_berkas', ['nama_berkas' => 'KTP']);
        $this->assertDatabaseHas('jenis_berkas', ['nama_berkas' => 'Kartu Keluarga (KK)']);
    }

    public function test_daily_and_monthly_prices_use_stay_duration_and_keep_issued_invoice_amounts(): void
    {
        foreach (['hari' => ['Umum', 100000, today()->addDays(5), '500000.00'], 'bulan' => ['Medium', 300000, today()->addMonth()->addDays(3), '600000.00']] as $unit => [$name, $rate, $end, $expected]) {
            $type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => $name, 'kapasitas' => 2, 'tarif' => $rate, 'satuan_tarif' => $unit]);
            \Tests\Support\HousingPriceFixture::room(['id_gedung' => $this->female->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => 'PRICE-'.$unit, 'lantai' => 1, 'status_kamar' => 'tersedia']);
            $user = $this->user(category: 'guest');
            $payload = $this->application('guest');
            $payload['id_tipeKamar'] = $type->id_tipeKamar;
            $payload['rencana_keluar'] = $end->toDateString();
            $this->actingAs($user)->post(route('pendaftaran.store'), $payload)->assertSessionHasNoErrors();
            $record = $user->client->pendaftaranHunians()->sole();
            $this->assertSame(today()->toDateString(), $record->rencana_masuk->toDateString());
            $this->assertSame($unit === 'hari' ? today()->addDay()->toDateString() : today()->addMonthNoOverflow()->toDateString(), $record->rencana_keluar->toDateString());
            $record->update(['rencana_keluar' => $end]);
            $service = app(PembayaranService::class);
            $payment = $service->terbitkanTagihan($record);
            $this->assertSame($expected, $payment->jumlah);
            $type->tarifHunians()->update(['nominal' => $rate * 2]);
            $this->assertSame($expected, $service->terbitkanTagihan($record)->jumlah);
        }
    }

    public function test_repairing_legacy_zero_price_rooms_preserves_registration_and_payment_history(): void
    {
        $this->female->update(['nama_gedung' => 'Gedung Asrama RPX (A)', 'jumlah_lantai' => 4]);
        $legacyType = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Reguler', 'kapasitas' => 4, 'tarif' => 0]);
        $room = $this->female->kamars()->first();
        $room->update(['nomor_kamar' => '1A.01', 'id_tipeKamar' => $legacyType->id_tipeKamar, 'status_kamar' => 'perbaikan']);
        $owner = $this->user();
        $record = PendaftaranHunian::create(['id_client' => $owner->client->id_client, 'id_periode' => $this->period->id_periode, 'id_gedung' => $this->female->id_gedung, 'id_tipeKamar' => $legacyType->id_tipeKamar, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'menunggu_verifikasi']);
        PenempatanKamar::create(['id_pendaftaran' => $record->id_pendaftaran, 'id_kamar' => $room->id_kamar,
            'nomor_bed' => 1, 'tanggal_masuk' => today()->subDay(), 'status_penempatan' => 'aktif']);
        $payment = Pembayaran::create(['id_pendaftaran' => $record->id_pendaftaran, 'jumlah' => 123000, 'status_pembayaran' => 'menunggu', 'metode_bayar' => 'belum_dipilih']);
        $this->seed(DataAsramaSeeder::class);
        $this->assertGreaterThan(0, $room->fresh()->tarif);
        $this->assertSame('perbaikan', $room->fresh()->status_kamar);
        $this->assertSame($legacyType->id_tipeKamar, $record->fresh()->id_tipeKamar);
        $this->assertSame($room->id_kamar, $record->fresh()->kamar?->id_kamar);
        $this->assertSame('123000.00', $payment->fresh()->jumlah);
        $this->assertSame(1, PendaftaranHunian::count());
    }

    public function test_missing_official_rate_is_not_offered_or_bookable_without_fallback(): void
    {
        $this->type->tarifHunians()->delete();
        $user=$this->user();
        $this->actingAs($user)->get(route('pendaftaran.create'))->assertOk()->assertViewHas('roomChoices',fn($choices)=>$choices->isEmpty());
        $this->post(route('pendaftaran.store'),$this->application())->assertSessionHasErrors('id_tipeKamar');
        $this->assertDatabaseCount('pendaftaran_hunian',0);
    }
}
