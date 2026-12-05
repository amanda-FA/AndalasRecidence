<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\JenisClient;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JenisClientSeeder extends Seeder
{
    private const LEGACY_TYPES = [
        'Mahasiswa Reguler' => JenisClient::CATEGORIES['reguler'],
        'Mahasiswa KIP-K' => JenisClient::CATEGORIES['kipk'],
        'Non-Mahasiswa / Tamu' => JenisClient::CATEGORIES['guest'],
        'Tamu / Umum' => JenisClient::CATEGORIES['guest'],
        'Mahasiswa Internasional' => JenisClient::CATEGORIES['international_private'],
        'Mahasiswa Pascasarjana' => JenisClient::CATEGORIES['international_private'],
    ];

    public function run(WorkbookSeedData $source): void
    {
        DB::transaction(function () use ($source) {
            $names = array_column($source->rows('jenis_client'), 'jenis');
            foreach (JenisClient::whereNotIn('jenis', $names)->get() as $old) {
                $name = self::LEGACY_TYPES[$old->jenis] ?? throw new \RuntimeException('Jenis client belum memiliki pemetaan: '.$old->jenis);
                $target = JenisClient::where('jenis', $name)->first();
                if ($target) {
                    Client::where('id_jenis_client', $old->id_jenis_client)->update(['id_jenis_client' => $target->id_jenis_client]);
                    $old->delete();
                } else {
                    $old->update(['jenis' => $name]);
                }
            }
            foreach ($names as $name) {
                $category = JenisClient::firstOrCreate(['jenis' => $name]);
                $source->remember('jenis_client', $name, $category->id_jenis_client);
            }
            $kip = JenisClient::where('jenis', JenisClient::CATEGORIES['kipk'])->value('id_jenis_client');
            Client::where('id_jenis_client', $kip)->update(['status_KIPK' => 1]);
            Client::where('id_jenis_client', '!=', $kip)->update(['status_KIPK' => 0]);
        });
    }
}
