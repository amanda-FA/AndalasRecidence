<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gedung extends Model
{
    use HasFactory;

    protected $table = 'gedung';
    protected $primaryKey = 'id_gedung';
    public $timestamps = false;

    protected $fillable = [
        'nama_gedung',
        'jenis_penghuni',
        'jumlah_lantai',
        'keterangan',
        'foto',
        'latitude', 'longitude', 'jumlah_kamar', 'lokasi_pengambilan_kunci',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_lantai' => 'integer',
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'jumlah_kamar' => 'integer',
        ];
    }

    public function kamars(): HasMany
    {
        return $this->hasMany(Kamar::class, 'id_gedung', 'id_gedung');
    }

    public function fasilitas(): HasMany
    {
        return $this->hasMany(Fasilitas::class, 'id_gedung', 'id_gedung')->whereNull('id_kamar')->where('aktif', true);
    }

    public function eligibleJenisClients(): BelongsToMany
    {
        return $this->belongsToMany(JenisClient::class, 'gedung_jenis_client', 'id_gedung', 'id_jenis_client');
    }

    public function isEligibleFor(?JenisClient $jenisClient): bool
    {
        if (! $jenisClient) {
            return false;
        }

        return $this->eligibleJenisClients->contains('id_jenis_client', $jenisClient->id_jenis_client);
    }

    public function getFotoUrlAttribute(): ?string
    {
        return $this->foto ? asset('storage/'.$this->foto) : null;
    }

    // Accessors for UI compatibility
    public function getIdAttribute(): int
    {
        return $this->id_gedung;
    }

    public function getNamaAttribute(): string
    {
        return $this->nama_gedung ?? '';
    }

    public function getPeruntukanAttribute(): string
    {
        return $this->jenis_penghuni ?? 'putra';
    }

    public function getStatusAttribute(): string
    {
        return 'aktif';
    }

    public function getKlasterWilayahAttribute(): string
    {
        return 'Kampus Limau Manis';
    }

    public function getDeskripsiAttribute(): ?string
    {
        return $this->keterangan;
    }

    public function getPeruntukanLabelAttribute(): string
    {
        return match ($this->jenis_penghuni) {
            'putra' => 'Khusus Putra',
            'putri' => 'Khusus Putri',
            'campuran', 'tamu' => 'Campuran',
            default => ucfirst($this->jenis_penghuni ?? 'Reguler'),
        };
    }

    public function getMapsUrlAttribute(): ?string
    {
        return $this->latitude !== null && $this->longitude !== null
            ? 'https://www.google.com/maps?q='.rawurlencode($this->latitude.','.$this->longitude) : null;
    }

    public function getMapsEmbedUrlAttribute(): ?string
    {
        return $this->maps_url ? $this->maps_url.'&output=embed' : null;
    }

    public function getLokasiKunciAttribute(): string
    {
        return $this->lokasi_pengambilan_kunci ?: 'Pos pengambilan kunci '.$this->nama_gedung;
    }
}
