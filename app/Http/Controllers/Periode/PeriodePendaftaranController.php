<?php

namespace App\Http\Controllers\Periode;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrationPeriodRequest;
use App\Models\PenerimaKipkPeriode;
use App\Models\PeriodePendaftaran;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PeriodePendaftaranController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tahun' => ['nullable', 'string', 'max:20'],
            'akses' => [
                'nullable',
                Rule::in(['dibuka', 'terjadwal', 'ditutup', 'berakhir']),
            ],
        ]);

        $hariIni = today()->toDateString();

        // Ringkasan seluruh periode, tidak mengikuti filter tabel.
        $semuaPeriode = PeriodePendaftaran::withCount('pendaftaranHunians')
            ->get();

        $ringkasan = [
            'total' => $semuaPeriode->count(),
            'aktif' => $semuaPeriode->filter(function ($periode) {
                return $periode->status === 'dibuka'
                    && today()->gte($periode->tanggal_buka)
                    && today()->lte($periode->tanggal_tutup);
            })->count(),
            'pendaftar' => $semuaPeriode->sum('pendaftaran_hunians_count'),
        ];

        $tahunList = PeriodePendaftaran::select('tahun_akademik')
            ->distinct()
            ->orderByDesc('tahun_akademik')
            ->pluck('tahun_akademik');

        $query = PeriodePendaftaran::withCount('pendaftaranHunians');

        if (filled($filter['q'] ?? null)) {
            $query->where('nama_periode', 'like', '%'.$filter['q'].'%');
        }

        if (! empty($filter['tahun'])) {
            $query->where('tahun_akademik', $filter['tahun']);
        }

        switch ($filter['akses'] ?? '') {
            case 'dibuka':
                $query->where('status', 'dibuka')
                    ->whereDate('tanggal_buka', '<=', $hariIni)
                    ->whereDate('tanggal_tutup', '>=', $hariIni);
                break;

            case 'terjadwal':
                $query->where('status', 'dibuka')
                    ->whereDate('tanggal_buka', '>', $hariIni);
                break;

            case 'ditutup':
                $query->where('status', 'ditutup');
                break;

            case 'berakhir':
                $query->where('status', 'dibuka')
                    ->whereDate('tanggal_tutup', '<', $hariIni);
                break;
        }

        $periodes = $query->orderByDesc('tanggal_buka')
            ->orderByDesc('id_periode')
            ->paginate(10)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('periode._table', compact('periodes'))->render(),
                'summary' => $ringkasan,
                'years' => $tahunList,
            ]);
        }

        return view('periode.index', compact(
            'periodes',
            'ringkasan',
            'tahunList'
        ));
    }

    public function sampleKipk()
    {
        return response()->download(resource_path('samples/daftar_nim_kipk_dummy.csv'), 'daftar_nim_kipk_dummy.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(RegistrationPeriodRequest $request)
    {
        DB::transaction(function () use ($request) {
            $periode = PeriodePendaftaran::create(Arr::except($request->validated(), ['dokumen_kipk']));
            $this->syncKipkRecipients($periode, $request->file('dokumen_kipk'));
        });

        return $this->saved($request, 'Periode pendaftaran berhasil ditambahkan.', 201);
    }

    public function update(RegistrationPeriodRequest $request, PeriodePendaftaran $periode)
    {
        DB::transaction(function () use ($request, $periode) {
            $record = PeriodePendaftaran::whereKey($periode->getKey())->lockForUpdate()->firstOrFail();
            $record->update(Arr::except($request->validated(), ['dokumen_kipk']));
            $this->syncKipkRecipients($record, $request->file('dokumen_kipk'));
        });

        return $this->saved($request, 'Periode pendaftaran berhasil diperbarui.');
    }

    private function syncKipkRecipients(PeriodePendaftaran $periode, ?UploadedFile $file): void
    {
        if (! $file) {
            return;
        }

        $handle = fopen($file->getRealPath(), 'rb');
        if (! $handle) {
            throw ValidationException::withMessages(['dokumen_kipk' => 'File daftar NIM KIP-K tidak dapat dibaca.']);
        }

        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = ($firstLine !== false && substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

        $rows = [];
        $now = now();
        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (! $cols || count($cols) < 2) {
                continue;
            }
            $nim = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $cols[0]));
            $nama = trim((string) ($cols[1] ?? ''));
            if ($nim === '' || strcasecmp($nim, 'nim') === 0) {
                continue;
            }
            $rows[$nim] = [
                'id_periode' => $periode->id_periode,
                'nim' => $nim,
                'nama' => $nama !== '' ? mb_substr($nama, 0, 150) : 'Mahasiswa KIP-K',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        fclose($handle);

        if (empty($rows)) {
            throw ValidationException::withMessages(['dokumen_kipk' => 'File CSV tidak berisi data NIM dan Nama yang valid.']);
        }

        PenerimaKipkPeriode::where('id_periode', $periode->id_periode)->delete();
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            PenerimaKipkPeriode::insert($chunk);
        }
    }

    private function saved(Request $request, string $message, int $status = 200)
    {
        return $request->expectsJson() ? response()->json(['message' => $message], $status)
            : redirect()->route('periode.index')->with('success', $message);
    }

    public function updateStatus(
        Request $request,
        PeriodePendaftaran $periode
    ) {
        $data = $request->validate([
            'status' => ['required', Rule::in(['dibuka', 'ditutup'])],
        ]);

        $periode->update($data);

        return redirect()->route('periode.index')
            ->with('success', 'Status periode berhasil diperbarui.');
    }

    public function destroy(Request $request, PeriodePendaftaran $periode)
    {
        $pesanError = DB::transaction(
            function () use ($periode) {
                $data = PeriodePendaftaran::whereKey($periode->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($data->status !== 'ditutup') {
                    return 'Tutup periode terlebih dahulu sebelum menghapusnya.';
                }

                if ($data->pendaftaranHunians()->exists()) {
                    return 'Periode tidak dapat dihapus karena sudah memiliki pendaftar.';
                }

                $data->delete();

                return null;
            }
        );

        if ($pesanError !== null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $pesanError], 422);
            }

            return redirect()->route('periode.index')
                ->with('error', $pesanError);
        }

        return $this->saved($request, 'Periode berhasil dihapus.');
    }
}
