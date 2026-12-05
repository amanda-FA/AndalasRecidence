<?php

namespace Tests\Feature;

use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class TeknisiLaporanKerusakanFrontendTest extends TestCase
{
    private function defaultViewData(array $extra = []): array
    {
        return array_merge([
            'errors' => new ViewErrorBag,
        ], $extra);
    }

    /**
     * Test 1: Memastikan Blade template halaman Laporan Kerusakan Teknisi terkompilasi dan memuat semua elemen UI utama.
     */
    public function test_teknisi_damage_report_view_compiles_and_renders_ui_elements(): void
    {
        $dummyReports = collect([
            [
                'id_laporan' => 101,
                'nomor_tiket' => 'TKT-2026-0101',
                'tanggal_lapor_raw' => '2026-11-26',
                'tanggal_lapor' => '26 Nov 2026',
                'waktu_lapor' => '08:15 WIB',
                'tanggal_selesai' => '—',
                'judul' => 'AC kamar bocor menetes ke meja belajar dan tidak dingin',
                'deskripsi' => 'Unit pendingin ruangan di kamar 204 mengeluarkan tetesan air cukup deras.',
                'fasilitas_nama' => 'AC Split 1 PK',
                'kategori_fasilitas' => 'Fasilitas Kamar',
                'subkomponen' => 'Pipa Talang Pembuangan Air & Filter Debu Indoor',
                'gedung_id' => 1,
                'gedung_nama' => 'Gedung Menpera (D)',
                'lantai' => 2,
                'kamar_nomor' => 'Kamar 204',
                'lokasi_lengkap' => 'Gedung Menpera (D), Lantai 2 (Kamar 204)',
                'pelapor_nama' => 'Muhammad Fadhil',
                'pelapor_identitas' => 'NIM. 2111522001',
                'pelapor_jurusan' => 'S1 Sistem Informasi',
                'pelapor_telepon' => '0812-7788-9900',
                'fasilitator_nama' => 'Rahadian Triputra (Fasilitator Pengelola)',
                'teknisi_nama' => 'Teknisi Pemeliharaan',
                'urgensi' => 'Darurat',
                'urgensi_color' => 'bg-error-container text-error border-error/20',
                'sla_jam' => 4,
                'sla_target' => 'Maks. 4 Jam (Respon Cepat)',
                'sla_deadline' => '26 Nov 2026, 12:15 WIB',
                'is_overdue' => false,
                'status_perbaikan' => 'dalam_pengerjaan',
                'status_badge' => ['label' => 'Dalam Pengerjaan', 'class' => 'bg-[#fff3df] text-[#99620a] border border-[#df9b2e]/30', 'icon' => 'build', 'step' => 3],
                'foto' => '/images/kerusakan/ac-kondisi-awal.png',
                'catatan_teknisi' => 'Sudah dilakukan pembersihan drainase.',
                'suku_cadang' => [
                    ['nama' => 'Pipa Fleksibel Drainase 5/8"', 'qty' => '1.5 Meter', 'status' => 'Tersedia di Gudang'],
                ],
                'linimasa' => [
                    ['tahap' => 'Laporan Diajukan', 'waktu' => '26 Nov 2026, 08:15', 'status' => 'done', 'keterangan' => 'Laporan diajukan.'],
                    ['tahap' => 'Disposisi & Penugasan Teknisi', 'waktu' => '26 Nov 2026, 08:30', 'status' => 'done', 'keterangan' => 'Penugasan teknisi.'],
                    ['tahap' => 'Dalam Pengerjaan', 'waktu' => '26 Nov 2026, 09:00', 'status' => 'current', 'keterangan' => 'Pengerjaan.'],
                    ['tahap' => 'Selesai & BAST', 'waktu' => 'Menunggu', 'status' => 'pending', 'keterangan' => 'Belum.'],
                ],
            ],
        ]);

        $dummyKpi = [
            'total_ditangani' => 1,
            'menunggu' => 0,
            'dalam_pengerjaan' => 1,
            'tertunda' => 0,
            'selesai' => 0,
            'butuh_tindakan_cepat' => 1,
        ];

        $dummyGedungs = collect([
            (object) ['id_gedung' => 1, 'nama_gedung' => 'Gedung Menpera (D)'],
            (object) ['id_gedung' => 2, 'nama_gedung' => 'Asrama Putra Rasuna Said'],
        ]);

        $view = $this->view('teknisi.kerusakan.index', $this->defaultViewData([
            'reports' => $dummyReports,
            'gedungs' => $dummyGedungs,
            'kpi' => $dummyKpi,
            'teknisi' => (object) ['nama_lengkap' => 'Teknisi Pemeliharaan'],
        ]));

        // Cek Judul & Header
        foreach (['Penanganan Laporan Kerusakan', 'Total Ditugaskan', 'Menunggu Pengerjaan', 'TKT-2026-0101', 'AC Split 1 PK', 'Muhammad Fadhil', 'Gedung Menpera (D)', 'Lihat Detail', 'Cetak Surat Tugas PK'] as $text) {
            $view->assertSee($text);
        }
        $view->assertSee(route('teknisi.kerusakan.show', 101), false);
        $view->assertDontSee('name="bukti_perbaikan"', false);
        $view->assertDontSee('<select name="status_perbaikan"', false);

    }

    /**
     * Test 2: Memastikan Blade template Surat Perintah Kerja (PK) terkompilasi dan memuat format resmi.
     */
    public function test_print_pk_view_compiles_with_official_format(): void
    {
        $dummyReport = [
            'id_laporan' => 101,
            'nomor_tiket' => 'TKT-2026-0101',
            'tanggal_lapor' => '26 Nov 2026',
            'waktu_lapor' => '08:15 WIB',
            'pelapor_nama' => 'Muhammad Fadhil',
            'pelapor_identitas' => 'NIM. 2111522001',
            'pelapor_telepon' => '0812-7788-9900',
            'gedung_nama' => 'Gedung Menpera (D)',
            'lantai' => 2,
            'kamar_nomor' => 'Kamar 204',
            'teknisi_nama' => 'Teknisi Pemeliharaan',
            'fasilitator_nama' => 'Rahadian Triputra (Fasilitator Pengelola)',
            'urgensi' => 'Darurat',
            'sla_target' => 'Maks. 4 Jam (Respon Cepat)',
            'fasilitas_nama' => 'AC Split 1 PK',
            'kategori_fasilitas' => 'Fasilitas Kamar',
            'subkomponen' => 'Pipa Talang Pembuangan Air & Filter Debu Indoor',
            'deskripsi' => 'Unit pendingin ruangan di kamar 204 mengeluarkan tetesan air cukup deras.',
            'catatan_teknisi' => 'Sudah dilakukan pembersihan drainase.',
            'suku_cadang' => [
                ['nama' => 'Pipa Fleksibel Drainase 5/8"', 'qty' => '1.5 Meter', 'status' => 'Tersedia di Gudang'],
            ],
        ];

        $view = $this->view('teknisi.kerusakan.print-pk', $this->defaultViewData([
            'report' => $dummyReport,
            'teknisi' => (object) ['nama_lengkap' => 'Teknisi Pemeliharaan'],
            'nomor_spk' => 'SPK/TKN/202611/0101',
        ]));

        $view->assertSee('Surat Perintah Kerja (SPK) Pemeliharaan Fasilitas');
        $view->assertSee('SPK/TKN/202611/0101');
        $view->assertSee('Universitas Andalas');
        $view->assertSee('TKT-2026-0101');
        $view->assertSee('Teknisi Pelaksana');
        $view->assertSee('Fasilitator Asrama');
        $view->assertSee('Mahasiswa / Pelapor');
    }

    /**
     * Test 3: Memastikan Blade template Ubah Status Perbaikan terkompilasi dan memuat formulir serta modal konfirmasi.
     */
    public function test_edit_status_view_compiles_with_form_and_confirmation_modal(): void
    {
        $dummyReport = [
            'id_laporan' => 101,
            'nomor_tiket' => 'TKT-2026-0101',
            'tanggal_lapor' => '26 Nov 2026',
            'urgensi' => 'Darurat',
            'fasilitas_nama' => 'AC Split 1 PK',
            'deskripsi' => 'Unit pendingin ruangan di kamar 204 mengeluarkan tetesan air.',
            'gedung_nama' => 'Gedung Menpera (D)',
            'lantai' => 2,
            'kamar_nomor' => 'Kamar 204',
            'pelapor_nama' => 'Muhammad Fadhil',
            'pelapor_telepon' => '0812-7788-9900',
            'sla_target' => 'Maks. 4 Jam (Respon Cepat)',
            'status_perbaikan' => 'dalam_pengerjaan',
            'status_badge' => ['label' => 'Dalam Pengerjaan', 'class' => 'bg-[#fff3df] text-[#99620a]'],
            'foto' => null,
            'catatan_teknisi' => 'Sudah dilakukan pembersihan awal.',
            'linimasa' => [
                ['tahap' => 'Laporan Diajukan', 'waktu' => '26 Nov 2026, 08:15', 'status' => 'done', 'keterangan' => 'Laporan diajukan.'],
                ['tahap' => 'Dalam Pengerjaan', 'waktu' => '26 Nov 2026, 09:00', 'status' => 'current', 'keterangan' => 'Pengerjaan.'],
            ],
        ];

        $view = $this->view('teknisi.kerusakan.edit-status', $this->defaultViewData([
            'report' => $dummyReport,
            'teknisi' => (object) ['nama_lengkap' => 'Teknisi Pemeliharaan'],
        ]));

        foreach (['Lanjutkan Pekerjaan', 'TKT-2026-0101', 'Penyelesaian Pekerjaan', 'Foto Bukti Penyelesaian', 'Selesaikan Pekerjaan', 'Batal', 'data-work-photo-preview'] as $text) {
            $view->assertSee($text);
        }
        $view->assertSee('name="bukti_perbaikan"', false);
        $view->assertDontSee('<select name="status_perbaikan"', false);

    }
}
