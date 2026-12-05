<?php

namespace App\Services;

use App\Models\Bed;
use App\Models\Client;
use App\Models\Gedung;
use App\Models\JenisBerkas;
use App\Models\Kamar;
use App\Models\PendaftaranHunian;
use App\Models\PenempatanKamar;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RegistrationVerificationService
{
    public const PENDING = [
        'menunggu_verifikasi',
        'menunggu',
        'diajukan',
        'perlu_perbaikan',
    ];

    public const SCHEDULE_FIELDS = [
        'tanggal_masuk',
        'rencana_keluar',
        'jadwal_kunci_mulai',
        'jadwal_kunci_selesai',
        'lokasi_kunci',
        'penanggung_jawab',
        'kontak_penanggung_jawab',
    ];

    public function overlaps($query, string $start, string $end)
    {
        return $query
            ->where('status_penempatan', 'aktif')
            ->whereDate('tanggal_masuk', '<=', $end)
            ->where(function ($q) use ($start) {
                $q->whereDate('tanggal_keluar', '>=', $start)
                    ->orWhere(function ($open) use ($start) {
                        $open->whereNull('tanggal_keluar')
                            ->where(function ($planned) use ($start) {
                                $planned->whereNull('rencana_keluar')
                                    ->orWhereDate('rencana_keluar', '>=', $start);
                            });
                    });
            });
    }

    public function occupiedBeds(
        Kamar $room,
        string $start,
        string $end
    ): array {
        $placements = $this->overlaps(
            PenempatanKamar::where('id_kamar', $room->id_kamar),
            $start,
            $end
        )->get();

        $beds = $placements
            ->pluck('nomor_bed')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $room->setAttribute(
            'unrecorded_beds',
            $placements->whereNull('nomor_bed')->count()
        );

        // Posisi bed lama yang belum tercatat tidak boleh ditebak.
        if ($room->unrecorded_beds) {
            return range(
                1,
                max(1, (int) $room->getRelation('tipeKamar')?->kapasitas)
            );
        }

        return $beds;
    }

    public function allowedBuildingTypes(Client $client): array
    {
        return match (strtolower($client->jenis_kelamin ?? '')) {
            'l', 'laki-laki', 'laki laki', 'putra' => [
                'putra',
                'campuran',
            ],
            'p', 'perempuan', 'putri' => [
                'putri',
                'campuran',
            ],
            default => [],
        };
    }

    public function isBuildingEligibleForClient(?Gedung $building, Client $client): bool
    {
        if (! $building || ! in_array($building->jenis_penghuni, $this->allowedBuildingTypes($client), true)) {
            return false;
        }

        if (! $building->eligibleJenisClients()->exists()) {
            return false;
        }

        return $building->eligibleJenisClients()
            ->where('jenis_client.id_jenis_client', $client->id_jenis_client)
            ->exists();
    }

    public function verify(
        PendaftaranHunian $registration,
        int $adminId,
        ?array $assignment = null
    ): void {
        DB::transaction(function () use (
            $registration,
            $adminId,
            $assignment
        ) {
            $client = Client::whereKey($registration->id_client)
                ->lockForUpdate()
                ->firstOrFail();

            $record = PendaftaranHunian::whereKey(
                $registration->id_pendaftaran
            )
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->status_pendaftaran === 'menunggu_pembayaran') {
                if (!app(PembayaranService::class)->readyForVerification($record)) throw ValidationException::withMessages(['pembayaran' => 'Pembayaran Client belum selesai.']);
                $record->update(['status_pendaftaran' => 'menunggu_verifikasi']);
            }
            if (! in_array($record->status_pendaftaran, self::PENDING, true)) {
                throw ValidationException::withMessages([
                    'verifikasi' => 'Pendaftaran sudah diproses. Muat ulang halaman.',
                ]);
            }

            if (
                $record->berkasPendaftarans()
                    ->whereNull('id_jenis_berkas')
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'berkas' => 'Tentukan jenis semua berkas lama pada halaman detail sebelum memverifikasi pendaftaran.',
                ]);
            }

            $types = JenisBerkas::pluck('id_jenis_berkas');

            if (
                $types->isEmpty() ||
                $types->diff(
                    $record->berkasPendaftarans()->pluck('id_jenis_berkas')
                )->isNotEmpty()
            ) {
                throw ValidationException::withMessages([
                    'berkas' => 'Berkas persyaratan belum lengkap.',
                ]);
            }

            foreach ($record->berkasPendaftarans as $document) {
                if (! Storage::disk('local')->exists($document->path_file)) {
                    throw ValidationException::withMessages([
                        'berkas' => 'Salah satu file berkas belum tersedia.',
                    ]);
                }
            }

            if (! app(PembayaranService::class)->readyForVerification($record)) {
                throw ValidationException::withMessages(['pembayaran' => 'Pembayaran Client belum selesai. Selesaikan pembayaran sebelum menerima verifikasi.']);
            }
            if (! $assignment || array_diff(['id_gedung', 'id_kamar', 'nomor_bed', ...self::SCHEDULE_FIELDS], array_keys($assignment))) {
                throw ValidationException::withMessages(['penempatan' => 'Pilih gedung, kamar, bed, dan lengkapi jadwal pengambilan kunci.']);
            }
            $room = Kamar::with(['gedung', 'tipeKamar'])->whereKey($assignment['id_kamar'])->lockForUpdate()->firstOrFail();
            $capacity = $room->getRelation('tipeKamar')?->kapasitas ?? 0;
            if ($room->id_gedung != $assignment['id_gedung'] || ! $this->isBuildingEligibleForClient($room->gedung, $client)
                || $room->status_kamar !== 'tersedia' || $assignment['nomor_bed'] < 1 || $assignment['nomor_bed'] > $capacity) {
                throw ValidationException::withMessages(['id_kamar' => 'Kamar atau bed tidak sesuai jenis kelamin, kategori, dan kapasitas.']);
            }
            $bed = Bed::where('id_kamar', $room->id_kamar)->where('nomor_bed', $assignment['nomor_bed'])
                ->operasional()->lockForUpdate()->first();
            if (! $bed) {
                throw ValidationException::withMessages(['nomor_bed' => 'Bed belum terdaftar, sedang diperbaiki, atau dinonaktifkan.']);
            }
            if ($client->canChooseRoom()) {
                $chosenBuilding = $record->id_gedung ?? $record->kamar?->id_gedung;
                if ($room->id_gedung != $chosenBuilding || $room->id_tipeKamar != $record->id_tipeKamar) {
                    throw ValidationException::withMessages(['id_kamar' => 'Penempatan harus mengikuti gedung dan tipe kamar yang didaftarkan Client.']);
                }
                if (($record->tanggal_masuk && $record->tanggal_masuk->toDateString() !== $assignment['tanggal_masuk'])
                    || ($record->rencana_keluar && $record->rencana_keluar->toDateString() !== $assignment['rencana_keluar'])) {
                    throw ValidationException::withMessages(['tanggal_masuk' => 'Periode hunian harus sesuai rencana hunian yang digunakan dalam pembayaran Client.']);
                }
            }
            if (! preg_match('/\A[0-9]{11,13}\z/', (string) $assignment['kontak_penanggung_jawab'])) {
                throw ValidationException::withMessages(['kontak_penanggung_jawab' => 'Nomor WhatsApp harus terdiri dari 11-13 digit angka.']);
            }
            $busy = $this->occupiedBeds($room, $assignment['tanggal_masuk'], $assignment['rencana_keluar']);
            if ($room->unrecorded_beds || count($busy) >= $capacity || in_array((int) $assignment['nomor_bed'], $busy, true)) {
                throw ValidationException::withMessages(['nomor_bed' => 'Bed sudah terisi atau posisi bed penghuni lama belum dicatat.']);
            }
            $other = PenempatanKamar::whereHas('pendaftaranHunian', fn ($q) => $q->where('id_client', $client->id_client));
            if ($this->overlaps($other, $assignment['tanggal_masuk'], $assignment['rencana_keluar'])->exists()
                || $record->penempatanKamars()->exists()) {
                throw ValidationException::withMessages(['penempatan' => 'Client sudah mempunyai penempatan pada rentang tanggal tersebut.']);
            }
            $assignment['lokasi_kunci'] = $room->gedung->lokasi_kunci;
            $assignment['id_bed'] = $bed->id_bed;
            PenempatanKamar::create(Arr::except($assignment, ['id_gedung']) + [
                'id_pendaftaran' => $record->id_pendaftaran, 'id_admin' => $adminId, 'status_penempatan' => 'aktif',
            ]);
            $record->fill(Arr::only($assignment, self::SCHEDULE_FIELDS));
            $record->id_gedung = $room->id_gedung;
            $record->id_tipeKamar = $room->id_tipeKamar;
            $record->id_kamar = $room->id_kamar;

            // Simpan hasil verifikasi pendaftaran.
            $record->fill([
                'id_admin' => $adminId,
                'status_pendaftaran' => 'terverifikasi',
                'tanggal_verifikasi' => now(),
                'catatan_verifikasi' => null,
            ])->save();
        });
    }
}
