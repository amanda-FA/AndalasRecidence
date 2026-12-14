<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Models\BerkasPendaftaran;
use App\Models\Gedung;
use App\Models\JenisBerkas;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\PendaftaranHunian;
use App\Models\PeriodePendaftaran;
use App\Models\TipeKamar;
use App\Services\FileStorageService;
use App\Services\HousingScheduleService;
use App\Services\RegistrationVerificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PendaftaranHunianController extends Controller
{
    private function ownedRegistration(Request $request, PendaftaranHunian $pendaftaran): void
    {
        abort_unless($pendaftaran->client?->id_pengguna === $request->user()->getAuthIdentifier(), 404);
    }

    public function document(Request $request, PendaftaranHunian $pendaftaran, BerkasPendaftaran $berkas)
    {
        $this->ownedRegistration($request, $pendaftaran);
        abort_unless($berkas->id_pendaftaran === $pendaftaran->id_pendaftaran, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($berkas->path_file), 404);

        return response()->file($disk->path($berkas->path_file), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function editDocuments(Request $request, PendaftaranHunian $pendaftaran)
    {
        $this->ownedRegistration($request, $pendaftaran);
        abort_unless($pendaftaran->status_pendaftaran === 'perlu_perbaikan', 403);

        return view('pendaftaran.documents', ['registration' => $pendaftaran->load('berkasPendaftarans.jenisBerkas'), 'types' => JenisBerkas::all()]);
    }

    public function updateDocuments(Request $request, PendaftaranHunian $pendaftaran, FileStorageService $storage)
    {
        $this->ownedRegistration($request, $pendaftaran);
        $request->validate(['berkas' => ['required', 'array', 'min:1', 'max:5'], 'berkas.*' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:10240']]);
        if (! $request->allFiles()) {
            throw ValidationException::withMessages(['berkas' => 'Unggah minimal satu dokumen perbaikan.']);
        }
        $paths = [];
        try {
            DB::transaction(function () use ($request, $pendaftaran, $storage, &$paths) {
                $record = PendaftaranHunian::whereKey($pendaftaran->id_pendaftaran)->lockForUpdate()->firstOrFail();
                abort_unless($record->status_pendaftaran === 'perlu_perbaikan', 403);
                $validTypes = JenisBerkas::pluck('id_jenis_berkas')->all();
                foreach ($request->file('berkas', []) as $typeId => $file) {
                    if (! $file) {
                        continue;
                    }
                    if (! in_array((int) $typeId, $validTypes, true)) {
                        throw ValidationException::withMessages(['berkas' => 'Jenis dokumen tidak valid.']);
                    }
                    $path = $storage->store($file, 'pendaftaran', 'local');
                    $paths[] = $path;
                    $record->berkasPendaftarans()->create(['id_jenis_berkas' => $typeId, 'path_file' => $path, 'tanggal_upload' => today()]);
                }
                $record->update(['status_pendaftaran' => app(\App\Services\PaymentClearanceService::class)->summary($record)['ready'] ? 'menunggu_verifikasi' : 'menunggu_pembayaran', 'tanggal_verifikasi' => null]);
            });
        } catch (Throwable $exception) {
            foreach ($paths as $path) {
                $storage->delete($path, 'local');
            }
            throw $exception;
        }

        return redirect()->route('penempatan.index')->with('success', 'Dokumen perbaikan dikirim untuk diperiksa kembali.');
    }

    private function bolehMemilihTipe($client): bool
    {
        return $client->canChooseRoom();
    }

    private function kategoriValid($client): bool
    {
        return $client->jenisClient !== null
            && in_array($client->jenisClient->jenis, JenisClient::CATEGORIES, true);
    }

    private function gedungDiizinkan($client): array
    {
        if (! $this->bolehMemilihTipe($client)) {
            return [];
        }

        return $client->jenisClient->eligibleGedungs()
            ->pluck('gedung.id_gedung')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function queryTipe(
        $client,
        ?string $jenisKelamin = null
    ): Builder {
        $gedungDiizinkan = $this->gedungDiizinkan($client);

        $jenisPenghuni = match ($jenisKelamin) {
            'laki-laki' => ['putra', 'campuran'],
            'perempuan' => ['putri', 'campuran'],
            default => null,
        };

        return TipeKamar::query()
            ->whereHas('kamars.gedung', function (Builder $query) use (
                $gedungDiizinkan,
                $jenisPenghuni
            ) {
                $query->whereIn('gedung.id_gedung', $gedungDiizinkan);

                if ($jenisPenghuni !== null) {
                    $query->whereIn('jenis_penghuni', $jenisPenghuni);
                }
            });
    }

    public function create(Request $request)
    {
        $client = $request->user()
            ->client()
            ->with(['pengguna', 'jenisClient'])
            ->first();

        abort_unless(
            $client,
            403,
            'Profil client belum tersedia. Hubungi Admin Layanan.'
        );

        abort_unless($this->kategoriValid($client), 403, 'Kategori Client belum valid. Hubungi Admin Layanan.');

        $hariIni = today()->toDateString();
        $wajibPeriode = $client->jenisClient->requiresRegistrationPeriod();
        $category = array_search($client->jenisClient->jenis, JenisClient::CATEGORIES, true);

        $periodeTerdaftar = PendaftaranHunian::where('id_client', $client->id_client)
            ->whereNotNull('id_periode')
            ->pluck('id_periode');

        $periodes = $wajibPeriode ? PeriodePendaftaran::forCategory($category)->where('status', 'dibuka')
            ->whereDate('tanggal_buka', '<=', $hariIni)
            ->whereDate('tanggal_tutup', '>=', $hariIni)
            ->whereNotIn('id_periode', $periodeTerdaftar)
            ->orderByDesc('tanggal_buka')
            ->get() : collect();

        $bolehMemilihTipe = $this->bolehMemilihTipe($client);

        $tipeKamars = $bolehMemilihTipe
            ? $this->queryTipe($client)
                ->with('kamars.gedung')
                ->orderBy('nama_tipe')
                ->get()
            : collect();

        // Informasi untuk menyaring dropdown ketika
        // client memilih jenis kelamin di formulir.
        $genderTipe = [];
        $gedungDiizinkan = $this->gedungDiizinkan($client);

        foreach ($tipeKamars as $tipe) {
            $gender = [];

            foreach ($tipe->kamars as $kamar) {
                $gedung = $kamar->gedung;

                if (
                    ! $gedung
                    || ! in_array(
                        (int) $gedung->id_gedung,
                        $gedungDiizinkan,
                        true
                    )
                ) {
                    continue;
                }

                $gender = array_merge(
                    $gender,
                    match ($gedung->jenis_penghuni) {
                        'putra' => ['laki-laki'],
                        'putri' => ['perempuan'],
                        'campuran' => [
                            'laki-laki',
                            'perempuan',
                        ],
                        default => [],
                    }
                );
            }

            $genderTipe[$tipe->id_tipeKamar] = array_values(
                array_unique($gender)
            );
        }

        $rateCategory = $category === 'guest' ? 'umum' : 'mahasiswa';
        $roomChoices = $bolehMemilihTipe ? Kamar::with(['gedung', 'tipeKamar.tarifHunians'])->withAvailableBeds()
            ->where('status_kamar', 'tersedia')
            ->whereHas('gedung', fn ($q) => $q->whereIn('gedung.id_gedung', $gedungDiizinkan)->when($client->jenis_kelamin, fn ($q) => $q->whereIn('jenis_penghuni', app(RegistrationVerificationService::class)->allowedBuildingTypes($client))))
            ->withCount(['penempatanKamars as occupied' => fn ($q) => $q->current()])
            ->orderBy('nomor_kamar')->get()->filter(fn ($room) => $room->occupied < ($room->getRelation('tipeKamar')?->kapasitas ?? 0))
            ->map(function ($room) use ($rateCategory) {
                $type = $room->getRelation('tipeKamar');
                $unit = $type->satuan_tarif ?? 'tahun';
                $rateUnit = ['tahun' => 'tahun_orang', 'bulan' => 'bulan_orang', 'hari' => 'hari'][$unit];
                $specificRate = $type->tarifHunians->first(fn ($rate) => $rate->id_gedung === $room->id_gedung
                    && $rate->kategori_tarif === $rateCategory && $rate->satuan_tarif === $rateUnit);

                return [
                'id' => $room->id_tipeKamar, 'building_id' => $room->id_gedung, 'building' => $room->gedung->nama_gedung,
                'type_id' => $room->id_tipeKamar, 'type' => $room->getRelation('tipeKamar')->label,
                'capacity' => $type->kapasitas, 'rate' => $specificRate?->nominal, 'unit' => $unit, 'gender' => $room->gedung->jenis_penghuni,
                'available' => $room->getRelation('tipeKamar')->kapasitas - $room->occupied,
                ];
            })->filter(fn ($choice) => $choice['rate'] !== null && $choice['rate'] > 0)->unique(fn ($choice) => $choice['building_id'].'-'.$choice['type_id'])->values() : collect();

        $jenisBerkas = JenisBerkas::orderBy('id_jenis_berkas')->get(['id_jenis_berkas', 'nama_berkas']);
        $riwayatPendaftaran = PendaftaranHunian::where('id_client', $client->id_client)
            ->with(['periode', 'gedung', 'tipeKamar', 'kamar.gedung'])->orderByDesc('id_pendaftaran')->paginate(5, ['*'], 'riwayat_page')->withQueryString();

        return view('pendaftaran.create', compact(
            'client',
            'periodes',
            'tipeKamars',
            'bolehMemilihTipe',
            'genderTipe',
            'jenisBerkas',
            'roomChoices',
            'wajibPeriode',
            'riwayatPendaftaran'
        ));
    }

    public function store(
        Request $request,
        FileStorageService $fileStorage
    ) {
        $client = $request->user()
            ->client()
            ->with('jenisClient')
            ->first();

        abort_unless(
            $client,
            403,
            'Profil client belum tersedia.'
        );

        if (! $this->kategoriValid($client)) {
            throw ValidationException::withMessages([
                'kategori' => 'Kategori Client belum valid. Hubungi Admin Layanan.',
            ]);
        }

        $bolehMemilihTipe = $this->bolehMemilihTipe($client);
        $wajibPeriode = $client->jenisClient->requiresRegistrationPeriod();

        $request->merge(['nomor_identitas' => $client->nomor_identitas]);
        $request->mergeIfMissing(['rencana_masuk' => $request->input('tanggal_masuk')]);
        $data = $request->validate([
            'id_periode' => [
                Rule::excludeIf(! $wajibPeriode),
                Rule::requiredIf($wajibPeriode),
                'integer',
                Rule::exists('periode_pendaftaran', 'id_periode'),
            ],
            'id_tipeKamar' => [
                Rule::requiredIf($bolehMemilihTipe),
                Rule::prohibitedIf(! $bolehMemilihTipe),
                'nullable',
                'integer',
                Rule::exists('tipe_kamar', 'id_tipeKamar'),
            ],
            'id_kamar' => ['prohibited'],
            'id_bed' => ['prohibited'],
            'nomor_bed' => ['prohibited'],
            'pilihan_bed' => ['prohibited'],
            'rencana_masuk' => ['nullable', 'date', 'after_or_equal:today'],
            'durasi_hari' => ['nullable', 'integer', 'min:1', 'max:365'],
            'rencana_keluar' => ['exclude'],
            'id_gedung' => [Rule::requiredIf($bolehMemilihTipe), Rule::prohibitedIf(! $bolehMemilihTipe), 'nullable', 'integer', 'exists:gedung,id_gedung'],
            'nomor_identitas' => ['required', 'string', 'max:16', 'regex:/\A[0-9]+\z/'],
            'pekerjaan' => ['nullable', 'string', 'max:100'],
            'jenis_kelamin' => [
                'required',
                Rule::in(['laki-laki', 'perempuan']),
            ],
            'alamat_asal' => ['required', 'string', 'max:2000'],
            'berkas' => ['required', 'array', 'min:1', 'max:5'],
            'id_jenis_berkas' => ['required', 'array', 'min:1', 'max:5'],
            'id_jenis_berkas.*' => ['required', 'integer', 'distinct', Rule::exists('jenis_berkas', 'id_jenis_berkas')],
            'berkas.*' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'extensions:pdf,jpg,jpeg,png',
                'max:10240',
            ],
            'persetujuan' => ['accepted'],
        ], [
            'nomor_identitas.required' => 'Lengkapi NIM / nomor identitas pada Pengaturan Profil sebelum mendaftar.',
            'nomor_identitas.max' => 'Perbaiki NIM / nomor KTP pada Pengaturan Profil agar tidak lebih dari 16 digit.',
            'nomor_identitas.regex' => 'Perbaiki NIM / nomor identitas pada Pengaturan Profil agar hanya berisi angka (0–9).',
            'id_gedung.required' => 'Pilih gedung hunian.',
            'id_tipeKamar.required' => 'Pilih tipe kamar.',
            'id_tipeKamar.prohibited' => 'Tipe kamar kategori ini ditentukan Admin Layanan.',
            'rencana_masuk.date' => 'Format perkiraan tanggal masuk tidak valid.',
            'rencana_masuk.after_or_equal' => 'Perkiraan tanggal masuk minimal hari ini.',
            'durasi_hari.integer' => 'Durasi menginap harus berupa angka bulat.',
            'durasi_hari.min' => 'Durasi menginap minimal 1 hari.',
            'durasi_hari.max' => 'Durasi menginap maksimal 365 hari.',
            'berkas.required' => 'Lampirkan minimal satu berkas persyaratan.',
            'berkas.max' => 'Maksimal lima berkas per pengajuan.',
            'berkas.*.max' => 'Ukuran setiap berkas maksimal 10 MB.',
            'id_jenis_berkas.required' => 'Pilih jenis untuk setiap berkas yang dilampirkan.',
            'id_jenis_berkas.*.required' => 'Pilih jenis berkas.',
            'id_jenis_berkas.*.exists' => 'Jenis berkas yang dipilih tidak tersedia.',
            'persetujuan.accepted' => 'Setujui pernyataan sebelum mengirim.',
        ]);

        if (array_keys($request->file('berkas', [])) !== array_keys($data['id_jenis_berkas'])) {
            throw ValidationException::withMessages([
                'id_jenis_berkas' => 'Setiap lampiran harus memiliki satu pilihan jenis berkas.',
            ]);
        }

        $requiredTypes = JenisBerkas::pluck('id_jenis_berkas');
        if ($requiredTypes->isEmpty() || $requiredTypes->diff(collect($data['id_jenis_berkas'])->map(fn ($id) => (int) $id))->isNotEmpty()) {
            throw ValidationException::withMessages(['berkas' => 'Lengkapi semua berkas: FC Kartu Keluarga, FC KTP, dan Hasil Tes Kesehatan.']);
        }

        $paths = [];

        try {
            DB::transaction(function () use (
                $client,
                $data,
                $request,
                $fileStorage,
                $bolehMemilihTipe,
                &$paths
            ) {
                $profil = $client->newQuery()
                    ->whereKey($client->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $profil->load('jenisClient');

                if (
                    ! $this->kategoriValid($profil)
                    || $profil->id_jenis_client != $client->id_jenis_client
                    || $this->bolehMemilihTipe($profil) !== $bolehMemilihTipe
                ) {
                    throw ValidationException::withMessages([
                        'kategori' => 'Kategori profil berubah. Muat ulang formulir dan periksa kembali pilihanmu.',
                    ]);
                }

                $periode = null;
                if ($profil->jenisClient->requiresRegistrationPeriod()) {
                    $periode = PeriodePendaftaran::whereKey($data['id_periode'])->lockForUpdate()->first();
                    $category = array_search($profil->jenisClient->jenis, JenisClient::CATEGORIES, true);
                    if (! $periode || ! $periode->acceptsCategory($category)
                        || $periode->status !== 'dibuka' || today()->lt($periode->tanggal_buka) || today()->gt($periode->tanggal_tutup)) {
                        throw ValidationException::withMessages(['id_periode' => 'Periode ini sedang tidak menerima pendaftaran untuk kategori Anda.']);
                    }
                    if (PendaftaranHunian::where('id_client', $profil->id_client)->where('id_periode', $periode->id_periode)->exists()) {
                        throw ValidationException::withMessages(['id_periode' => 'Kamu sudah mengajukan pendaftaran pada periode ini.']);
                    }
                    if ($category === 'kipk' && $periode->kipkRecipients()->exists() && ! $periode->isNimEligibleForKipk($profil->nomor_identitas)) {
                        throw ValidationException::withMessages(['id_periode' => 'Pendaftaran ditolak: NIM Anda tidak terdaftar pada daftar penerima KIP-K untuk periode ini.']);
                    }
                } elseif (PendaftaranHunian::where('id_client', $profil->id_client)->where(function ($query) {
                    $query->whereIn('status_pendaftaran', ['menunggu_verifikasi', 'menunggu_pembayaran', 'perlu_perbaikan'])
                        ->orWhere(fn ($q) => $q->where('status_pendaftaran', 'terverifikasi')
                            ->where(fn ($q) => $q->doesntHave('penempatanKamars')->orWhereHas('penempatanKamars', fn ($q) => $q->where('status_penempatan', 'aktif'))));
                })->exists()) {
                    throw ValidationException::withMessages(['pendaftaran' => 'Anda masih memiliki pendaftaran atau hunian aktif. Selesaikan pengajuan tersebut sebelum mendaftar kembali.']);
                }

                $profileGender = match (strtolower($profil->jenis_kelamin ?? '')) {
                    'l', 'laki-laki', 'putra' => 'laki-laki', 'p', 'perempuan', 'putri' => 'perempuan', default => null
                };
                if ($profileGender && $profileGender !== $data['jenis_kelamin']) {
                    throw ValidationException::withMessages(['jenis_kelamin' => 'Jenis kelamin harus sesuai profil Client. Perbarui melalui Pengaturan Profil jika diperlukan.']);
                }
                if ($bolehMemilihTipe) {
                    $allowedGender = $data['jenis_kelamin'] === 'laki-laki' ? ['putra', 'campuran'] : ['putri', 'campuran'];
                    $selectedBuilding = Gedung::whereKey($data['id_gedung'])->lockForUpdate()->firstOrFail();
                    $availableRooms = Kamar::with('tipeKamar')->withAvailableBeds()->where('id_gedung', $selectedBuilding->id_gedung)->where('id_tipeKamar', $data['id_tipeKamar'])->where('status_kamar', 'tersedia')->get();
                    if (! in_array((int) $selectedBuilding->id_gedung, $this->gedungDiizinkan($profil), true)
                        || ! in_array($selectedBuilding->jenis_penghuni, $allowedGender, true)
                        || ! $availableRooms->contains(fn ($room) => app(\App\Services\HousingRateService::class)->find($selectedBuilding->id_gedung, $room->id_tipeKamar, \App\Services\HousingRateService::forClient(app(\App\Services\PembayaranService::class)->getKategori($profil)), $room->getRelation('tipeKamar')->satuan_tarif)?->nominal > 0 && $room->penempatanKamars()->current()->count() < $room->getRelation('tipeKamar')->kapasitas)) {
                        throw ValidationException::withMessages(['id_tipeKamar' => 'Gedung atau tipe kamar tidak sesuai kategori, jenis kelamin, atau ketersediaan hunian.']);
                    }
                }

                $profil->update([
                    'pekerjaan' => $data['pekerjaan'] ?? $profil->pekerjaan,
                    'jenis_kelamin' => $data['jenis_kelamin'],
                    'alamat_asal' => $data['alamat_asal'],
                ]);

                $start = $data['rencana_masuk'] ?? today()->toDateString();
                $unit = $bolehMemilihTipe ? TipeKamar::findOrFail($data['id_tipeKamar'])->satuan_tarif : 'tahun';
                $days = $unit === 'hari' ? max(1, (int) ($data['durasi_hari'] ?? 1)) : 1;
                $end = app(HousingScheduleService::class)->endDate($start, $unit, $days);

                $pendaftaran = PendaftaranHunian::create([
                    'id_client' => $profil->id_client,
                    'id_periode' => $periode?->id_periode,
                    'id_tipeKamar' => $bolehMemilihTipe
                        ? $data['id_tipeKamar']
                        : null,
                    'id_gedung' => $bolehMemilihTipe ? $data['id_gedung'] : null,
                    'satuan_hunian' => $unit,
                    'rencana_masuk' => $start,
                    'rencana_keluar' => $end,
                    'id_admin' => null,
                    'tanggal_daftar' => now(),
                    'status_pendaftaran' => $bolehMemilihTipe ? 'menunggu_pembayaran' : 'menunggu_verifikasi',
                    'tanggal_verifikasi' => null,
                    'catatan_verifikasi' => null,
                ]);

                foreach ($request->file('berkas', []) as $index => $file) {
                    $path = $fileStorage->store(
                        $file,
                        'pendaftaran',
                        'local'
                    );

                    $paths[] = $path;

                    $pendaftaran->berkasPendaftarans()->create([
                        'id_jenis_berkas' => $data['id_jenis_berkas'][$index],
                        'path_file' => $path,
                        'tanggal_upload' => today(),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            foreach ($paths as $path) {
                try {
                    $fileStorage->delete($path, 'local');
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }

        return redirect()->route('pembayaran.index')
            ->with(
                'success',
                'Pendaftaran tersimpan. Lengkapi pembayaran sesuai kategori agar dapat diverifikasi Admin Layanan.'
            );
    }
}
