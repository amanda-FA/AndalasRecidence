<?php

namespace Tests\Support;

use App\Models\Kamar;
use App\Models\TarifHunian;
use App\Models\TipeKamar;
use App\Services\HousingRateService;

class HousingPriceFixture
{
    private static array $prices = [];

    public static function type(array $attributes): TipeKamar
    {
        $price = $attributes['tarif'] ?? null;
        unset($attributes['tarif']);
        $type = TipeKamar::create($attributes);
        self::$prices[$type->id_tipeKamar] = $price;

        return $type;
    }

    public static function firstType(array $attributes, array $values = []): TipeKamar
    {
        $price = $attributes['tarif'] ?? $values['tarif'] ?? null;
        unset($attributes['tarif'],$values['tarif']);
        $type = TipeKamar::firstOrCreate($attributes, $values);
        self::$prices[$type->id_tipeKamar] = $price;

        return $type;
    }

    public static function room(array $attributes): Kamar
    {
        $room = Kamar::create($attributes);
        $price = self::$prices[$room->id_tipeKamar] ?? null;
        if ($price !== null && $price > 0) {
            $unit = $room->getRelationValue('tipeKamar')->satuan_tarif ?? 'tahun';
            foreach (['mahasiswa', 'umum'] as $category) {
                TarifHunian::firstOrCreate(['id_gedung' => $room->id_gedung, 'id_tipeKamar' => $room->id_tipeKamar, 'kategori_tarif' => $category, 'satuan_tarif' => HousingRateService::UNITS[$unit]], ['nominal' => $price]);
            }
        }

        return $room;
    }
}
