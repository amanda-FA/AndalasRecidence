<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Fasilitas extends Model
{
    use HasFactory;

    protected $table = 'fasilitas';

    protected $primaryKey = 'id_fasilitas';

    public $timestamps = false;

    protected $with = ['jenisFasilitas'];

    protected $appends = ['nama_fasilitas'];

    protected $fillable = ['id_jenis_fasilitas', 'id_gedung', 'id_kamar', 'kondisi', 'aktif', 'label_unit'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $facility) {
            if (($facility->id_gedung !== null) === ($facility->id_kamar !== null)) {
                throw ValidationException::withMessages(['fasilitas' => 'Inventaris harus memiliki tepat satu lokasi.']);
            }
            $kind = JenisFasilitas::findOrFail($facility->id_jenis_fasilitas);
            $scope = $facility->id_kamar !== null ? 'kamar' : 'gedung';
            if (! in_array($kind->lingkup, [$scope, 'keduanya'], true)) {
                throw ValidationException::withMessages(['fasilitas' => 'Jenis fasilitas tidak sesuai lokasi.']);
            }
            if ((! $facility->exists || $facility->isDirty('id_jenis_fasilitas')) && ! $kind->aktif) {
                throw ValidationException::withMessages(['fasilitas' => 'Jenis fasilitas sudah nonaktif.']);
            }
        });
    }

    public function getNamaFasilitasAttribute(): string
    {
        return $this->label_unit ?: ($this->jenisFasilitas?->nama_fasilitas ?? 'Fasilitas');
    }

    public function jenisFasilitas(): BelongsTo
    {
        return $this->belongsTo(JenisFasilitas::class, 'id_jenis_fasilitas', 'id_jenis_fasilitas');
    }

    public function gedung(): BelongsTo
    {
        return $this->belongsTo(Gedung::class, 'id_gedung', 'id_gedung');
    }

    public function kamar(): BelongsTo
    {
        return $this->belongsTo(Kamar::class, 'id_kamar', 'id_kamar');
    }

    public function laporanKerusakans(): HasMany
    {
        return $this->hasMany(LaporanKerusakan::class, 'id_fasilitas', 'id_fasilitas');
    }

    public function detailPengecekans(): HasMany
    {
        return $this->hasMany(DetailPengecekan::class, 'id_fasilitas', 'id_fasilitas');
    }
}
