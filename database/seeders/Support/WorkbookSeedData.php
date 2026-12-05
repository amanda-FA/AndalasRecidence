<?php

namespace Database\Seeders\Support;

use App\Models\TipeKamar;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WorkbookSeedData
{
    private array $data = [];

    private array $ids = [];

    public static function buildingName(string $reference): string
    {
        return 'Asrama '.preg_replace('/^(?:gedung(?:\s+asrama)?|asrama)\s+/i', '', trim($reference));
    }

    public function rows(string $table): array
    {
        return $this->data[$table] ??= json_decode(
            file_get_contents(database_path('seeders/data/'.$table.'.json')),
            true, 512, JSON_THROW_ON_ERROR
        );
    }

    public function remember(string $table, string $reference, int $id): void
    {
        $this->ids[$table][$reference] = $id;
    }

    public function id(string $table, string $reference): int
    {
        if ($table === 'gedung') {
            $reference = self::buildingName($reference);
        }
        if (isset($this->ids[$table][$reference])) {
            return $this->ids[$table][$reference];
        }
        [$key, $column] = match ($table) {
            'role' => ['id_role', 'nama_role'],
            'pengguna' => ['id_pengguna', 'email'],
            'jenis_client' => ['id_jenis_client', 'jenis'],
            'gedung' => ['id_gedung', 'nama_gedung'],
            default => throw new RuntimeException('Lookup tabel tidak dikenali: '.$table),
        };
        $id = DB::table($table)->where($column, $reference)->value($key);
        if ($id === null) {
            throw new RuntimeException('Jalankan seeder prasyarat terlebih dahulu: '.$table.' / '.$reference);
        }

        return $this->ids[$table][$reference] = (int) $id;
    }

    public function roomId(string $building, string $number): int
    {
        $reference = $building.'|'.$number;
        if (! isset($this->ids['kamar'][$reference])) {
            $id = DB::table('kamar')->where('id_gedung', $this->id('gedung', $building))
                ->where('nomor_kamar', $number)->value('id_kamar');
            if ($id === null) {
                throw new RuntimeException('Kamar belum tersedia: '.$reference);
            }
            $this->remember('kamar', $reference, (int) $id);
        }

        return $this->ids['kamar'][$reference];
    }

    public function findType(array $row, array $used = []): ?TipeKamar
    {
        $buildingId = $this->id('gedung', $row['gedung_ref']);
        $base = TipeKamar::where(Arr::only($row, ['nama_tipe', 'kapasitas', 'satuan_tarif']))
            ->whereNotIn('id_tipeKamar', $used);
        $scoped = (clone $base)->where(fn ($query) => $query
            ->whereHas('kamars', fn ($rooms) => $rooms->where('id_gedung', $buildingId))
            ->orWhereHas('tarifHunians', fn ($rates) => $rates->where('id_gedung', $buildingId)))
            ->whereDoesntHave('kamars', fn ($rooms) => $rooms->where('id_gedung', '!=', $buildingId))
            ->whereDoesntHave('tarifHunians', fn ($rates) => $rates->where('id_gedung', '!=', $buildingId))
            ->orderBy('id_tipeKamar')->first();

        return $scoped ?? $base->where(Arr::only($row, ['tarif', 'deskripsi']))
            ->whereDoesntHave('kamars')->whereDoesntHave('tarifHunians')->orderBy('id_tipeKamar')->first();
    }

    public function typeId(string $reference): int
    {
        if (! isset($this->ids['tipe_kamar'][$reference])) {
            $used = array_values($this->ids['tipe_kamar'] ?? []);
            foreach ($this->rows('tipe_kamar') as $row) {
                if (isset($this->ids['tipe_kamar'][$row['konfigurasi_ref']])) {
                    continue;
                }
                $type = $this->findType($row, $used);
                if (! $type) {
                    throw new RuntimeException('Konfigurasi tipe belum tersedia: '.$row['konfigurasi_ref']);
                }
                $this->remember('tipe_kamar', $row['konfigurasi_ref'], $type->id_tipeKamar);
                $used[] = $type->id_tipeKamar;
            }
        }

        return $this->ids['tipe_kamar'][$reference] ?? throw new RuntimeException('Referensi tipe tidak dikenali: '.$reference);
    }
}
