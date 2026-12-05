<section class="w-full min-w-0 bg-white rounded-2xl shadow-sm overflow-hidden" aria-labelledby="payment-history-title">
    <header class="p-6 flex flex-wrap items-center justify-between gap-4">
        <div><h2 id="payment-history-title" class="font-headline-sm text-headline-sm text-primary">Status Pembayaran Hunian</h2><p class="text-caption-sm text-on-surface-variant mt-2">Riwayat tagihan dan dokumen pembayaran masa hunian.</p></div>
        <span class="rounded-full px-3 py-2 text-caption-sm font-semibold {{ $clearance['ready'] ? 'bg-success-container text-success' : 'bg-surface-container-low text-secondary' }}">{{ $clearance['sandbox'] ? 'Pembayaran Selesai' : $clearance['label'] }}</span>
    </header>
    @if ($clearance['bills']->isNotEmpty())
    <div class="overflow-x-auto"><table class="w-full min-w-[900px] text-left">
        <thead class="bg-surface-container-low text-caption-sm text-on-surface-variant"><tr>@foreach (['Nomor Tagihan', 'Tanggal Pembayaran', 'Jumlah Tagihan', 'Jumlah Pembayaran', 'Status', 'Dokumen Pembayaran'] as $heading)<th scope="col" class="p-4 {{ $loop->last ? 'text-right' : '' }}">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody class="divide-y divide-surface-container">
        @forelse ($clearance['bills'] as $bill)
            @php $paid = app(\App\Services\PaymentClearanceService::class)->isPaid($bill); @endphp
            <tr>
                <td class="p-4 font-semibold text-primary">INV-{{ str_pad($bill->id_pembayaran, 6, '0', STR_PAD_LEFT) }}</td>
                <td class="p-4">{{ ($bill->tanggal_bayar ?? $bill->paid_at)?->format('d/m/Y') ?? '-' }}</td>
                <td class="p-4 whitespace-nowrap">Rp {{ number_format($bill->jumlah, 0, ',', '.') }}</td>
                <td class="p-4 whitespace-nowrap">Rp {{ number_format($paid ? $bill->jumlah : 0, 0, ',', '.') }}</td>
                <td class="p-4"><span class="inline-flex rounded-full px-3 py-1 text-caption-sm font-semibold {{ $paid ? 'bg-success-container text-success' : 'bg-surface-container-low text-secondary' }}">{{ $paid ? (app(\App\Services\PaymentClearanceService::class)->isOfficiallyPaid($bill) ? 'Lunas' : 'Selesai') : ucfirst(str_replace('_', ' ', $bill->status_pembayaran)) }}</span></td>
                <td class="p-4">@if ($paymentLetter)<div class="flex justify-end gap-2 whitespace-nowrap">@include('partials.document-actions', ['documentUrl' => route('payment-letter.show', $paymentRegistration), 'documentMime' => 'application/pdf', 'documentTitle' => 'Surat Keterangan Telah Membayar'])</div>@else<p class="text-right text-caption-sm text-on-surface-variant">Menunggu pelunasan seluruh tagihan</p>@endif</td>
            </tr>
        @empty<tr><td colspan="6" class="p-8 text-center text-on-surface-variant">Belum ada riwayat tagihan masa hunian.</td></tr>@endforelse
        </tbody>
    </table></div>
    @else<p class="px-6 pb-6 text-body-md text-on-surface-variant">Belum ada riwayat tagihan masa hunian.</p>@endif
</section>
