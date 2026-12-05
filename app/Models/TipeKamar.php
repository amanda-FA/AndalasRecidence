<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TipeKamar extends Model
{
    public const NAMES = ['Premium', 'Medium', 'Standar', 'Umum', 'Umum VIP'];
    use HasFactory;

    protected $table = 'tipe_kamar';
    protected $primaryKey = 'id_tipeKamar';
    public $timestamps = false;

    protected $fillable = [
        'nama_tipe',
        'kapasitas',
        'tarif',
        'deskripsi',
        'satuan_tarif',
    ];

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
            'tarif' => 'decimal:2',
        ];
    }

    public function getLabelAttribute(): string
    {
        if ($this->nama_tipe === 'Reguler') return 'Standar';
        foreach (['Umum VIP', 'Premium', 'Medium', 'Standar', 'Umum'] as $name) {
            if (stripos($this->nama_tipe, $name) === 0) return $name;
        }
        return $this->nama_tipe;
    }

    public function kamars(): HasMany
    {
        return $this->hasMany(Kamar::class, 'id_tipeKamar', 'id_tipeKamar');
    }

    public function pendaftaranHunians(): HasMany
    {
        return $this->hasMany(PendaftaranHunian::class, 'id_tipeKamar', 'id_tipeKamar');
    }

    public function tarifHunians(): HasMany
    {
        return $this->hasMany(TarifHunian::class, 'id_tipeKamar', 'id_tipeKamar');
    }
}
