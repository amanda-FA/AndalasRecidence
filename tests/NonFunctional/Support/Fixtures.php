<?php

namespace Tests\NonFunctional\Support;

use App\Models\{Role, Pengguna, Client, JenisClient, TipeKamar, Gedung, Kamar, PendaftaranHunian, PenempatanKamar, Pembayaran, Fasilitas};

class Fixtures
{
    public const PASSWORD = 'KnfTest2026!';
    public const ROLES = ['Client', 'Admin Layanan', 'Fasilitator', 'Teknisi', 'GO', 'Pimpinan'];

    public static function user(string $role, string $tag): Pengguna
    {
        $roleRecord = Role::firstOrCreate(['nama_role' => $role]);
        $user = Pengguna::create(['id_role' => $roleRecord->id_role, 'nama_lengkap' => 'KNF '.$role.' '.$tag,
            'username' => 'knf_'.$tag, 'email' => 'knf_'.$tag.'@example.test', 'no_hp' => '081234567890',
            'password' => self::PASSWORD, 'status_aktif' => true]);
        if ($role === 'Client') {
            $jenis = JenisClient::firstOrCreate(['jenis' => JenisClient::CATEGORIES['reguler']]);
            Client::create(['id_pengguna' => $user->id_pengguna, 'id_jenis_client' => $jenis->id_jenis_client,
                'nomor_identitas' => '0012345678901234', 'jenis_kelamin' => 'perempuan', 'alamat_asal' => 'Alamat pengujian KNF']);
        }

        return $user;
    }

    public static function housing(Pengguna $client, string $tag): array
    {
        $type = TipeKamar::create(['nama_tipe' => 'Standar', 'kapasitas' => 2, 'tarif' => 1000000, 'satuan_tarif' => 'tahun']);
        $building = Gedung::create(['nama_gedung' => 'Gedung KNF '.$tag, 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 2,
            'lokasi_pengambilan_kunci' => 'Pos KNF']);
        $building->eligibleJenisClients()->sync(JenisClient::pluck('id_jenis_client'));
        $room = Kamar::create(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar,
            'nomor_kamar' => 'KNF-'.$tag, 'lantai' => 1, 'status_kamar' => 'tersedia']);
        $registration = PendaftaranHunian::create(['id_client' => $client->client->id_client, 'id_gedung' => $building->id_gedung,
            'id_tipeKamar' => $type->id_tipeKamar, 'id_kamar' => $room->id_kamar, 'tanggal_daftar' => now(),
            'tanggal_masuk' => today()->subDay(), 'rencana_keluar' => today()->addYear(), 'status_pendaftaran' => 'terverifikasi']);
        $placement = PenempatanKamar::create(['id_pendaftaran' => $registration->id_pendaftaran, 'id_kamar' => $room->id_kamar,
            'nomor_bed' => 1, 'id_bed' => $room->beds()->first()->id_bed,
            'tanggal_masuk' => today()->subDay(), 'rencana_keluar' => today()->addYear(), 'status_penempatan' => 'aktif']);
        $facility = Fasilitas::create(['id_kamar' => $room->id_kamar, 'id_gedung' => $building->id_gedung,
            'nama_fasilitas' => 'Lampu KNF '.$tag, 'kondisi' => 'Baik', 'aktif' => true]);

        return compact('type', 'building', 'room', 'registration', 'placement', 'facility');
    }
}
