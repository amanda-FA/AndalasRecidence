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

use App\Services\MidtransService;
use App\Services\PembayaranService;
use Database\Seeders\JenisClientSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

class MidtransWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'signature-secret-khusus-testing';

    private const ORDER_ID = 'AR-TEST-WEBHOOK-001';

    private const TRANSACTION_ID = 'transaction-test-001';

    private const VA_NUMBER = '9883527578000001';

    private Pembayaran $bayar;

    // =========================================================
    // PERSIAPAN DATA PENGUJIAN
    // =========================================================

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'midtrans.is_production' => false,
            'midtrans.signature_secret_key' => self::SECRET,
            'midtrans.server_key' => 'server-key-khusus-testing',
        ]);

        $this->seed(JenisClientSeeder::class);

        $gedung = Gedung::create([
            'nama_gedung' => 'Gedung Test Webhook',
            'jenis_penghuni' => 'putra',
            'jumlah_lantai' => 2,
        ]);

        $tipe = \Tests\Support\HousingPriceFixture::type([
            'nama_tipe' => 'Standar Dua',
            'kapasitas' => 2,
            'tarif' => 1500000,
        ]);

        $kamar = Kamar::create([
            'id_gedung' => $gedung->id_gedung,
            'id_tipeKamar' => $tipe->id_tipeKamar,
            'nomor_kamar' => '101',
            'lantai' => 1,
            'status_kamar' => 'tersedia',
        ]);

        $periode = PeriodePendaftaran::create([
            'nama_periode' => 'Periode Test Webhook',
            'tahun_akademik' => '2026/2027',
            'tanggal_buka' => today()->subDay(),
            'tanggal_tutup' => today()->addMonth(),
            'status' => 'dibuka',
        ]);

        TarifHunian::create([
            'id_gedung' => $gedung->id_gedung,
            'id_tipeKamar' => $tipe->id_tipeKamar,
            'kategori_tarif' => 'mahasiswa',
            'satuan_tarif' => 'tahun_orang',
            'nominal' => 1500000,
        ]);

        $pengguna = Pengguna::create([
            'id_role' => Role::firstOrCreate([
                'nama_role' => 'Client',
            ])->id_role,
            'nama_lengkap' => 'Client Test Webhook',
            'email' => 'webhook@example.com',
            'username' => 'webhooktest',
            'password' => 'Password123!',
            'status_aktif' => 1,
        ]);

        $jenis = JenisClient::where(
            'jenis',
            JenisClient::CATEGORIES['reguler']
        )->firstOrFail();

        $client = Client::create([
            'id_pengguna' => $pengguna->id_pengguna,
            'id_jenis_client' => $jenis->id_jenis_client,
            'jenis_kelamin' => 'laki-laki',
            'status_KIPK' => false,
        ]);

        $pendaftaran = PendaftaranHunian::create([
            'id_client' => $client->id_client,
            'id_periode' => $periode->id_periode,
            'id_tipeKamar' => $kamar->id_tipeKamar,
            'id_gedung' => $kamar->id_gedung,
            'tanggal_daftar' => today(),
            'status_pendaftaran' => 'terverifikasi',
            'rencana_masuk' => today(),
            'rencana_keluar' => today()->addDays(5),
        ]);

        $this->bayar = app(PembayaranService::class)
            ->terbitkanTagihan($pendaftaran);

        DB::table('pembayaran')
            ->where('id_pembayaran', $this->bayar->getKey())
            ->update([
                'metode_bayar' => 'virtual_account',
                'midtrans_order_id' => self::ORDER_ID,
                'midtrans_transaction_id' => self::TRANSACTION_ID,
                'midtrans_status' => 'pending',
                'bank' => 'bni',
                'va_number' => self::VA_NUMBER,
                'expired_at' => now()->addDay(),
                'paid_at' => null,
            ]);

        $this->bayar->refresh();

        // Secara default, request ke API Midtrans tidak diizinkan.
        // Setiap pengujian menentukan respons mock yang diperlukan.
        $this->mock(MidtransService::class);

        // Sandbox harus tetap berfungsi pada lingkungan hosting produksi.
        $this->app->instance('env', 'production');
    }

    // =========================================================
    // HELPER PAYLOAD WEBHOOK
    // =========================================================

    private function payload(array $override = []): array
    {
        $data = array_merge([
            'order_id' => self::ORDER_ID,
            'status_code' => '200',
            'gross_amount' => '1500000.00',
        ], $override);

        $data['signature_key'] = hash(
            'sha512',
            $data['order_id']
            . $data['status_code']
            . $data['gross_amount']
            . self::SECRET
        );

        return $data;
    }

    // =========================================================
    // HELPER RESPONS STATUS API MIDTRANS
    // =========================================================

    private function responsMidtrans(
        string $status = 'settlement',
        array $override = []
    ): array {
        return array_replace([
            'order_id' => self::ORDER_ID,
            'transaction_id' => self::TRANSACTION_ID,
            'transaction_status' => $status,
            'status_code' => $status === 'settlement'
                ? '200'
                : '201',
            'currency' => 'IDR',
            'payment_type' => 'bank_transfer',
            'gross_amount' => '1500000.00',
            'fraud_status' => 'accept',
            'va_numbers' => [
                [
                    'bank' => 'bni',
                    'va_number' => self::VA_NUMBER,
                ],
            ],
            'settlement_time' => $status === 'settlement'
                ? '2026-12-03 18:36:23'
                : null,
        ], $override);
    }

    private function mockStatus(array $response): void
    {
        $this->mock(
            MidtransService::class,
            function (MockInterface $mock) use ($response) {
                $mock->shouldReceive('getTransactionStatus')
                    ->once()
                    ->with(self::ORDER_ID)
                    ->andReturn($response);
            }
        );
    }

    private function pastikanBelumLunas(): void
    {
        $this->bayar->refresh();

        $this->assertSame(
            'menunggu',
            $this->bayar->status_pembayaran
        );

        $this->assertNull($this->bayar->tanggal_bayar);
    }

    // =========================================================
    // TEST 1 - SIGNATURE TIDAK VALID
    // =========================================================

    public function test_webhook_signature_tidak_valid_ditolak(): void
    {
        $payload = $this->payload();

        $payload['signature_key'] = str_repeat('0', 128);

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertForbidden()
            ->assertJson([
                'message' => 'Invalid signature.',
            ]);

        $this->assertSame(
            'pending',
            $this->bayar->fresh()->midtrans_status
        );

        $this->pastikanBelumLunas();
    }

    // =========================================================
    // TEST 2 - PAYLOAD TIDAK LENGKAP
    // =========================================================

    public function test_webhook_payload_tidak_lengkap_ditolak(): void
    {
        $this->postJson(route('midtrans.webhook'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'order_id',
                'status_code',
                'gross_amount',
                'signature_key',
            ]);
    }

    // =========================================================
    // TEST 3 - ORDER ID TIDAK DITEMUKAN
    // =========================================================

    public function test_webhook_order_id_tidak_ditemukan(): void
    {
        $payload = $this->payload([
            'order_id' => 'AR-ORDER-TIDAK-ADA',
        ]);

        $this->postJson(route('midtrans.webhook'), $payload)
            ->assertNotFound()
            ->assertJson([
                'message' => 'Transaction not found.',
            ]);
    }

    // =========================================================
    // TEST 4 - NOTIFIKASI PENDING
    // =========================================================

    public function test_webhook_pending_berhasil_diproses(): void
    {
        $this->mockStatus(
            $this->responsMidtrans('pending')
        );

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload([
                'status_code' => '201',
            ])
        )->assertOk()
            ->assertJson([
                'message' => 'Notification processed.',
            ]);

        $this->bayar->refresh();

        $this->assertSame(
            'pending',
            $this->bayar->midtrans_status
        );

        $this->assertNull($this->bayar->paid_at);

        $this->pastikanBelumLunas();
    }

    // =========================================================
    // TEST 5 - NOTIFIKASI SETTLEMENT
    // =========================================================

    public function test_webhook_settlement_berhasil_diproses(): void
    {
        $this->mockStatus(
            $this->responsMidtrans('settlement')
        );

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertOk();

        $this->bayar->refresh();

        $this->assertSame(
            'settlement',
            $this->bayar->midtrans_status
        );

        $this->assertNotNull($this->bayar->paid_at);

        $this->pastikanBelumLunas();
    }

    // =========================================================
    // TEST 6 - NOMINAL STATUS API TIDAK SESUAI
    // =========================================================

    public function test_webhook_nominal_tidak_sesuai_ditolak(): void
    {
        $this->mockStatus(
            $this->responsMidtrans('settlement', [
                'gross_amount' => '1000.00',
            ])
        );

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertStatus(503)
            ->assertJson([
                'message' => 'Notification processing failed.',
            ]);

        $this->bayar->refresh();

        $this->assertSame(
            'pending',
            $this->bayar->midtrans_status
        );

        $this->assertNull($this->bayar->paid_at);

        $this->pastikanBelumLunas();
    }

    // =========================================================
    // TEST 7 - NOTIFIKASI BERULANG
    // =========================================================

    public function test_webhook_berulang_tidak_menduplikasi_pembayaran(): void
    {
        $response = $this->responsMidtrans('settlement');

        $this->mock(
            MidtransService::class,
            function (MockInterface $mock) use ($response) {
                $mock->shouldReceive('getTransactionStatus')
                    ->twice()
                    ->with(self::ORDER_ID)
                    ->andReturn($response);
            }
        );

        $jumlahAwal = Pembayaran::count();

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertOk();

        $paidAtAwal = (string) $this->bayar->fresh()->paid_at;

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertOk();

        $this->assertDatabaseCount(
            'pembayaran',
            $jumlahAwal
        );

        $this->bayar->refresh();

        $this->assertSame(
            'settlement',
            $this->bayar->midtrans_status
        );

        $this->assertSame(
            $paidAtAwal,
            (string) $this->bayar->paid_at
        );

        $this->pastikanBelumLunas();
    }

    // =========================================================
    // TEST 8 - SETTLEMENT TIDAK KEMBALI MENJADI PENDING
    // =========================================================

    public function test_settlement_tidak_dapat_kembali_menjadi_pending(): void
    {
        $settlement = $this->responsMidtrans('settlement');
        $pending = $this->responsMidtrans('pending');

        $this->mock(
            MidtransService::class,
            function (MockInterface $mock) use ($settlement, $pending) {
                $mock->shouldReceive('getTransactionStatus')
                    ->twice()
                    ->with(self::ORDER_ID)
                    ->andReturn($settlement, $pending);
            }
        );

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertOk();

        $paidAtAwal = (string) $this->bayar->fresh()->paid_at;

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload([
                'status_code' => '201',
            ])
        )->assertOk();

        $this->bayar->refresh();

        $this->assertSame(
            'settlement',
            $this->bayar->midtrans_status
        );

        $this->assertSame(
            $paidAtAwal,
            (string) $this->bayar->paid_at
        );
    }

    // =========================================================
    // TEST 9 - SANDBOX BUKAN PELUNASAN RESMI
    // =========================================================

    public function test_settlement_sandbox_bukan_pelunasan_resmi(): void
    {
        $this->mockStatus(
            $this->responsMidtrans('settlement')
        );

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertOk();

        $this->assertDatabaseHas('pembayaran', [
            'id_pembayaran' => $this->bayar->getKey(),
            'midtrans_status' => 'settlement',
            'status_pembayaran' => 'menunggu',
            'tanggal_bayar' => null,
        ]);
    }

    // =========================================================
    // TEST 10 - SIGNATURE SECRET KEY TIDAK TERSEDIA
    // =========================================================

    public function test_webhook_tanpa_secret_key_ditolak(): void
    {
        config([
            'midtrans.signature_secret_key' => null,
        ]);

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertStatus(503)
            ->assertJson([
                'message' => 'Webhook configuration unavailable.',
            ]);
    }

    // =========================================================
    // TEST 11 - PRODUCTION TIDAK DIIZINKAN
    // =========================================================

    public function test_webhook_mode_production_ditolak(): void
    {
        config([
            'midtrans.is_production' => true,
        ]);

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertForbidden();
    }

    // =========================================================
    // TEST 12 - MIDTRANS API TIDAK DAPAT DIAKSES
    // =========================================================

    public function test_webhook_ketika_status_api_gagal(): void
    {
        $this->mock(
            MidtransService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('getTransactionStatus')
                    ->once()
                    ->with(self::ORDER_ID)
                    ->andThrow(
                        new \RuntimeException('API unavailable')
                    );
            }
        );

        $this->postJson(
            route('midtrans.webhook'),
            $this->payload()
        )->assertStatus(503);

        $this->assertSame(
            'pending',
            $this->bayar->fresh()->midtrans_status
        );

        $this->pastikanBelumLunas();
    }
}
