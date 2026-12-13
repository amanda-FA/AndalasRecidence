@extends('layouts.app')

@section('title', 'Penempatan Kamar - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]" aria-hidden="true">meeting_room</span>
        <span class="font-label-md text-label-md">Penempatan Kamar</span>
    </div>
@endsection

@section('content')
@php
    $tahunList = $riwayatHunian->pluck('tahun_akademik')->unique()->values();
    $statuses = [
        'aktif' => ['label' => 'Aktif', 'warna' => 'bg-success-container text-success', 'ikon' => 'check_circle'],
        'dipindahkan' => ['label' => 'Dipindahkan', 'warna' => 'bg-surface-container-low text-secondary', 'ikon' => 'sync_alt'],
        'selesai' => ['label' => 'Sudah Check-out', 'warna' => 'bg-surface-container-low text-on-surface-variant', 'ikon' => 'task_alt'],
    ];
    foreach ($riwayatHunian->pluck('status')->unique() as $value) {
        $statuses[$value] ??= ['label' => \App\Http\Controllers\Pendaftaran\VerifikasiPendaftaranController::STATUSES[$value] ?? \Illuminate\Support\Str::headline($value), 'warna' => 'bg-surface-container-low text-on-surface-variant', 'ikon' => 'info'];
    }
    $tanggal = fn (?string $value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale('id')->translatedFormat('d M Y') : '—';
    $namaPenghuni = auth()->user()?->nama_lengkap ?? 'Client';
@endphp

<div id="penempatan-kamar-page" class="w-full max-w-[1440px] mx-auto flex flex-col gap-space-lg">
    <header class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-md pt-1 pb-1">
        <div>
            <h1 class="font-headline-md text-headline-md lg:text-[30px] text-primary">Penempatan Kamar</h1>
            <p class="mt-2 text-body-md text-on-surface-variant">Informasi kamar yang kamu tempati saat ini dan riwayat hunian sebelumnya.</p>
        </div>
    </header>

    @if ($aktif)
        @php
            $dueDate = $aktif['rencana_keluar_date'] ?? null;
            $checkoutDue = $dueDate !== null && $dueDate <= ($today ?? today('Asia/Jakarta')->toDateString());
            $checkoutOverdue = $dueDate !== null && $dueDate < ($today ?? today('Asia/Jakarta')->toDateString());
            $hasPendingCheckout = (bool) ($aktif['has_pending_checkout'] ?? false);
        @endphp
        @if ($checkoutDue)
            <div role="alert" class="rounded-2xl p-5 border flex flex-col sm:flex-row sm:items-center justify-between gap-4 {{ $checkoutOverdue ? 'bg-error-container text-on-error-container border-error/30' : 'bg-amber-50 text-amber-950 border-amber-300' }}">
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-[24px] shrink-0 mt-0.5 {{ $checkoutOverdue ? 'text-error' : 'text-amber-700' }}" aria-hidden="true">{{ $checkoutOverdue ? 'error' : 'warning' }}</span>
                    <div>
                        <p class="font-semibold text-title-sm">{{ $checkoutOverdue ? 'Masa Hunian Telah Berakhir — Harus Check-out' : 'Hari Ini Jadwal Check-out Anda' }}</p>
                        <p class="text-body-md mt-1">
                            @if ($hasPendingCheckout)
                                Masa hunian berakhir pada {{ $tanggal($dueDate) }}. Pengajuan check-out Anda sedang diproses, pantau progresnya di menu Check-out Asrama.
                            @elseif ($checkoutOverdue)
                                Masa hunian Anda telah berakhir pada {{ $tanggal($dueDate) }}. Anda harus segera check-out, silakan ajukan pengajuan check-out.
                            @else
                                Hari ini ({{ $tanggal($dueDate) }}) adalah tanggal rencana keluar Anda. Anda harus check-out, silakan ajukan pengajuan check-out.
                            @endif
                        </p>
                    </div>
                </div>
                <a href="{{ route('checkout.index') }}" class="inline-flex items-center justify-center rounded-xl px-4 py-2.5 text-label-md font-semibold shrink-0 {{ $checkoutOverdue ? 'bg-error text-on-error' : 'bg-amber-700 text-white' }}">
                    {{ $hasPendingCheckout ? 'Pantau Check-out' : 'Ajukan Check-out' }}
                </a>
            </div>
        @endif
        <section data-current-placement="{{ $aktif['id_penempatan'] }}" aria-labelledby="current-placement-title" class="rounded-2xl bg-surface-container-lowest border border-outline-variant/10 shadow-sm overflow-hidden min-w-0">
            <div class="relative isolate overflow-hidden bg-primary-container p-space-lg sm:p-space-xl text-on-primary">
                <span class="material-symbols-outlined absolute -right-4 -bottom-8 text-[180px] text-white/[0.045] -z-10 pointer-events-none" aria-hidden="true">apartment</span>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="current-placement-title" class="inline-flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.1em] text-primary-fixed">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">home_pin</span>
                        Penempatan Saat Ini
                    </h2>
                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-semibold {{ $checkoutDue ? ($checkoutOverdue ? 'bg-error-container text-on-error-container' : 'bg-amber-100 text-amber-900') : 'bg-success-container text-on-success-container' }}">
                        <span class="w-1.5 h-1.5 rounded-full bg-current" aria-hidden="true"></span>
                        {{ $checkoutDue ? 'Harus Check-out' : 'Sedang ditempati' }}
                    </span>
                </div>
                <div class="flex items-center gap-4 sm:gap-5 mt-6">
                    <span class="hidden sm:flex w-[76px] h-[76px] items-center justify-center rounded-2xl border border-white/10 bg-white/[0.07] shrink-0"><span class="material-symbols-outlined text-[40px] text-primary-fixed" aria-hidden="true">meeting_room</span></span>
                    <div>
                        <p class="text-[11px] uppercase tracking-[0.14em] text-primary-fixed-dim">Nomor Kamar</p>
                        <p class="font-headline-xl text-[40px] sm:text-[46px] leading-tight tracking-tight mt-1">{{ $aktif['nomor_kamar'] }}</p>
                        <p class="text-body-md text-primary-fixed mt-1">{{ $aktif['nama_gedung'] }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 mt-5">
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-white/[0.08] px-2.5 py-1.5 text-[11px] text-primary-fixed"><span class="material-symbols-outlined text-[15px]" aria-hidden="true">stairs</span>Lantai {{ $aktif['lantai'] }}</span>
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-white/[0.08] px-2.5 py-1.5 text-[11px] text-primary-fixed"><span class="material-symbols-outlined text-[15px]" aria-hidden="true">apartment</span>{{ $aktif['jenis_penghuni'] }}</span>
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-white/[0.08] px-2.5 py-1.5 text-[11px] text-primary-fixed"><span class="material-symbols-outlined text-[15px]" aria-hidden="true">calendar_month</span>{{ $aktif['tahun_akademik'] }}</span>
                </div>
            </div>

            <div class="p-space-lg sm:p-space-xl">
                <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-6">
                    @if ($aktif['nomor_bed'])<div><dt class="text-caption-sm text-on-surface-variant">Bed</dt><dd class="text-label-md font-semibold text-primary">Bed {{ chr(64 + $aktif['nomor_bed']) }}</dd></div>@endif
                    @if ($aktif['rencana_keluar'])<div><dt class="text-caption-sm text-on-surface-variant">Rencana keluar</dt><dd class="text-label-md font-semibold text-primary">{{ $aktif['rencana_keluar'] }}</dd></div>@endif
                    @if ($aktif['jadwal_kunci'])<div class="sm:col-span-2"><dt class="text-caption-sm text-on-surface-variant">Pengambilan kunci</dt><dd class="text-label-md text-primary">{{ $aktif['jadwal_kunci'] }} WIB - {{ $aktif['lokasi_kunci'] }}<br>{{ $aktif['penanggung_jawab'] }} / {{ $aktif['kontak_penanggung_jawab'] }}</dd></div>@endif
                    <div><dt class="text-caption-sm text-on-surface-variant mb-1.5">Tipe kamar</dt><dd class="text-label-md font-semibold text-primary">{{ $aktif['nama_tipe'] }}</dd></div>
                    <div><dt class="text-caption-sm text-on-surface-variant mb-1.5">Kapasitas kamar</dt><dd class="text-label-md font-semibold text-primary">{{ $aktif['kapasitas'] }} orang / kamar</dd></div>
                    <div><dt class="text-caption-sm text-on-surface-variant mb-1.5">Tanggal masuk</dt><dd class="text-label-md font-semibold text-primary">{{ $tanggal($aktif['tanggal_masuk']) }}</dd></div>
                    <div><dt class="text-caption-sm text-on-surface-variant mb-1.5">Ditempatkan oleh</dt><dd class="text-label-md font-semibold text-primary">{{ $aktif['admin'] }}</dd></div>
                </dl>
                <div class="flex items-start gap-2.5 mt-6 pt-5 border-t border-surface-container text-caption-sm text-on-surface-variant">
                    <span class="material-symbols-outlined text-secondary text-[18px] shrink-0 mt-0.5" aria-hidden="true">person</span>
                    <p>Penempatan untuk <strong class="font-semibold text-primary">{{ $namaPenghuni }}</strong> pada periode <span class="font-medium">{{ $aktif['nama_periode'] }}</span>.</p>
                </div>
            </div>
        </section>

    @else
        <section class="rounded-2xl bg-white border border-outline-variant/20 p-space-xl text-center"><span class="material-symbols-outlined text-secondary text-[40px]" aria-hidden="true">meeting_room</span><h2 class="text-title-lg text-primary mt-3">Belum ada penempatan kamar aktif</h2><p class="text-body-md text-on-surface-variant mt-2">Penempatan kamar akan tampil setelah ditetapkan oleh Admin Layanan.</p></section>
    @endif

    @include('penempatan._history')
    @include('penempatan._detail-dialog')
</div>
@endsection
