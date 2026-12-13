<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PeriodePendaftaran extends Model
{
    use HasFactory;

    protected $table = 'periode_pendaftaran';

    protected $primaryKey = 'id_periode';

    public $timestamps = false;

    protected $attributes = ['kategori_client' => '["kipk","reguler"]'];

    protected $fillable = [
        'nama_periode',
        'tahun_akademik',
        'tanggal_buka',
        'tanggal_tutup',
        'status',
        'kategori_client',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_buka' => 'date',
            'tanggal_tutup' => 'date',
            'kategori_client' => 'array',
        ];
    }

    public function pendaftaranHunians(): HasMany
    {
        return $this->hasMany(PendaftaranHunian::class, 'id_periode', 'id_periode');
    }

    public function kipkRecipients(): HasMany
    {
        return $this->hasMany(PenerimaKipkPeriode::class, 'id_periode', 'id_periode');
    }

    public function isNimEligibleForKipk(?string $nim): bool
    {
        $normalized = trim((string) $nim);
        if ($normalized === '') {
            return false;
        }

        return $this->kipkRecipients()->where('nim', $normalized)->exists();
    }

    public function acceptsCategory(string $category): bool
    {
        return in_array($category, $this->kategori_client ?? JenisClient::PERIOD_REQUIRED_CATEGORIES, true);
    }

    public function scopeForCategory($query, string $category)
    {
        return $query->where(fn ($q) => $q->whereNull('kategori_client')->orWhereJsonContains('kategori_client', $category));
    }

    public function scopeOpenToday($query)
    {
        $today = today()->toDateString();

        return $query->where('status', 'dibuka')
            ->whereDate('tanggal_buka', '<=', $today)
            ->whereDate('tanggal_tutup', '>=', $today);
    }

    public static function hasOpenPeriodForCategory(string $category): bool
    {
        return static::forCategory($category)->openToday()->exists();
    }

    public static function expectedMabaNimPrefix(?string $category = null): string
    {
        $period = static::query()
            ->when($category, fn ($q) => $q->forCategory($category))
            ->openToday()
            ->orderByDesc('id_periode')
            ->first();

        if ($period && preg_match('/^(\d{4})\b/', (string) $period->tahun_akademik, $matches)) {
            return substr($matches[1], -2);
        }

        $now = today('Asia/Jakarta');
        $startYear = $now->month >= 8 ? $now->year : $now->year - 1;

        return substr((string) $startYear, -2);
    }
}
