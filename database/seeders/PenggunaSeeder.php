<?php

namespace Database\Seeders;

use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PenggunaSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        foreach ($source->rows('pengguna') as $row) {
            $attributes = Arr::only($row, ['nama_lengkap', 'email', 'no_hp', 'username', 'status_aktif']);
            $attributes['id_role'] = $source->id('role', $row['role_ref']);
            $id = DB::table('pengguna')->where('email', $row['email'])->value('id_pengguna');
            if ($id === null) {
                $id = DB::table('pengguna')->insertGetId($attributes + ['password' => $row['password_hash']], 'id_pengguna');
            } else {
                // Pengisian data awal tidak mengatur ulang kata sandi akun yang sudah ada.
                DB::table('pengguna')->where('id_pengguna', $id)->update($attributes);
            }
            $source->remember('pengguna', $row['email'], (int) $id);
        }
    }
}
