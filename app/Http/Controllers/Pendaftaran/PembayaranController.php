<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Services\MidtransService;
use App\Services\PaymentClearanceService;
use App\Services\PembayaranService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PembayaranController extends Controller
{
    /**
     * Mengambil data Client yang sedang login.
     */
    private function client(Request $request): Client
    {
        return Client::with('jenisClient')
            ->where(
                'id_pengguna',
                $request->user()->getAuthIdentifier()
            )
            ->firstOrFail();
    }

    /**
     * Menampilkan halaman pembayaran Client.
     */
    public function index(
        Request $request,
        PembayaranService $service
    ) {
        $client = $this->client($request);

        $pendaftaran = $service->getPendaftaran($client);
        $clearance = $pendaftaran ? app(PaymentClearanceService::class)->summary($pendaftaran) : null;
        $paymentLetter = $pendaftaran ? app(PaymentClearanceService::class)->sync($pendaftaran) : null;
        $pendaftaran?->refresh();

        $pembayaran = $pendaftaran
            ? $service->getPembayaran($pendaftaran)
            : null;

        $kategori = $service->getKategori($client);

        $status = $service->getStatus($pendaftaran);

        $skema = $service->getSkemaPembayaran($kategori);
        if ($pendaftaran?->tipeKamar) {
            $skema['satuan'] = 'Per '.($pendaftaran->satuan_hunian ?? $pendaftaran->tipeKamar->satuan_tarif ?? 'tahun').' / orang';
        }

        $tarif = null;
        $pesan = null;

        $dapatTerbitkanTagihan = false;
        $dapatSimulasi = false;
        $dapatBuatVA = false;

        $isSandbox = config('midtrans.is_production') === false;

        /*
        |--------------------------------------------------------------------------
        | Menentukan skema pembayaran Client
        |--------------------------------------------------------------------------
        */

        if ($status === 'siap_penerbitan_tagihan') {

            switch ($kategori) {

                /*
                 * Mahasiswa penerima KIP-K.
                 */
                case 'kipk':

                    $status = 'pembiayaan_kipk';

                    $pesan = $skema['keterangan'];

                    if ($pembayaran) {

                        $tarif = (string) $pembayaran->jumlah;

                    } elseif ($pendaftaran->kamar) {

                        $tarif = '0.00';

                        $dapatTerbitkanTagihan = $isSandbox;

                    } else {

                        $pesan .= ' Menunggu penempatan kamar.';
                    }

                    break;

                    /*
                     * Mahasiswa dengan pembiayaan sponsor.
                     */
                case 'international_funded':

                    $status = 'pembiayaan_pihak_ketiga';

                    $pesan = $skema['keterangan'];

                    break;

                    /*
                     * Peserta Summer Course.
                     */
                case 'summer_course':

                    $status = 'pembiayaan_penyelenggara';

                    $pesan = $skema['keterangan'];

                    break;

                    /*
                     * Seluruh kategori pembayaran mandiri.
                     */
                case 'reguler':
                case 's1_non_maba':
                case 'international_private':
                case 'guest':

                    $pesan = $skema['keterangan'];

                    /*
                     * Gunakan nominal tagihan yang sudah
                     * tersimpan agar tidak berubah ketika
                     * master tarif diperbarui.
                     */

                    if ($pembayaran) {

                        $tarif = (string) $pembayaran->jumlah;

                    } else {

                        try {

                            $tarif = $service->hitungTarif(
                                $pendaftaran
                            );

                            if ($tarif <= 0 || $tarif > 9999999999.99) {

                                throw new \DomainException(
                                    'Nominal tagihan tidak valid.'
                                );
                            }

                            $dapatTerbitkanTagihan = $isSandbox;

                        } catch (\DomainException $e) {

                            $status = 'tarif_belum_tersedia';

                            $pesan = $e->getMessage();
                        }
                    }

                    break;

                    /*
                     * Kategori belum dikenali.
                     */
                default:

                    $status = 'kategori_belum_dikenali';

                    $pesan = 'Kategori Client belum dikenali.';

                    break;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Menentukan kelayakan simulasi pembayaran
        |--------------------------------------------------------------------------
        */

        if (
            $isSandbox
            && $pendaftaran
            && $service->canInitiate($pendaftaran)
            && $service->dapatMembayarMandiri($kategori)
            && $pembayaran
        ) {
            $dapatBuatVA = in_array($pembayaran->status_pembayaran, ['menunggu', 'simulasi_gagal'], true)
                && $pembayaran->jumlah > 0
                && $pembayaran->tanggal_bayar === null;
        }

        /*
        |--------------------------------------------------------------------------
        | Menampilkan halaman pembayaran
        |--------------------------------------------------------------------------
        */

        return view('pembayaran.index', compact(
            'clearance', 'paymentLetter',
            'client',
            'pendaftaran',
            'pembayaran',
            'kategori',
            'status',
            'tarif',
            'pesan',
            'skema',
            'dapatTerbitkanTagihan',
            'dapatSimulasi',
            'dapatBuatVA',
            'isSandbox'
        ));
    }

    /**
     * Menerbitkan tagihan pembayaran.
     */
    public function terbitkan(
        Request $request,
        PembayaranService $service
    ) {
        /*
         * Penerbitan tagihan pengujian hanya
         * tersedia pada mode Midtrans Sandbox.
         */

        abort_unless(
            config('midtrans.is_production') === false,
            403
        );

        $data = $request->validate([
            'id_pendaftaran' => 'required|integer',
        ]);

        $client = $this->client($request);

        /*
         * Memastikan pendaftaran merupakan
         * milik Client yang sedang login.
         */

        $pendaftaran = PendaftaranHunian::where(
            'id_client',
            $client->id_client
        )
            ->where(
                'id_pendaftaran',
                $data['id_pendaftaran']
            )
            ->firstOrFail();

        $kategori = $service->getKategori($client);

        /*
         * Penerbitan tagihan hanya untuk kategori
         * pembayaran mandiri dan KIP-K.
         */

        if (
            ! $service->dapatMembayarMandiri($kategori)
            && $kategori !== 'kipk'
        ) {

            return back()->withErrors([
                'pembayaran' => 'Kategori ini tidak menggunakan '
                    .'penerbitan tagihan mandiri.',
            ]);
        }

        try {

            $pembayaran = $service->terbitkanTagihan(
                $pendaftaran
            );

        } catch (\DomainException $e) {

            return back()->withErrors([
                'pembayaran' => $e->getMessage(),
            ]);
        }

        /*
         * Pesan khusus invoice sementara KIP-K.
         */

        if ($pembayaran->status_pembayaran === 'menunggu_kipk') {

            return redirect()
                ->route('pembayaran.index')
                ->with(
                    'success',
                    'Invoice sementara KIP-K tersedia. '
                    .'Pembiayaan masih menunggu proses KIP-K.'
                );
        }

        return redirect()
            ->route('pembayaran.index')
            ->with(
                'success',
                'Tagihan pengujian tersedia.'
            );
    }

    /**
     * Endpoint lama dipertahankan agar Blade lama tidak gagal mencari route.
     * Simulasi internal tidak lagi diizinkan.
     */
    public function simulasi()
    {
        abort(403, 'Gunakan pembayaran melalui Midtrans Sandbox.');
    }

    /** Membuat atau mengambil kembali Virtual Account BNI. */
    public function buatVirtualAccount(Request $request, PembayaranService $service)
    {
        $data = $request->validate([
            'id_pendaftaran' => 'required|integer',
            'bank' => 'required|in:bsi,bni',
        ], ['bank.in' => 'Pilih VA BNI atau BSI. VA Nagari belum terhubung karena memerlukan akses bank/gateway tambahan.']);

        $client = $this->client($request);
        $pendaftaran = PendaftaranHunian::where('id_client', $client->id_client)
            ->where('id_pendaftaran', $data['id_pendaftaran'])
            ->firstOrFail();

        if (! $service->canInitiate($pendaftaran)
            || ! $service->dapatMembayarMandiri($service->getKategori($client))) {
            return back()->withErrors(['pembayaran' => 'Pendaftaran tidak memenuhi syarat pembayaran mandiri.']);
        }

        try {
            $tagihan = $service->terbitkanTagihan($pendaftaran);
            $tagihan = DB::transaction(function () use ($tagihan, $data) {
                $bayar = Pembayaran::whereKey($tagihan->id_pembayaran)->lockForUpdate()->firstOrFail();
                if (! in_array($bayar->status_pembayaran, ['menunggu', 'simulasi_gagal'], true)
                    || $bayar->jumlah <= 0 || $bayar->tanggal_bayar !== null) {
                    throw new \DomainException('Tagihan tidak dapat diproses kembali.');
                }
                if ($bayar->midtrans_order_id && $bayar->bank !== $data['bank']) {
                    throw new \DomainException('Bank VA sudah ditetapkan pada transaksi ini. Selesaikan transaksi yang sama terlebih dahulu.');
                }
                if (! $bayar->midtrans_order_id) {
                    $bayar->update([
                        'midtrans_order_id' => 'AR-'.$bayar->id_pembayaran.'-'.Str::upper(Str::random(12)),
                        'bank' => $data['bank'],
                        'midtrans_status' => 'initiated',
                    ]);
                }

                return $bayar;
            });

            $midtrans = app(MidtransService::class);
            if ($tagihan->bank === 'bsi') {
                if (! $tagihan->midtrans_redirect_url) {
                    $checkout = $midtrans->createBsiCheckout($tagihan);
                    $url = $checkout['redirect_url'] ?? '';
                    if (parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'app.sandbox.midtrans.com' || empty($checkout['token'])) {
                        throw new \RuntimeException('Respons checkout BSI tidak valid.');
                    }
                    DB::transaction(function () use ($tagihan, $checkout, $url) {
                        $locked = Pembayaran::whereKey($tagihan->id_pembayaran)->lockForUpdate()->firstOrFail();
                        if (! $locked->midtrans_redirect_url) {
                            $locked->update(['midtrans_snap_token' => $checkout['token'], 'midtrans_redirect_url' => $url, 'metode_bayar' => 'snap', 'midtrans_status' => 'pending']);
                        }
                    });
                }

                return redirect()->route('pembayaran.index')->with('success', 'Checkout VA BSI tersedia. Lanjutkan pembayaran melalui Midtrans.');
            }

            try {
                $response = $midtrans->getTransactionStatus($tagihan->midtrans_order_id);
            } catch (\Exception $e) {
                // SDK Midtrans menyertakan HTTP status dalam pesan exception.
                if (! preg_match('/HTTP status code: 404\b/i', $e->getMessage()) && (int) $e->getCode() !== 404) {
                    throw $e;
                }
                $response = $midtrans->createVirtualAccount($tagihan, $tagihan->midtrans_order_id, $tagihan->bank);
            }

            if (($response['order_id'] ?? null) !== $tagihan->midtrans_order_id
                || ! is_numeric($response['gross_amount'] ?? null)
                || (float) $response['gross_amount'] !== (float) $tagihan->jumlah) {
                throw new \RuntimeException('Data transaksi tidak sesuai.');
            }

            if (($response['transaction_status'] ?? null) !== 'pending') {
                return back()->withErrors(['pembayaran' => 'Transaksi tidak berstatus pending. Jangan membuat transaksi baru sebelum status diperiksa.']);
            }

            $vaNumber = $response['va_numbers'][0]['va_number'] ?? null;
            if (! $vaNumber || ($response['va_numbers'][0]['bank'] ?? null) !== $tagihan->bank) {
                throw new \RuntimeException('Virtual Account belum tersedia.');
            }

            DB::transaction(function () use ($tagihan, $response, $vaNumber) {
                $bayar = Pembayaran::whereKey($tagihan->id_pembayaran)->lockForUpdate()->firstOrFail();
                if ($bayar->midtrans_order_id !== $response['order_id']
                    || ! in_array($bayar->status_pembayaran, ['menunggu', 'simulasi_gagal'], true)
                    || $bayar->tanggal_bayar !== null) {
                    return;
                }
                $bayar->update([
                    'midtrans_transaction_id' => $response['transaction_id'] ?? null,
                    'midtrans_status' => 'pending',
                    'metode_bayar' => 'virtual_account',
                    'va_number' => $vaNumber,
                    'expired_at' => $response['expiry_time'] ?? null,
                ]);
            });

            return redirect()->route('pembayaran.index')->with('success', 'Virtual Account tersedia.');
        } catch (\DomainException $e) {
            return back()->withErrors(['pembayaran' => $e->getMessage()]);
        } catch (\Exception $e) {
            // Catat hanya metadata kegagalan, tanpa key, header, atau respons mentah gateway.
            $gatewayCode = (int) $e->getCode();
            Log::warning('Pembuatan Virtual Account Midtrans gagal.', [
                'id_pendaftaran' => $pendaftaran->id_pendaftaran,
                'gateway_code' => $gatewayCode,
                'exception' => get_class($e),
            ]);
            $message = blank(config('midtrans.server_key'))
                ? 'Server Key Midtrans belum dikonfigurasi. Hubungi pengelola untuk melengkapi konfigurasi pembayaran.'
                : match ($gatewayCode) {
                    401 => 'Midtrans menolak Server Key (401 Unauthorized). Pengelola perlu memeriksa Server Key Sandbox dan memuat ulang konfigurasi aplikasi.',
                    403 => 'Akses Midtrans ditolak (403 Forbidden). Pengelola perlu memeriksa izin '.($data['bank'] === 'bsi' ? 'Snap Checkout' : 'Core API').' pada Server Key Sandbox.',
                    402 => 'Metode pembayaran bank ini belum diaktifkan pada akun Midtrans. Pengelola perlu memeriksa aktivasi kanal bank.',
                    default => 'Transaksi Midtrans belum berhasil diproses. Silakan periksa konfigurasi dan status transaksi.',
                };

            return back()->withErrors(['pembayaran' => $message]);
        }
    }
}
