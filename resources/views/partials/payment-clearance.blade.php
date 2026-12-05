@php $showAmounts = $showAmounts ?? false; @endphp
<section class="rounded-2xl bg-white border border-outline-variant/20 p-6 space-y-4">
    <h2 class="font-title-md text-title-md text-primary">Status Pembayaran Hunian</h2>
    <p class="font-semibold {{ $clearance['ready'] ? 'text-success' : 'text-error' }}">{{ $clearance['sandbox'] ? 'Pembayaran Selesai' : $clearance['label'] }}</p>
    @if ($showAmounts)<dl class="grid sm:grid-cols-2 gap-4"><div><dt class="text-caption-sm text-on-surface-variant">Total Seluruh Tagihan</dt><dd>Rp {{ number_format($clearance['total'], 0, ',', '.') }}</dd></div><div><dt class="text-caption-sm text-on-surface-variant">Jumlah Pembayaran</dt><dd>Rp {{ number_format($clearance['paid'], 0, ',', '.') }}</dd></div></dl>@endif
    @if ($paymentLetter)
        <p class="text-caption-sm text-on-surface-variant">{{ $paymentLetter->nomor_surat }}</p>
        <div class="flex flex-wrap gap-3"><button type="button" data-document-preview data-url="{{ route('payment-letter.show', $paymentRegistration) }}" data-mime="application/pdf" data-title="Surat Keterangan Telah Membayar" class="rounded-xl bg-surface-container-low text-secondary px-4 py-3 cursor-pointer">Preview Surat</button><a href="{{ route('payment-letter.show', [$paymentRegistration, 'download' => 1]) }}" class="rounded-xl bg-secondary text-on-secondary px-4 py-3">Download Surat</a></div>
    @elseif ($clearance['funded'] && $clearance['ready'])<p class="text-caption-sm text-on-surface-variant">Mengikuti ketentuan pembiayaan kategori Client. Surat pelunasan diterbitkan setelah pembayaran tagihan tercatat lunas.</p>
    @else<p class="text-caption-sm text-on-surface-variant">Surat tersedia otomatis setelah seluruh tagihan masa hunian ini lunas.</p>@endif
</section>
