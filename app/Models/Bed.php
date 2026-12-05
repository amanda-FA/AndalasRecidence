<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class Bed extends Model
{
    public const OPERATIONAL_STATUSES = ['layak', 'perbaikan', 'nonaktif'];

    protected $table = 'bed';

    protected $primaryKey = 'id_bed';

    public $timestamps = false;

    protected $attributes = ['status_operasional' => 'layak'];

    protected $fillable = ['id_kamar', 'nomor_bed', 'status_operasional'];

    protected function casts(): array
    {
        return ['nomor_bed' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Bed $bed) {
            if ($bed->nomor_bed < 1 || ! in_array($bed->status_operasional, self::OPERATIONAL_STATUSES, true)) {
                throw ValidationException::withMessages(['bed' => 'Nomor atau status operasional bed tidak valid.']);
            }
            if ($bed->exists && $bed->isDirty(['id_kamar', 'nomor_bed']) && $bed->penempatanKamars()->exists()) {
                throw ValidationException::withMessages(['bed' => 'Identitas bed yang memiliki riwayat penempatan tidak dapat diubah.']);
            }
        });
    }

    public function kamar(): BelongsTo
    {
        return $this->belongsTo(Kamar::class, 'id_kamar', 'id_kamar');
    }

    public function penempatanKamars(): HasMany
    {
        return $this->hasMany(PenempatanKamar::class, 'id_bed', 'id_bed');
    }

    public function penempatanAktif(): HasOne
    {
        return $this->hasOne(PenempatanKamar::class, 'id_bed', 'id_bed')->current();
    }

    public function scopeOperasional(Builder $query): Builder
    {
        return $query->where('status_operasional', 'layak')
            ->whereHas('kamar.tipeKamar', fn (Builder $type) => $type->whereColumn('bed.nomor_bed', '<=', 'tipe_kamar.kapasitas'));
    }

    public function getLabelAttribute(): string
    {
        return $this->nomor_bed <= 26 ? chr(64 + $this->nomor_bed) : (string) $this->nomor_bed;
    }

    public function getStatusHunianAttribute(): string
    {
        if ($this->penempatanAktif()->exists()) {
            return 'terisi';
        }
        if ($this->kamar->penempatanKamars()->current()->whereNull('nomor_bed')->exists()) {
            return 'perlu_pendataan';
        }

        return 'kosong';
    }
}
