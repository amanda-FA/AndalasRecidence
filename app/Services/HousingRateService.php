<?php

namespace App\Services;

use App\Models\Kamar;
use App\Models\TarifHunian;
use DomainException;

class HousingRateService
{
    public const UNITS = ['hari' => 'hari', 'bulan' => 'bulan_orang', 'tahun' => 'tahun_orang'];

    public const CATEGORIES = ['mahasiswa', 'umum'];

    public static function forClient(?string $category): ?string
    {
        return match ($category) {
            'guest' => 'umum','reguler','s1_non_maba','international_private' => 'mahasiswa',default => null
        };
    }

    public function find(?int $building, ?int $type, string $category, string $unit): ?TarifHunian
    {
        if (! $building || ! $type || ! isset(self::UNITS[$unit]) || ! in_array($category, self::CATEGORIES, true)) {
            return null;
        }

        return TarifHunian::where('id_gedung', $building)->where('id_tipeKamar', $type)->where('kategori_tarif', $category)->where('satuan_tarif', self::UNITS[$unit])->first();
    }

    public function amount(?int $building, ?int $type, string $category, string $unit): string
    {
        $rate = $this->find($building, $type, $category, $unit);
        if (! $rate) {
            throw new DomainException('Tarif resmi untuk gedung, tipe, kategori dan satuan ini belum tersedia.');
        }
        if ($rate->nominal <= 0) {
            throw new DomainException('Nominal tarif tidak valid.');
        }

        return $rate->nominal;
    }

    public function minimum(Kamar $room): ?string
    {
        $unit = $room->getRelationValue('tipeKamar')?->satuan_tarif ?? 'tahun';
        if (! isset(self::UNITS[$unit])) {
            return null;
        }
        $type = $room->getRelationValue('tipeKamar');
        if (! $type) {
            return null;
        }
        $type->loadMissing('tarifHunians');

        return $type->tarifHunians->filter(fn ($rate) => $rate->id_gedung === $room->id_gedung
            && in_array($rate->kategori_tarif, self::CATEGORIES, true)
            && $rate->satuan_tarif === self::UNITS[$unit] && $rate->nominal > 0)->min('nominal');
    }
}
