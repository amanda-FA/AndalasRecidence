<?php

namespace Tests\Feature;

use App\Models\{
    Client,
    Gedung,
    JenisClient,
    Kamar,
    Pembayaran,
    PendaftaranHunian,
    Pengguna,
    PeriodePendaftaran,
    Role,
    TarifHunian,
    TipeKamar
};
use App\Services\PembayaranService;
use App\Services\MidtransService;
use Database\Seeders\JenisClientSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use Tests\TestCase;

class PembayaranTest extends TestCase
{
    use RefreshDatabase;

    private PembayaranService $service;
    private Kamar $kamar;
    private PeriodePendaftaran $periode;

    // =========================================================
    // PERSIAPAN DATA PENGUJIAN
    // =========================================================

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(JenisClientSeeder::class);

        $this->service = app(PembayaranService::class);

        $gedung = Gedung::create([
            'nama_gedung' => 'Gedung Pengujian',
            'jenis_penghuni' => 'putra',
            'jumlah_lantai' => 2,
        ]);

        $tipe = \Tests\Support\HousingPriceFixture::type([
            'nama_tipe' => 'Standar Dua',
            'kapasitas' => 2,
            'tarif' => 1500000,
        ]);

        $this->kamar = Kamar::create([
            'id_gedung' => $gedung->id_gedung,
            'id_tipeKamar' => $tipe->id_tipeKamar,
            'nomor_kamar' => '101',
            'lantai' => 1,
            'status_kamar' => 'tersedia',
        ]);

        $this->periode = PeriodePendaftaran::create([
            'nama_periode' => 'Periode Pengujian',
            'tahun_akademik' => '2026/2027',
            'tanggal_buka' => today()->subDay(),
            'tanggal_tutup' => today()->addMonth(),
            'status' => 'dibuka',
        ]);

        // Tarif mahasiswa per tahun
        TarifHunian::create([
            'id_gedung' => $gedung->id_gedung,
            'id_tipeKamar' => $tipe->id_tipeKamar,
            'kategori_tarif' => 'mahasiswa',
            'satuan_tarif' => 'tahun_orang',
            'nominal' => 1500000,
        ]);

