<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JenisFasilitas extends Model
{
    protected $table = 'jenis_fasilitas';

    protected $primaryKey = 'id_jenis_fasilitas';

    public $timestamps = false;

    protected $fillable = ['nama_fasilitas', 'lingkup', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $type) {
            $type->nama_fasilitas = Str::squish($type->nama_fasilitas);
            if (! in_array($type->lingkup, ['gedung', 'kamar', 'keduanya'], true)) {
                throw ValidationException::withMessages(['lingkup' => 'Lingkup tidak valid.']);
            }
            if ($type->exists && $type->isDirty('lingkup') && $type->lingkup !== 'keduanya'
                && $type->inventaris()->whereNotNull($type->lingkup === 'kamar' ? 'id_gedung' : 'id_kamar')->exists()) {
                throw ValidationException::withMessages(['lingkup' => 'Lingkup masih digunakan inventaris yang sudah ada.']);
            }
        });
    }

    public function scopePilihan(Builder $query, ?string $scope = null): Builder
    {
        return $query->where('aktif', true)->when($scope, fn ($q) => $q->whereIn('lingkup', [$scope, 'keduanya']));
    }

    public function inventaris(): HasMany
    {
        return $this->hasMany(Fasilitas::class, 'id_jenis_fasilitas', 'id_jenis_fasilitas');
    }
}
