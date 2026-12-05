<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenugasanPerbaikan extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $assignment) {
            $assignment->laporan_aktif_id = $assignment->aktif === false ? null : $assignment->id_laporan;
        });
    }

    protected $table = 'penugasan_perbaikan';

    protected $primaryKey = 'id_perbaikan';

    public $timestamps = false;

    protected $fillable = [
        'id_pengguna',
        'id_laporan',
        'aktif',
        'laporan_aktif_id',
        'spesialisasi',
        'wilayah_tugas',
        'nomor_identitas',
        'pekerjaan',
        'jenis_kelamin',
        'status_KIPK',
        'alamat_asal',
        'catatan',
        'alasan_tertunda',
        'bukti_perbaikan',
        'waktu_penugasan',
        'waktu_perubahan',
    ];

    protected function casts(): array
    {
        return [
            'status_KIPK' => 'boolean',
            'aktif' => 'boolean',
            'waktu_penugasan' => 'datetime',
            'waktu_perubahan' => 'datetime',
        ];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }

    public function laporanKerusakan(): BelongsTo
    {
        return $this->belongsTo(LaporanKerusakan::class, 'id_laporan', 'id_laporan');
    }
}
