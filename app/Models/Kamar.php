<?php

namespace App\Models;

use App\Services\BedInventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Kamar extends Model
{
    use HasFactory;

    protected $table = 'kamar';

    protected $primaryKey = 'id_kamar';

    public $timestamps = false;

    protected $fillable = [
        'id_gedung',
        'id_tipeKamar',
        'nomor_kamar',
        'lantai',
        'status_kamar',
    ];

    protected function casts(): array
    {
        return [
            'lantai' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Kamar $room) {
            if (($room->wasRecentlyCreated || $room->wasChanged('id_tipeKamar')) && Schema::hasTable('bed')) {
                app(BedInventoryService::class)->syncRoom($room);
                $room->unsetRelation('beds');
            }
        });
    }

    public function gedung(): BelongsTo
    {
        return $this->belongsTo(Gedung::class, 'id_gedung', 'id_gedung');
    }

    public function tipeKamar(): BelongsTo
    {
        return $this->belongsTo(TipeKamar::class, 'id_tipeKamar', 'id_tipeKamar');
    }

    public function fasilitas(): HasMany
    {
        return $this->hasMany(Fasilitas::class, 'id_kamar', 'id_kamar')->where('aktif', true);
    }

    public function penempatanKamars(): HasMany
    {
        return $this->hasMany(PenempatanKamar::class, 'id_kamar', 'id_kamar');
    }

    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class, 'id_kamar', 'id_kamar')->orderBy('nomor_bed');
    }

    public function scopeWithAvailableBeds(Builder $query): Builder
    {
        return $query->whereDoesntHave('penempatanKamars', fn (Builder $placements) => $placements->current()->whereNull('id_bed'))
            ->whereHas('beds', fn (Builder $beds) => $beds->operasional()
                ->whereDoesntHave('penempatanKamars', fn (Builder $placements) => $placements->current()));
    }

    // Accessors for UI compatibility
    public function getIdAttribute(): int
    {
        return $this->id_kamar;
    }

    public function getGedungIdAttribute(): int
    {
        return $this->id_gedung;
    }

    public function getStatusAttribute(): string
    {
        if (in_array($this->status_kamar, ['perbaikan', 'dalam_perbaikan'], true)) {
            return 'perbaikan';
        }

        if ($this->kapasitas_bed > 0 && $this->bed_terisi >= $this->kapasitas_bed) {
            return 'penuh';
        }

        return 'tersedia';
    }

    public function getKapasitasBedAttribute(): int
    {
        return $this->getRelationValue('tipeKamar')?->kapasitas ?? 4;
    }

    public function getBedTerisiAttribute(): int
    {
        return $this->penempatanKamars()->current()->count();
    }

    public function getBedTersediaAttribute(): int
    {
        return max(0, $this->kapasitas_bed - $this->bed_terisi);
    }

    public function getTarifAttribute(): float
    {
        return (float) (app(\App\Services\HousingRateService::class)->minimum($this) ?? 0);
    }

    public function getTipeKamarAttribute(): string
    {
        return $this->getRelationValue('tipeKamar')?->nama_tipe ?? 'Reguler';
    }
}
