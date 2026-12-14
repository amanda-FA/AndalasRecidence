<?php

namespace App\Services;

use App\Models\Client;
use App\Models\JenisClient;
use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Models\TarifHunian;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PembayaranService
{
    public const KATEGORI_MANDIRI = [
        'reguler',
        's1_non_maba',
        'international_private',
        'guest',
    ];

    /**
     * Memeriksa kategori pembayaran mandiri.
     */
    public function dapatMembayarMandiri(
        ?string $kategori
    ): bool {
        return in_array(
            $kategori,
            self::KATEGORI_MANDIRI,
            true
        );
    }

    /**
     * Mengambil pendaftaran terakhir Client.
     */
    public function getPendaftaran(
        Client $client
    ): ?PendaftaranHunian {
        return PendaftaranHunian::with([
            'client.jenisClient',
            'kamar.gedung',
            'tipeKamar',
        ])
            ->where('id_client', $client->id_client)
            ->orderByDesc('id_pendaftaran')
            ->first();
    }

    /**
     * Mengidentifikasi kategori Client.
     */
    public function getKategori(Client $client): ?string
    {
        $kategori = array_search(
            $client->jenisClient?->jenis,
            JenisClient::CATEGORIES,
            true
        );

        return $kategori === false ? null : $kategori;
    }

    /**
     * Menentukan status pendaftaran.
     */
    public function getStatus(
        ?PendaftaranHunian $pendaftaran
    ): string {
        if (! $pendaftaran) {
            return 'belum_mendaftar';
        }

        if (in_array($pendaftaran->status_pendaftaran, [...RegistrationVerificationService::PENDING, 'menunggu_pembayaran', 'terverifikasi'], true)) {
            return 'siap_penerbitan_tagihan';
        }

        return $pendaftaran->status_pendaftaran;
    }

    /**
     * Informasi skema pembayaran berdasarkan kategori.
     */
    public function getSkemaPembayaran(
        ?string $kategori
    ): array {
        return match ($kategori) {

            'reguler' => [
                'jenis' => 'mandiri',
                'satuan' => 'Tahunan per orang',
                'keterangan' => 'Pembayaran dilakukan sebelum verifikasi dan check-in.',
            ],

            's1_non_maba' => [
                'jenis' => 'mandiri',
                'satuan' => 'Tahunan per orang',
                'keterangan' => 'Pembayaran dilakukan sebelum verifikasi dan check-in. '
                    .'Pembayaran bulanan memerlukan '
                    .'verifikasi pengelola dan tarif resmi.',
            ],

            'international_private' => [
                'jenis' => 'mandiri',
                'satuan' => 'Sesuai ketentuan masa hunian',
                'keterangan' => 'Pembayaran dilakukan secara mandiri. '
                    .'Skema tarif dan masa hunian '
                    .'harus ditetapkan pengelola.',
            ],

            'guest' => [
                'jenis' => 'mandiri',
                'satuan' => 'Harian',
                'keterangan' => 'Pembayaran berdasarkan tarif kamar '
                    .'dan durasi penyewaan.',
            ],

            'kipk' => [
                'jenis' => 'pembiayaan_khusus',
                'satuan' => 'Pemotongan dana KIP-K',
                'keterangan' => 'Invoice bernilai nol sementara. '
                    .'Pembiayaan dilakukan melalui KIP-K.',
            ],

            'international_funded' => [
                'jenis' => 'pihak_ketiga',
                'satuan' => 'Pembiayaan beasiswa',
                'keterangan' => 'Tagihan ditangani oleh pihak '
                    .'penanggung biaya sesuai ketentuan beasiswa.',
            ],

            'summer_course' => [
                'jenis' => 'pihak_ketiga',
                'satuan' => 'Pembiayaan penyelenggara',
                'keterangan' => 'Tagihan ditujukan kepada '
                    .'penyelenggara Summer Course.',
            ],

            default => [
                'jenis' => 'tidak_diketahui',
                'satuan' => '-',
                'keterangan' => 'Kategori Client belum dikenali.',
            ],
        };
    }

    /**
     * Mengambil tarif berdasarkan gedung dan tipe kamar.
     */
    private function getTarif(
        PendaftaranHunian $pendaftaran,
        string $kategoriTarif,
        string $satuanTarif
    ): TarifHunian {
        $buildingId = $pendaftaran->id_gedung ?? $pendaftaran->kamar?->id_gedung;
        $typeId = $pendaftaran->id_tipeKamar ?? $pendaftaran->kamar?->id_tipeKamar;
        if (! $buildingId || ! $typeId) {
            throw new \DomainException('Gedung dan tipe kamar belum tersedia.');
        }
        $tarif = TarifHunian::where(
            'id_gedung',
            $buildingId
        )
            ->where(
                'id_tipeKamar',
                $typeId
            )
            ->where('kategori_tarif', $kategoriTarif)
            ->where('satuan_tarif', $satuanTarif)
            ->first();

        if (! $tarif) {
            throw new \DomainException(
                'Tarif untuk gedung dan tipe kamar '
                .'ini belum tersedia.'
            );
        }

        if ($tarif->nominal <= 0) {
            throw new \DomainException(
                'Nominal tarif tidak valid.'
            );
        }

        return $tarif;
    }

    /**
     * Menghitung durasi penyewaan harian.
     */
    private function hitungDurasiHarian(
        PendaftaranHunian $pendaftaran
    ): int {
        if (
            ! $pendaftaran->rencana_masuk ||
            ! $pendaftaran->rencana_keluar
        ) {
            throw new \DomainException(
                'Tanggal masuk dan rencana keluar '
                .'belum tersedia.'
            );
        }

        $tanggalMasuk = Carbon::parse(
            $pendaftaran->rencana_masuk
        )->startOfDay();

        $tanggalKeluar = Carbon::parse(
            $pendaftaran->rencana_keluar
        )->startOfDay();

        if ($tanggalKeluar->lte($tanggalMasuk)) {
            throw new \DomainException(
                'Tanggal keluar harus setelah tanggal masuk.'
            );
        }

        return (int) $tanggalMasuk->diffInDays(
            $tanggalKeluar
        );
    }

    /**
     * Menghitung nominal tagihan Client.
     */
    public function canInitiate(PendaftaranHunian $record): bool
    {
        return in_array($record->status_pendaftaran, [...RegistrationVerificationService::PENDING, 'menunggu_pembayaran', 'terverifikasi'], true);
    }

    public function readyForVerification(PendaftaranHunian $record): bool
    {
        return app(PaymentClearanceService::class)->summary($record)['ready'];
    }

    public function hitungTarif(PendaftaranHunian $pendaftaran): string
    {
        if (! $this->canInitiate($pendaftaran)) {
            throw new \DomainException('Pendaftaran tidak dapat ditagihkan.');
        }
        $pendaftaran->loadMissing(['client.jenisClient', 'tipeKamar', 'kamar']);
        $category = $this->getKategori($pendaftaran->client);
        if ($category === 'kipk') {
            return '0.00';
        }
        if (! $this->dapatMembayarMandiri($category)) {
            throw new \DomainException($this->getSkemaPembayaran($category)['keterangan']);
        }
        $type = $pendaftaran->getRelation('tipeKamar');
        if (! $type) {
            throw new \DomainException('Tipe kamar belum dipilih.');
        }
        $unit = $pendaftaran->satuan_hunian ?? $type->satuan_tarif ?? ($category === 'guest' ? 'hari' : 'tahun');
        $legacyUnit = ['tahun' => 'tahun_orang', 'bulan' => 'bulan_orang', 'hari' => 'hari'][$unit];
        try {
            $rate = $this->getTarif($pendaftaran, $category === 'guest' ? 'umum' : 'mahasiswa', $legacyUnit)->nominal;
        } catch (\DomainException $exception) {
            if ($exception->getMessage() === 'Nominal tarif tidak valid.') {
                throw $exception;
            }
            $rate = $type->tarif;
        }
        if ($rate <= 0) {
            throw new \DomainException('Harga per pendaftar belum ditetapkan pengelola.');
        }
        $duration = 1;
        if ($pendaftaran->rencana_masuk && $pendaftaran->rencana_keluar) {
            $start = $pendaftaran->rencana_masuk->startOfDay();
            $end = $pendaftaran->rencana_keluar->startOfDay();
            if ($end->lte($start)) {
                throw new \DomainException('Tanggal keluar harus setelah tanggal masuk.');
            }
            $duration = match ($unit) {
                'hari' => (int) $start->diffInDays($end),
                'bulan' => (int) ceil($start->diffInMonths($end)),
                default => (int) ceil($start->diffInYears($end)),
            };
        } elseif ($unit !== 'tahun') {
            throw new \DomainException('Lengkapi rencana tanggal hunian sebelum melakukan pembayaran.');
        }

        return number_format((float) $rate * max(1, $duration), 2, '.', '');
    }

    /**
     * Mengambil tagihan yang sudah diterbitkan.
     */
    public function getPembayaran(
        PendaftaranHunian $pendaftaran
    ): ?Pembayaran {
        $bills = Pembayaran::where('id_pendaftaran', $pendaftaran->id_pendaftaran)->orderByDesc('id_pembayaran')->get();

        return $bills->first(fn ($bill) => ! app(PaymentClearanceService::class)->isPaid($bill)) ?? $bills->first();
    }

    /**
     * Menerbitkan tagihan berdasarkan kategori Client.
     */
    public function terbitkanTagihan(
        PendaftaranHunian $pendaftaran
    ): Pembayaran {
        return DB::transaction(function () use ($pendaftaran) {

            $record = PendaftaranHunian::with([
                'client.jenisClient',
                'tipeKamar',
                'kamar',
            ])
                ->where(
                    'id_pendaftaran',
                    $pendaftaran->id_pendaftaran
                )
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canInitiate($record)) {
                throw new \DomainException(
                    'Pendaftaran belum terverifikasi.'
                );
            }

            $kategori = $this->getKategori(
                $record->client
            );

            // Pembiayaan sponsor dan penyelenggara
            // tidak diterbitkan sebagai tagihan mandiri.
            if (
                ! $this->dapatMembayarMandiri($kategori)
                && $kategori !== 'kipk'
            ) {
                $skema = $this->getSkemaPembayaran(
                    $kategori
                );

                throw new \DomainException(
                    $skema['keterangan']
                );
            }

            // Mencegah penerbitan tagihan ganda.
            $pembayaran = $this->getPembayaran($record);

            if ($pembayaran) {
                return $pembayaran;
            }

            $jumlah = $this->hitungTarif($record);

            if ($jumlah < 0 || $jumlah > 9999999999.99) {
                throw new \DomainException(
                    'Nominal tagihan tidak valid.'
                );
            }

            /*
             * Invoice sementara KIP-K.
             * Nominal nol tidak berarti sudah lunas.
             */
            if ($kategori === 'kipk') {

                return Pembayaran::create([
                    'id_pendaftaran' => $record->id_pendaftaran,
                    'jumlah' => '0.00',
                    'metode_bayar' => 'kipk',
                    'bukti_bayar' => null,
                    'tanggal_bayar' => null,
                    'status_pembayaran' => 'menunggu_kipk',
                ]);
            }

            /*
             * Pembayaran mandiri.
             */
            if ($jumlah <= 0) {
                throw new \DomainException(
                    'Nominal tagihan mandiri harus lebih dari nol.'
                );
            }

            return Pembayaran::create([
                'id_pendaftaran' => $record->id_pendaftaran,
                'jumlah' => $jumlah,
                'metode_bayar' => 'belum_dipilih',
                'bukti_bayar' => null,
                'tanggal_bayar' => null,
                'status_pembayaran' => 'menunggu',
            ]);
        });
    }
}
