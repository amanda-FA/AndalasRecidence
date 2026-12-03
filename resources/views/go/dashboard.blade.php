
@extends('layouts.app')

@section('title', 'Dashboard General Officer - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]">shield_person</span>
        <span class="font-title-md text-title-md">General Officer</span>
    </div>
@endsection

@section('content')
@php
    // Hanya tampilkan pengajuan yang masih membutuhkan tindakan GO.
    $pengecekanAktif = collect($pengecekanTerbaru ?? [])
        ->filter(function ($item) {
            $status = is_array($item)
                ? ($item['status'] ?? $item['status_verifikasi'] ?? '')
                : ($item->status ?? $item->status_verifikasi ?? '');

            return !in_array($status, [
                'selesai',
                'menunggu_persetujuan',
                'disetujui',
                'ditolak',
            ], true);
        })
        ->values();
@endphp

<div class="w-full max-w-[1280px] mx-auto flex flex-col gap-space-lg">

    {{-- Header --}}
    <div class="flex flex-col gap-1">
        <h1 class="font-headline-md text-headline-md lg:text-[28px] text-primary font-bold">
            Dashboard General Officer
        </h1>
        <p class="font-body-md text-body-md text-on-surface-variant">
            Pantau dan kelola seluruh pengecekan kamar asrama serta tindak lanjut kerusakan fasilitas.
        </p>
    </div>

    {{-- Stat Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-space-md">

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">
                    Menunggu Pengecekan
                </span>
                <span class="material-symbols-outlined text-amber-600 text-[22px]">
                    pending_actions
                </span>
            </div>
            <p class="text-3xl font-bold text-primary mt-3">
                {{ $stats['menunggu'] ?? 0 }}
            </p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Antrean baru check-out
            </p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">
                    Sedang Diperiksa
                </span>
                <span class="material-symbols-outlined text-secondary text-[22px]">
                    search
                </span>
            </div>
            <p class="text-3xl font-bold text-secondary mt-3">
                {{ $stats['sedang_diperiksa'] ?? 0 }}
            </p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Audit aktif / draf lapangan
            </p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">
                    Pengecekan Selesai
                </span>
                <span class="material-symbols-outlined text-success text-[22px]">
                    task_alt
                </span>
            </div>
            <p class="text-3xl font-bold text-success mt-3">
                {{ $stats['selesai'] ?? 0 }}
            </p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Diteruskan ke Fasilitator
            </p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">
                    Kerusakan Ditemukan
                </span>
                <span class="material-symbols-outlined text-error text-[22px]">
                    report_problem
                </span>
            </div>
            <p class="text-3xl font-bold text-error mt-3">
                {{ $stats['kerusakan'] ?? 0 }}
            </p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Total tiket kerusakan tercatat
            </p>
        </div>

    </div>

    {{-- Quick Actions --}}
    <div class="flex flex-col gap-space-sm">
        <h2 class="font-headline-sm text-[18px] text-primary font-bold">
            Aksi Cepat
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-space-md">

            <a href="{{ route('go.pengecekan-kamar.index') }}"
               class="bg-surface-container-lowest flex items-center gap-space-md p-space-lg rounded-2xl border border-outline-variant/30 hover:border-secondary hover:shadow-brand-card transition-all">
                <span class="material-symbols-outlined bg-secondary text-on-secondary p-space-sm rounded-xl text-[26px] shrink-0">
                    door_open
                </span>
                <div>
                    <span class="font-title-md text-title-md text-primary block">
                        Antrean Pengecekan Kamar
                    </span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">
                        Mulai inspeksi kamar check-out
                    </span>
                </div>
            </a>

            <a href="{{ route('go.laporan-kerusakan.index') }}"
               class="bg-surface-container-lowest flex items-center gap-space-md p-space-lg rounded-2xl border border-outline-variant/30 hover:border-secondary hover:shadow-brand-card transition-all">
                <span class="material-symbols-outlined bg-secondary text-on-secondary p-space-sm rounded-xl text-[26px] shrink-0">
                    build
                </span>
                <div>
                    <span class="font-title-md text-title-md text-primary block">
                        Pelaporan Kerusakan
                    </span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">
                        Kelola tiket kerusakan fasilitas
                    </span>
                </div>
            </a>

            <a href="{{ route('go.riwayat-pengecekan.index') }}"
               class="bg-surface-container-lowest flex items-center gap-space-md p-space-lg rounded-2xl border border-outline-variant/30 hover:border-secondary hover:shadow-brand-card transition-all">
                <span class="material-symbols-outlined bg-secondary text-on-secondary p-space-sm rounded-xl text-[26px] shrink-0">
                    history
                </span>
                <div>
                    <span class="font-title-md text-title-md text-primary block">
                        Arsip Berita Acara
                    </span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">
                        Lihat histori audit kamar
                    </span>
                </div>
            </a>

        </div>
    </div>

    {{-- Pengecekan Kamar Aktif --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-brand-card overflow-hidden">

        <div class="p-space-lg border-b border-outline-variant/25 flex items-center justify-between gap-space-sm">
            <div>
                <h2 class="font-headline-sm text-[18px] text-primary font-bold">
                    Pengecekan Kamar Terbaru
                </h2>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                    Menampilkan pengajuan yang masih membutuhkan tindakan General Office.
                </p>
            </div>

            <a href="{{ route('go.pengecekan-kamar.index') }}"
               class="font-label-md text-label-md text-secondary hover:underline whitespace-nowrap">
                Lihat Semua Antrean &rarr;
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse">

                <thead>
                    <tr class="border-b border-outline-variant/25 bg-surface-container-low/40">
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Pemohon
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Gedung / Kamar
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Tanggal Check-out
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Status
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-center">
                            Aksi
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-outline-variant/20">

                    @forelse ($pengecekanAktif as $item)

                        @php
                            $namaPemohon = is_array($item)
                                ? ($item['nama'] ?? '-')
                                : ($item->pengguna->nama_lengkap ?? '-');

                            $gedungKamar = is_array($item)
                                ? (($item['gedung'] ?? '-') . ' / ' . ($item['kamar'] ?? '-'))
                                : (($item->gedung->nama_gedung ?? '-') . ' / ' . ($item->kamar->nomor_kamar ?? '-'));

                            $tglCheckout = is_array($item)
                                ? ($item['tanggal_checkout'] ?? $item['tanggal_checkout_formatted'] ?? '-')
                                : (\Carbon\Carbon::parse($item->tanggal_checkout ?? now())->format('d M Y'));

                            $statusVal = is_array($item)
                                ? ($item['status'] ?? $item['status_verifikasi'] ?? 'menunggu')
                                : ($item->status ?? $item->status_verifikasi ?? 'menunggu');

                            $idPengajuan = is_array($item)
                                ? ($item['id_pengajuan'] ?? null)
                                : ($item->id_pengajuan ?? null);

                            $badgeClass = in_array($statusVal, [
                                'dalam_pengecekan',
                                'sedang_diperiksa',
                                'draft',
                            ], true)
                                ? 'bg-secondary/15 text-secondary'
                                : 'bg-amber-500/15 text-amber-800';

                            $statusLabel = in_array($statusVal, [
                                'dalam_pengecekan',
                                'sedang_diperiksa',
                                'draft',
                            ], true)
                                ? 'Sedang Diperiksa'
                                : 'Menunggu Pengecekan';
                        @endphp

                        <tr class="hover:bg-surface-container-low/30 transition-colors">

                            <td class="px-space-md py-space-sm">
                                <div class="flex items-center gap-space-sm">
                                    <div class="w-9 h-9 rounded-full bg-primary text-on-primary flex items-center justify-center shrink-0">
                                        <span class="font-label-md text-label-md">
                                            {{ strtoupper(substr($namaPemohon, 0, 1)) }}
                                        </span>
                                    </div>
                                    <span class="font-body-md text-body-md text-primary font-medium">
                                        {{ $namaPemohon }}
                                    </span>
                                </div>
                            </td>

                            <td class="font-body-md text-body-md text-primary px-space-md py-space-sm">
                                {{ $gedungKamar }}
                            </td>

                            <td class="font-body-md text-body-md text-on-surface-variant px-space-md py-space-sm">
                                {{ $tglCheckout }}
                            </td>

                            <td class="px-space-md py-space-sm">
                                <span class="font-label-md text-[12px] px-3 py-1 rounded-full inline-block {{ $badgeClass }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>

                            <td class="px-space-md py-space-sm text-center">

                                @if ($idPengajuan && $statusVal === 'menunggu')

                                    <form action="{{ route('go.pengecekan-kamar.mulai', $idPengajuan) }}"
                                          method="POST"
                                          class="inline">
                                        @csrf
                                        <button type="submit"
                                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-secondary hover:bg-secondary/90 text-on-secondary font-label-md text-label-md cursor-pointer transition-colors">
                                            <span class="material-symbols-outlined text-[18px]">
                                                play_arrow
                                            </span>
                                            <span>Mulai Periksa</span>
                                        </button>
                                    </form>

                                @elseif ($idPengajuan && in_array($statusVal, [
                                    'dalam_pengecekan',
                                    'sedang_diperiksa',
                                    'draft',
                                ], true))

                                    <a href="{{ route('go.pengecekan-kamar.show', $idPengajuan) }}"
                                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-primary hover:bg-primary/90 text-on-primary font-label-md text-label-md transition-colors">
                                        <span class="material-symbols-outlined text-[18px]">
                                            edit_document
                                        </span>
                                        <span>Lanjutkan Form</span>
                                    </a>

                                @else
                                    <span class="text-xs text-on-surface-variant">
                                        -
                                    </span>
                                @endif

                            </td>
                        </tr>

                    @empty

                        <tr>
                            <td colspan="5" class="p-space-2xl text-center">
                                <span class="material-symbols-outlined text-on-surface-variant/50 text-[48px] block mb-space-sm">
                                    inbox
                                </span>
                                <span class="font-body-md text-body-md text-on-surface-variant">
                                    Tidak ada pengajuan yang perlu diperiksa saat ini.
                                </span>
                                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                                    Pengajuan yang sudah selesai dapat dilihat di Riwayat Pengecekan.
                                </p>
                                <a href="{{ route('go.riwayat-pengecekan.index') }}"
                                   class="inline-flex items-center gap-1 mt-3 text-secondary font-semibold hover:underline">
                                    Lihat Riwayat Pengecekan
                                    <span class="material-symbols-outlined text-[18px]">
                                        arrow_forward
                                    </span>
                                </a>
                            </td>
                        </tr>

                    @endforelse

                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
