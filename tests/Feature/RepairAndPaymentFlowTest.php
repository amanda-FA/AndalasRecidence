<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\LaporanKerusakan;
use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Models\PenempatanKamar;
use App\Models\PengajuanCheckout;
use App\Models\Pengecekan;
use App\Models\Pengguna;
use App\Models\PenugasanPerbaikan;
use App\Models\Role;
use App\Models\SuratPembayaran;
use App\Models\TipeKamar;
use App\Services\MidtransService;
use App\Services\PaymentClearanceService;
use App\Services\RepairAssignmentService;
use App\Services\RepairTimelineService;
use Database\Seeders\JenisClientSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RepairAndPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $client;

    private Pengguna $techA;

    private Pengguna $techB;

    private PendaftaranHunian $record;

    private Fasilitas $facility;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(JenisClientSeeder::class);
        $this->client = $this->user('Client');
        Client::create(['id_pengguna' => $this->client->id_pengguna, 'id_jenis_client' => JenisClient::where('jenis', JenisClient::CATEGORIES['reguler'])->value('id_jenis_client'), 'nomor_identitas' => '00123456789', 'jenis_kelamin' => 'perempuan']);
        $building = Gedung::create(['nama_gedung' => 'Gedung Pengujian', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 2]);
        $type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 2, 'tarif' => 1000000, 'satuan_tarif' => 'tahun']);
        $room = \Tests\Support\HousingPriceFixture::room(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => '1A.01', 'lantai' => 1, 'status_kamar' => 'tersedia']);
        $this->record = PendaftaranHunian::create(['id_client' => $this->client->client->id_client, 'id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'menunggu_pembayaran', 'rencana_masuk' => today(), 'rencana_keluar' => today()->addYear()]);
        PenempatanKamar::create(['id_pendaftaran' => $this->record->id_pendaftaran, 'id_kamar' => $room->id_kamar, 'nomor_bed' => 1, 'tanggal_masuk' => today(), 'batas_akhir_hunian' => today()->addYear(), 'status_penempatan' => 'aktif']);
        $this->facility = \Tests\Support\FacilityFixture::create(['id_kamar' => $room->id_kamar, 'id_gedung' => $building->id_gedung, 'nama_fasilitas' => 'Lampu', 'kondisi' => 'Rusak', 'aktif' => true]);
        $this->techA = $this->user('Teknisi');
        $this->techB = $this->user('Teknisi');
    }

    private function user(string $role): Pengguna
    {
        $n = Pengguna::count() + 1;

        return Pengguna::create(['id_role' => Role::firstOrCreate(['nama_role' => $role])->id_role, 'nama_lengkap' => $role.' '.$n, 'username' => 'flow'.$n, 'email' => 'flow'.$n.'@example.test', 'password' => 'Password123!', 'status_aktif' => true]);
    }

    private function photo(string $name = 'foto.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, file_get_contents(public_path('images/logo_unand.png')));
    }

    private function report(string $status = 'diajukan'): LaporanKerusakan
    {
        return LaporanKerusakan::create(['id_pengguna' => $this->client->id_pengguna, 'id_fasilitas' => $this->facility->id_fasilitas, 'deskripsi' => 'Lampu utama kamar tidak menyala.', 'tanggal_lapor' => now(), 'status_perbaikan' => $status]);
    }

    private function bill(string $status = 'menunggu'): Pembayaran
    {
        return Pembayaran::create(['id_pendaftaran' => $this->record->id_pendaftaran, 'jumlah' => 1000000, 'status_pembayaran' => $status, 'tanggal_bayar' => $status === 'lunas' ? today() : null, 'metode_bayar' => 'transfer']);
    }

    public function test_client_report_is_received_and_assigned_once_to_the_least_loaded_technician(): void
    {
        $service = app(RepairAssignmentService::class);
        $first = $this->report();
        $service->receive($first);
        $this->assertSame($this->techA->id_pengguna, $first->penugasanPerbaikans()->sole()->id_pengguna);
        $this->actingAs($this->client)->post(route('kerusakan.store'), ['jenis_fasilitas' => 'kamar', 'id_fasilitas' => $this->facility->id_fasilitas, 'deskripsi' => 'Lampu di kamar sudah tidak menyala.', 'foto' => $this->photo()])->assertSessionHasNoErrors();
        $second = LaporanKerusakan::latest('id_laporan')->first();
        $this->assertSame('ditugaskan', $second->status_perbaikan);
        $this->assertSame($this->techB->id_pengguna, $second->penugasanPerbaikans()->sole()->id_pengguna);
        $service->retryPending();
        $service->receive($second);
        $this->assertSame(1, $second->penugasanPerbaikans()->count());
        $this->assertSame(3, $second->riwayatPerbaikans()->count());
        $this->assertNotNull($second->diterima_pada);
    }

    public function test_completed_work_is_excluded_and_ties_use_oldest_assignment_then_id(): void
    {
        $old = $this->report('selesai');
        PenugasanPerbaikan::create(['id_laporan' => $old->id_laporan, 'id_pengguna' => $this->techA->id_pengguna, 'aktif' => true, 'waktu_penugasan' => now()->subDays(5)]);
        $recent = $this->report('selesai');
        PenugasanPerbaikan::create(['id_laporan' => $recent->id_laporan, 'id_pengguna' => $this->techB->id_pengguna, 'aktif' => true, 'waktu_penugasan' => now()->subDay()]);
        $new = $this->report();
        app(RepairAssignmentService::class)->receive($new);
        $this->assertSame($this->techA->id_pengguna, $new->penugasanPerbaikans()->sole()->id_pengguna);
    }

    public function test_no_available_technician_keeps_report_and_activation_retries_distribution(): void
    {
        $this->techA->update(['status_aktif' => false]);
        $this->techB->update(['status_aktif' => false]);
        $report = $this->report();
        app(RepairAssignmentService::class)->receive($report);
        $this->assertSame('menunggu_distribusi', $report->fresh()->status_perbaikan);
        $this->assertSame(0, $report->penugasanPerbaikans()->count());
        $this->techB->update(['status_aktif' => true]);
        $this->assertSame('ditugaskan', $report->fresh()->status_perbaikan);
        $this->assertSame($this->techB->id_pengguna, $report->penugasanPerbaikans()->sole()->id_pengguna);
    }

    public function test_work_is_strictly_sequential_authorized_and_keeps_each_stage_photo(): void
    {
        $report = $this->report();
        app(RepairAssignmentService::class)->receive($report);
        $route = route('teknisi.kerusakan.update-status', $report);
        $this->actingAs($this->techB)->put($route, ['status_perbaikan' => 'dalam_pengerjaan', 'bukti_perbaikan' => $this->photo()])->assertNotFound();
        $this->actingAs($this->techA)->put($route, ['status_perbaikan' => 'selesai', 'bukti_perbaikan' => $this->photo()])->assertSessionHasErrors('status_perbaikan');
        $this->put($route, ['status_perbaikan' => 'dalam_pengerjaan'])->assertSessionHasErrors('bukti_perbaikan');
        $this->put($route, ['status_perbaikan' => 'dalam_pengerjaan', 'bukti_perbaikan' => $this->photo(), 'catatan' => 'Memeriksa instalasi lampu.'])->assertSessionHasNoErrors();
        $working = $report->riwayatPerbaikans()->where('status_perbaikan', 'dalam_pengerjaan')->sole();
        $this->put($route, ['status_perbaikan' => 'selesai', 'bukti_perbaikan' => $this->photo(), 'catatan' => 'Lampu kembali berfungsi.'])->assertSessionHasNoErrors();
        $finished = $report->riwayatPerbaikans()->where('status_perbaikan', 'selesai')->sole();
        $this->assertNotSame($working->bukti_perbaikan, $finished->bukti_perbaikan);
        /** @var FilesystemAdapter $localDisk */
        $localDisk = Storage::disk('local');
        $localDisk->assertExists([$working->bukti_perbaikan, $finished->bukti_perbaikan]);
        $stages = app(RepairTimelineService::class)->steps($report->fresh());
        $this->assertCount(5, $stages);
        $this->assertStringContainsString('/'.$working->id_riwayat.'/foto', $stages[3]['photos'][0]['src']);
        $this->assertStringContainsString('/'.$finished->id_riwayat.'/foto', $stages[4]['photos'][0]['src']);
        $this->actingAs($this->client)->get(route('repair.evidence', [$report, $working]))->assertOk();
        $this->actingAs($this->user('Client'))->get(route('repair.evidence', [$report, $working]))->assertNotFound();
        $this->assertSame('Baik', $this->facility->fresh()->kondisi);
    }

    public function test_all_bills_must_be_paid_before_one_private_pdf_and_verification_are_available(): void
    {
        $paid = $this->bill('lunas');
        $pending = $this->bill();
        $service = app(PaymentClearanceService::class);
        $this->assertFalse($service->summary($this->record)['ready']);
        $this->assertNull($service->sync($this->record));
        $before = SuratPembayaran::count();
        $pending->update(['status_pembayaran' => 'lunas', 'tanggal_bayar' => today()]);
        $letter = $service->sync($this->record);
        $this->assertNotNull($letter);
        $this->assertSame('menunggu_verifikasi', $this->record->fresh()->status_pendaftaran);
        $this->assertSame($letter->id_surat, $service->sync($this->record)->id_surat);
        $this->assertSame($before + 1, SuratPembayaran::count());
        $this->assertFalse($letter->sandbox);
        $this->assertFalse($letter->snapshot['checkout_disetujui']);
        $this->assertEquals(2000000, $letter->snapshot['total']);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($letter->file_surat));
        $this->actingAs($this->client)->get(route('payment-letter.show', $this->record))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('payment-letter.show', [$this->record, 'download' => 1]))->assertOk()->assertHeader('content-disposition');
        $this->get(route('payment-letter.show', [$this->record, 'preview' => 1]))->assertOk()->assertViewIs('pembayaran.surat')->assertSee('letter-sheet')->assertSee('Cetak / Simpan PDF')->assertSee('Download PDF')->assertDontSee('<iframe', false);
        $this->actingAs($this->user('Client'))->get(route('payment-letter.show', $this->record))->assertNotFound();
        $this->get(route('payment-letter.show', [$this->record, 'preview' => 1]))->assertNotFound();
        $this->bill();
        $this->actingAs($this->client)->get(route('payment-letter.show', $this->record))->assertNotFound();
    }

    public function test_bsi_checkout_is_reused_and_nagari_is_not_mislabeled_as_another_bank(): void
    {
        $this->app->instance('env', 'local');
        $this->mock(MidtransService::class, function ($mock) {
            $mock->shouldReceive('createBsiCheckout')->once()->andReturn(['token' => 'bsi-token', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/bsi-token']);
            $mock->shouldNotReceive('createVirtualAccount');
        });
        $token = 'test-csrf';
        $this->actingAs($this->client)->withSession(['_token' => $token]);
        foreach ([1, 2] as $attempt) {
            $this->post(route('pembayaran.virtual-account'), ['_token' => $token, 'id_pendaftaran' => $this->record->id_pendaftaran, 'bank' => 'bsi'])->assertSessionHasNoErrors();
        }
        $bill = Pembayaran::sole();
        $this->assertSame('bsi', $bill->bank);
        $this->assertSame('snap', $bill->metode_bayar);
        $this->post(route('pembayaran.virtual-account'), ['_token' => $token, 'id_pendaftaran' => $this->record->id_pendaftaran, 'bank' => 'nagari'])->assertSessionHasErrors('bank');
        $this->assertSame(1, Pembayaran::count());
    }

    public function test_signed_bsi_webhook_verifies_the_gateway_before_simulated_letter_and_queue_update(): void
    {
        $this->app->instance('env', 'production');
        config(['midtrans.is_production' => false, 'midtrans.signature_secret_key' => 'test-signature']);
        $bill = $this->bill();
        $bill->update(['bank' => 'bsi', 'metode_bayar' => 'snap', 'midtrans_order_id' => 'ORDER-BSI-1', 'midtrans_snap_token' => 'test-token', 'midtrans_status' => 'pending']);
        $response = ['status_code' => '200', 'transaction_id' => 'BSI-TX-1', 'order_id' => 'ORDER-BSI-1', 'currency' => 'IDR', 'payment_type' => 'bank_transfer', 'gross_amount' => '1000000.00', 'va_numbers' => [['bank' => 'bsi', 'va_number' => '9000123456789']], 'transaction_status' => 'settlement', 'settlement_time' => now()->format('Y-m-d H:i:s')];
        $this->mock(MidtransService::class, fn ($mock) => $mock->shouldReceive('getBsiTransactionStatus')->once()->with('BSI-TX-1')->andReturn($response));
        $payload = ['order_id' => 'ORDER-BSI-1', 'transaction_id' => 'BSI-TX-1', 'status_code' => '200', 'gross_amount' => '1000000.00'];
        $payload['signature_key'] = hash('sha512', 'ORDER-BSI-1'.'200'.'1000000.00'.'test-signature');
        $this->postJson(route('midtrans.webhook'), $payload)->assertOk();
        $this->assertSame('settlement', $bill->fresh()->midtrans_status);
        $this->assertSame('menunggu', $bill->fresh()->status_pembayaran);
        $this->assertNull($bill->fresh()->tanggal_bayar);
        $this->assertSame('menunggu_verifikasi', $this->record->fresh()->status_pendaftaran);
        $this->assertTrue(SuratPembayaran::sole()->sandbox);

        $this->actingAs($this->client)->withSession(['_token' => 'sandbox-status-test'])->postJson(route('pembayaran.status'), [
            '_token' => 'sandbox-status-test',
            'id_pembayaran' => $bill->id_pembayaran,
        ])->assertOk()->assertJson(['is_paid' => true, 'midtrans_status' => 'settlement']);
    }

    public function test_checkout_approval_requires_all_bills_and_shows_automatic_letter_without_amounts(): void
    {
        $bill = $this->bill();
        $placement = $this->record->penempatanKamars()->sole();
        $checkout = PengajuanCheckout::create(['id_penempatan' => $placement->id_penempatan, 'tanggal_pengajuan' => today(), 'tanggal_rencanaKeluar' => today()->addDays(3), 'alasan' => 'Masa hunian selesai.', 'status_pengajuan' => PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN]);
        $go = $this->user('GO');
        Pengecekan::create(['id_pengajuan' => $checkout->id_pengajuan, 'id_pengguna' => $go->id_pengguna, 'tanggal_cek' => today(), 'kondisi_kamar' => 'baik', 'status_verifikasi' => 'selesai']);
        $placement->update(['status_penempatan' => 'selesai', 'tanggal_keluar' => today()]);
        $facilitator = $this->user('Fasilitator');
        $this->actingAs($facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $checkout->id_pengajuan))->assertSessionHasErrors('pembayaran');
        $bill->update(['status_pembayaran' => 'lunas', 'tanggal_bayar' => today()]);
        $this->get(route('fasilitator.verifikasi-checkout.show', $checkout->id_pengajuan))->assertOk()->assertSee('Preview Surat')->assertSee('Download Surat')->assertDontSee('Rp');
        $this->post(route('fasilitator.verifikasi-checkout.setujui', $checkout->id_pengajuan))->assertSessionHasNoErrors();
        $this->assertSame('selesai', $placement->fresh()->status_penempatan);
        $this->assertTrue(SuratPembayaran::latest('id_surat')->first()->snapshot['checkout_disetujui']);
    }

    public function test_combined_housing_history_includes_pending_registrations_without_duplicating_placements(): void
    {
        $waiting = PendaftaranHunian::create(['id_client' => $this->record->id_client, 'id_gedung' => $this->record->id_gedung,
            'id_tipeKamar' => $this->record->id_tipeKamar, 'tanggal_daftar' => now()->addDay(), 'status_pendaftaran' => 'menunggu_verifikasi']);
        $response = $this->actingAs($this->client)->get(route('penempatan.index'))->assertOk()
            ->assertSee('Riwayat Penempatan Kamar')->assertSee('Menunggu Verifikasi')->assertDontSee('Riwayat Pendaftaran')
            ->assertDontSee('ID penempatan')->assertDontSee('ID pendaftaran');
        $rows = $response->viewData('riwayatHunian');
        $this->assertCount(2, $rows);
        $this->assertSame(1, $rows->where('id_pendaftaran', $this->record->id_pendaftaran)->count());
        $this->assertSame('menunggu_verifikasi', $rows->firstWhere('id_pendaftaran', $waiting->id_pendaftaran)['status']);
        $waiting->update(['status_pendaftaran' => 'perlu_perbaikan']);
        $this->get(route('penempatan.index'))->assertOk()->assertSee('Perlu Perbaikan')->assertSee(route('pendaftaran.documents.edit', $waiting), false);
    }

    public function test_technician_detail_page_keeps_ordered_work_and_private_phase_photos(): void
    {
        $report = $this->report();
        app(RepairAssignmentService::class)->receive($report);
        $this->actingAs($this->techB)->get(route('teknisi.kerusakan.show', $report))->assertNotFound();
        $this->actingAs($this->techA)->get(route('teknisi.kerusakan.show', $report))->assertOk()
            ->assertSee('Detail Pelaporan Kerusakan')->assertSee('Pekerjaan Didistribusikan')->assertSee('Dalam Proses Pengerjaan')
            ->assertSee('Selesai Diperbaiki')->assertSee('Lanjutkan Pekerjaan')->assertDontSee('<select name="status_perbaikan"', false);
        $route = route('teknisi.kerusakan.update-status', $report);
        $this->put($route, ['status_perbaikan' => 'dalam_pengerjaan', 'bukti_perbaikan' => $this->photo(), 'catatan' => 'Memeriksa kabel.'])
            ->assertRedirect(route('teknisi.kerusakan.show', $report));
        $this->get(route('teknisi.kerusakan.show', $report))->assertOk()->assertSee('Memeriksa kabel.')->assertSee('Foto Bukti Penyelesaian');
        $this->put($route, ['status_perbaikan' => 'selesai', 'bukti_perbaikan' => $this->photo(), 'catatan' => 'Kabel sudah diperbaiki.'])
            ->assertRedirect(route('teknisi.kerusakan.show', $report));
        $this->get(route('teknisi.kerusakan.show', $report))->assertOk()->assertSee('Kabel sudah diperbaiki.')
            ->assertDontSee('data-start-repair=', false)->assertDontSee('name="bukti_perbaikan"', false);
    }

    public function test_payment_history_and_admin_history_modal_share_private_letter_actions(): void
    {
        $this->bill('lunas');
        $this->record->update(['status_pendaftaran' => 'terverifikasi']);
        $this->actingAs($this->client)->get(route('pembayaran.index'))->assertOk()->assertSee('Total Tagihan Tercatat')
            ->assertSee('Status Pembayaran Hunian')->assertSee('Dokumen Pembayaran')->assertSee('Preview')->assertSee('Download')
            ->assertSee(route('payment-letter.show', $this->record), false)->assertDontSee('Surat simulasi Sandbox. Bukan bukti pelunasan resmi.')
            ->assertDontSee('Midtrans Sandbox - khusus pengujian');
        $admin = $this->user('Admin Layanan');
        $this->actingAs($admin)->get(route('verifikasi-pendaftaran.index'))->assertOk()
            ->assertSee(route('verifikasi-pendaftaran.show', [$this->record, 'modal' => 1]), false);
        $this->get(route('verifikasi-pendaftaran.show', [$this->record, 'modal' => 1]))->assertOk()->assertSee('Data Pendaftaran')
            ->assertSee('Nama Pendaftar')->assertSee('Preview Surat')->assertSee('Download Surat')->assertDontSee('<html', false)
            ->assertDontSee('Terima Verifikasi')->assertDontSee('Surat simulasi Sandbox. Bukan bukti pelunasan resmi.');
        $this->actingAs($this->client)->get(route('verifikasi-pendaftaran.show', [$this->record, 'modal' => 1]))->assertForbidden();
    }
}
