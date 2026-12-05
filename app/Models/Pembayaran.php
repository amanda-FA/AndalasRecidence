<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pembayaran extends Model
{
    use HasFactory;

    protected $table = 'pembayaran';

    protected $primaryKey = 'id_pembayaran';

    public $timestamps = false;

    protected $fillable = [

        // Atribut pembayaran sebelumnya
        'id_pendaftaran',
        'jumlah',
        'metode_bayar',
        'bukti_bayar',
        'tanggal_bayar',
        'status_pembayaran',

        // Atribut integrasi Midtrans
        'midtrans_order_id',
        'midtrans_transaction_id',
        'midtrans_status',
        'bank',
        'bank_asal',
        'midtrans_snap_token',
        'midtrans_redirect_url',
        'va_number',
        'expired_at',
        'paid_at',

    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:2',
            'tanggal_bayar' => 'date',
            'expired_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function pendaftaranHunian(): BelongsTo
    {
        return $this->belongsTo(
            PendaftaranHunian::class,
            'id_pendaftaran',
            'id_pendaftaran'
        );
    }
}
