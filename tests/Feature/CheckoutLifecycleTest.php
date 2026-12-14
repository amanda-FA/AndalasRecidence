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
use App\Models\Role;
use App\Models\SuratBebasAsrama;
use App\Models\SuratCheckout;
use App\Models\TipeKamar;
use App\Services\FinancialReportService;
use App\Services\RegistrationVerificationService;
use Database\Seeders\JenisClientSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CheckoutLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $go;

    private Pengguna $facilitator;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(JenisClientSeeder::class);
        $this->go = $this->user('GO');
        $this->facilitator = $this->user('Fasilitator');
    }

    private function user(string $role): Pengguna
    {
        $n = Pengguna::count() + 1;

        return Pengguna::create(['id_role' => Role::firstOrCreate(['nama_role' => $role])->id_role, 'nama_lengkap' => $role.' '.$n, 'username' => 'checkout'.$n, 'email' => 'checkout'.$n.'@example.test', 'password' => 'Password123!', 'status_aktif' => true]);
    }

    private function resident(string $category = 'reguler'): array
    {
        $user = $this->user('Client');
        $client = Client::create(['id_pengguna' => $user->id_pengguna, 'id_jenis_client' => JenisClient::where('jenis', JenisClient::CATEGORIES[$category])->value('id_jenis_client'), 'nomor_identitas' => '00123456789', 'jenis_kelamin' => 'perempuan']);
        $building = Gedung::create(['nama_gedung' => 'Gedung Pengujian '.$user->id_pengguna, 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 2]);
        $type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 2, 'tarif' => 1000000, 'satuan_tarif' => 'tahun']);
        $room = \Tests\Support\HousingPriceFixture::room(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => 'A'.$user->id_pengguna, 'lantai' => 1, 'status_kamar' => 'tersedia']);
        $record = PendaftaranHunian::create(['id_client' => $client->id_client, 'id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'satuan_hunian' => 'tahun', 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi']);
        $placement = PenempatanKamar::create(['id_pendaftaran' => $record->id_pendaftaran, 'id_kamar' => $room->id_kamar, 'nomor_bed' => 1, 'tanggal_masuk' => today()->subMonth(), 'batas_akhir_hunian' => today()->addMonth(), 'status_penempatan' => 'aktif']);
        $facilities = collect(['Lampu', 'Lemari'])->map(fn ($name) => \Tests\Support\FacilityFixture::create(['id_kamar' => $room->id_kamar, 'id_gedung' => $building->id_gedung, 'nama_fasilitas' => $name, 'kondisi' => 'Baik', 'aktif' => true]));
        if (! in_array($category, ['kipk', 'international_funded', 'summer_course'])) {
            Pembayaran::create(['id_pendaftaran' => $record->id_pendaftaran, 'jumlah' => 1000000, 'status_pembayaran' => 'lunas', 'tanggal_bayar' => today(), 'metode_bayar' => 'transfer']);
        }

        return compact('user', 'client', 'record', 'placement', 'room', 'facilities');
    }

    private function requestCheckout(array $resident): PengajuanCheckout
    {
        $this->actingAs($resident['user'])->post(route('checkout.store'), ['tanggal_rencanaKeluar' => today('Asia/Jakarta')->addDays(3)->format('Y-m-d'), 'alasan' => 'Masa tinggal telah selesai.'])->assertSessionHasNoErrors()->assertRedirect(route('checkout.index'));

        return PengajuanCheckout::where('id_penempatan', $resident['placement']->id_penempatan)->latest('id_pengajuan')->firstOrFail();
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('bukti.png', file_get_contents(public_path('images/logo_unand.png')));
    }

    private function inspect(array $resident, PengajuanCheckout $checkout): Pengecekan
    {
        $items = [];
        foreach ($resident['facilities'] as $facility) {
            $items[$facility->id_fasilitas] = ['kondisi' => 'baik', 'catatan' => 'Diperiksa dan berfungsi.', 'foto' => $this->photo()];
        }
        $this->actingAs($this->go)->post(route('go.pengecekan-kamar.selesai', $checkout), ['kamar_dikosongkan' => true, 'fasilitas' => $items, 'catatan' => 'Seluruh fasilitas telah diperiksa.'])->assertSessionHasNoErrors();

        return $checkout->fresh()->pengecekan;
    }

    public function test_go_uses_only_actual_room_facilities_and_stores_private_photos(): void
    {
        $resident = $this->resident();
        $other = $this->resident();
        $checkout = $this->requestCheckout($resident);
        $this->actingAs($this->go)->get(route('go.pengecekan-kamar.show', $checkout))->assertOk()->assertSee('Lampu')->assertSee('Lemari')->assertDontSee('RFID')->assertDontSee('name="kunci_fisik"', false);
        $this->post(route('go.pengecekan-kamar.selesai', $checkout), ['kamar_dikosongkan' => true, 'fasilitas' => [$other['facilities'][0]->id_fasilitas => ['kondisi' => 'baik']]])->assertSessionHasErrors('fasilitas');
        $this->post(route('go.pengecekan-kamar.selesai', $checkout), ['kamar_dikosongkan' => true, 'fasilitas' => [$resident['facilities'][0]->id_fasilitas => ['kondisi' => 'rusak_ringan']]])->assertSessionHasErrors();
        $inspection = $this->inspect($resident, $checkout);
        $this->assertCount(2, $inspection->detailPengecekans);
        $this->assertSame($this->go->id_pengguna, $inspection->id_pengguna);
        $detail = $inspection->detailPengecekans->first();
        Storage::disk('local')->assertExists($detail->file_foto);
        $this->actingAs($resident['user'])->get(route('inspection.photo', [$inspection, $detail]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($other['user'])->get(route('inspection.photo', [$inspection, $detail]))->assertNotFound();
        $this->assertSame('menunggu_persetujuan', $checkout->fresh()->status_pengajuan);
        $this->actingAs($this->go)->post(route('go.pengecekan-kamar.draft', $checkout), ['fasilitas' => [$resident['facilities'][0]->id_fasilitas => ['kondisi' => 'baik']]])->assertStatus(422);
    }

    public function test_rejected_checkout_finishes_placement_blocks_resubmission_and_preserves_inspection(): void
    {
        $resident = $this->resident();
        $first = $this->requestCheckout($resident);
        $inspection = $this->inspect($resident, $first);
        $photo = $inspection->detailPengecekans->first()->file_foto;
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.tolak', $first), ['alasan_penolakan' => 'Selesaikan administrasi dengan Fasilitator.'])->assertSessionHasNoErrors();
        $this->assertSame('ditolak', $first->fresh()->status_pengajuan);
        $this->assertSame('selesai', $inspection->fresh()->status_verifikasi);
        $this->assertSame($this->go->id_pengguna, $inspection->fresh()->id_pengguna);
        Storage::disk('local')->assertExists($photo);
        $this->assertSame('selesai', $resident['placement']->fresh()->status_penempatan);
        $this->assertSame(today('Asia/Jakarta')->toDateString(), $resident['placement']->fresh()->tanggal_keluar->toDateString());
        $this->assertSame('tersedia', $resident['room']->fresh()->status_kamar);
        $this->actingAs($resident['user'])->post(route('checkout.store'), ['tanggal_rencanaKeluar' => today('Asia/Jakarta')->addDays(3)->format('Y-m-d'), 'alasan' => 'Pengajuan ulang'])->assertSessionHasErrors('checkout');
        $this->assertDatabaseCount('pengajuan_checkout', 1);
        $this->assertDatabaseCount('surat_checkout', 0);
        $this->actingAs($this->go)->get(route('go.pengecekan-kamar.index'))->assertOk()->assertViewHas('antrean', fn ($rows) => ! $rows->contains('id_pengajuan', $first->id_pengajuan));
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $first))->assertSessionHasErrors('checkout');
        $this->post(route('fasilitator.verifikasi-checkout.terbitkan-surat', $first))->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $first->fresh()->status_pengajuan);
        $this->assertDatabaseCount('surat_checkout', 1);
        $this->post(route('fasilitator.verifikasi-checkout.terbitkan-surat', $first))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('surat_checkout', 1);
        $this->assertSame('selesai', $inspection->fresh()->status_verifikasi);
        Storage::disk('local')->assertExists($photo);
        $this->actingAs($resident['user'])->get(route('penempatan.index'))->assertOk()->assertSee('Sudah Check-out');
        $this->get(route('checkout.index'))->assertOk()->assertSee('Surat Check-out')->assertDontSee('Surat Bebas Asrama');
    }

    public function test_legacy_rejected_checkout_cannot_bypass_resubmission_rule_via_post(): void
    {
        $resident = $this->resident();
        $first = $this->requestCheckout($resident);
        $first->update(['status_pengajuan' => 'ditolak']);
        $this->actingAs($resident['user'])->post(route('checkout.store'), ['tanggal_rencanaKeluar' => today('Asia/Jakarta')->addDays(3)->format('Y-m-d'), 'alasan' => 'Pengajuan ulang'])->assertSessionHasErrors('checkout');
        $this->assertDatabaseCount('pengajuan_checkout', 1);
        $this->assertSame('aktif', $resident['placement']->fresh()->status_penempatan);
    }

    public function test_rejected_checkout_keeps_damaged_room_unavailable(): void
    {
        $resident = $this->resident();
        $checkout = $this->requestCheckout($resident);
        $inspection = $this->inspect($resident, $checkout);
        $inspection->update(['kondisi_kamar' => 'rusak_ringan']);
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.tolak', $checkout), ['alasan_penolakan' => 'Administrasi kerusakan belum selesai.'])->assertSessionHasNoErrors();
        $this->assertSame('dalam_perbaikan', $resident['room']->fresh()->status_kamar);
        $this->assertSame('selesai', $resident['placement']->fresh()->status_penempatan);
    }

    public function test_rejected_checkout_letter_requires_paid_bills(): void
    {
        $resident = $this->resident();
        $checkout = $this->requestCheckout($resident);
        $this->inspect($resident, $checkout);
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.tolak', $checkout), ['alasan_penolakan' => 'Selesaikan administrasi.'])->assertSessionHasNoErrors();
        Pembayaran::create(['id_pendaftaran' => $resident['record']->id_pendaftaran, 'jumlah' => 100000, 'status_pembayaran' => 'menunggu', 'metode_bayar' => 'transfer']);
        $this->post(route('fasilitator.verifikasi-checkout.terbitkan-surat', $checkout))->assertSessionHasErrors('pembayaran');
        $this->assertSame('ditolak', $checkout->fresh()->status_pengajuan);
        $this->assertDatabaseCount('surat_checkout', 0);
    }

    public function test_completed_placement_detail_shows_its_own_letters_after_a_new_registration(): void
    {
        $resident = $this->resident();
        $checkout = $this->requestCheckout($resident);
        $this->inspect($resident, $checkout);
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $checkout))->assertSessionHasNoErrors();
        $later = PendaftaranHunian::create(['id_client' => $resident['client']->id_client, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'menunggu_pembayaran']);

        $this->actingAs($resident['user'])->get(route('penempatan.index'))->assertOk()
            ->assertSee('placement-detail-dialog')->assertSee('aria-label="Lihat detail riwayat penempatan"', false)
            ->assertSee(route('penempatan.show', $resident['placement']), false);
        $this->get(route('penempatan.show', $resident['placement']))->assertOk()
            ->assertSee($resident['room']->nomor_kamar)->assertSee('Sudah Check-out')
            ->assertSee('Surat Keterangan Telah Membayar')->assertSee('Surat Check-out')
            ->assertSee(route('payment-letter.show', [$resident['record'], 'preview' => 1]), false)
            ->assertSee(route('payment-letter.show', [$resident['record'], 'download' => 1]), false)
            ->assertSee(route('checkout.letter', [$checkout, 'checkout', 'preview' => 1]), false)
            ->assertSee(route('checkout.letter', [$checkout, 'checkout', 'download' => 1]), false)
            ->assertDontSee('Surat Keterangan Bebas Asrama')
            ->assertDontSee(route('payment-letter.show', $later), false);
    }

    public function test_completed_kipk_placement_shows_checkout_and_bebas_letters_when_available(): void
    {
        $resident = $this->resident('kipk');
        $checkout = $this->requestCheckout($resident);
        $this->inspect($resident, $checkout);
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $checkout))->assertSessionHasNoErrors();
        $url = route('penempatan.show', $resident['placement']);
        $this->actingAs($resident['user'])->get($url)->assertOk()->assertSee('Surat Check-out')
            ->assertSee('Surat Keterangan Bebas Asrama')->assertDontSee('Surat Keterangan Telah Membayar')
            ->assertSee(route('checkout.letter', [$checkout, 'bebas', 'preview' => 1]), false);
        Pembayaran::create(['id_pendaftaran' => $resident['record']->id_pendaftaran, 'jumlah' => 200000, 'status_pembayaran' => 'lunas', 'tanggal_bayar' => today(), 'metode_bayar' => 'transfer']);
        $this->get($url)->assertOk()->assertSee('Surat Keterangan Telah Membayar')->assertSee('Surat Check-out')->assertSee('Surat Keterangan Bebas Asrama');
        Pembayaran::create(['id_pendaftaran' => $resident['record']->id_pendaftaran, 'jumlah' => 100000, 'status_pembayaran' => 'menunggu', 'metode_bayar' => 'transfer']);
        $this->get($url)->assertOk()->assertSee('Belum ada surat yang tersedia')
            ->assertDontSee('preview=1')->assertDontSee('download=1');
    }

    public function test_placement_detail_is_private_and_only_available_after_checkout(): void
    {
        $resident = $this->resident();
        $url = route('penempatan.show', $resident['placement']);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($resident['user'])->get($url)->assertNotFound();
        $checkout = $this->requestCheckout($resident);
        $this->inspect($resident, $checkout);
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $checkout))->assertSessionHasNoErrors();
        $this->get($url)->assertForbidden();
        $this->actingAs($this->user('Client'))->get($url)->assertNotFound();
        $this->actingAs($resident['user'])->get($url)->assertOk();
    }

    public function test_every_category_gets_checkout_letter_but_only_kipk_gets_bebas_letter(): void
    {
        foreach (array_keys(JenisClient::CATEGORIES) as $category) {
            $resident = $this->resident($category);
            $checkout = $this->requestCheckout($resident);
            $this->inspect($resident, $checkout);
            $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $checkout))->assertSessionHasNoErrors();
            $letter = SuratCheckout::where('id_pengajuan', $checkout->id_pengajuan)->sole();
            $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($letter->file_surat));
            $this->assertSame($category === 'kipk', SuratBebasAsrama::where('id_pengajuan', $checkout->id_pengajuan)->exists());
            $this->actingAs($resident['user'])->get(route('checkout.letter', [$checkout, 'checkout']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->get(route('checkout.letter', [$checkout, 'checkout', 'download' => 1]))->assertOk()->assertHeader('Content-Disposition');
            $this->get(route('checkout.letter', [$checkout, 'checkout', 'preview' => 1]))->assertOk()->assertViewIs('checkout.surat')->assertSee('letter-sheet')->assertSee('Cetak / Simpan PDF')->assertDontSee('<iframe', false);
            if ($category === 'kipk') {
                $this->get(route('checkout.letter', [$checkout, 'bebas', 'preview' => 1]))->assertOk()->assertSee('Surat Keterangan Bebas Asrama')->assertSee('letter-sheet');
            }
            $this->get(route('checkout.letter', [$checkout, 'bebas']))->assertStatus($category === 'kipk' ? 200 : 404);
            $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $checkout))->assertSessionHasNoErrors();
            $this->assertSame($letter->id_surat, SuratCheckout::where('id_pengajuan', $checkout->id_pengajuan)->sole()->id_surat);
        }
    }

    public function test_checkout_releases_the_bed_and_keeps_other_occupants_in_the_room(): void
    {
        $resident = $this->resident();
        $other = $this->resident();
        $other['placement']->update(['id_kamar' => $resident['room']->id_kamar, 'nomor_bed' => 2]);
        $bedId = $resident['placement']->id_bed;
        $this->assertSame('terisi', $resident['placement']->bed->status_hunian);
        $checkout = $this->requestCheckout($resident);
        $this->inspect($resident, $checkout);
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $checkout))->assertSessionHasNoErrors();
        $this->assertSame('aktif', $other['placement']->fresh()->status_penempatan);
        $this->assertSame('tersedia', $resident['room']->fresh()->status_kamar);
        $this->assertSame(1, $resident['room']->fresh()->bed_terisi);
        $beds = app(RegistrationVerificationService::class)->occupiedBeds($resident['room'], today()->toDateString(), today()->addWeek()->toDateString());
        $this->assertSame([2], $beds);
        $this->assertSame('kosong', \App\Models\Bed::findOrFail($bedId)->status_hunian);
        $this->assertSame($bedId, $resident['placement']->fresh()->id_bed);
        $this->assertSame('terisi', $other['placement']->fresh()->bed->status_hunian);
    }

    public function test_new_unpaid_bill_blocks_approval_and_hides_stale_letters(): void
    {
        $resident = $this->resident();
        $checkout = $this->requestCheckout($resident);
        $this->inspect($resident, $checkout);
        $bill = Pembayaran::create(['id_pendaftaran' => $resident['record']->id_pendaftaran, 'jumlah' => 50000, 'status_pembayaran' => 'menunggu', 'metode_bayar' => 'transfer']);
        $this->actingAs($this->facilitator)->post(route('fasilitator.verifikasi-checkout.setujui', $checkout))->assertSessionHasErrors('pembayaran');
        $this->assertSame(0, SuratCheckout::count());
        $bill->update(['status_pembayaran' => 'lunas', 'tanggal_bayar' => today()]);
        $this->post(route('fasilitator.verifikasi-checkout.setujui', $checkout))->assertSessionHasNoErrors();
        $this->get(route('fasilitator.verifikasi-checkout.show', $checkout))->assertOk()->assertDontSee('Rp');
        $other = $this->resident();
        $this->actingAs($other['user'])->get(route('checkout.letter', [$checkout, 'checkout']))->assertNotFound();
        Pembayaran::create(['id_pendaftaran' => $resident['record']->id_pendaftaran, 'jumlah' => 50000, 'status_pembayaran' => 'menunggu', 'metode_bayar' => 'transfer']);
        $this->actingAs($resident['user'])->get(route('checkout.letter', [$checkout, 'checkout']))->assertNotFound();
    }

    public function test_inspection_damage_modal_uses_real_facility_and_auto_assignment(): void
    {
        $resident = $this->resident();
        $other = $this->resident();
        $checkout = $this->requestCheckout($resident);
        $this->user('Teknisi');
        $payload = ['id_pengajuan' => $checkout->id_pengajuan, 'id_fasilitas' => $resident['facilities'][0]->id_fasilitas, 'judul_kerusakan' => 'Lampu tidak menyala', 'deskripsi' => 'Lampu kamar tidak menyala ketika diuji.', 'foto' => $this->photo()];
        $this->actingAs($this->go)->postJson(route('go.laporan-kerusakan.store'), $payload)->assertCreated()->assertJsonStructure(['message', 'id_laporan']);
        $report = LaporanKerusakan::sole();
        $this->assertSame('ditugaskan', $report->status_perbaikan);
        $this->assertSame(1, $report->penugasanPerbaikans()->where('aktif', true)->count());
        $payload['id_fasilitas'] = $other['facilities'][0]->id_fasilitas;
        $this->postJson(route('go.laporan-kerusakan.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('id_fasilitas');
        $this->assertSame(1, LaporanKerusakan::count());
    }

    public function test_finance_dashboard_counts_actual_payments_and_separates_sandbox(): void
    {
        $this->app->instance('env', 'local');
        config(['midtrans.is_production' => false]);
        $resident = $this->resident();
        Pembayaran::create(['id_pendaftaran' => $resident['record']->id_pendaftaran, 'jumlah' => 200000, 'status_pembayaran' => 'menunggu', 'bank' => 'bsi', 'metode_bayar' => 'snap', 'midtrans_order_id' => 'TEST-1', 'midtrans_transaction_id' => 'TX-1', 'midtrans_status' => 'settlement', 'paid_at' => now()]);
        Pembayaran::create(['id_pendaftaran' => $resident['record']->id_pendaftaran, 'jumlah' => 300000, 'status_pembayaran' => 'menunggu', 'metode_bayar' => 'transfer']);
        $summary = app(FinancialReportService::class)->report();
        $this->assertSame(1000000.0, $summary['received']);
        $this->assertSame(200000.0, $summary['sandbox']);
        $this->assertSame(300000.0, $summary['pending']);
        $leader = $this->user('Pimpinan');
        $this->actingAs($leader)->get(route('dashboard.okupansi'))->assertOk()->assertSee('Dashboard Keuangan')->assertSee(route('dashboard.keuangan'), false);
        $this->get(route('dashboard.keuangan'))->assertOk()->assertSee('1.000.000')->assertSee('200.000')->assertSee('300.000');
        $this->actingAs($resident['user'])->get(route('dashboard.keuangan'))->assertForbidden();
        $this->get(route('pembayaran.index'))->assertOk()->assertSee('data-payment-paid="false"',false);
    }

    public function test_overdue_occupant_keeps_bed_and_blocks_future_allocation_until_go_completion(): void
    {
        $resident = $this->resident();
        $placement = $resident['placement'];
        $placement->update(['batas_akhir_hunian' => today()->subDay()]);
        $this->assertTrue($placement->bed->fresh()->penempatanAktif()->exists());
        $busy = app(RegistrationVerificationService::class)->occupiedBeds($resident['room'], today()->addMonth()->toDateString(), today()->addMonths(2)->toDateString());
        $this->assertContains(1, $busy);
        $checkout = $this->requestCheckout($resident);
        $this->assertSame('aktif', $placement->fresh()->status_penempatan);
        $this->inspect($resident, $checkout);
        $exit = $placement->fresh()->tanggal_keluar->toDateString();
        $this->assertSame('selesai', $placement->fresh()->status_penempatan);
        $this->assertFalse($placement->bed->fresh()->penempatanAktif()->exists());
        $this->assertSame(PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN, $checkout->fresh()->status_pengajuan);
        $this->assertNotContains(1, app(RegistrationVerificationService::class)->occupiedBeds($resident['room'], today()->toDateString(), today()->addMonth()->toDateString()));
        $this->travel(1)->days();
        app(\App\Services\CheckoutService::class)->tolakCheckout($checkout->fresh(), 'Administrasi belum lengkap', $this->facilitator->id_pengguna);
        $this->assertSame($exit, $placement->fresh()->tanggal_keluar->toDateString());
        $this->assertSame('selesai', $placement->fresh()->status_penempatan);
        $this->actingAs($resident['user'])->get(route('penempatan.index'))->assertOk()->assertSee('Pengajuan check-out ditolak')->assertDontSee('Ajukan Check-out');
    }

    public function test_daily_checkout_uses_transaction_unit_despite_master_change_and_allows_today(): void
    {
        $resident = $this->resident();
        $resident['record']->update(['satuan_hunian' => 'hari']);
        $resident['placement']->update(['batas_akhir_hunian' => today()]);
        $service = app(\App\Services\CheckoutService::class);
        $this->assertSame(today()->toDateString(), $service->minimumCheckoutDate($resident['placement']->fresh())->toDateString());
        $this->actingAs($resident['user'])->get(route('penempatan.index'))->assertOk()->assertSee('Masa hunian Anda berakhir hari ini. Silakan mengajukan check-out.');
        $resident['placement']->update(['batas_akhir_hunian' => today()->addDay()]);
        $this->assertNull($service->housingNotice($resident['placement']->fresh()));
        $resident['placement']->update(['batas_akhir_hunian' => today()->subDay()]);
        $this->post(route('checkout.store'), ['tanggal_rencanaKeluar' => today()->toDateString(), 'alasan' => 'Hunian harian selesai'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pengajuan_checkout', ['id_penempatan' => $resident['placement']->id_penempatan, 'tanggal_rencanaKeluar' => today()->toDateString()]);
    }

    public function test_monthly_and_annual_notices_and_h2_validation_follow_snapshot(): void
    {
        foreach (['bulan', 'tahun'] as $unit) {
            $resident = $this->resident();
            $resident['record']->update(['satuan_hunian' => $unit]);
            $service = app(\App\Services\CheckoutService::class);
            foreach ([2 => 'dalam 2 hari', 1 => 'besok', 0 => 'hari ini', -1 => 'telah berakhir'] as $days => $text) {
                $resident['placement']->update(['batas_akhir_hunian' => today()->addDays($days)]);
                $this->assertStringContainsString($text, $service->housingNotice($resident['placement']->fresh())['message']);
            }
            $this->actingAs($resident['user'])->post(route('checkout.store'), ['tanggal_rencanaKeluar' => today()->toDateString(), 'alasan' => 'Selesai'])->assertSessionHasErrors('tanggal_rencanaKeluar');
            $this->post(route('checkout.store'), ['tanggal_rencanaKeluar' => today()->addDays(2)->toDateString(), 'alasan' => 'Selesai'])->assertSessionHasNoErrors();
        }
    }

    public function test_go_cannot_release_bed_without_confirmation_and_failed_forward_rolls_back(): void
    {
        $resident = $this->resident();
        $checkout = $this->requestCheckout($resident);
        $items = $resident['facilities']->mapWithKeys(fn ($facility) => [$facility->id_fasilitas => ['kondisi' => 'baik']])->all();
        $this->actingAs($this->go)->post(route('go.pengecekan-kamar.selesai', $checkout), ['fasilitas' => $items])->assertSessionHasErrors('kamar_dikosongkan');
        $this->assertSame('aktif', $resident['placement']->fresh()->status_penempatan);
        $dispatcher = PengajuanCheckout::getEventDispatcher();
        PengajuanCheckout::setEventDispatcher(clone $dispatcher);
        PengajuanCheckout::updating(function ($row) {
            if ($row->status_pengajuan === PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN) {
                throw new \RuntimeException('test-only forwarding failure');
            }
        });
        try {
            $this->withoutExceptionHandling();
            try {
                $this->post(route('go.pengecekan-kamar.selesai', $checkout), ['kamar_dikosongkan' => true, 'fasilitas' => $items]);
                $this->fail('Forwarding must fail and rollback.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('test-only forwarding failure', $exception->getMessage());
            }
            $this->assertSame('aktif', $resident['placement']->fresh()->status_penempatan);
            $this->assertNull($resident['placement']->fresh()->tanggal_keluar);
            $this->assertSame(PengajuanCheckout::STATUS_DIAJUKAN, $checkout->fresh()->status_pengajuan);
            $this->assertDatabaseCount('pengecekan', 0);
        } finally {
            PengajuanCheckout::setEventDispatcher($dispatcher);
        }
    }

    public function test_facility_retirement_waits_for_go_and_does_not_remove_inspection_history(): void
    {
        $resident=$this->resident();$checkout=$this->requestCheckout($resident);$unit=$resident['facilities'][0];
        $remaining=$resident['facilities']->skip(1)->pluck('id_jenis_fasilitas')->all();
        $sync=function()use($resident,$remaining,$unit){
            \Illuminate\Support\Facades\DB::transaction(function()use($resident,$remaining,$unit){
                $room=Kamar::whereKey($resident['room']->id_kamar)->lockForUpdate()->firstOrFail();
                app(\App\Services\FacilitySelectionService::class)->sync($room,$remaining,['nonaktifkan_fasilitas'=>[$unit->id_fasilitas]]);
            });
        };
        try{$sync();$this->fail('An incomplete inspection must protect its inventory.');}
        catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('nonaktifkan_fasilitas',$e->errors());}
        $this->assertTrue($unit->fresh()->aktif);
        $this->inspect($resident,$checkout);$sync();
        $this->assertFalse($unit->fresh()->aktif);
        $this->assertDatabaseHas('detail_pengecekan',['id_fasilitas'=>$unit->id_fasilitas]);
        $this->assertSame('selesai',$resident['placement']->fresh()->status_penempatan);
    }
    public function test_go_requires_specific_inventory_when_free_name_matches_multiple_units(): void
    {
        $resident=$this->resident();$first=$resident['facilities'][0];
        $second=Fasilitas::create(['id_jenis_fasilitas'=>$first->id_jenis_fasilitas,'id_kamar'=>$resident['room']->id_kamar,'label_unit'=>'Lampu B','kondisi'=>'Baik','aktif'=>true]);
        $fields=['id_gedung'=>$resident['room']->id_gedung,'id_kamar'=>$resident['room']->id_kamar,'judul_kerusakan'=>'Lampu bermasalah','deskripsi'=>'Lampu tidak menyala dan perlu diperiksa.'];
        $this->actingAs($this->go)->postJson(route('go.laporan-kerusakan.store'),$fields+['nama_komponen'=>$first->jenisFasilitas->nama_fasilitas])->assertUnprocessable()->assertJsonValidationErrors('id_fasilitas');
        $this->assertDatabaseCount('laporan_kerusakan',0);
        $this->postJson(route('go.laporan-kerusakan.store'),$fields+['id_fasilitas'=>$second->id_fasilitas])->assertCreated();
        $this->assertDatabaseHas('laporan_kerusakan',['id_fasilitas'=>$second->id_fasilitas]);
        $this->assertSame('Baik',$second->fresh()->kondisi);
        $this->assertDatabaseCount('fasilitas',3);
    }
}
