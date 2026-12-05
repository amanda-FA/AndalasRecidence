<?php

namespace Database\Seeders;

use App\Models\Client;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class ClientSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        foreach ($source->rows('client') as $row) {
            Client::updateOrCreate(['id_pengguna' => $source->id('pengguna', $row['pengguna_ref'])],
                Arr::only($row, ['nomor_identitas', 'pekerjaan', 'jenis_kelamin', 'status_KIPK', 'alamat_asal'])
                + ['id_jenis_client' => $source->id('jenis_client', $row['jenis_client_ref'])]);
        }
    }
}
