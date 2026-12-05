@extends('layouts.app')

@section('title', 'Laporan Kerusakan - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]">build</span>
        <span class="font-title-md text-title-md">Master Tiket Kerusakan</span>
    </div>
@include('partials.repair-timeline-dialog')
<script type="application/json" data-repair-records>@json($tikets->values())</script>
@endsection

@section('content')
<div class="w-full max-w-[1280px] mx-auto flex flex-col gap-space-lg">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-md">
        <div>
            <h1 class="font-headline-md text-headline-md lg:text-[28px] text-primary font-bold">Laporan Kerusakan Fasilitas</h1>
            <p class="font-body-md text-body-md text-on-surface-variant mt-1">Kelola seluruh tiket kerusakan fasilitas asrama yang dilaporkan melalui inspeksi lapangan.</p>
        </div>

        <a href="{{ route('go.laporan-kerusakan.create') }}"
           class="inline-flex items-center justify-center gap-2 px-space-lg py-2.5 rounded-full bg-secondary hover:bg-secondary/90 text-on-secondary font-label-md text-label-md font-semibold shadow-brand-action cursor-pointer transition-all shrink-0">
            <span class="material-symbols-outlined text-[20px]">add</span>
            <span>Buat Laporan Kerusakan Baru</span>
        </a>
    </div>

    {{-- Stat Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-space-md">
        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">Total Kerusakan</span>
                <span class="material-symbols-outlined text-primary text-[22px]">confirmation_number</span>
            </div>
            <p class="text-3xl font-bold text-primary mt-3">{{ $stats['total'] ?? 0 }}</p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">Seluruh tiket tercatat</p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">Menunggu Disposisi</span>
                <span class="material-symbols-outlined text-error text-[22px]">hourglass_top</span>
            </div>
            <p class="text-3xl font-bold text-error mt-3">{{ $stats['menunggu_disposisi'] ?? 0 }}</p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">Belum ditangani teknisi</p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">Dalam Perbaikan Teknisi</span>
                <span class="material-symbols-outlined text-amber-600 text-[22px]">engineering</span>
            </div>
            <p class="text-3xl font-bold text-amber-600 mt-3">{{ $stats['dalam_perbaikan'] ?? 0 }}</p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">Sedang dikerjakan</p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">Selesai Diperbaiki</span>
                <span class="material-symbols-outlined text-success text-[22px]">check_circle</span>
            </div>
            <p class="text-3xl font-bold text-success mt-3">{{ $stats['selesai'] ?? 0 }}</p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">Perbaikan tuntas</p>
        </div>
    </div>

    {{-- Tiket Table --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-brand-card overflow-hidden">
        <div class="p-space-lg border-b border-outline-variant/25 flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm">
            <h2 class="font-headline-sm text-[18px] text-primary font-bold">Master Tiket Kerusakan</h2>

            <form method="GET" action="{{ route('go.laporan-kerusakan.index') }}" class="flex items-center gap-space-sm">
                <select name="status" onchange="this.form.submit()"
                        class="px-3.5 py-2 rounded-xl border border-outline-variant/50 bg-surface-container-low text-caption-sm-medium text-primary outline-none focus:ring-2 focus:ring-secondary">
                    <option value="semua" {{ ($statusFilter ?? 'semua') === 'semua' ? 'selected' : '' }}>Semua Status</option>
                    <option value="diajukan" {{ ($statusFilter ?? '') === 'diajukan' ? 'selected' : '' }}>Menunggu Disposisi</option>
                    <option value="ditugaskan" {{ ($statusFilter ?? '') === 'ditugaskan' ? 'selected' : '' }}>Ditugaskan</option>
                    <option value="dalam_pengerjaan" {{ ($statusFilter ?? '') === 'dalam_pengerjaan' ? 'selected' : '' }}>Dalam Perbaikan</option>
                    <option value="selesai" {{ ($statusFilter ?? '') === 'selesai' ? 'selected' : '' }}>Selesai</option>
                </select>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse">
                <thead>
                    <tr class="border-b border-outline-variant/25 bg-surface-container-low/40">
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">No. Tiket</th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">Fasilitas</th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">Lokasi</th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">Tanggal</th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">Teknisi</th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">Status</th><th class="p-4">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/20">
                    @forelse ($tikets as $tiket)
                        @php
                            $noTiket = is_array($tiket) ? ($tiket['nomor_tiket'] ?? '-') : ($tiket->no_tiket ?? '-');
                            $fasilitas = is_array($tiket) ? ($tiket['fasilitas'] ?? '-') : ($tiket->fasilitas ?? '-');
                            $lokasi = is_array($tiket) ? (($tiket['gedung'] ?? '-') . ' · Kamar ' . ($tiket['kamar'] ?? '-')) : (($tiket->gedung->nama_gedung ?? '-') . ' · ' . ($tiket->kamar->nomor_kamar ?? '-'));
                            $tgl = is_array($tiket) ? ($tiket['tanggal_lapor'] ?? '-') : (\Carbon\Carbon::parse($tiket->tanggal ?? now())->format('d M Y'));
                            $teknisi = is_array($tiket) ? ($tiket['teknisi'] ?? 'Menunggu Penugasan Teknisi') : ($tiket->teknisi->nama_lengkap ?? 'Menunggu Penugasan Teknisi');
                            $statusLabel = is_array($tiket) ? ($tiket['status_label'] ?? 'Menunggu Disposisi') : ucfirst($tiket->status ?? '');
                            $statusColor = is_array($tiket) ? ($tiket['status_color'] ?? 'bg-surface-container text-on-surface') : 'bg-surface-container text-on-surface';
                        @endphp
                        <tr class="hover:bg-surface-container-low/30 transition-colors">
                            <td class="px-space-md py-space-sm font-mono text-body-md text-primary font-semibold whitespace-nowrap">
                                {{ $noTiket }}
                            </td>
                            <td class="px-space-md py-space-sm">
                                <span class="font-body-md text-body-md text-primary font-medium block">{{ $fasilitas }}</span>
                                @if (!empty($tiket['deskripsi']))
                                    <span class="font-caption-sm text-caption-sm text-on-surface-variant block max-w-md truncate" title="{{ $tiket['deskripsi'] }}">
                                        {{ \Illuminate\Support\Str::limit($tiket['deskripsi'], 90) }}
                                    </span>
                                @endif
                            </td>
                            <td class="font-body-md text-body-md text-on-surface-variant px-space-md py-space-sm whitespace-nowrap">{{ $lokasi }}</td>
                            <td class="font-body-md text-body-md text-on-surface-variant px-space-md py-space-sm whitespace-nowrap">{{ $tgl }}</td>
                            <td class="font-body-md text-body-md text-primary px-space-md py-space-sm">{{ $teknisi }}</td>
                            <td class="px-space-md py-space-sm whitespace-nowrap">
                                <span class="font-label-md text-[12px] px-3 py-1 rounded-full inline-block {{ $statusColor }}">
                                    {{ $statusLabel }}
                                </span>
                            </td><td class="p-4">@if(is_array($tiket) && isset($tiket['id_laporan']))<button type="button" data-open-repair="{{ $tiket['id_laporan'] }}" aria-label="Detail laporan {{ $noTiket }}" class="w-10 h-10 rounded-full text-secondary inline-flex items-center justify-center">@include('partials.detail-icon')</button>@endif</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-space-2xl text-center">
                                <span class="material-symbols-outlined text-on-surface-variant/50 text-[48px] block mb-space-sm">inbox</span>
                                <span class="font-body-md text-body-md text-on-surface-variant">Belum ada tiket kerusakan tercatat.</span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@include('partials.repair-timeline-dialog')
<script type="application/json" data-repair-records>@json($tikets->values())</script>
@endsection
