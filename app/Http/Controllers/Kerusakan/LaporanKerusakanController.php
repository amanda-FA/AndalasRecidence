<?php

namespace App\Http\Controllers\Kerusakan;

use App\Http\Controllers\Controller;
use App\Models\Fasilitas;
use App\Models\LaporanKerusakan;
use App\Models\PenempatanKamar;
use App\Services\RepairAssignmentService;
use App\Services\RepairTimelineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LaporanKerusakanController extends Controller
{
    public function index(Request $request): View
    {
        $placement = PenempatanKamar::forUser($request->user()->getAuthIdentifier())->current()->with('kamar.gedung')->first();
        $models = LaporanKerusakan::where('id_pengguna', $request->user()->getAuthIdentifier())
            ->with([
                'pengguna',
                'fasilitas.kamar.gedung',
                'fasilitas.gedung',
                'penugasanPerbaikans' => fn ($query) => $query->orderByDesc('id_perbaikan'),
                'penugasanPerbaikans.pengguna',
                'riwayatPerbaikans.pengguna',
            ])
            ->orderByDesc('tanggal_lapor')->orderByDesc('id_laporan')->get();
        $availableIds = $placement ? $this->availableFacilities($placement)->pluck('id_fasilitas') : collect();
        $facilities = Fasilitas::whereIn('id_fasilitas', $availableIds->merge($models->pluck('id_fasilitas'))->unique())
            ->with(['kamar.gedung', 'gedung'])->get()->mapWithKeys(function ($facility) use ($availableIds) {
                return [$facility->id_fasilitas => [
                    'nama_fasilitas' => $facility->nama_fasilitas,
                    'id_kamar' => $facility->id_kamar,
                    'id_gedung' => $facility->id_gedung,
                    'jenis_fasilitas' => $facility->id_kamar === null ? 'bersama' : 'kamar',
                    'lokasi' => $facility->kamar ? 'Kamar '.$facility->kamar->nomor_kamar.' · Lantai '.$facility->kamar->lantai : 'Fasilitas bersama',
                    'gedung' => $facility->gedung?->nama_gedung ?? $facility->kamar?->gedung?->nama_gedung ?? 'Gedung belum tercatat',
                    'available' => $availableIds->contains($facility->id_fasilitas),
                ]];
            })->all();
        $reports = $models->map(function ($report): array {
            $penugasan = $report->penugasanPerbaikans->firstWhere('aktif', true);
            $riwayats = $report->riwayatPerbaikans ?? collect();
            $technician = $penugasan?->pengguna?->nama_lengkap;
            $photo = $report->foto && $this->photoDisk($report->foto) ? route('kerusakan.photo', $report, false) : null;

            $firstWorkLog = $riwayats->first(fn ($r) => in_array(strtolower($r->status_perbaikan), ['dalam_pengerjaan', 'diproses', 'tertunda', 'selesai'], true));
            $latestLog = $riwayats->last();

            $tanggalDisposisi = $penugasan?->waktu_penugasan?->toDateString()
                ?? $riwayats->first()?->waktu_perubahan?->toDateString();
            $tanggalPengerjaan = $firstWorkLog?->waktu_perubahan?->toDateString()
                ?? $penugasan?->waktu_perubahan?->toDateString();

            $catatanTeknisi = $penugasan?->catatan ?? $latestLog?->catatan;
            $alasanTertunda = $penugasan?->alasan_tertunda ?? $latestLog?->alasan_tertunda;

            $photos = [];
            if ($photo) {
                $photos[] = [
                    'src' => $photo,
                    'label' => 'Foto laporan',
                    'title' => 'Kondisi yang dilaporkan',
                    'description' => 'Foto kondisi awal yang dilampirkan pada laporan kerusakan.',
                    'date' => $report->tanggal_lapor->toDateString(),
                    'source' => $report->pengguna?->nama_lengkap ?? 'Pelapor',
                ];
            }

            $buktiPath = $penugasan?->bukti_perbaikan
                ?? $riwayats->whereNotNull('bukti_perbaikan')->last()?->bukti_perbaikan;
            $buktiIsImage = $buktiPath && ! str_ends_with(strtolower($buktiPath), '.pdf');
            if ($buktiPath && $buktiIsImage && $this->photoDisk($buktiPath)) {
                $buktiDate = $penugasan?->waktu_perubahan?->toDateString()
                    ?? $report->tanggal_selesai?->toDateString()
                    ?? $report->tanggal_lapor->toDateString();
                $photos[] = [
                    'src' => route('kerusakan.bukti', $report, false),
                    'label' => 'Bukti perbaikan',
                    'title' => 'Dokumentasi penanganan teknisi',
                    'description' => $catatanTeknisi ?: 'Foto bukti pemeriksaan atau perbaikan fasilitas oleh teknisi.',
                    'date' => $buktiDate,
                    'source' => $technician ?? 'Teknisi Pemeliharaan',
                ];
            }

            return [
                'id_laporan' => $report->id_laporan,
                'id_pengguna' => $report->id_pengguna,
                'id_fasilitas' => $report->id_fasilitas,
                'deskripsi' => $report->deskripsi,
                'foto' => $photo,
                'tanggal_lapor' => $report->tanggal_lapor->toDateString(),
                'status_perbaikan' => $report->status_perbaikan,
                'tanggal_selesai' => $report->tanggal_selesai?->toDateString(),
                'teknisi' => $technician,
                'tanggal_disposisi' => $tanggalDisposisi,
                'tanggal_pengerjaan' => $tanggalPengerjaan,
                'catatan_teknisi' => $catatanTeknisi,
                'alasan_tertunda' => $alasanTertunda,
                'photos' => $photos,
                'stages' => app(RepairTimelineService::class)->steps($report),
            ];
        })->all();
        $statuses = [
            'menunggu_distribusi' => ['label' => 'Menunggu Distribusi', 'stage' => 2, 'warna' => 'bg-surface-container-low text-secondary'],
            'diajukan' => ['label' => 'Laporan Diajukan', 'stage' => 1, 'warna' => 'bg-surface-container-low text-secondary'],
            'ditugaskan' => ['label' => 'Pekerjaan Didistribusikan', 'stage' => 3, 'warna' => 'bg-primary-fixed text-on-primary-fixed-variant'],
            'dalam_pengerjaan' => ['label' => 'Dalam Pengerjaan', 'stage' => 4, 'warna' => 'bg-[#fff3df] text-[#99620a]'],
            'tertunda' => ['label' => 'Tertunda', 'stage' => 4, 'warna' => 'bg-error-container text-error'],
            'selesai' => ['label' => 'Selesai Diperbaiki', 'stage' => 5, 'warna' => 'bg-success-container text-success'],
        ];
        foreach ($models->pluck('status_perbaikan')->unique() as $value) {
            $statuses[$value] ??= ['label' => Str::headline($value), 'stage' => 0, 'warna' => 'bg-surface-container-low text-on-surface-variant'];
        }
        $room = $placement?->kamar;
        $currentLocation = $room ? 'Kamar '.$room->nomor_kamar.' · '.$room->gedung?->nama_gedung : null;

        return view('kerusakan.index', compact('reports', 'facilities', 'statuses', 'currentLocation') + [
            'canReport' => $placement && $availableIds->isNotEmpty(),
            'reporter' => $request->user()->nama_lengkap,
        ]);
    }

    private function availableFacilities(PenempatanKamar $placement): Builder
    {
        return Fasilitas::where('aktif', true)->where(fn (Builder $query) => $query->where('id_kamar', $placement->id_kamar)
            ->orWhere(fn (Builder $shared) => $shared->whereNull('id_kamar')->where('id_gedung', $placement->kamar->id_gedung)));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'jenis_fasilitas' => ['required', Rule::in(['kamar', 'bersama'])],
            'id_fasilitas' => ['required', 'integer', 'exists:fasilitas,id_fasilitas'],
            'deskripsi' => ['required', 'string', 'min:10', 'max:2000', function ($attribute, $value, $fail) {
                if (mb_strlen(trim($value)) < 10) {
                    $fail('Jelaskan kerusakan minimal 10 karakter.');
                }
            }],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ], [
            'jenis_fasilitas.required' => 'Pilih jenis fasilitas terlebih dahulu.',
            'jenis_fasilitas.in' => 'Pilih fasilitas kamar atau fasilitas bersama.',
            'id_fasilitas.required' => 'Pilih fasilitas yang bermasalah.',
            'id_fasilitas.exists' => 'Fasilitas yang dipilih tidak ditemukan.',
        ]);
        $photoPath = null;
        try {
            $report = DB::transaction(function () use ($request, $data, &$photoPath): LaporanKerusakan {
                $placement = PenempatanKamar::forUser($request->user()->getAuthIdentifier())->current()->lockForUpdate()->first();
                if (! $placement) {
                    throw ValidationException::withMessages(['id_fasilitas' => 'Laporan baru memerlukan penempatan kamar aktif.']);
                }
                $facility = $this->availableFacilities($placement)->whereKey($data['id_fasilitas'])->lockForUpdate()->first();
                if (! $facility) {
                    throw ValidationException::withMessages(['id_fasilitas' => 'Pilih fasilitas kamar atau fasilitas bersama di gedung tempat kamu tinggal.']);
                }
                $type = $facility->id_kamar === null ? 'bersama' : 'kamar';
                if ($type !== $data['jenis_fasilitas']) {
                    throw ValidationException::withMessages(['id_fasilitas' => 'Fasilitas yang dipilih tidak sesuai dengan jenis fasilitas.']);
                }
                if ($request->hasFile('foto')) {
                    $photoPath = $request->file('foto')->store('laporan-kerusakan', 'local');
                    if ($photoPath === false) {
                        throw ValidationException::withMessages(['foto' => 'Foto belum berhasil disimpan. Silakan kirim ulang laporan.']);
                    }
                }
                $report = LaporanKerusakan::create([
                    'id_pengguna' => $request->user()->getAuthIdentifier(),
                    'id_fasilitas' => $data['id_fasilitas'],
                    'deskripsi' => trim($data['deskripsi']),
                    'foto' => $photoPath,
                    'tanggal_lapor' => now(),
                    'status_perbaikan' => 'diajukan',
                    'tanggal_selesai' => null,
                ]);
                app(RepairAssignmentService::class)->receive($report);

                return $report;
            });
        } catch (Throwable $exception) {
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }
            throw $exception;
        }

        return redirect()->route('kerusakan.index')
            ->with('success', 'Laporan kerusakan berhasil diajukan')
            ->with('created_report_id', $report->id_laporan);
    }

    private function photoDisk(string $path): ?string
    {
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    public function photo(Request $request, LaporanKerusakan $laporan): StreamedResponse
    {
        abort_unless((int) $laporan->id_pengguna === (int) $request->user()->getAuthIdentifier(), 404);
        $disk = $laporan->foto ? $this->photoDisk($laporan->foto) : null;
        abort_unless($disk, 404);

        return $this->streamStoredFile($disk, $laporan->foto);
    }

    public function bukti(Request $request, LaporanKerusakan $laporan): StreamedResponse
    {
        abort_unless((int) $laporan->id_pengguna === (int) $request->user()->getAuthIdentifier(), 404);
        $laporan->loadMissing([
            'penugasanPerbaikans' => fn ($query) => $query->orderByDesc('id_perbaikan'),
            'riwayatPerbaikans',
        ]);

        $buktiPath = $laporan->penugasanPerbaikans->firstWhere('aktif', true)?->bukti_perbaikan
            ?? $laporan->riwayatPerbaikans->whereNotNull('bukti_perbaikan')->last()?->bukti_perbaikan;

        $disk = $buktiPath ? $this->photoDisk($buktiPath) : null;
        abort_unless($disk && $buktiPath, 404);

        return $this->streamStoredFile($disk, $buktiPath);
    }

    private function streamStoredFile(string $disk, string $path): StreamedResponse
    {
        $mimeType = Storage::disk($disk)->mimeType($path) ?: 'application/octet-stream';
        $size = Storage::disk($disk)->size($path);
        $filename = basename($path);

        return response()->stream(function () use ($disk, $path) {
            if (! app()->runningUnitTests() && ob_get_level() > 0 && ob_get_length() > 0) {
                ob_clean();
            }

            $stream = Storage::disk($disk)->readStream($path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Length' => $size,
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
