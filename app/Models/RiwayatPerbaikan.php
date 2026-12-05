<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiwayatPerbaikan extends Model
{
    use HasFactory;

    protected $table = 'riwayat_perbaikan';

    protected $primaryKey = 'id_riwayat';

    public $timestamps = false;

    protected $fillable = [
        'id_laporan',
        'id_pengguna',
        'status_perbaikan',
        'catatan',
        'alasan_tertunda',
        'bukti_perbaikan',
        'waktu_perubahan',
        'otomatis',
    ];

    protected function casts(): array
    {
        return [
            'waktu_perubahan' => 'datetime',
            'otomatis' => 'boolean',
        ];
    }

    public function laporanKerusakan(): BelongsTo
    {
        return $this->belongsTo(LaporanKerusakan::class, 'id_laporan', 'id_laporan');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
