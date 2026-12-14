<?php

namespace Tests\Feature;

use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\LaporanKerusakan;
use App\Models\Pengguna;
use App\Models\PenugasanPerbaikan;
use App\Models\RiwayatPerbaikan;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PimpinanPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_performance_keeps_real_work_duration_without_sla_compliance(): void
    {
        $users = [];
        foreach (['Pimpinan', 'Teknisi'] as $role) {
            $users[$role] = Pengguna::create(['id_role' => Role::create(['nama_role' => $role])->id_role,
                'nama_lengkap' => $role.' Uji', 'username' => strtolower($role), 'email' => strtolower($role).'@example.test',
                'password' => 'Password123!', 'status_aktif' => true]);
        }
        $building = Gedung::create(['nama_gedung' => 'Gedung Uji Kinerja', 'jenis_penghuni' => 'campuran', 'jumlah_lantai' => 1]);
        $facility = \Tests\Support\FacilityFixture::create(['id_gedung' => $building->id_gedung, 'nama_fasilitas' => 'Lampu Koridor', 'kondisi' => 'Baik', 'aktif' => true]);
        $report = LaporanKerusakan::create(['id_pengguna' => $users['Pimpinan']->id_pengguna, 'id_fasilitas' => $facility->id_fasilitas,
            'deskripsi' => 'Lampu koridor sudah diperbaiki.', 'tanggal_lapor' => today(), 'tanggal_selesai' => today(), 'status_perbaikan' => 'selesai']);
        PenugasanPerbaikan::create(['id_laporan' => $report->id_laporan, 'id_pengguna' => $users['Teknisi']->id_pengguna,
            'aktif' => true, 'waktu_penugasan' => today()->setTime(8, 0), 'waktu_perubahan' => today()->setTime(14, 0)]);
        RiwayatPerbaikan::create(['id_laporan' => $report->id_laporan, 'id_pengguna' => $users['Teknisi']->id_pengguna,
            'status_perbaikan' => 'selesai', 'waktu_perubahan' => today()->setTime(14, 0)]);

        $response = $this->actingAs($users['Pimpinan'])->get(route('pimpinan.kinerja-teknisi.index'))
            ->assertOk()->assertSee('6 Jam')->assertSee('Dashboard Keuangan')
            ->assertDontSee('SLA')->assertDontSee('Monitoring Kerusakan');
        $this->assertSame(1, $response->viewData('kpi')['total_diselesaikan']);
        $this->assertSame('6 Jam', $response->viewData('kpi')['rata_rata_waktu']);
        $this->assertArrayNotHasKey('rata_rata_sla', $response->viewData('kpi'));
        $detail = $this->getJson(route('pimpinan.kinerja-teknisi.show', $users['Teknisi']))->assertOk()
            ->assertJsonPath('data.selesai', 1)->assertJsonPath('data.rata_waktu', '6 Jam');
        $this->assertArrayNotHasKey('kepatuhan_sla', $detail->json('data'));
        $this->get('/pimpinan/monitoring-kerusakan')->assertNotFound();
    }
}
