
@extends('layouts.app')

@section('title', 'Riwayat Pemeriksaan Kamar - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]">history</span>
        <span class="font-title-md text-title-md">Riwayat Pemeriksaan Kamar</span>
    </div>
@endsection

@section('content')
<div class="w-full max-w-[1280px] mx-auto flex flex-col gap-space-lg">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-md">
        <div>
            <h1 class="font-headline-md text-headline-md lg:text-[28px] text-primary font-bold">
                Riwayat Pemeriksaan Kamar
            </h1>
            <p class="font-body-md text-body-md text-on-surface-variant mt-1">
                Arsip seluruh hasil pemeriksaan kamar yang telah diselesaikan oleh General Officer.
            </p>
        </div>

        <button type="button"
                onclick="window.print()"
                class="inline-flex items-center justify-center gap-2 px-space-lg py-2.5 rounded-full bg-secondary hover:bg-secondary/90 text-on-secondary font-label-md text-label-md font-semibold shadow-brand-action cursor-pointer transition-all shrink-0 print:hidden">
            <span class="material-symbols-outlined text-[20px]">print</span>
            <span>Cetak / Export Laporan</span>
        </button>
    </div>

    {{-- Metric Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-space-md">

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">
                    Total Kamar Diperiksa
                </span>
                <span class="material-symbols-outlined text-primary text-[22px]">
                    meeting_room
                </span>
            </div>
            <p class="text-3xl font-bold text-primary mt-3">
                {{ $stats['total_diperiksa'] ?? 0 }}
            </p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Audit selesai terarsip
            </p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">
                    Tingkat Kelayakan Huni
                </span>
                <span class="material-symbols-outlined text-success text-[22px]">
                    verified
                </span>
            </div>
            <p class="text-3xl font-bold text-success mt-3">
                {{ $stats['tingkat_kelayakan'] ?? 0 }}%
            </p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Kamar kondisi layak baik
            </p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">
                    Temuan Kerusakan
                </span>
                <span class="material-symbols-outlined text-error text-[22px]">
                    report_problem
                </span>
            </div>
            <p class="text-3xl font-bold text-error mt-3">
                {{ $stats['temuan_kerusakan'] ?? 0 }}
            </p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Laporan kerusakan tercatat
            </p>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card">
            <div class="flex items-center justify-between">
                <span class="font-label-md text-label-md text-on-surface-variant">
                    Rata-rata Waktu Audit
                </span>
                <span class="material-symbols-outlined text-secondary text-[22px]">
                    timer
                </span>
            </div>
            <p class="text-3xl font-bold text-primary mt-3">
                {{ $stats['rata_rata_audit'] ?? 0 }}
                <span class="text-base font-medium text-on-surface-variant">menit</span>
            </p>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Estimasi durasi per kamar
            </p>
        </div>

    </div>

    {{-- Riwayat Table --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-brand-card overflow-hidden">

        <div class="p-space-lg border-b border-outline-variant/25">
            <h2 class="font-headline-sm text-[18px] text-primary font-bold">
                Riwayat Pemeriksaan Kamar
            </h2>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                Daftar hasil pemeriksaan yang telah selesai dan tersimpan sebagai arsip.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse">

                <thead>
                    <tr class="border-b border-outline-variant/25 bg-surface-container-low/40">
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Mahasiswa
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Gedung / Kamar
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Tanggal Audit
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-center">
                            Kondisi
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-center">
                            Kunci Fisik
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-center">
                            RFID
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-center">
                            Validasi Fasilitator
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Petugas
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-center">
                            Aksi
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-outline-variant/20">

                    @forelse ($riwayat as $item)

                        @php
                            $statusKunci = strtolower(trim((string) $item->kunci_fisik));
                            $statusRfid = strtolower(trim((string) $item->rfid_valid));

                            $kunciLabel = match ($statusKunci) {
                                'lengkap' => 'Lengkap',
                                'sebagian' => 'Sebagian',
                                'hilang' => 'Hilang',
                                default => 'Belum Diperiksa',
                            };

                            $kunciClass = match ($statusKunci) {
                                'lengkap' => 'bg-success-container text-on-success-container',
                                'sebagian' => 'bg-amber-500/15 text-amber-800',
                                'hilang' => 'bg-error-container text-on-error-container',
                                default => 'bg-surface-container text-on-surface-variant',
                            };

                            $rfidLabel = match ($statusRfid) {
                                'valid' => 'Valid',
                                'kendala' => 'Ada Kendala',
                                default => 'Belum Diperiksa',
                            };

                            $rfidClass = match ($statusRfid) {
                                'valid' => 'bg-success-container text-on-success-container',
                                'kendala' => 'bg-error-container text-on-error-container',
                                default => 'bg-surface-container text-on-surface-variant',
                            };

                            $namaKondisi = match ($item->kondisi) {
                                'baik' => 'Baik / Layak Huni',
                                'rusak_ringan' => 'Rusak Ringan',
                                'rusak_berat' => 'Rusak Berat',
                                default => 'Belum Diketahui',
                            };

                            $kondisiClass = match ($item->kondisi) {
                                'baik' => 'bg-success-container text-on-success-container',
                                'rusak_ringan' => 'bg-amber-500/15 text-amber-800',
                                'rusak_berat' => 'bg-error-container text-on-error-container',
                                default => 'bg-surface-container text-on-surface-variant',
                            };
                        @endphp

                        <tr class="hover:bg-surface-container-low/30 transition-colors">

                            {{-- Mahasiswa --}}
                            <td class="px-space-md py-space-sm">
                                <div class="flex items-center gap-space-sm">
                                    <div class="w-9 h-9 rounded-full bg-primary text-on-primary flex items-center justify-center shrink-0">
                                        <span class="font-label-md text-label-md">
                                            {{ strtoupper(substr($item->pengguna->nama_lengkap ?? '-', 0, 1)) }}
                                        </span>
                                    </div>

                                    <span class="font-body-md text-body-md text-primary font-medium">
                                        {{ $item->pengguna->nama_lengkap ?? '-' }}
                                    </span>
                                </div>
                            </td>

                            {{-- Gedung / Kamar --}}
                            <td class="font-body-md text-body-md text-primary px-space-md py-space-sm whitespace-nowrap">
                                {{ $item->gedung->nama_gedung ?? '-' }}
                                /
                                {{ $item->kamar->nomor_kamar ?? '-' }}
                            </td>

                            {{-- Tanggal Audit --}}
                            <td class="font-body-md text-body-md text-on-surface-variant px-space-md py-space-sm whitespace-nowrap">
                                {{ $item->tanggal_audit
                                    ? \Carbon\Carbon::parse($item->tanggal_audit)->format('d M Y')
                                    : '-' }}
                            </td>

                            {{-- Kondisi Kamar --}}
                            <td class="px-space-md py-space-sm text-center whitespace-nowrap">
                                <span class="font-label-md text-[12px] px-3 py-1 rounded-full inline-block {{ $kondisiClass }}">
                                    {{ $namaKondisi }}
                                </span>
                            </td>

                            {{-- Status Kunci Fisik --}}
                            <td class="px-space-md py-space-sm text-center whitespace-nowrap">
                                <span class="font-label-md text-[12px] px-3 py-1 rounded-full inline-block {{ $kunciClass }}">
                                    {{ $kunciLabel }}
                                </span>
                            </td>

                            {{-- Status RFID --}}
                            <td class="px-space-md py-space-sm text-center whitespace-nowrap">
                                <span class="font-label-md text-[12px] px-3 py-1 rounded-full inline-block {{ $rfidClass }}">
                                    {{ $rfidLabel }}
                                </span>
                            </td>

                            {{-- Validasi Fasilitator --}}
                            <td class="px-space-md py-space-sm text-center whitespace-nowrap">
                                @if ($item->validasi)
                                    <span class="font-label-md text-[12px] px-3 py-1 rounded-full bg-success-container text-on-success-container inline-block">
                                        Tervalidasi
                                    </span>
                                @else
                                    <span class="font-label-md text-[12px] px-3 py-1 rounded-full bg-amber-500/15 text-amber-800 inline-block">
                                        Menunggu
                                    </span>
                                @endif
                            </td>

                            {{-- Petugas --}}
                            <td class="font-body-md text-body-md text-primary px-space-md py-space-sm whitespace-nowrap">
                                {{ $item->petugas->nama_lengkap ?? '-' }}
                            </td>

                            {{-- Aksi --}}
                            <td class="px-space-md py-space-sm text-center whitespace-nowrap">
                                <a href="{{ route('go.riwayat-pengecekan.show', $item->id) }}"
                                   class="inline-flex items-center gap-1.5 px-3 py-2 rounded-full bg-secondary text-on-secondary hover:bg-secondary/90 font-label-md text-label-md transition-colors">
                                    <span class="material-symbols-outlined text-[18px]">
                                        visibility
                                    </span>
                                    <span>Lihat Detail</span>
                                </a>
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="9" class="p-space-2xl text-center">
                                <span class="material-symbols-outlined text-on-surface-variant/50 text-[48px] block mb-space-sm">
                                    inbox
                                </span>
                                <span class="font-body-md text-body-md text-on-surface-variant">
                                    Belum ada riwayat pemeriksaan kamar.
                                </span>
                            </td>
                        </tr>

                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Footer --}}
        <div class="p-space-md border-t border-outline-variant/25 flex items-center justify-between">
            <span class="font-caption-sm text-caption-sm text-on-surface-variant">
                Menampilkan {{ $riwayat->count() }} data pemeriksaan
            </span>
        </div>

    </div>
</div>
@endsection