        // Tarif penghuni umum per hari
        TarifHunian::create([
            'id_gedung' => $gedung->id_gedung,
            'id_tipeKamar' => $tipe->id_tipeKamar,
            'kategori_tarif' => 'umum',
            'satuan_tarif' => 'hari',
            'nominal' => 100000,
        ]);
    }

    // =========================================================
    // HELPER PEMBUATAN DATA PENDAFTARAN
    // =========================================================

    private function buatPendaftaran(
        string $kategori = 'reguler',
        string $status = 'terverifikasi'
    ): PendaftaranHunian {
        $nomor = Pengguna::count() + 1;

        $pengguna = Pengguna::create([
            'id_role' => Role::firstOrCreate([
                'nama_role' => 'Client',
            ])->id_role,

            'nama_lengkap' => 'Client Test '.$nomor,
            'email' => 'payment'.$nomor.'@example.com',
            'username' => 'payment'.$nomor,
            'password' => 'Password123!',
            'status_aktif' => 1,
        ]);

        $jenis = JenisClient::where(
            'jenis',
            JenisClient::CATEGORIES[$kategori]
        )->firstOrFail();

        $client = Client::create([
            'id_pengguna' => $pengguna->id_pengguna,
            'id_jenis_client' => $jenis->id_jenis_client,
            'jenis_kelamin' => 'laki-laki',
            'status_KIPK' => $kategori === 'kipk',
        ]);

        if ($kategori === 'guest') $this->kamar->getRelationValue('tipeKamar')->update(['satuan_tarif' => 'hari']);

        return PendaftaranHunian::create([
            'id_client' => $client->id_client,
            'id_periode' => $this->periode->id_periode,
            'id_tipeKamar' => $this->kamar->id_tipeKamar,
            'id_gedung' => $this->kamar->id_gedung,
            'tanggal_daftar' => today(),
            'status_pendaftaran' => $status,
            'rencana_masuk' => today(),
            'rencana_keluar' => today()->addDays(5),
        ]);
    }

    // =========================================================
    // TEST 1
    // PENDAFTARAN BELUM TERVERIFIKASI
    // =========================================================

    public function test_pendaftaran_menunggu_verifikasi_dapat_menerbitkan_tagihan(): void
    {
        $record = $this->buatPendaftaran(
            'reguler',
            'menunggu_verifikasi'
        );

        $this->assertSame('1500000.00', $this->service->terbitkanTagihan($record)->jumlah);
    }

    // =========================================================
    // TEST 2
    // TARIF MAHASISWA REGULER
    // =========================================================

    public function test_mahasiswa_reguler_mendapat_tagihan_sesuai_tarif(): void
    {
        $record = $this->buatPendaftaran('reguler');

        $bayar = $this->service->terbitkanTagihan($record);

        $this->assertSame('1500000.00', $bayar->jumlah);

        $this->assertSame(
            'menunggu',
            $bayar->status_pembayaran
        );

        $this->assertSame(
            'belum_dipilih',
            $bayar->metode_bayar
        );

        $this->assertDatabaseHas('pembayaran', [
            'id_pendaftaran' => $record->id_pendaftaran,
            'jumlah' => 1500000,
        ]);
    }

    // =========================================================
    // TEST 3
    // TARIF MAHASISWA NON MABA
    // =========================================================

    public function test_mahasiswa_non_maba_menggunakan_tarif_mahasiswa(): void
    {
        $record = $this->buatPendaftaran('s1_non_maba');

        $bayar = $this->service->terbitkanTagihan($record);

        $this->assertSame('1500000.00', $bayar->jumlah);
    }

    // =========================================================
    // TEST 4
    // TARIF HARIAN PENGHUNI UMUM
    // =========================================================

    public function test_penghuni_umum_menggunakan_tarif_harian(): void
    {
        $record = $this->buatPendaftaran('guest');

        $bayar = $this->service->terbitkanTagihan($record);

        // Rp100.000 x 5 hari = Rp500.000
        $this->assertSame('500000.00', $bayar->jumlah);
    }

    // =========================================================
    // TEST 5
    // PENCEGAHAN TAGIHAN GANDA
    // =========================================================

    public function test_sistem_mencegah_tagihan_ganda(): void
    {
        $record = $this->buatPendaftaran();

        $pertama = $this->service->terbitkanTagihan($record);

        $kedua = $this->service->terbitkanTagihan($record);

        $this->assertSame(
            $pertama->id_pembayaran,
            $kedua->id_pembayaran
        );

        $this->assertSame(
            1,
            Pembayaran::where(
                'id_pendaftaran',
                $record->id_pendaftaran
            )->count()
        );
    }

    // =========================================================
    // TEST 6
    // PERUBAHAN TARIF TIDAK MENGUBAH TAGIHAN LAMA
    // =========================================================

    public function test_perubahan_master_tarif_tidak_mengubah_tagihan_lama(): void
    {
        $record = $this->buatPendaftaran();

        $pertama = $this->service->terbitkanTagihan($record);

        TarifHunian::where(
            'kategori_tarif',
            'mahasiswa'
        )->update([
            'nominal' => 2000000,
        ]);

        $kedua = $this->service->terbitkanTagihan($record);

        $this->assertSame('1500000.00', $kedua->jumlah);

        $this->assertSame(
            $pertama->id_pembayaran,
            $kedua->id_pembayaran
        );
    }

    // =========================================================
    // TEST 7
    // PEMBIAYAAN KIP-K
    // =========================================================

    public function test_invoice_kipk_nol_tidak_dianggap_lunas(): void
    {
        $record = $this->buatPendaftaran('kipk');

        $bayar = $this->service->terbitkanTagihan($record);

        $this->assertSame('0.00', $bayar->jumlah);

        $this->assertSame(
            'kipk',
            $bayar->metode_bayar
        );

        $this->assertSame(
            'menunggu_kipk',
            $bayar->status_pembayaran
        );

        $this->assertNull($bayar->tanggal_bayar);
    }

    // =========================================================
    // TEST 8
    // PEMBIAYAAN SPONSOR
    // =========================================================

    public function test_client_sponsor_tidak_menerbitkan_tagihan_mandiri(): void
    {
        $record = $this->buatPendaftaran(
            'international_funded'
        );

        $this->expectException(\DomainException::class);

        $this->service->terbitkanTagihan($record);
    }

    // =========================================================
    // TEST 9
    // PEMBIAYAAN SUMMER COURSE
    // =========================================================

    public function test_summer_course_tidak_menerbitkan_tagihan_mandiri(): void
    {
        $record = $this->buatPendaftaran('summer_course');

        $this->expectException(\DomainException::class);

        $this->service->terbitkanTagihan($record);
    }

    // =========================================================
    // TEST 10
    // TARIF INTERNASIONAL PRIBADI BELUM TERSEDIA
    // =========================================================

    public function test_internasional_pribadi_menggunakan_harga_per_pendaftar_yang_ditetapkan(): void
    {
        $record = $this->buatPendaftaran(
            'international_private'
        );

        $this->assertSame('1500000.00', $this->service->terbitkanTagihan($record)->jumlah);
    }

    // =========================================================
    // TEST 11
    // HAK AKSES TANPA LOGIN
    // =========================================================

    public function test_client_tidak_login_tidak_dapat_membuka_pembayaran(): void
    {
        $this->get(route('pembayaran.index'))
            ->assertRedirect(route('login'));
    }

    // =========================================================
    // TEST 12
    // PENCEGAHAN AKSES TAGIHAN CLIENT LAIN
    // PERBAIKAN CSRF TOKEN
    // =========================================================

    public function test_client_tidak_dapat_menerbitkan_tagihan_milik_client_lain(): void
    {
        $this->app->instance('env', 'production');
        config(['midtrans.is_production' => false]);

        $milikSendiri = $this->buatPendaftaran();

        $milikOrangLain = $this->buatPendaftaran();

        // Membuat token CSRF yang valid.
        $token = Str::random(40);

        $this->actingAs($milikSendiri->client->pengguna)
            ->withSession([
                '_token' => $token,
            ])
            ->post(route('pembayaran.terbitkan'), [
                '_token' => $token,
                'id_pendaftaran' => $milikOrangLain->id_pendaftaran,
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('pembayaran', 0);
    }

    // =========================================================
    // TEST 13
    // PENCEGAHAN MANIPULASI NOMINAL TAGIHAN
    // PERBAIKAN CSRF TOKEN
    // =========================================================

    public function test_unauthorized_midtrans_key_shows_one_safe_message_and_keeps_the_existing_invoice(): void
    {
        $this->app->instance('env', 'local');
        $secret = 'rahasia-key-khusus-test';
        config(['midtrans.server_key' => $secret, 'midtrans.is_production' => false]);
        $record = $this->buatPendaftaran('reguler', 'menunggu_verifikasi');
        Log::spy();
        $this->mock(MidtransService::class, function (MockInterface $mock) use ($secret) {
            $mock->shouldReceive('getTransactionStatus')->twice()->andThrow(new \Exception('Unauthorized '.$secret, 401));
            $mock->shouldNotReceive('createVirtualAccount');
        });
        $token = Str::random(40);
        $this->actingAs($record->client->pengguna)->withSession(['_token' => $token]);
        $order = null;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->from(route('pembayaran.index'))->post(route('pembayaran.virtual-account'), [
                '_token' => $token, 'id_pendaftaran' => $record->id_pendaftaran, 'bank' => 'bni',
            ])->assertRedirect(route('pembayaran.index'))->assertSessionHasErrors('pembayaran', fn ($message) => str_contains($message, '401 Unauthorized') && !str_contains($message, $secret));
            $payment = Pembayaran::sole();
            $order ??= $payment->midtrans_order_id;
            $this->assertSame($order, $payment->midtrans_order_id);
            $this->assertSame('menunggu', $payment->status_pembayaran);
            $this->assertNull($payment->tanggal_bayar);
            $this->assertNull($payment->va_number);
            $page = $this->get(route('pembayaran.index'))->assertOk()->assertDontSee($secret);
            $this->assertSame(1, substr_count($page->getContent(), '401 Unauthorized'));
        }
        Log::shouldHaveReceived('warning')->twice()->withArgs(fn ($message, $context) => $context['gateway_code'] === 401 && !str_contains(json_encode($context), $secret));
    }

    public function test_nominal_tagihan_tidak_dapat_dimanipulasi_client(): void
    {
        $this->app->instance('env', 'production');
        config(['midtrans.is_production' => false]);

        $record = $this->buatPendaftaran();

        // Membuat token CSRF yang valid.
        $token = Str::random(40);

        $this->actingAs($record->client->pengguna)
            ->withSession([
                '_token' => $token,
            ])
            ->post(route('pembayaran.terbitkan'), [
                '_token' => $token,
                'id_pendaftaran' => $record->id_pendaftaran,

                // Percobaan manipulasi nominal oleh Client.
                'jumlah' => 1000,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pembayaran.index'));

        // Nominal harus tetap berasal dari tarif backend,
        // bukan dari nominal yang dikirimkan Client.
        $this->assertDatabaseHas('pembayaran', [
            'id_pendaftaran' => $record->id_pendaftaran,
            'jumlah' => 1500000,
        ]);

        $this->get(route('pembayaran.index'))
            ->assertOk()
            ->assertViewHas('isSandbox', true)
            ->assertViewHas('dapatBuatVA', true)
            ->assertSee('Buat Virtual Account');
    }
}
