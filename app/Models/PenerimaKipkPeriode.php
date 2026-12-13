<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenerimaKipkPeriode extends Model
{
    use HasFactory;

    protected $table = 'penerima_kipk_periode';

    protected $fillable = [
        'id_periode',
        'nim',
        'nama',
    ];

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePendaftaran::class, 'id_periode', 'id_periode');
    }
}
