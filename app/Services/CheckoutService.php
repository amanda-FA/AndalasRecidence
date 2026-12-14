<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Kamar;
use App\Models\LaporanKerusakan;
use App\Models\PendaftaranHunian;
use App\Models\PenempatanKamar;
use App\Models\PengajuanCheckout;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function minimumCheckoutDate(?PenempatanKamar $placement): Carbon
    {
        $today = today(config('app.timezone'));
        // Unknown legacy unit retains the previous H+2 rule, without asserting
        // that the historical transaction was monthly or annual.
        return $placement?->pendaftaranHunian?->satuan_hunian === 'hari' ? $today : $today->addDays(2);
    }

    public function housingNotice(PenempatanKamar $placement): ?array
    {
        $checkout = $placement->pengajuanCheckout;
        if ($checkout) {
            $message = match (true) {
                $checkout->isApproved() => 'Verifikasi check-out selesai. Lihat hasil verifikasi dan surat yang tersedia.',
                $checkout->isRejected() => 'Pengajuan check-out ditolak. Masa hunian telah selesai; hubungi Fasilitator untuk penyelesaian administrasi.',
                $checkout->status_pengajuan === PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN => 'Masa hunian telah selesai. Administrasi check-out sedang diproses oleh Fasilitator.',
                default => 'Pengajuan check-out sedang diproses oleh GO. Bed tetap ditempati sampai pemeriksaan selesai.',
            };
            return ['message' => $message, 'action' => 'Pantau Check-out', 'overdue' => false];
        }
        if ($placement->status_penempatan !== 'aktif' || $placement->tanggal_keluar || ! $placement->batas_akhir_hunian) return null;
        $days = (int) today(config('app.timezone'))->diffInDays($placement->batas_akhir_hunian->startOfDay(), false);
        $unit = $placement->pendaftaranHunian->satuan_hunian;
        $message = match (true) {
            $days < 0 => 'Masa hunian Anda telah berakhir. Silakan segera menyelesaikan proses check-out.',
            $days === 0 => $unit === 'hari' ? 'Masa hunian Anda berakhir hari ini. Silakan mengajukan check-out.' : 'Masa hunian Anda berakhir hari ini.',
            in_array($unit, ['bulan', 'tahun'], true) && $days === 1 => 'Masa hunian Anda akan berakhir besok.',
            in_array($unit, ['bulan', 'tahun'], true) && $days === 2 => 'Masa hunian Anda akan berakhir dalam 2 hari. Silakan segera mengajukan check-out.',
            default => null,
        };
        if (! $message) return null;
        $eligible = $this->cekStatusFinansial($placement->pendaftaranHunian->client, $placement)['bebas_tunggakan'];
        return ['message' => $message, 'action' => $eligible ? 'Ajukan Check-out' : 'Lihat Persyaratan Check-out', 'overdue' => $days < 0];
    }

    public function cekStatusFinansial(Client $client, ?PenempatanKamar $penempatan = null): array
    {
        $record = $penempatan?->pendaftaranHunian ?? $client->pendaftaranHunians()->latest('id_pendaftaran')->first();
        if (! $record) {
            return ['bebas_tunggakan' => false, 'status_label' => 'Data tagihan belum tersedia', 'tunggakan_nominal' => 0, 'tagihan_pending' => collect()];
        }
        $status = app(PaymentClearanceService::class)->summary($record);

        return ['bebas_tunggakan' => $status['ready'], 'status_label' => $status['sandbox'] ? 'Pembayaran Selesai' : $status['label'],
            'tunggakan_nominal' => $status['due'], 'tagihan_pending' => $status['bills']->reject(fn ($bill) => app(PaymentClearanceService::class)->isPaid($bill))];
    }

    public function cekKelayakanCheckout(Client $client): array
    {
        $placements = PenempatanKamar::forUser($client->id_pengguna)->with(['kamar.gedung', 'pendaftaranHunian', 'pengajuanCheckout.pengecekan.pengguna'])
            ->orderByDesc('id_penempatan')->get();
        $placement = $placements->first(fn ($row) => $row->status_penempatan === 'aktif' && $row->tanggal_keluar === null) ?? $placements->first();
        $financial = $this->cekStatusFinansial($client, $placement);
        $checkout = $placement?->pengajuanCheckout;
        $active = $placement && $placement->status_penempatan === 'aktif' && ! $placement->tanggal_keluar;
        $maySubmit = $active && ! $checkout;

        $pesan = match (true) {
            $checkout?->isRejected() => 'Pengajuan check-out ditolak. Segera temui Fasilitator untuk menyelesaikan administrasi.',
            ! $active => 'Anda tidak memiliki penempatan kamar aktif.',
            ! $financial['bebas_tunggakan'] => 'Selesaikan tagihan sebelum mengajukan check-out.',
            $maySubmit => 'Pengajuan dapat dikirim untuk pemeriksaan GO.',
            default => 'Pengajuan sedang diproses.',
        };

        return ['eligible' => $maySubmit && $financial['bebas_tunggakan'], 'penempatan' => $placement, 'finansial' => $financial,
            'checkout_aktif' => $checkout, 'dapat_mengajukan' => $maySubmit,
            'pesan' => $pesan];
    }

    public function ajukanCheckout(Client $client, array $data): PengajuanCheckout
    {
        $eligibility = $this->cekKelayakanCheckout($client);
        $placement = $eligibility['penempatan'];
        if (! $placement) {
            throw ValidationException::withMessages(['checkout' => 'Hanya penghuni dengan penempatan aktif yang dapat mengajukan check-out.']);
        }
        return DB::transaction(function () use ($placement, $client, $data) {
            PendaftaranHunian::whereKey($placement->id_pendaftaran)->lockForUpdate()->firstOrFail();
            $locked = PenempatanKamar::whereKey($placement->id_penempatan)->lockForUpdate()->firstOrFail();
            if ($locked->status_penempatan !== 'aktif' || $locked->tanggal_keluar) {
                throw ValidationException::withMessages(['checkout' => 'Penempatan sudah tidak aktif.']);
            }
            if (Carbon::parse($data['tanggal_rencanaKeluar'], config('app.timezone'))->startOfDay()
                ->lt($this->minimumCheckoutDate($locked))) {
                throw ValidationException::withMessages(['tanggal_rencanaKeluar' => $locked->pendaftaranHunian->satuan_hunian === 'hari'
                    ? 'Rencana tanggal keluar minimal hari ini.' : 'Rencana tanggal keluar minimal H+2 dari hari ini.']);
            }
            $previous = PengajuanCheckout::where('id_penempatan', $locked->id_penempatan)->latest('id_pengajuan')->lockForUpdate()->first();
            if ($previous) {
                throw ValidationException::withMessages(['checkout' => 'Pengajuan check-out sudah ada dan sedang diproses.']);
            }
            if (! $this->cekStatusFinansial($client, $locked)['bebas_tunggakan']) {
                throw ValidationException::withMessages(['pembayaran' => 'Masih terdapat tagihan yang belum lunas.']);
            }

            // Satu pengajuan per penempatan; arsip pemeriksaan dan penolakan tetap disimpan.
            return PengajuanCheckout::create(['id_penempatan' => $locked->id_penempatan, 'tanggal_pengajuan' => today('Asia/Jakarta'),
                'tanggal_rencanaKeluar' => $data['tanggal_rencanaKeluar'], 'alasan' => $data['alasan'], 'catatan' => $data['catatan'] ?? null,
                'nominal_deposit' => 0, 'status_deposit' => 'tidak_ada', 'denda_kerusakan' => 0, 'status_pengajuan' => PengajuanCheckout::STATUS_DIAJUKAN]);
        }, 3);
    }

    public function completeInspection(PengajuanCheckout $checkout): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Inspection completion requires a transaction.');
        }
        $placement = $checkout->penempatanKamar;
        PendaftaranHunian::whereKey($placement->id_pendaftaran)->lockForUpdate()->firstOrFail();
        $room = Kamar::whereKey($placement->id_kamar)->lockForUpdate()->firstOrFail();
        $placement = PenempatanKamar::whereKey($placement->id_penempatan)->lockForUpdate()->firstOrFail();
        if ($placement->status_penempatan !== 'aktif' || $placement->tanggal_keluar) {
            throw ValidationException::withMessages(['checkout' => 'Penempatan sudah diakhiri.']);
        }
        $placement->update(['status_penempatan' => 'selesai', 'tanggal_keluar' => today(config('app.timezone'))]);
        $damaged = str_starts_with((string) $checkout->pengecekan()->firstOrFail()->kondisi_kamar, 'rusak')
            || LaporanKerusakan::whereHas('fasilitas', fn ($q) => $q->where('id_kamar', $room->id_kamar))
                ->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan'])->exists();
        $count = $room->penempatanKamars()->current()->count();
        $room->update(['status_kamar' => $damaged ? 'dalam_perbaikan' : ($count >= $room->kapasitas_bed ? 'penuh' : 'tersedia')]);
        $checkout->update(['status_pengajuan' => PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN]);
    }

    public function setujuiCheckout(PengajuanCheckout $checkout, ?int $idFasilitator = null): array
    {
        return DB::transaction(function () use ($checkout, $idFasilitator) {
            $placement = $checkout->penempatanKamar;
            $record = PendaftaranHunian::whereKey($placement->id_pendaftaran)->lockForUpdate()->firstOrFail();
            $room = Kamar::with('tipeKamar')->whereKey($placement->id_kamar)->lockForUpdate()->firstOrFail();
            $placement = PenempatanKamar::whereKey($placement->id_penempatan)->lockForUpdate()->firstOrFail();
            $checkout = PengajuanCheckout::whereKey($checkout->id_pengajuan)->lockForUpdate()->firstOrFail();
            if ($checkout->isApproved()) {
                return app(CheckoutLetterService::class)->issue($checkout);
            }
            if ($checkout->status_pengajuan !== PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN || $checkout->pengecekan?->status_verifikasi !== 'selesai') {
                throw ValidationException::withMessages(['checkout' => 'Pemeriksaan GO pada pengajuan ini harus selesai sebelum verifikasi akhir.']);
            }
            if ($placement->status_penempatan !== 'selesai' || ! $placement->tanggal_keluar) {
                throw ValidationException::withMessages(['checkout' => 'Pengosongan kamar harus diselesaikan GO terlebih dahulu.']);
            }
            $record->pembayarans()->lockForUpdate()->get();
            if (! app(PaymentClearanceService::class)->summary($record)['ready']) {
                throw ValidationException::withMessages(['pembayaran' => 'Seluruh tagihan harus diselesaikan sebelum check-out disetujui.']);
            }
            $checkout->update(['status_pengajuan' => PengajuanCheckout::STATUS_DISETUJUI, 'id_fasilitator' => $idFasilitator ?? auth()->id(),
                'tangal_verifikasi' => today('Asia/Jakarta'), 'alasan_penolakan' => null]);
            $damaged = str_starts_with((string) $checkout->pengecekan->kondisi_kamar, 'rusak')
                || LaporanKerusakan::whereHas('fasilitas', fn ($q) => $q->where('id_kamar', $room->id_kamar))->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan'])->exists();
            $count = PenempatanKamar::where('id_kamar', $room->id_kamar)->current()->count();
            $room->update(['status_kamar' => $damaged ? 'dalam_perbaikan' : ($count >= $room->kapasitas_bed ? 'penuh' : 'tersedia')]);
            app(PaymentClearanceService::class)->sync($record);

            return app(CheckoutLetterService::class)->issue($checkout);
        }, 3);
    }

    public function tolakCheckout(PengajuanCheckout $checkout, string $reason, ?int $idFasilitator = null): void
    {
        DB::transaction(function () use ($checkout, $reason, $idFasilitator) {
            $placement = $checkout->penempatanKamar;
            $room = Kamar::whereKey($placement->id_kamar)->lockForUpdate()->firstOrFail();
            $placement = PenempatanKamar::whereKey($placement->id_penempatan)->lockForUpdate()->firstOrFail();
            $checkout = PengajuanCheckout::whereKey($checkout->id_pengajuan)->lockForUpdate()->firstOrFail();
            if ($checkout->status_pengajuan !== PengajuanCheckout::STATUS_MENUNGGU_PERSETUJUAN || $checkout->pengecekan?->status_verifikasi !== 'selesai') {
                throw ValidationException::withMessages(['checkout' => 'Pengajuan belum siap diverifikasi atau sudah diproses.']);
            }
            $checkout->update(['status_pengajuan' => PengajuanCheckout::STATUS_DITOLAK, 'alasan_penolakan' => $reason,
                'id_fasilitator' => $idFasilitator ?? auth()->id(), 'tangal_verifikasi' => today('Asia/Jakarta')]);
            if ($placement->status_penempatan !== 'selesai' || ! $placement->tanggal_keluar) {
                throw ValidationException::withMessages(['checkout' => 'Pengosongan kamar harus diselesaikan GO terlebih dahulu.']);
            }
            $count = PenempatanKamar::where('id_kamar', $room->id_kamar)->current()->count();
            $damaged = str_starts_with((string) $checkout->pengecekan->kondisi_kamar, 'rusak')
                || LaporanKerusakan::whereHas('fasilitas', fn ($q) => $q->where('id_kamar', $room->id_kamar))->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan'])->exists();
            $room->update(['status_kamar' => $damaged ? 'dalam_perbaikan' : ($count >= $room->kapasitas_bed ? 'penuh' : 'tersedia')]);
        }, 3);
    }

    public function terbitkanSuratCheckout(PengajuanCheckout $checkout, ?int $idFasilitator = null): array
    {
        return DB::transaction(function () use ($checkout, $idFasilitator) {
            $placement = $checkout->penempatanKamar;
            $record = PendaftaranHunian::whereKey($placement->id_pendaftaran)->lockForUpdate()->firstOrFail();
            $room = Kamar::whereKey($placement->id_kamar)->lockForUpdate()->firstOrFail();
            $placement = PenempatanKamar::whereKey($placement->id_penempatan)->lockForUpdate()->firstOrFail();
            $checkout = PengajuanCheckout::whereKey($checkout->id_pengajuan)->lockForUpdate()->firstOrFail();
            if ($checkout->isApproved()) {
                return app(CheckoutLetterService::class)->issue($checkout);
            }
            if (! $checkout->isRejected() || $checkout->pengecekan?->status_verifikasi !== 'selesai') {
                throw ValidationException::withMessages(['checkout' => 'Surat hanya dapat diterbitkan untuk pengajuan ditolak yang pemeriksaan GO-nya sudah selesai.']);
            }
            $record->pembayarans()->lockForUpdate()->get();
            if (! app(PaymentClearanceService::class)->summary($record)['ready']) {
                throw ValidationException::withMessages(['pembayaran' => 'Seluruh tagihan harus diselesaikan sebelum surat check-out diterbitkan.']);
            }
            if ($placement->status_penempatan !== 'selesai' || ! $placement->tanggal_keluar) {
                throw ValidationException::withMessages(['checkout' => 'Pengosongan kamar harus diselesaikan GO terlebih dahulu.']);
            }
            $checkout->update(['status_pengajuan' => PengajuanCheckout::STATUS_DISETUJUI, 'id_fasilitator' => $idFasilitator ?? auth()->id(),
                'tangal_verifikasi' => today('Asia/Jakarta'), 'alasan_penolakan' => null]);
            app(PaymentClearanceService::class)->sync($record);

            return app(CheckoutLetterService::class)->issue($checkout);
        }, 3);
    }
}
