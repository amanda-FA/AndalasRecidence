<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuratPembayaran extends Model
{
    protected $table = 'surat_pembayaran';

    protected $primaryKey = 'id_surat';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'sandbox' => 'boolean', 'tanggal_terbit' => 'datetime'];
    }

    public function pendaftaranHunian()
    {
        return $this->belongsTo(PendaftaranHunian::class, 'id_pendaftaran', 'id_pendaftaran');
    }
}
