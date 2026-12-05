@extends('layouts.app')
@section('title', 'Pembayaran Hunian')
@section('content')
@php
    $vaReady = $pembayaran?->midtrans_status === 'pending' && $pembayaran?->va_number && $dapatBuatVA;
    $sandboxSuccess = $pembayaran?->midtrans_status === 'settlement' && $pembayaran?->paid_at;

@endphp
<div class="w-full max-w-[1440px] mx-auto space-y-6">
    <section class="rounded-2xl bg-primary-container text-white p-6 sm:p-8 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-6" aria-labelledby="payment-title" data-payment-paid="{{ ($clearance['settled'] ?? false) ? 'true' : 'false' }}">
        <div><p class="text-white/80 text-caption-sm uppercase">Portal Pembayaran Client</p><h1 id="payment-title" class="font-headline-lg text-headline-lg mt-2">Pembayaran Hunian</h1><p class="mt-3 text-white/90">Informasi tagihan, pembayaran, dan dokumen hunian Anda.</p></div>
        <div class="rounded-xl bg-primary/40 p-5 sm:min-w-60 shrink-0" data-payment-total>
            @if ($clearance['settled'] ?? false)<span data-payment-paid-badge class="inline-flex items-center gap-1.5 rounded-lg bg-success-container text-success px-3 py-1 text-caption-sm font-semibold mb-3"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">check_circle</span>Sudah Lunas</span>@endif
            <p class="text-caption-sm text-secondary-fixed-dim">Total Tagihan Tercatat</p><p class="font-headline-md text-headline-md mt-2">{{ $pendaftaran && $clearance['bills']->isNotEmpty() ? 'Rp '.number_format($clearance['total'], 0, ',', '.') : 'Belum diterbitkan' }}</p>
        </div>
    </section>
    @if (!$pendaftaran)<section class="bg-white rounded-2xl p-6"><p>Lengkapi pendaftaran hunian sebelum melakukan pembayaran.</p><a href="{{ route('pendaftaran.create') }}" class="inline-flex mt-4 px-5 py-3 rounded-xl bg-secondary text-on-secondary">Buka Pendaftaran</a></section>
    @else
    <div class="grid lg:grid-cols-5 gap-6 items-start">
        <div class="lg:col-span-3 space-y-6"><section class="bg-white rounded-2xl p-6 shadow-sm"><h2 class="font-headline-sm text-headline-sm text-primary">Rincian Tagihan</h2>
            <dl class="mt-5 divide-y divide-surface-container">
                @foreach (['Nomor Tagihan' => $pembayaran ? 'INV-'.str_pad($pembayaran->id_pembayaran, 6, '0', STR_PAD_LEFT) : 'Belum diterbitkan', 'Nama Pendaftar' => $client->pengguna->nama_lengkap, 'Email' => $client->pengguna->email, 'Nomor Identitas / NIM' => $client->nomor_identitas, 'Kategori Client' => $client->jenisClient?->jenis, 'Gedung' => $pendaftaran->gedung?->nama_gedung ?? $pendaftaran->kamar?->gedung?->nama_gedung, 'Tipe Kamar' => $pendaftaran->tipeKamar?->label, 'Nomor Kamar' => $pendaftaran->kamar?->nomor_kamar ?? 'Ditetapkan Admin Layanan', 'Masa Hunian' => ($pendaftaran->tanggal_masuk?->format('d/m/Y') ?? '-').' sampai '.($pendaftaran->rencana_keluar?->format('d/m/Y') ?? '-')] as $label => $value)<div class="py-3 flex flex-wrap sm:flex-nowrap justify-between gap-2"><dt class="text-on-surface-variant">{{ $label }}</dt><dd class="sm:text-right font-medium break-words">{{ $value ?: 'Ditetapkan sesuai ketentuan kategori' }}</dd></div>@endforeach
                <div class="py-4 flex justify-between gap-3"><dt>Total Seluruh Tagihan</dt><dd class="font-semibold text-primary">{{ $clearance['bills']->isEmpty() ? 'Belum diterbitkan' : 'Rp '.number_format($clearance['total'], 0, ',', '.') }}</dd></div>
                <div class="py-4 flex justify-between gap-3"><dt>Jumlah Pembayaran</dt><dd class="font-semibold text-success">Rp {{ number_format($clearance['paid'], 0, ',', '.') }}</dd></div>
            </dl>
        </section>
        </div>
        <aside class="lg:col-span-2 bg-white rounded-2xl p-6 shadow-sm space-y-5"><h2 class="font-headline-sm text-headline-sm text-primary">Pembayaran Tagihan</h2>
            @if ($clearance['funded'] && $clearance['ready'])<p class="rounded-xl bg-surface-container-low p-4">{{ $skema['keterangan'] }}</p><p class="text-caption-sm text-on-surface-variant">Client tidak perlu melakukan pembayaran mandiri. Pendaftaran mengikuti ketentuan pembiayaan kategori.</p>
            @elseif (!app()->environment('local'))<p>Pembayaran Sandbox tersedia pada lingkungan lokal.</p>
            @elseif ($clearance['settled'])<div class="rounded-xl bg-success-container text-success p-5"><p class="font-semibold">Pembayaran Selesai</p><p class="mt-2">Pendaftaran dapat dilanjutkan ke verifikasi Admin Layanan.</p></div>
            @elseif ($dapatTerbitkanTagihan)<p class="text-on-surface-variant">{{ $pesan }}</p>@if(is_numeric($tarif))<p class="font-semibold">Tarif hunian: Rp {{ number_format($tarif, 0, ',', '.') }}</p>@endif<form method="POST" action="{{ route('pembayaran.terbitkan') }}">@csrf<input type="hidden" name="id_pendaftaran" value="{{ $pendaftaran->id_pendaftaran }}"><button type="submit" class="w-full px-5 py-3 rounded-xl bg-secondary text-on-secondary">Terbitkan Tagihan</button></form>
            @elseif ($pembayaran?->bank === 'bsi' && $pembayaran?->midtrans_redirect_url && !$sandboxSuccess)
                <div class="space-y-4" data-va-payment data-status-url="{{ route('pembayaran.status') }}" data-payment-id="{{ $pembayaran->id_pembayaran }}"><p class="font-semibold">BSI Virtual Account - Sandbox</p><a href="{{ $pembayaran->midtrans_redirect_url }}" target="_blank" rel="noopener noreferrer" class="block text-center p-3 rounded-xl bg-secondary text-on-secondary">Lanjutkan ke VA BSI di Midtrans</a><p class="text-caption-sm text-on-surface-variant">Nomor VA BSI ditampilkan pada halaman Midtrans. Status akan disinkronkan setelah notifikasi transaksi diterima server.</p><p data-sync-info role="status"></p><button type="button" data-check-va class="w-full p-3 rounded-xl bg-surface-container-low">Periksa Status Pembayaran</button></div>
            @elseif ($vaReady)
                <div class="rounded-xl bg-surface-container-low p-5 space-y-4" data-va-payment data-status-url="{{ route('pembayaran.status') }}" data-payment-id="{{ $pembayaran->id_pembayaran }}"><p class="font-semibold">BNI Virtual Account <span class="text-caption-sm text-secondary">Sandbox</span></p><p class="text-caption-sm">Bank tujuan: BNI.</p><label for="nomor-va" class="block text-caption-sm text-on-surface-variant">Nomor Virtual Account</label><input id="nomor-va" readonly value="{{ $pembayaran->va_number }}" class="w-full rounded-xl bg-white p-3 font-mono text-lg"><button type="button" data-copy-va class="w-full p-3 rounded-xl bg-white text-secondary cursor-pointer">Salin Nomor VA</button><p data-copy-info role="status" class="text-caption-sm"></p><p class="text-caption-sm break-all">Order ID: {{ $pembayaran->midtrans_order_id }}</p><p class="text-caption-sm">Batas waktu: {{ $pembayaran->expired_at?->format('d/m/Y H:i') ?? 'Sesuai ketentuan Midtrans' }}</p><a href="https://simulator.sandbox.midtrans.com/bni/va/index" target="_blank" rel="noopener noreferrer" class="block p-3 text-center rounded-xl bg-secondary text-on-secondary">Buka Simulator Midtrans</a><p class="text-caption-sm text-on-surface-variant">Gunakan simulator VA BNI untuk pengujian transaksi ini.</p><p data-sync-info role="status" class="text-caption-sm"></p><button type="button" data-check-va class="w-full p-3 rounded-xl bg-white text-secondary cursor-pointer">Periksa Status Pembayaran</button></div>
            @elseif ($dapatBuatVA)
                <form method="POST" action="{{ route('pembayaran.virtual-account') }}" class="space-y-4">@csrf<input type="hidden" name="id_pendaftaran" value="{{ $pendaftaran->id_pendaftaran }}"><label for="bank" class="block font-semibold">Bank Virtual Account</label><select id="bank" name="bank" required class="w-full p-3 bg-surface-container-low rounded-xl">@foreach (config('housing.payment_banks') as $bank => $name)<option value="{{ $bank }}" @disabled($bank === 'nagari') @selected(($pembayaran->bank ?? 'bni') === $bank)>{{ $name }}{{ $bank === 'nagari' ? ' ? belum terhubung' : '' }}</option>@endforeach</select><p class="text-caption-sm text-on-surface-variant">BNI dan BSI menerbitkan VA bank masing-masing melalui Midtrans. VA Nagari memerlukan akses merchant bank/gateway tambahan dan belum dapat dipilih.</p><button type="submit" class="w-full p-3 rounded-xl bg-secondary text-on-secondary">{{ $pembayaran->midtrans_order_id ? 'Lanjutkan Permintaan VA' : 'Buat Virtual Account' }}</button></form>
            @else<p class="rounded-xl bg-surface-container-low p-4">{{ $pesan ?: 'Periksa status tagihan sebelum melanjutkan pembayaran.' }}</p>@endif
        </aside>
    </div>
    @include('pembayaran._history', ['paymentRegistration' => $pendaftaran])
    @endif
</div>
@endsection
