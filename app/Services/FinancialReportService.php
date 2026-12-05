<?php

namespace App\Services;

use App\Models\Pembayaran;

class FinancialReportService
{
    public function report(?int $period = null, ?string $bank = null, ?string $search = null): array
    {
        $query = Pembayaran::with(['pendaftaranHunian.client.pengguna', 'pendaftaranHunian.client.jenisClient', 'pendaftaranHunian.gedung', 'pendaftaranHunian.kamar.gedung']);
        if ($period) {
            $query->whereHas('pendaftaranHunian', fn ($q) => $q->where('id_periode', $period));
        }
        if ($bank) {
            $query->where('bank', $bank);
        }
        if ($search) {
            $query->whereHas('pendaftaranHunian.client.pengguna', fn ($q) => $q->where('nama_lengkap', 'like', '%'.$search.'%'));
        }
        $bills = $query->orderByDesc('id_pembayaran')->get();
        $clearance = app(PaymentClearanceService::class);

        return ['bills' => $bills, 'total' => (float) $bills->sum('jumlah'),
            'received' => (float) $bills->filter(fn ($bill) => $clearance->isOfficiallyPaid($bill))->sum('jumlah'),
            'pending' => (float) $bills->reject(fn ($bill) => $clearance->isPaid($bill))->sum('jumlah'),
            'sandbox' => (float) $bills->filter(fn ($bill) => $clearance->isPaid($bill) && ! $clearance->isOfficiallyPaid($bill))->sum('jumlah'),
            'settled_count' => $bills->filter(fn ($bill) => $clearance->isPaid($bill))->count()];
    }
}
