<?php

namespace Tests\Feature;

use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class PimpinanMonitoringFrontendTest extends TestCase
{
    private function defaultViewData(array $extra = []): array
    {
        return array_merge([
            'errors' => new ViewErrorBag(),
        ], $extra);
    }

    public function test_pimpinan_damage_monitoring_page_has_been_removed(): void
    {
        $this->get('/pimpinan/monitoring-kerusakan')->assertNotFound();
        $this->get('/pimpinan/monitoring-kerusakan/1')->assertNotFound();
        $this->get('/pimpinan/monitoring-kerusakan/1/foto')->assertNotFound();
        $this->get('/pimpinan/monitoring-kerusakan/1/bukti')->assertNotFound();
    }

    /**
     * Test 2: Memastikan view Kinerja Teknisi untuk Pimpinan terkompilasi dan memuat tabel kinerja serta log.
     */
    public function test_pimpinan_kinerja_teknisi_view_compiles_and_renders_kpi_and_tables(): void
    {
        $dummyTeknisiList = collect([
            [
                'id_pengguna' => 4,
                'nama_lengkap' => 'Teknisi Pemeliharaan (Budi Santoso)',
                'spesialisasi' => 'Mekanikal & Elektrikal (AC & Listrik)',
                'kontak' => '0812-3456-7804',
                'total_tiket' => 28,
                'selesai' => 25,
                'dalam_proses' => 3,
                'rata_waktu' => '14 Jam',
                'status_tugas' => 'Sedang di Lapangan',
                'status_class' => 'bg-[#fff3df] text-[#99620a]',
            ],
        ]);

        $dummyKpi = [
            'total_teknisi' => 1,
            'total_diselesaikan' => 25,
            'rata_rata_waktu' => '14 Jam',
        ];

        $dummyRiwayat = collect([
            [
                'nomor_tiket' => 'TKT-2026-0098',
                'teknisi_nama' => 'Teknisi Pemeliharaan (Budi Santoso)',
                'fasilitas' => 'Pintu Kamar & Silinder Kunci',
                'lokasi' => 'Gedung Menpera (D) - Kamar 212',
                'tanggal_selesai' => '24 Nov 2026',
                'durasi' => '22 Jam',
            ],
        ]);

        $view = $this->view('pimpinan.kinerja-teknisi', $this->defaultViewData([
            'teknisiList' => $dummyTeknisiList,
            'kpi' => $dummyKpi,
            'riwayatPekerjaan' => $dummyRiwayat,
        ]));

        $view->assertSee('Monitoring Kinerja Teknisi');
        $view->assertSee('Total Teknisi Aktif');
        $view->assertSee('Tiket Diselesaikan');
        $view->assertDontSee('SLA')->assertDontSee('kepatuhan');
        $view->assertSee('Tabel Kinerja Tim Teknisi');
        $view->assertSee('Riwayat Pekerjaan Selesai Terkini');
        $view->assertSee('Budi Santoso');
        $view->assertSee('14 Jam');
        $view->assertSee('Lihat Detail');
        $view->assertSee('modal-detail-teknisi');
    }
}
