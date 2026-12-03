<?php

namespace App\Http\Controllers\GO;

use App\Http\Controllers\Controller;
use App\Http\Requests\GO\SimpanPengecekanRequest;
use App\Models\DetailPengecekan;
use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\LaporanKerusakan;
use App\Models\PengajuanCheckout;
use App\Models\Pengecekan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PengecekanKamarGOController extends Controller
{
    /**
     * Menampilkan daftar antrean pengecekan kamar untuk GO.
     */
    public function index(Request $request)
    {
        $statusFilter = $request->query('status', '');
        $gedungFilter = $request->query('gedung', 'all');
        $sort = $request->query('sort', 'terbaru');
        $search = $request->query('search');

        $gedungList = Gedung::orderBy('nama_gedung')
            ->pluck('nama_gedung', 'id_gedung');

        $query = PengajuanCheckout::with([
            'penempatanKamar.kamar.gedung',
            'penempatanKamar.pendaftaranHunian.client.pengguna',
            'pengecekan.pengguna',
        ])
            ->whereIn('status_pengajuan', [
                PengajuanCheckout::STATUS_DIAJUKAN,
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ])
            ->whereDoesntHave('pengecekan', function ($q) {
                $q->where('status_verifikasi', 'selesai');
            });

        if ($search) {
            $query->where(function ($outer) use ($search) {
                $outer->whereHas(
                    'penempatanKamar.pendaftaranHunian.client.pengguna',
                    function ($q) use ($search) {
                        $q->where('nama_lengkap', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%");
                    }
                )->orWhereHas('penempatanKamar.kamar', function ($q) use ($search) {
                    $q->where('nomor_kamar', 'like', "%{$search}%");
                });
            });
        }

        if ($gedungFilter && $gedungFilter !== 'all') {
            $query->whereHas('penempatanKamar.kamar', function ($q) use ($gedungFilter) {
                $q->where('id_gedung', $gedungFilter);
            });
        }

        if ($statusFilter === 'menunggu') {
            $query->where(
                'status_pengajuan',
                PengajuanCheckout::STATUS_DIAJUKAN
            );
        } elseif ($statusFilter === 'sedang_diperiksa') {
            $query->whereIn('status_pengajuan', [
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ]);
        }

        $query->orderBy(
            'tanggal_pengajuan',
            $sort === 'terlama' ? 'asc' : 'desc'
        )->orderBy(
            'id_pengajuan',
            $sort === 'terlama' ? 'asc' : 'desc'
        );

        $allCheckouts = $query->get();

        $stats = [
            'total' => PengajuanCheckout::whereIn('status_pengajuan', [
                PengajuanCheckout::STATUS_DIAJUKAN,
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ])->whereDoesntHave('pengecekan', function ($q) {
                $q->where('status_verifikasi', 'selesai');
            })->count(),

            'menunggu' => PengajuanCheckout::where(
                'status_pengajuan',
                PengajuanCheckout::STATUS_DIAJUKAN
            )->whereDoesntHave('pengecekan', function ($q) {
                $q->where('status_verifikasi', 'selesai');
            })->count(),

            'sedang_diperiksa' => PengajuanCheckout::whereIn('status_pengajuan', [
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ])->whereDoesntHave('pengecekan', function ($q) {
                $q->where('status_verifikasi', 'selesai');
            })->count(),

            'selesai' => Pengecekan::where('status_verifikasi', 'selesai')->count(),
        ];

        $antrean = $allCheckouts->map(function ($checkout) {
            $penempatan = $checkout->penempatanKamar;
            $kamar = $penempatan?->kamar;
            $gedung = $kamar?->gedung;
            $client = $penempatan?->pendaftaranHunian?->client;
            $pengguna = $client?->pengguna;
            $pengecekan = $checkout->pengecekan;

            $statusPengajuan = $checkout->status_pengajuan;
            $statusSlug = 'menunggu';
            $statusLabel = 'Menunggu Pengecekan';
            $statusBadge = 'bg-[#C97D1A]/10 text-[#C97D1A] border-[#C97D1A]/20';

            if (in_array($statusPengajuan, [
                PengajuanCheckout::STATUS_AUDIT_GO,
                'dalam_pengecekan',
            ], true)) {
                $statusSlug = 'sedang_diperiksa';
                $statusLabel = 'Sedang Diperiksa';
                $statusBadge = 'bg-secondary/10 text-secondary border-secondary/20';
            } elseif (in_array($statusPengajuan, [
                PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN,
                PengajuanCheckout::STATUS_DISETUJUI,
                'selesai',
            ], true)) {
                $statusSlug = 'selesai';
                $statusLabel = 'Pemeriksaan Selesai';
                $statusBadge = 'bg-success/10 text-success border-success/20';
            }

            $tglFormat = $checkout->tanggal_rencanaKeluar
                ? Carbon::parse($checkout->tanggal_rencanaKeluar)->translatedFormat('d M Y')
                : '-';

            return [
                'id_pengajuan' => $checkout->id_pengajuan,
                'no_audit' => '#CHK-' . now()->format('Y') . '-' . str_pad(
                    $checkout->id_pengajuan,
                    4,
                    '0',
                    STR_PAD_LEFT
                ),
                'nama' => $pengguna?->nama_lengkap ?? 'Mahasiswa',
                'nama_mahasiswa' => $pengguna?->nama_lengkap ?? 'Mahasiswa',
                'nim' => $client?->nomor_identitas ?? '-',
                'gedung' => $gedung?->nama_gedung ?? 'Gedung Asrama',
                'kamar' => $kamar?->nomor_kamar ?? '-',
                'bed' => $penempatan?->nomor_bed
                    ? 'Bed ' . chr(64 + $penempatan->nomor_bed)
                    : 'Bed A',
                'tanggal_checkout_formatted' => $tglFormat,
                'tanggal_rencanaKeluar' => $tglFormat,
                'status' => $statusSlug,
                'status_pengajuan' => $statusPengajuan,
                'status_label' => $statusLabel,
                'status_badge' => $statusBadge,
                'petugas' => $pengecekan?->pengguna?->nama_lengkap ?? '-',
                'kondisi_kamar' => $pengecekan?->kondisi_kamar ?? 'Belum Diperiksa',
                'status_verifikasi' => $pengecekan?->status_verifikasi ?? 'draft',
            ];
        });

        return view('go.pengecekan-kamar', compact(
            'antrean',
            'stats',
            'statusFilter',
            'gedungList',
            'gedungFilter',
            'sort'
        ));
    }

    /**
     * Memulai proses audit fisik kamar oleh GO.
     */
    public function mulai($id)
    {
        return DB::transaction(function () use ($id) {
            $checkout = PengajuanCheckout::findOrFail($id);
            $user = auth()->user();

            // Cegah pemeriksaan dimulai ulang jika sudah selesai.
            $sudahSelesai = Pengecekan::where(
                'id_pengajuan',
                $checkout->id_pengajuan
            )->where('status_verifikasi', 'selesai')->exists();

            if ($sudahSelesai) {
                return redirect()->route('go.pengecekan-kamar.index')
                    ->with('error', 'Pemeriksaan sudah selesai dan telah diteruskan ke Fasilitator.');
            }

            Pengecekan::firstOrCreate(
                ['id_pengajuan' => $checkout->id_pengajuan],
                [
                    'id_pengguna' => $user->id_pengguna,
                    'tanggal_cek' => Carbon::today('Asia/Jakarta'),
                    'kondisi_kamar' => 'dalam_pengecekan',
                    'catatan' => '',
                    'status_verifikasi' => 'draft',
                ]
            );

            $checkout->update([
                'status_pengajuan' => PengajuanCheckout::STATUS_AUDIT_GO,
            ]);

            return redirect()->route('go.pengecekan-kamar.show', $id)
                ->with('success', 'Pengecekan fisik kamar #' . $id . ' telah dimulai.');
        });
    }

    /**
     * Menampilkan formulir pengecekan fisik kamar.
     */
    public function show($id)
    {
        $checkout = PengajuanCheckout::with([
            'penempatanKamar.kamar.gedung',
            'penempatanKamar.kamar.fasilitas',
            'penempatanKamar.pendaftaranHunian.client.pengguna',
            'pengecekan.detailPengecekans.fasilitas',
        ])->findOrFail($id);

        $penempatan = $checkout->penempatanKamar;
        $kamar = $penempatan?->kamar;
        $gedung = $kamar?->gedung;
        $client = $penempatan?->pendaftaranHunian?->client;
        $pengguna = $client?->pengguna;
        $pengecekan = $checkout->pengecekan;

        // Cegah akses kembali ke form jika pemeriksaan sudah selesai.
        if ($pengecekan?->status_verifikasi === 'selesai') {
            return redirect()->route('go.pengecekan-kamar.index')
                ->with('error', 'Pemeriksaan sudah selesai. Hasilnya telah diteruskan ke Fasilitator.');
        }

        $petugas = auth()->user();

        $fasilitasKamar = $kamar?->fasilitas ?? collect();

        $nomorAudit = '#CHK-' . now()->format('Y') . '-' . str_pad(
            $checkout->id_pengajuan,
            4,
            '0',
            STR_PAD_LEFT
        );

        $gedungPrefix = strtoupper(substr(
            preg_replace('/[^A-Za-z]/', '', $gedung?->nama_gedung ?? 'ASR') ?: 'ASR',
            0,
            3
        ));

        $bedLetter = $penempatan?->nomor_bed
            ? chr(64 + $penempatan->nomor_bed)
            : 'A';

        $rfidCode = sprintf(
            'RFID-%s-%s%s',
            $gedungPrefix,
            str_pad((string) ($kamar?->nomor_kamar ?? '000'), 4, '0', STR_PAD_LEFT),
            $bedLetter
        );

        // Map checklist yang sudah tersimpan.
        $savedChecklist = [];

        $keywordMap = [
            'dinding_plafon' => ['dinding', 'plafon'],
            'pintu_handel' => ['pintu', 'handel'],
            'jendela_lantai' => ['jendela', 'keramik'],
            'tempat_tidur' => ['tempat tidur', 'dipan', 'kasur'],
            'lemari_pakaian' => ['lemari'],
            'meja_kursi' => ['meja', 'kursi'],
            'ac_split' => ['ac split', 'ac'],
            'kelistrikan' => ['kelistrikan', 'sakelar', 'lampu', 'mcb'],
            'sanitasi' => ['kamar mandi', 'sanitasi'],
        ];

        if ($pengecekan) {
            foreach ($pengecekan->detailPengecekans as $detail) {
                $haystack = strtolower(
                    ($detail->fasilitas?->nama_fasilitas ?? '') . ' ' .
                    ($detail->keterangan ?? '')
                );

                foreach ($keywordMap as $itemKey => $keywords) {
                    foreach ($keywords as $kw) {
                        if (str_contains($haystack, $kw)) {
                            if ($detail->kondisi === 'rusak') {
                                $savedChecklist[$itemKey] = str_contains($haystack, 'rusak berat')
                                    ? 'rusak_berat'
                                    : 'rusak_ringan';
                            } else {
                                $savedChecklist[$itemKey] = 'baik';
                            }

                            break 2;
                        }
                    }
                }
            }
        }

        // Ambil tiket laporan kerusakan terkait pengajuan/kamar.
        $tiketsTerkait = LaporanKerusakan::with('fasilitas')
            ->where(function ($q) use ($nomorAudit, $kamar) {
                $q->where('deskripsi', 'like', "%{$nomorAudit}%");

                if ($kamar) {
                    $q->orWhereHas('fasilitas', function ($fq) use ($kamar) {
                        $fq->where('id_kamar', $kamar->id_kamar);
                    });
                }
            })
            ->latest('id_laporan')
            ->get();

        return view('go.form-pengecekan', compact(
            'checkout',
            'penempatan',
            'kamar',
            'gedung',
            'client',
            'pengguna',
            'pengecekan',
            'petugas',
            'fasilitasKamar',
            'nomorAudit',
            'rfidCode',
            'savedChecklist',
            'tiketsTerkait'
        ));
    }

    /**
     * Menyimpan checklist sementara sebagai draf.
     */
    public function draft(SimpanPengecekanRequest $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $checkout = PengajuanCheckout::findOrFail($id);
            $user = auth()->user();

            // Pemeriksaan yang sudah selesai tidak boleh diubah.
            $sudahSelesai = Pengecekan::where(
                'id_pengajuan',
                $checkout->id_pengajuan
            )->where('status_verifikasi', 'selesai')->exists();

            if ($sudahSelesai) {
                return redirect()->route('go.pengecekan-kamar.index')
                    ->with('error', 'Pemeriksaan sudah selesai dan tidak dapat diubah kembali.');
            }

            $pengecekan = Pengecekan::firstOrCreate(
                ['id_pengajuan' => $checkout->id_pengajuan],
                [
                    'id_pengguna' => $user->id_pengguna,
                    'tanggal_cek' => Carbon::today('Asia/Jakarta'),
                    'kondisi_kamar' => 'dalam_pengecekan',
                    'catatan' => '',
                    'status_verifikasi' => 'draft',
                ]
            );

            $this->simpanFotoLapangan($request, $checkout->id_pengajuan);

            $pengecekan->update([
                'id_pengguna' => $user->id_pengguna,
                'tanggal_cek' => Carbon::today('Asia/Jakarta'),
                'kondisi_kamar' => $request->kondisi_kamar ?: 'dalam_pengecekan',
                'catatan' => $request->catatan ?? '',
                'rfid_valid' => $request->input('rfid_valid'),
                'kunci_fisik' => $request->input('kunci_fisik'),
                'status_verifikasi' => 'draft',
            ]);

            $this->simpanDetailChecklist(
                $pengecekan,
                $checkout,
                $request->all()
            );

            $checkout->update([
                'status_pengajuan' => PengajuanCheckout::STATUS_AUDIT_GO,
            ]);

            return redirect()->route('go.pengecekan-kamar.index')
                ->with('success', 'Draf hasil pengecekan kamar berhasil disimpan. Anda dapat melanjutkannya kapan saja.');
        });
    }

    /**
     * Menyelesaikan pengecekan dan meneruskan hasilnya ke Fasilitator.
     */
    public function selesai(SimpanPengecekanRequest $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $checkout = PengajuanCheckout::with('penempatanKamar.kamar')
                ->findOrFail($id);

            $user = auth()->user();

            // Cegah penyelesaian ulang terhadap pemeriksaan yang sudah selesai.
            $sudahSelesai = Pengecekan::where(
                'id_pengajuan',
                $checkout->id_pengajuan
            )->where('status_verifikasi', 'selesai')->exists();

            if ($sudahSelesai) {
                return redirect()->route('go.pengecekan-kamar.index')
                    ->with('error', 'Pemeriksaan sudah selesai dan telah diteruskan ke Fasilitator.');
            }

            $pengecekan = Pengecekan::firstOrCreate(
                ['id_pengajuan' => $checkout->id_pengajuan],
                [
                    'id_pengguna' => $user->id_pengguna,
                    'tanggal_cek' => Carbon::today('Asia/Jakarta'),
                    'kondisi_kamar' => 'baik',
                    'catatan' => '',
                    'status_verifikasi' => 'draft',
                ]
            );

            $this->simpanFotoLapangan($request, $checkout->id_pengajuan);

            $hasilKondisi = $this->simpanDetailChecklist(
                $pengecekan,
                $checkout,
                $request->all()
            );

            $kondisiAkhir = $request->kondisi_kamar ?: $hasilKondisi;

            $catatanFinal = trim((string) ($request->catatan ?? ''));

            if (
                $request->input('rfid_valid') === 'kendala' &&
                !str_contains(strtolower($catatanFinal), 'rfid bermasalah')
            ) {
                $catatanFinal = trim($catatanFinal . ' [RFID Bermasalah]');
            }

            if (
                in_array($request->input('kunci_fisik'), ['sebagian', 'hilang'], true) &&
                !str_contains(strtolower($catatanFinal), 'kunci belum')
            ) {
                $catatanFinal = trim($catatanFinal . ' [Kunci Belum Lengkap]');
            }

            $pengecekan->update([
                'id_pengguna' => $user->id_pengguna,
                'tanggal_cek' => Carbon::today('Asia/Jakarta'),
                'kondisi_kamar' => $kondisiAkhir,
                'catatan' => $catatanFinal,
                'rfid_valid' => $request->input('rfid_valid'),
                'kunci_fisik' => $request->input('kunci_fisik'),
                'status_verifikasi' => 'selesai',
            ]);

            // Hasil pemeriksaan diteruskan kepada Fasilitator.
            $checkout->update([
                'status_pengajuan' => PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN,
            ]);

            return redirect()->route('go.pengecekan-kamar.index')
                ->with('success', 'Pemeriksaan kamar berhasil diselesaikan, dipindahkan ke Riwayat Pengecekan, dan diteruskan ke Fasilitator.');
        });
    }

    /**
     * Menyimpan foto dokumentasi.
     * Foto lama pada kategori yang sama diganti jika ada foto baru.
     * Foto kategori lain tetap dipertahankan.
     */
    private function simpanFotoLapangan(Request $request, int $idPengajuan): void
    {
        if (!$request->hasFile('foto_lapangan')) {
            return;
        }

        $disk = Storage::disk('public');
        $directory = "pengecekan/{$idPengajuan}";

        foreach ($request->file('foto_lapangan') as $slot => $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }

            $ext = $file->getClientOriginalExtension() ?: 'jpg';

            $filename = $slot . '_' . time() . '_' . uniqid() . '.' . $ext;

            // Simpan foto baru terlebih dahulu.
            $pathBaru = $disk->putFileAs(
                $directory,
                $file,
                $filename
            );

            if (!$pathBaru) {
                continue;
            }

            // Cari foto lama hanya pada kategori yang sama.
            $fotoLama = collect($disk->files($directory))
                ->filter(function ($path) use ($slot, $pathBaru) {
                    if ($path === $pathBaru) {
                        return false;
                    }

                    $namaFile = pathinfo($path, PATHINFO_FILENAME);

                    return str_starts_with($namaFile, $slot . '_');
                })
                ->values()
                ->all();

            // Hapus foto lama setelah foto baru berhasil disimpan.
            if (!empty($fotoLama)) {
                $disk->delete($fotoLama);
            }
        }
    }

    /**
     * Menyimpan butir checklist ke tabel detail_pengecekan.
     */
    private function simpanDetailChecklist(
        Pengecekan $pengecekan,
        PengajuanCheckout $checkout,
        array $data
    ): string {
        $kamar = $checkout->penempatanKamar?->kamar;
        $gedung = $kamar?->gedung;

        $items = array_merge(
            $data['checklist_a'] ?? [],
            $data['checklist_b'] ?? [],
            $data['checklist_c'] ?? []
        );

        $checklistMeta = [
            'dinding_plafon' => [
                'nama' => 'Dinding, Cat, & Plafon Kamar',
                'default_cat' => 'Dinding',
            ],
            'pintu_handel' => [
                'nama' => 'Pintu Utama, Kunci, & Handel',
                'default_cat' => 'Pintu',
            ],
            'jendela_lantai' => [
                'nama' => 'Jendela Kaca & Ubin Keramik',
                'default_cat' => 'Jendela',
            ],
            'tempat_tidur' => [
                'nama' => 'Tempat Tidur & Kasur Spring Bed',
                'default_cat' => 'Dipan',
            ],
            'lemari_pakaian' => [
                'nama' => 'Lemari Pakaian 2 Pintu & Kunci Loker',
                'default_cat' => 'Lemari',
            ],
            'meja_kursi' => [
                'nama' => 'Meja Belajar & Kursi',
                'default_cat' => 'Meja Belajar',
            ],
            'ac_split' => [
                'nama' => 'Unit AC Split & Remote AC',
                'default_cat' => 'AC',
            ],
            'kelistrikan' => [
                'nama' => 'Sakelar Lampu / Stop Kontak / MCB',
                'default_cat' => 'Kelistrikan',
            ],
            'sanitasi' => [
                'nama' => 'Instalasi Kamar Mandi Dalam',
                'default_cat' => 'Kamar Mandi Dalam',
            ],
        ];

        $adaRusakBerat = false;
        $adaRusakRingan = false;

        foreach ($items as $itemKey => $kondisiValue) {
            $meta = $checklistMeta[$itemKey] ?? [
                'nama' => ucfirst(str_replace('_', ' ', $itemKey)),
                'default_cat' => 'Fasilitas',
            ];

            if ($kondisiValue === 'rusak_berat') {
                $adaRusakBerat = true;
            } elseif (in_array($kondisiValue, ['rusak_ringan', 'rusak'], true)) {
                $adaRusakRingan = true;
            }

            // Cari fasilitas terkait di gedung/kamar.
            $fasilitas = Fasilitas::where(function ($q) use ($kamar, $meta) {
                if ($kamar) {
                    $q->where('id_kamar', $kamar->id_kamar)
                        ->where('nama_fasilitas', 'like', "%{$meta['default_cat']}%");
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->orWhere(function ($q) use ($gedung, $meta) {
                if ($gedung) {
                    $q->where('id_gedung', $gedung->id_gedung)
                        ->where('nama_fasilitas', 'like', "%{$meta['default_cat']}%");
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->first();

            // Jika belum ada di master fasilitas, buat entri fasilitas kamar.
            if (!$fasilitas) {
                $fasilitas = Fasilitas::create([
                    'id_gedung' => $gedung?->id_gedung ?? 1,
                    'id_kamar' => $kamar?->id_kamar,
                    'nama_fasilitas' => $meta['nama'],
                    'kondisi' => $kondisiValue === 'baik' ? 'Baik' : 'Rusak',
                    'aktif' => 1,
                ]);
            }

            $kondisiEnum = in_array(
                $kondisiValue,
                ['rusak_ringan', 'rusak_berat', 'rusak'],
                true
            ) ? 'rusak' : 'baik';

            $keterangan = $kondisiValue === 'baik'
                ? 'Kondisi fisik ' . $meta['nama'] . ' terawat baik dan berfungsi normal.'
                : 'Ditemukan indikasi kendala fisik / kerusakan (' .
                    str_replace('_', ' ', $kondisiValue) .
                    ') pada ' . $meta['nama'] . '.';

            DetailPengecekan::updateOrCreate(
                [
                    'id_pengecekan' => $pengecekan->id_pengecekan,
                    'id_fasilitas' => $fasilitas->id_fasilitas,
                ],
                [
                    'kondisi' => $kondisiEnum,
                    'keterangan' => $keterangan,
                ]
            );
        }

        if ($adaRusakBerat) {
            return 'rusak_berat';
        }

        if ($adaRusakRingan) {
            return 'rusak_ringan';
        }

        return 'baik';
    }
}
