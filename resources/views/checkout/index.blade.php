
@extends('layouts.app')

@section('title', 'Check-out & Bebas Asrama - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-xs font-body-md text-body-md text-on-surface-variant">
        <span class="material-symbols-outlined text-[18px] text-secondary">exit_to_app</span>
        <span>/</span>
        <span class="font-body-md-medium text-body-md-medium text-on-surface">Check-out &amp; Bebas Asrama</span>
    </div>
@endsection

@section('content')
@php
    $initials = collect(explode(' ', trim($penghuni['nama'] ?? 'M')))
        ->filter()
        ->take(2)
        ->map(fn ($w) => strtoupper(substr($w, 0, 1)))
        ->implode('');

    $overallBadge = match (true) {
        $suratBebas['is_ready'] => [
            'label' => 'Check-out Disetujui & SKBA Terbit',
            'class' => 'bg-[#2E9E5B]/10 text-[#2E9E5B]',
            'icon' => 'verified',
        ],
        $checkout && $checkout->status_pengajuan === 'ditolak' => [
            'label' => 'Pengajuan Ditolak — Perlu Perbaikan',
            'class' => 'bg-error-container text-on-error-container',
            'icon' => 'cancel',
        ],
        $checkout && $checkout->status_pengajuan === 'menunggu_persetujuan' => [
            'label' => 'Menunggu Approval Fasilitator',
            'class' => 'bg-secondary/10 text-secondary',
            'icon' => 'hourglass_top',
        ],
        $checkout && in_array($checkout->status_pengajuan, ['audit_go', 'dalam_pengecekan'], true) => [
            'label' => 'Sedang Diperiksa Petugas GO',
            'class' => 'bg-amber-500/15 text-amber-800',
            'icon' => 'fact_check',
        ],
        $checkout !== null => [
            'label' => 'Pengajuan Diterima (Antrean GO)',
            'class' => 'bg-secondary/10 text-secondary',
            'icon' => 'schedule',
        ],
        default => [
            'label' => 'Belum Ada Pengajuan Check-out',
            'class' => 'bg-surface-container text-on-surface-variant',
            'icon' => 'pending',
        ],
    };

    $inspeksiBadge = match (true) {
        !$inspeksi['is_selesai'] && $checkout => ['label' => 'Dalam Proses Audit', 'class' => 'bg-amber-500/15 text-amber-800'],
        !$checkout => ['label' => 'Belum Diajukan', 'class' => 'bg-surface-container text-on-surface-variant'],
        $inspeksi['kondisi_raw'] === 'baik' => ['label' => 'Kondisi Baik', 'class' => 'bg-[#2E9E5B]/10 text-[#2E9E5B]'],
        default => ['label' => $inspeksi['kondisi_aset'], 'class' => 'bg-amber-500/15 text-amber-800'],
    };

    $statusHunianLabel = $hunian['status_penempatan'] === 'aktif'
        ? ('Aktif' . ($hunian['tanggal_berakhir_sewa'] !== '-' ? ' (Rencana Keluar ' . $hunian['tanggal_berakhir_sewa'] . ')' : ''))
        : ($hunian['status_penempatan'] === 'selesai' ? 'Selesai Masa Hunian' : 'Tidak Aktif');

    $verificationCode = strtoupper(substr(md5((string) ($suratBebas['nomor_surat'] !== 'Belum Terbit' ? $suratBebas['nomor_surat'] : ($checkout?->id_pengajuan ?? 'SKBA'))), 0, 12));
@endphp

<div id="checkout-bebas-page" class="space-y-space-xl max-w-7xl mx-auto w-full pb-space-2xl">

    {{-- Top Headline Section --}}
    <div class="relative overflow-hidden rounded-2xl bg-surface-container-low p-space-lg sm:p-space-xl shadow-sm">
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-end justify-between gap-space-lg">
            <div class="space-y-space-xs max-w-2xl">
                <div class="inline-flex items-center gap-space-xs px-3 py-1 rounded-full bg-secondary/10 text-secondary">
                    <span class="material-symbols-outlined text-[16px]">verified</span>
                    <span class="font-caption-sm-medium text-caption-sm-medium uppercase tracking-wider">Layanan Terpadu Satu Pintu</span>
                </div>
                <h1 class="font-headline-lg text-[28px] sm:text-headline-lg text-primary tracking-tight">Check-out &amp; Bebas Asrama</h1>
                <p class="font-body-lg text-body-lg text-on-surface-variant">
                    Prosedur pengajuan akhir masa tinggal asrama dan penerbitan otomatis Surat Keterangan Bebas Asrama (SKBA) resmi.
                </p>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-space-sm shrink-0">
                <div class="flex items-center gap-space-sm bg-surface-container-lowest px-4 py-3 rounded-xl shadow-sm">
                    <span class="material-symbols-outlined text-secondary text-[22px] shrink-0">info</span>
                    <p class="font-caption-sm-medium text-caption-sm-medium text-on-surface-variant max-w-xs leading-snug">
                        Cukup <span class="text-primary font-semibold">1 kali pengajuan check-out</span>. SKBA diterbitkan otomatis setelah audit GO &amp; approval Fasilitator.
                    </p>
                </div>

                @if (!$suratBebas['is_ready'] && $hunian['status_penempatan'] === 'aktif')
                    <button type="button"
                            onclick="openCheckoutModal()"
                            class="inline-flex items-center justify-center gap-2 px-5 py-3.5 rounded-xl bg-secondary hover:bg-secondary/90 text-on-secondary font-label-md text-label-md shadow-md transition-all cursor-pointer whitespace-nowrap">
                        <span class="material-symbols-outlined text-[20px]">edit_calendar</span>
                        <span>{{ $checkout ? 'Perbarui Pengajuan' : 'Ajukan Check-out' }}</span>
                    </button>
                @endif
            </div>
        </div>
        <div class="absolute -right-12 -top-12 w-64 h-64 rounded-full bg-secondary-fixed/40 blur-3xl pointer-events-none"></div>
    </div>

    {{-- Alert Tunggakan Pembayaran --}}
    @if (!$hunian['bebas_tunggakan'])
        <div class="rounded-2xl bg-amber-500/10 border border-amber-500/40 p-space-md sm:p-space-lg flex flex-col sm:flex-row items-start gap-space-md">
            <div class="w-11 h-11 rounded-2xl bg-amber-500/20 text-amber-700 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined text-[24px]">warning</span>
            </div>
            <div class="flex-1 min-w-0">
                <h2 class="font-title-md text-title-md text-amber-950 font-bold flex items-center gap-2 flex-wrap">
                    <span>Tunggakan Pembayaran Terdeteksi</span>
                    <span class="px-2 py-0.5 rounded-full bg-amber-200 text-amber-900 text-[10px] font-bold uppercase">Wajib Lunas</span>
                </h2>
                <p class="font-body-md text-body-md text-on-surface-variant mt-1 leading-relaxed">
                    Sistem mendeteksi adanya tagihan sewa/iuran asrama yang belum diselesaikan. Harap lunasi tagihan Anda terlebih dahulu sebelum proses check-out dan penerbitan SKBA dapat dilanjutkan.
                </p>
                @if (Route::has('pembayaran.index'))
                    <a href="{{ route('pembayaran.index') }}"
                       class="mt-3 inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-700 hover:bg-amber-800 text-white font-label-md text-label-md transition-colors">
                        <span class="material-symbols-outlined text-[18px]">payments</span>
                        <span>Buka Halaman Pembayaran</span>
                    </a>
                @endif
            </div>
        </div>
    @endif

    {{-- Alert Penolakan Check-out --}}
    @if ($checkout && $checkout->status_pengajuan === 'ditolak')
        <div class="rounded-2xl bg-error-container/40 border border-error/40 p-space-md sm:p-space-lg flex flex-col sm:flex-row items-start justify-between gap-space-md">
            <div class="flex items-start gap-space-md">
                <div class="w-11 h-11 rounded-2xl bg-error/15 text-error flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[24px]">cancel</span>
                </div>
                <div>
                    <h2 class="font-title-md text-title-md text-error font-bold">Pengajuan Check-out Ditolak Fasilitator</h2>
                    <p class="font-body-md text-body-md text-on-surface-variant mt-1">
                        {{ $checkout->alasan_penolakan ?: 'Terdapat kendala fisik atau administrasi yang belum memenuhi syarat. Silakan perbaiki dan ajukan ulang.' }}
                    </p>
                </div>
            </div>
            <button type="button" onclick="openCheckoutModal()" class="px-4 py-2 rounded-xl bg-error text-on-error font-label-md text-label-md cursor-pointer shrink-0">
                Ajukan Ulang
            </button>
        </div>
    @endif

    {{-- Section A: Current Housing Information Banner --}}
    <div class="rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm border border-outline-variant/20">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-space-lg">
            {{-- Left: Resident Identity --}}
            <div class="flex items-start sm:items-center gap-space-md">
                <div class="w-16 h-16 rounded-2xl bg-primary text-on-primary flex items-center justify-center flex-shrink-0 shadow-md font-headline-md text-[22px] font-bold">
                    {{ $initials ?: 'M' }}
                </div>
                <div class="space-y-1">
                    <div class="flex items-center gap-space-xs flex-wrap">
                        <span class="font-headline-sm text-headline-sm text-on-surface">{{ $penghuni['nama'] }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant font-caption-sm-medium text-caption-sm-medium">
                            NIM: {{ $penghuni['nim'] }}
                        </span>
                    </div>
                    <div class="flex items-center gap-space-md text-on-surface-variant font-body-md text-body-md flex-wrap">
                        <span class="flex items-center gap-1">
                            <span class="material-symbols-outlined text-[16px] text-secondary">school</span>
                            {{ $penghuni['prodi'] }}
                        </span>
                        <span class="w-1.5 h-1.5 rounded-full bg-outline-variant hidden sm:inline-block"></span>
                        <span class="flex items-center gap-1 font-body-md-medium text-body-md-medium text-primary">
                            <span class="material-symbols-outlined text-[16px] text-secondary">apartment</span>
                            {{ $hunian['gedung'] }}, Kamar {{ $hunian['nomor_kamar'] }} ({{ $hunian['bed'] }})
                        </span>
                    </div>
                </div>
            </div>

            {{-- Right: Status Tags --}}
            <div class="flex flex-wrap sm:flex-nowrap items-center gap-space-md pt-space-md lg:pt-0">
                <div class="flex flex-col bg-surface-container-low px-4 py-2.5 rounded-xl min-w-[200px]">
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant uppercase tracking-wider">Status Hunian</span>
                    <span class="font-body-md-medium text-body-md-medium text-primary flex items-center gap-1.5 mt-0.5">
                        <span class="w-2 h-2 rounded-full {{ $hunian['status_penempatan'] === 'aktif' ? 'bg-secondary' : 'bg-[#2E9E5B]' }}"></span>
                        {{ $statusHunianLabel }}
                    </span>
                </div>

                <div class="flex flex-col bg-surface-container-low px-4 py-2.5 rounded-xl min-w-[200px]">
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant uppercase tracking-wider">Status Finansial</span>
                    <span class="font-body-md-medium text-body-md-medium text-on-surface flex items-center gap-1.5 mt-0.5">
                        @if ($hunian['bebas_tunggakan'])
                            <span class="material-symbols-outlined text-[18px] text-[#2E9E5B]" style="font-variation-settings: 'FILL' 1;">check_circle</span>
                        @else
                            <span class="material-symbols-outlined text-[18px] text-amber-600">warning</span>
                        @endif
                        {{ $hunian['status_finansial'] }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    {{-- Section B: Progress & Verification Pipeline --}}
    <div class="rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm border border-outline-variant/20 space-y-space-lg">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm">
            <div class="space-y-0.5">
                <span class="font-caption-sm-medium text-caption-sm-medium uppercase tracking-wider text-secondary">Status Pelacakan Berkas</span>
                <h2 class="font-title-md text-title-md text-primary">Tahapan Otomatisasi Check-out &amp; Bebas Asrama</h2>
            </div>
            <div>
                <span class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full font-label-md text-label-md {{ $overallBadge['class'] }}">
                    <span class="material-symbols-outlined text-[18px]" style="font-variation-settings: 'FILL' 1;">{{ $overallBadge['icon'] }}</span>
                    {{ $overallBadge['label'] }}
                </span>
            </div>
        </div>

        {{-- Horizontal 4-Stage Stepper --}}
        <div class="grid grid-cols-1 md:grid-cols-4 gap-space-md relative">
            @foreach ($tahapan as $t)
                @php
                    $isDone = $t['status'] === 'done';
                    $isActive = $t['status'] === 'in_progress';
                    $isFinalDone = $t['urutan'] === 4 && $isDone;
                @endphp

                @if ($isFinalDone)
                    <div class="relative p-space-md rounded-xl bg-secondary text-on-secondary flex flex-col justify-between shadow-md">
                        <div class="flex items-center justify-between">
                            <div class="w-8 h-8 rounded-full bg-surface-container-lowest text-secondary flex items-center justify-center font-label-md text-label-md shadow-sm">
                                <span class="material-symbols-outlined text-[18px]" style="font-variation-settings: 'FILL' 1;">check</span>
                            </div>
                            <span class="font-caption-sm text-caption-sm text-secondary-fixed">Selesai ({{ $t['waktu'] }})</span>
                        </div>
                        <div class="mt-4 space-y-1">
                            <h3 class="font-title-md text-title-md text-on-secondary">{{ $t['judul'] }}</h3>
                            <p class="font-caption-sm text-caption-sm text-secondary-fixed">{{ $t['keterangan'] }}</p>
                        </div>
                    </div>
                @else
                    <div class="relative p-space-md rounded-xl {{ $isActive ? 'bg-secondary/10 border border-secondary/30' : 'bg-surface-container-low' }} flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <div class="w-8 h-8 rounded-full flex items-center justify-center font-label-md text-label-md {{ $isDone ? 'bg-secondary text-on-secondary' : ($isActive ? 'bg-secondary/20 text-secondary' : 'bg-surface-container text-on-surface-variant') }}">
                                <span class="material-symbols-outlined text-[18px]">{{ $isDone ? 'check' : $t['ikon'] }}</span>
                            </div>
                            <span class="font-caption-sm text-caption-sm {{ $isActive ? 'text-secondary font-semibold' : 'text-on-surface-variant' }}">
                                {{ $t['waktu'] }}
                            </span>
                        </div>
                        <div class="mt-4 space-y-1">
                            <h3 class="font-title-md text-title-md text-primary">{{ $t['judul'] }}</h3>
                            <p class="font-caption-sm text-caption-sm text-on-surface-variant">{{ $t['keterangan'] }}</p>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    </div>

    {{-- Two Columns: Section C (Inspection Detail) & Section D (Official Document Card) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-stretch">

        {{-- Section C: Room Inspection Result (Read-Only Data) - 5 Columns --}}
        <div class="lg:col-span-5 rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm border border-outline-variant/20 flex flex-col justify-between space-y-space-lg">
            <div class="space-y-space-md">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-space-sm">
                        <div class="w-9 h-9 rounded-lg bg-surface-container flex items-center justify-center text-secondary">
                            <span class="material-symbols-outlined text-[20px]">fact_check</span>
                        </div>
                        <h2 class="font-headline-sm text-headline-sm text-primary">Hasil Inspeksi Kamar</h2>
                    </div>
                    <span class="px-2.5 py-1 rounded-full font-caption-sm-medium text-caption-sm-medium {{ $inspeksiBadge['class'] }}">
                        {{ $inspeksiBadge['label'] }}
                    </span>
                </div>

                {{-- Inspector & Schedule --}}
                <div class="bg-surface-container-low p-space-md rounded-xl space-y-space-sm">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">No. Registrasi Audit</span>
                        <span class="font-mono font-semibold text-secondary text-caption-sm">{{ $inspeksi['no_registrasi'] }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">Petugas Pemeriksa (GO)</span>
                        <span class="font-body-md-medium text-body-md-medium text-on-surface">{{ $inspeksi['petugas'] }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">Waktu Pemeriksaan</span>
                        <span class="font-body-md-medium text-body-md-medium text-on-surface">{{ $inspeksi['tanggal_cek'] }}</span>
                    </div>
                </div>

                {{-- Items Checklist & Access Status --}}
                <div class="space-y-space-sm">
                    <div class="p-space-md rounded-xl bg-surface-container-low space-y-1">
                        <span class="font-caption-sm-medium text-caption-sm-medium uppercase tracking-wider text-secondary">Kondisi Kamar &amp; Kunci RFID</span>
                        <p class="font-body-md text-body-md text-on-surface">
                            {{ $inspeksi['serah_terima_akses']['status'] }} &mdash; {{ $inspeksi['serah_terima_akses']['kartu_rfid'] }}, {{ $inspeksi['serah_terima_akses']['kunci_fisik'] }}.
                        </p>
                    </div>

                    <div class="p-space-md rounded-xl bg-surface-container-low flex items-center justify-between gap-2">
                        <div>
                            <span class="font-caption-sm text-caption-sm text-on-surface-variant block">Status Temuan Fasilitas</span>
                            @if ($inspeksi['is_selesai'])
                                <span class="font-title-md text-title-md {{ $inspeksi['komponen_rusak'] > 0 ? 'text-amber-700' : 'text-[#2E9E5B]' }}">
                                    {{ $inspeksi['komponen_rusak'] > 0 ? $inspeksi['komponen_rusak'] . ' Temuan Kerusakan' : 'Lengkap & Baik' }}
                                </span>
                            @else
                                <span class="font-title-md text-title-md text-on-surface-variant">Menunggu Audit</span>
                            @endif
                        </div>
                        <span class="font-caption-sm-medium text-caption-sm-medium px-2.5 py-1 rounded-full {{ $inspeksi['is_selesai'] && $inspeksi['komponen_rusak'] === 0 ? 'bg-[#2E9E5B]/10 text-[#2E9E5B]' : 'bg-surface-container text-on-surface-variant' }}">
                            {{ $inspeksi['is_selesai'] ? ($inspeksi['total_komponen'] > 0 ? $inspeksi['komponen_baik'] . '/' . $inspeksi['total_komponen'] . ' Komponen Baik' : $inspeksi['kondisi_aset']) : 'Belum Selesai' }}
                        </span>
                    </div>

                    <div class="p-space-md rounded-xl bg-surface-container-low space-y-1">
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">Catatan Pemeriksaan Lapangan</span>
                        <p class="font-body-md text-body-md text-on-surface italic">
                            “{{ $inspeksi['catatan'] }}”
                        </p>
                    </div>
                </div>
            </div>

            {{-- Bukti Pembayaran Asrama Card (Menggantikan Deposit per Proses Bisnis) --}}
            <div class="p-space-md rounded-xl bg-primary-container text-surface-container-lowest space-y-space-xs">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-space-xs text-primary-fixed">
                        <span class="material-symbols-outlined text-[18px]">receipt_long</span>
                        <span class="font-label-md text-label-md">Bukti Pembayaran Asrama</span>
                    </div>
                    @if ($hunian['bukti_bayar_url'])
                        <a href="{{ $hunian['bukti_bayar_url'] }}"
                           target="_blank"
                           class="text-[11px] font-semibold px-2.5 py-1 rounded-lg bg-secondary text-on-secondary hover:bg-secondary/90 transition-colors">
                            Lihat Berkas
                        </a>
                    @endif
                </div>
                <p class="font-body-md-medium text-body-md-medium">
                    @if ($hunian['bukti_bayar_nama'])
                        Berkas terlampir: <span class="text-secondary-fixed font-semibold">{{ $hunian['bukti_bayar_nama'] }}</span>
                    @elseif ($hunian['bebas_tunggakan'])
                        Status keuangan terverifikasi lunas / bebas tunggakan. Anda tetap dapat mengunggah bukti bayar (PNG/JPG/PDF) saat mengajukan check-out.
                    @else
                        Harap selesaikan pembayaran dan unggah bukti pembayaran asrama (PNG, JPG, atau PDF).
                    @endif
                </p>
            </div>
        </div>

        {{-- Section D: AUTOMATIC SURAT BEBAS ASRAMA CARD - 7 Columns --}}
        <div class="lg:col-span-7 flex flex-col space-y-space-md">
            <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-surface-container-lowest via-surface-container-lowest to-surface-container-low p-space-lg sm:p-space-xl shadow-lg border border-outline-variant/20 flex flex-col justify-between flex-1">

                {{-- Document Header with Official Emblem / Seal --}}
                <div class="relative z-10 flex flex-col sm:flex-row sm:items-start justify-between gap-space-md">
                    <div class="space-y-space-xs">
                        <div class="flex items-center gap-space-xs flex-wrap">
                            <span class="px-2.5 py-1 rounded {{ $suratBebas['is_ready'] ? 'bg-primary text-surface-container-lowest' : 'bg-surface-container text-on-surface-variant' }} font-caption-sm-medium text-caption-sm-medium tracking-wider uppercase">
                                {{ $suratBebas['is_ready'] ? 'Dokumen Sah' : 'Menunggu Penerbitan' }}
                            </span>
                            <span class="font-caption-sm-medium text-caption-sm-medium text-secondary font-mono">
                                {{ $suratBebas['is_ready'] ? 'No. ' . $suratBebas['nomor_surat'] : 'SKBA/UNAND/ASR/' . now()->format('Y') . '/----' }}
                            </span>
                        </div>
                        <h2 class="font-headline-md text-headline-md text-primary tracking-tight">
                            Surat Keterangan Bebas Asrama
                        </h2>
                        <p class="font-body-md text-body-md text-on-surface-variant">
                            Universitas Andalas &bull; UPT Asrama Mahasiswa
                        </p>
                    </div>

                    {{-- Official Seal Visual Stamp --}}
                    <div class="flex-shrink-0 flex items-center justify-center w-20 h-20 rounded-full bg-secondary/10 relative p-1">
                        <div class="w-full h-full rounded-full bg-secondary/15 flex flex-col items-center justify-center text-secondary text-center p-1 shadow-inner">
                            <span class="material-symbols-outlined text-[26px]">{{ $suratBebas['is_ready'] ? 'verified_user' : 'pending' }}</span>
                            <span class="text-[9px] uppercase font-bold tracking-widest leading-none mt-0.5">
                                {{ $suratBebas['is_ready'] ? 'RESMI' : 'PROSES' }}
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Document Decorative Divider & Verification Summary --}}
                <div class="relative z-10 my-space-lg space-y-space-md">
                    <div class="h-0.5 w-full bg-surface-container-high rounded-full"></div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-space-md">
                        <div class="space-y-0.5">
                            <span class="font-caption-sm text-caption-sm text-on-surface-variant">Tanggal Terbit Dokumen</span>
                            <p class="font-body-md-medium text-body-md-medium text-on-surface">{{ $suratBebas['tanggal_terbit'] }}</p>
                        </div>
                        <div class="space-y-0.5">
                            <span class="font-caption-sm text-caption-sm text-on-surface-variant">Otorisasi Digital</span>
                            <p class="font-body-md-medium text-body-md-medium text-on-surface">{{ $suratBebas['pejabat_nama'] }}</p>
                        </div>
                    </div>

                    {{-- Verified Criteria Box --}}
                    <div class="rounded-xl bg-surface-container p-space-md space-y-space-sm">
                        <span class="font-caption-sm-medium text-caption-sm-medium uppercase tracking-wider text-on-surface-variant block">
                            Kriteria Kelayakan &amp; Bebas Tanggungan
                        </span>
                        <ul class="space-y-2">
                            <li class="flex items-center gap-space-sm">
                                <div class="w-5 h-5 rounded-full {{ $hunian['id_penempatan'] ? 'bg-[#2E9E5B] text-white' : 'bg-outline-variant text-white' }} flex items-center justify-center flex-shrink-0">
                                    <span class="material-symbols-outlined text-[14px]">{{ $hunian['id_penempatan'] ? 'check' : 'remove' }}</span>
                                </div>
                                <span class="font-body-md text-body-md text-on-surface">
                                    Penghuni Terdaftar Asrama (NIM: {{ $penghuni['nim'] }})
                                </span>
                            </li>
                            <li class="flex items-center gap-space-sm">
                                <div class="w-5 h-5 rounded-full {{ $hunian['bebas_tunggakan'] ? 'bg-[#2E9E5B] text-white' : 'bg-amber-600 text-white' }} flex items-center justify-center flex-shrink-0">
                                    <span class="material-symbols-outlined text-[14px]">{{ $hunian['bebas_tunggakan'] ? 'check' : 'priority_high' }}</span>
                                </div>
                                <span class="font-body-md text-body-md text-on-surface">
                                    Pembayaran Sewa Asrama Lunas / Bebas Tunggakan
                                </span>
                            </li>
                            <li class="flex items-center gap-space-sm">
                                <div class="w-5 h-5 rounded-full {{ $inspeksi['is_selesai'] ? 'bg-[#2E9E5B] text-white' : 'bg-outline-variant text-white' }} flex items-center justify-center flex-shrink-0">
                                    <span class="material-symbols-outlined text-[14px]">{{ $inspeksi['is_selesai'] ? 'check' : 'schedule' }}</span>
                                </div>
                                <span class="font-body-md text-body-md text-on-surface">
                                    Audit Kondisi Kamar &amp; Serah Terima Kunci oleh GO
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>

                {{-- Business Process Integration Banner --}}
                <div class="relative z-10 p-space-md rounded-xl bg-surface-container-high flex items-center gap-space-sm mb-space-lg">
                    <span class="material-symbols-outlined text-secondary text-[24px] flex-shrink-0">sync_saved_locally</span>
                    <div class="space-y-0.5">
                        <span class="font-label-md text-label-md text-primary">Penerbitan Otomatis Setelah Persetujuan Fasilitator</span>
                        <p class="font-caption-sm text-caption-sm text-on-surface-variant">
                            Setelah petugas GO menyelesaikan pengecekan kamar dan Fasilitator menyetujui check-out, SKBA langsung terbit secara otomatis tanpa pengajuan terpisah.
                        </p>
                    </div>
                </div>

                {{-- Action Buttons --}}
                <div class="relative z-10 flex flex-col sm:flex-row items-stretch sm:items-center gap-space-md">
                    @if ($suratBebas['is_ready'])
                        <a href="{{ route('checkout.surat-bebas.download') }}"
                           target="_blank"
                           id="btn-download-skba"
                           class="flex-1 inline-flex items-center justify-center gap-space-sm px-6 py-3.5 rounded-xl bg-secondary text-on-secondary font-label-md text-label-md shadow-md hover:bg-secondary/90 transition-all">
                            <span class="material-symbols-outlined text-[20px]">picture_as_pdf</span>
                            <span>Unduh Surat Bebas Asrama (.PDF)</span>
                        </a>

                        <button type="button"
                                onclick="openSkbaModal()"
                                id="btn-preview-skba"
                                class="inline-flex items-center justify-center gap-space-sm px-5 py-3.5 rounded-xl bg-surface-container-lowest border border-outline-variant/40 text-primary font-label-md text-label-md shadow-sm hover:bg-surface-container transition-all cursor-pointer">
                            <span class="material-symbols-outlined text-[20px] text-secondary">visibility</span>
                            <span>Lihat Pratinjau Dokumen</span>
                        </button>
                    @else
                        <button type="button"
                                onclick="openCheckoutModal()"
                                {{ $hunian['status_penempatan'] !== 'aktif' ? 'disabled' : '' }}
                                class="flex-1 inline-flex items-center justify-center gap-space-sm px-6 py-3.5 rounded-xl bg-secondary disabled:opacity-50 disabled:cursor-not-allowed text-on-secondary font-label-md text-label-md shadow-md hover:bg-secondary/90 transition-all cursor-pointer">
                            <span class="material-symbols-outlined text-[20px]">assignment_return</span>
                            <span>{{ $checkout ? 'Perbarui Pengajuan Check-out' : 'Ajukan Check-out & Bebas Asrama' }}</span>
                        </button>

                        <button type="button"
                                disabled
                                class="inline-flex items-center justify-center gap-space-sm px-5 py-3.5 rounded-xl bg-surface-container text-on-surface-variant font-label-md text-label-md opacity-70 cursor-not-allowed">
                            <span class="material-symbols-outlined text-[20px]">lock</span>
                            <span>SKBA Belum Terbit</span>
                        </button>
                    @endif
                </div>

                <div class="absolute -bottom-10 -right-10 w-72 h-72 rounded-full bg-secondary-fixed/30 blur-3xl pointer-events-none"></div>
            </div>
        </div>
    </div>

    {{-- Security Banner --}}
    <div class="rounded-2xl bg-surface-container-low p-space-md flex flex-col sm:flex-row items-center justify-between gap-space-md text-on-surface-variant">
        <div class="flex items-center gap-space-sm">
            <span class="material-symbols-outlined text-secondary text-[20px]">security</span>
            <span class="font-caption-sm text-caption-sm">
                Dokumen SKBA resmi diterbitkan langsung melalui Sistem Informasi Asrama Andalas Residence dan dilengkapi kode verifikasi keaslian.
            </span>
        </div>
    </div>
</div>

{{-- MODAL 1: PRATINJAU DOKUMEN SKBA --}}
<div id="preview-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-primary/60 backdrop-blur-sm p-4" role="dialog" aria-modal="true">
    <div class="relative w-full max-w-2xl bg-surface-container-lowest rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
        <div class="px-space-lg py-space-md bg-surface-container-low flex items-center justify-between border-b border-outline-variant/20">
            <div class="flex items-center gap-space-xs">
                <span class="material-symbols-outlined text-secondary">description</span>
                <span class="font-title-md text-title-md text-primary">Pratinjau Surat Bebas Asrama</span>
            </div>
            <button type="button" onclick="closeSkbaModal()" class="p-1 rounded-lg text-on-surface-variant hover:bg-surface-container hover:text-on-surface transition-colors cursor-pointer">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <div class="p-space-xl overflow-y-auto space-y-space-lg bg-surface-container-lowest">
            <div class="text-center pb-space-md border-b-2 border-primary/10 space-y-1">
                <h3 class="font-title-md text-title-md uppercase tracking-wider text-primary">Universitas Andalas</h3>
                <p class="font-caption-sm-medium text-caption-sm-medium text-on-surface-variant uppercase">Unit Pelaksana Teknis Pengelola Asrama Mahasiswa</p>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant">Kampus Limau Manis, Padang - Sumatera Barat 25163</p>
            </div>

            <div class="text-center space-y-1 py-2">
                <h4 class="font-title-md text-title-md text-primary underline underline-offset-4 font-bold">SURAT KETERANGAN BEBAS ASRAMA</h4>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant font-mono">Nomor: {{ $suratBebas['nomor_surat'] }}</p>
            </div>

            <div class="font-body-md text-body-md text-on-surface space-y-3">
                <p>Kepala UPT Asrama Universitas Andalas menerangkan bahwa:</p>
                <div class="grid grid-cols-3 gap-2 bg-surface-container-low p-4 rounded-xl font-caption-sm-medium text-caption-sm-medium">
                    <span class="text-on-surface-variant">Nama Penghuni</span>
                    <span class="col-span-2 text-primary font-semibold">: {{ $penghuni['nama'] }}</span>
                    <span class="text-on-surface-variant">Nomor Identitas / NIM</span>
                    <span class="col-span-2 text-primary">: {{ $penghuni['nim'] }}</span>
                    <span class="text-on-surface-variant">Gedung / Kamar</span>
                    <span class="col-span-2 text-primary">: {{ $hunian['gedung'] }} / Kamar {{ $hunian['nomor_kamar'] }} ({{ $hunian['bed'] }})</span>
                    <span class="text-on-surface-variant">Periode Hunian</span>
                    <span class="col-span-2 text-primary">: {{ $hunian['periode'] !== '-' ? $hunian['periode'] : $hunian['tahun_akademik'] }}</span>
                </div>
                <p>
                    Telah menyelesaikan seluruh kewajiban administrasi, pembayaran sewa asrama, serta menyerahkan fasilitas dan kunci hunian sesuai ketentuan pemeriksaan fisik General Officer.
                </p>
            </div>

            <div class="flex justify-between items-end pt-space-md">
                <div class="space-y-1">
                    <div class="w-20 h-20 bg-surface-container flex items-center justify-center rounded-lg">
                        <span class="material-symbols-outlined text-[36px] text-secondary">qr_code_2</span>
                    </div>
                    <span class="text-[10px] font-mono text-on-surface-variant block">{{ $verificationCode }}</span>
                </div>

                <div class="text-right space-y-1">
                    <p class="font-caption-sm text-caption-sm text-on-surface-variant">Padang, {{ $suratBebas['tanggal_terbit'] }}</p>
                    <p class="font-caption-sm-medium text-caption-sm-medium text-primary">{{ $suratBebas['pejabat_jabatan'] }}</p>
                    <div class="h-10 flex items-center justify-end">
                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#2E9E5B] px-2 py-0.5 rounded bg-[#2E9E5B]/10">
                            <span class="material-symbols-outlined text-[14px]">verified</span> Disetujui Sistem
                        </span>
                    </div>
                    <p class="font-caption-sm-medium text-caption-sm-medium text-primary underline">{{ $suratBebas['pejabat_nama'] }}</p>
                </div>
            </div>
        </div>

        <div class="p-space-md bg-surface-container-low flex justify-end gap-space-sm border-t border-outline-variant/20">
            <button type="button" onclick="closeSkbaModal()" class="px-4 py-2 rounded-lg bg-surface-container text-on-surface font-label-md text-label-md hover:bg-surface-container-high transition-colors cursor-pointer">
                Tutup
            </button>
            @if ($suratBebas['is_ready'])
                <a href="{{ route('checkout.surat-bebas.preview') }}" target="_blank" class="px-4 py-2 rounded-lg bg-secondary text-on-secondary font-label-md text-label-md hover:bg-secondary/90 transition-colors flex items-center gap-1.5 shadow-sm">
                    <span class="material-symbols-outlined text-[18px]">print</span>
                    <span>Cetak / Simpan PDF</span>
                </a>
            @endif
        </div>
    </div>
</div>

{{-- MODAL 2: FORMULIR PENGAJUAN CHECK-OUT --}}
<div id="checkout-form-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-primary/60 backdrop-blur-xs" role="dialog" aria-modal="true" aria-labelledby="form-modal-title">
    <div class="bg-surface-container-lowest rounded-3xl shadow-2xl max-w-xl w-full p-space-lg sm:p-space-xl flex flex-col gap-space-lg max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-surface-container pb-space-sm">
            <div class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-secondary/10 text-secondary flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[22px]">assignment_turned_in</span>
                </div>
                <div>
                    <h3 id="form-modal-title" class="font-headline-sm text-headline-sm text-primary font-bold">Formulir Pengajuan Check-out</h3>
                    <p class="text-caption-sm text-on-surface-variant mt-0.5">Pengajuan terpadu check-out &amp; penerbitan SKBA.</p>
                </div>
            </div>
            <button type="button" onclick="closeCheckoutModal()" class="text-on-surface-variant hover:text-primary transition-colors cursor-pointer">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>

        <form action="{{ route('checkout.store') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-space-md">
            @csrf

            @if (!$hunian['bebas_tunggakan'])
                <div class="p-3.5 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-900 text-caption-sm flex items-center gap-2">
                    <span class="material-symbols-outlined text-[20px] text-amber-700 shrink-0">warning</span>
                    <span>Anda masih memiliki tunggakan pembayaran. Pengajuan hanya dapat diproses setelah tagihan dilunasi.</span>
                </div>
            @endif

            {{-- Rencana Tanggal Keluar --}}
            <div class="flex flex-col gap-1.5">
                <label for="tanggal_rencanaKeluar" class="font-label-md text-label-md font-bold text-primary">
                    Rencana Tanggal Keluar Hunian <span class="text-error">*</span>
                </label>
                <input type="date"
                       id="tanggal_rencanaKeluar"
                       name="tanggal_rencanaKeluar"
                       min="{{ now()->addDays(2)->format('Y-m-d') }}"
                       value="{{ old('tanggal_rencanaKeluar', $checkout?->tanggal_rencanaKeluar ? \Carbon\Carbon::parse($checkout->tanggal_rencanaKeluar)->format('Y-m-d') : now()->addDays(2)->format('Y-m-d')) }}"
                       required
                       class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/40 bg-surface-container-low focus:bg-surface-container-lowest focus:border-secondary focus:ring-2 focus:ring-secondary/20 outline-none text-on-surface text-body-md transition-all">
                @error('tanggal_rencanaKeluar')
                    <span class="text-caption-sm text-error">{{ $message }}</span>
                @enderror
                <span class="text-caption-sm text-on-surface-variant">Minimal H+2 dari hari ini agar Petugas GO dapat menjadwalkan pemeriksaan fisik kamar.</span>
            </div>

            {{-- Alasan Pengajuan Check-out --}}
            <div class="flex flex-col gap-1.5">
                <label for="alasan" class="font-label-md text-label-md font-bold text-primary">
                    Alasan Pengajuan Check-out <span class="text-error">*</span>
                </label>
                <select id="alasan"
                        name="alasan"
                        required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/40 bg-surface-container-low focus:bg-surface-container-lowest focus:border-secondary focus:ring-2 focus:ring-secondary/20 outline-none text-on-surface text-body-md transition-all">
                    @php $selectedAlasan = old('alasan', $checkout?->alasan ?? 'Selesai masa studi / semester'); @endphp
                    <option value="Selesai masa studi / semester" {{ $selectedAlasan === 'Selesai masa studi / semester' ? 'selected' : '' }}>Selesai masa studi / semester</option>
                    <option value="Kelulusan / Wisuda" {{ $selectedAlasan === 'Kelulusan / Wisuda' ? 'selected' : '' }}>Kelulusan / Wisuda</option>
                    <option value="Pindah domisili / tempat tinggal" {{ $selectedAlasan === 'Pindah domisili / tempat tinggal' ? 'selected' : '' }}>Pindah domisili / tempat tinggal</option>
                    <option value="Alasan pribadi atau keluarga" {{ $selectedAlasan === 'Alasan pribadi atau keluarga' ? 'selected' : '' }}>Alasan pribadi atau keluarga</option>
                </select>
                @error('alasan')
                    <span class="text-caption-sm text-error">{{ $message }}</span>
                @enderror
            </div>

            {{-- Input Bukti Pembayaran Asrama (PNG, JPG, PDF) --}}
            <div class="flex flex-col gap-1.5">
                <label for="bukti_pembayaran" class="font-label-md text-label-md font-bold text-primary">
                    Bukti Pembayaran Asrama <span class="text-caption-sm font-normal text-on-surface-variant">(Format: PNG, JPG, atau PDF &bull; Maks. 5 MB)</span>
                </label>
                <label for="bukti_pembayaran"
                       class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-space-md rounded-xl border border-dashed border-secondary/40 bg-surface-container-low hover:bg-surface-container cursor-pointer transition-colors">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-xl bg-secondary/15 text-secondary flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[22px]">upload_file</span>
                        </div>
                        <div class="min-w-0">
                            <span id="bukti-file-label" class="font-label-md text-label-md text-primary block truncate">
                                {{ $hunian['bukti_bayar_nama'] ? 'Ganti berkas (' . $hunian['bukti_bayar_nama'] . ')' : 'Pilih atau unggah bukti pembayaran asrama' }}
                            </span>
                            <span class="font-caption-sm text-caption-sm text-on-surface-variant block">
                                Mendukung file gambar (.png, .jpg) atau dokumen (.pdf)
                            </span>
                        </div>
                    </div>
                    <span class="px-3 py-1.5 rounded-lg bg-surface-container-lowest border border-outline-variant/40 text-secondary font-label-md text-[12px] shrink-0 text-center">
                        Pilih File
                    </span>
                    <input type="file"
                           id="bukti_pembayaran"
                           name="bukti_pembayaran"
                           accept=".png,.jpg,.jpeg,.pdf,image/png,image/jpeg,application/pdf"
                           class="hidden"
                           onchange="updateBuktiLabel(this)">
                </label>
                @if ($hunian['bukti_bayar_url'])
                    <a href="{{ $hunian['bukti_bayar_url'] }}" target="_blank" class="inline-flex items-center gap-1 text-caption-sm text-secondary font-medium hover:underline w-fit">
                        <span class="material-symbols-outlined text-[15px]">attach_file</span>
                        <span>Berkas tersimpan: {{ $hunian['bukti_bayar_nama'] }}</span>
                    </a>
                @endif
                @error('bukti_pembayaran')
                    <span class="text-caption-sm text-error">{{ $message }}</span>
                @enderror
            </div>

            {{-- Catatan Tambahan --}}
            <div class="flex flex-col gap-1.5">
                <label for="catatan_checkout" class="font-label-md text-label-md font-bold text-primary">
                    Catatan Tambahan <span class="text-caption-sm font-normal text-on-surface-variant">(Opsional)</span>
                </label>
                <textarea id="catatan_checkout"
                          name="catatan"
                          rows="2"
                          placeholder="Misal: Rencana serah terima kunci pukul 10.00 WIB..."
                          class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/40 bg-surface-container-low focus:bg-surface-container-lowest focus:border-secondary focus:ring-2 focus:ring-secondary/20 outline-none text-on-surface text-body-md transition-all resize-y">{{ old('catatan', $checkout?->catatan) }}</textarea>
            </div>

            <div class="flex items-center justify-end gap-space-sm pt-space-xs">
                <button type="button" onclick="closeCheckoutModal()" class="px-space-md py-2.5 rounded-xl border border-outline-variant/40 bg-surface-container text-on-surface hover:bg-surface-container-high font-label-md text-label-md transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        {{ !$hunian['bebas_tunggakan'] ? 'disabled' : '' }}
                        class="px-space-lg py-2.5 rounded-xl bg-secondary hover:bg-secondary/90 disabled:opacity-50 disabled:cursor-not-allowed text-on-secondary font-label-md text-label-md font-bold shadow-brand-action transition-all cursor-pointer">
                    Kirim Permohonan Check-out
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function openSkbaModal() {
        const modal = document.getElementById('preview-modal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
    }

    function closeSkbaModal() {
        const modal = document.getElementById('preview-modal');
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }

    function openCheckoutModal() {
        const modal = document.getElementById('checkout-form-modal');

        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
    }

    function closeCheckoutModal() {
        const modal = document.getElementById('checkout-form-modal');

        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }

    function updateBuktiLabel(input) {
        const label = document.getElementById('bukti-file-label');
        if (label && input.files && input.files[0]) {
            label.textContent = input.files[0].name;
        }
    }

    document.getElementById('preview-modal')?.addEventListener('click', function (e) {
        if (e.target === this) closeSkbaModal();
    });

    document.getElementById('checkout-form-modal')?.addEventListener('click', function (e) {
        if (e.target === this) closeCheckoutModal();
    });

    @if ($errors->any())
        document.addEventListener('DOMContentLoaded', openCheckoutModal);
    @endif
</script>
@endpush
@endsection
