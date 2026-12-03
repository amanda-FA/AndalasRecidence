
@extends('layouts.app')

@section('title', 'Detail Riwayat Pemeriksaan - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <a href="{{ route('go.riwayat-pengecekan.index') }}"
           class="material-symbols-outlined text-secondary text-[22px]">
            arrow_back
        </a>
        <span class="font-title-md text-title-md">Detail Riwayat Pemeriksaan</span>
    </div>
@endsection

@section('content')
<div class="w-full max-w-[1100px] mx-auto flex flex-col gap-space-lg">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-md">
        <div>
            <h1 class="font-headline-md text-primary font-bold">
                Detail Hasil Pemeriksaan Kamar
            </h1>
            <p class="font-body-md text-on-surface-variant mt-1">
                Informasi lengkap hasil audit fisik kamar oleh General Officer.
            </p>
        </div>

        <a href="{{ route('go.riwayat-pengecekan.index') }}"
           class="inline-flex items-center justify-center gap-2 px-space-lg py-2.5 rounded-full border border-outline-variant text-primary hover:bg-surface-container-low transition-colors">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span>
            Kembali ke Riwayat
        </a>
    </div>

    {{-- Informasi Mahasiswa --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg shadow-brand-card">
        <h2 class="font-title-md text-primary font-bold mb-space-md">
            Informasi Mahasiswa
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-space-lg">

            <div>
                <p class="font-caption-sm text-on-surface-variant">Nama Mahasiswa</p>
                <p class="font-body-md text-primary font-semibold">
                    {{ $mahasiswa?->nama_lengkap ?? '-' }}
                </p>
            </div>

            <div>
                <p class="font-caption-sm text-on-surface-variant">NIM</p>
                <p class="font-body-md text-primary font-semibold">
                    {{ $client?->nomor_identitas ?? '-' }}
                </p>
            </div>

            <div>
                <p class="font-caption-sm text-on-surface-variant">Gedung Asrama</p>
                <p class="font-body-md text-primary font-semibold">
                    {{ $gedung?->nama_gedung ?? '-' }}
                </p>
            </div>

            <div>
                <p class="font-caption-sm text-on-surface-variant">Nomor Kamar</p>
                <p class="font-body-md text-primary font-semibold">
                    {{ $kamar?->nomor_kamar ?? '-' }}
                </p>
            </div>

            <div>
                <p class="font-caption-sm text-on-surface-variant">Tanggal Pemeriksaan</p>
                <p class="font-body-md text-primary font-semibold">
                    {{ $pengecekan->tanggal_cek
                        ? \Carbon\Carbon::parse($pengecekan->tanggal_cek)->format('d M Y')
                        : '-' }}
                </p>
            </div>

            <div>
                <p class="font-caption-sm text-on-surface-variant">Petugas Pemeriksa</p>
                <p class="font-body-md text-primary font-semibold">
                    {{ $pengecekan->pengguna?->nama_lengkap ?? '-' }}
                </p>
            </div>

        </div>
    </div>

    {{-- Hasil Pemeriksaan GO --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg shadow-brand-card">
        <h2 class="font-title-md text-primary font-bold mb-space-md">
            Hasil Pemeriksaan General Office
        </h2>

        @php
            $kondisiLabel = match ($pengecekan->kondisi_kamar) {
                'baik' => 'Baik / Layak Huni',
                'rusak_ringan' => 'Rusak Ringan',
                'rusak_berat' => 'Rusak Berat',
                default => ucfirst(str_replace('_', ' ', $pengecekan->kondisi_kamar ?? '-')),
            };

            $kondisiClass = match ($pengecekan->kondisi_kamar) {
                'baik' => 'bg-success-container text-on-success-container',
                'rusak_ringan' => 'bg-amber-500/15 text-amber-800',
                'rusak_berat' => 'bg-error-container text-on-error-container',
                default => 'bg-surface-container text-on-surface-variant',
            };

            $kunciLabel = match ($pengecekan->kunci_fisik) {
                'lengkap' => 'Lengkap',
                'sebagian' => 'Sebagian',
                'hilang' => 'Hilang',
                default => 'Belum Diperiksa',
            };

            $kunciClass = match ($pengecekan->kunci_fisik) {
                'lengkap' => 'bg-success-container text-on-success-container',
                'sebagian' => 'bg-amber-500/15 text-amber-800',
                'hilang' => 'bg-error-container text-on-error-container',
                default => 'bg-surface-container text-on-surface-variant',
            };

            $rfidLabel = match ($pengecekan->rfid_valid) {
                'valid' => 'Terbaca Valid',
                'kendala' => 'Ada Kendala',
                default => 'Belum Diperiksa',
            };

            $rfidClass = match ($pengecekan->rfid_valid) {
                'valid' => 'bg-success-container text-on-success-container',
                'kendala' => 'bg-error-container text-on-error-container',
                default => 'bg-surface-container text-on-surface-variant',
            };
        @endphp

        <div class="grid grid-cols-1 md:grid-cols-2 gap-space-lg">

            <div>
                <p class="font-caption-sm text-on-surface-variant mb-2">
                    Kondisi Kamar
                </p>
                <span class="inline-block px-3 py-1.5 rounded-full text-sm font-semibold {{ $kondisiClass }}">
                    {{ $kondisiLabel }}
                </span>
            </div>

            <div>
                <p class="font-caption-sm text-on-surface-variant mb-2">
                    Status Pemeriksaan
                </p>
                <span class="inline-block px-3 py-1.5 rounded-full text-sm font-semibold bg-success-container text-on-success-container">
                    Selesai
                </span>
            </div>

            <div>
                <p class="font-caption-sm text-on-surface-variant mb-2">
                    Kondisi Kunci Fisik
                </p>
                <span class="inline-block px-3 py-1.5 rounded-full text-sm font-semibold {{ $kunciClass }}">
                    {{ $kunciLabel }}
                </span>
            </div>

            <div>
                <p class="font-caption-sm text-on-surface-variant mb-2">
                    Status RFID
                </p>
                <span class="inline-block px-3 py-1.5 rounded-full text-sm font-semibold {{ $rfidClass }}">
                    {{ $rfidLabel }}
                </span>
            </div>

        </div>

        <div class="mt-space-lg">
            <p class="font-caption-sm text-on-surface-variant mb-2">
                Catatan Pemeriksaan
            </p>
            <div class="rounded-xl bg-surface-container-low p-space-md">
                <p class="font-body-md text-primary whitespace-pre-line">
                    {{ $pengecekan->catatan ?: 'Tidak ada catatan pemeriksaan.' }}
                </p>
            </div>
        </div>
    </div>

    {{-- Detail Checklist Fasilitas --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg shadow-brand-card">
        <h2 class="font-title-md text-primary font-bold mb-space-md">
            Detail Kondisi Fasilitas
        </h2>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse">
                <thead>
                    <tr class="bg-surface-container-low">
                        <th class="text-left font-label-md text-on-surface-variant p-3">
                            Nama Fasilitas
                        </th>
                        <th class="text-center font-label-md text-on-surface-variant p-3">
                            Kondisi
                        </th>
                        <th class="text-left font-label-md text-on-surface-variant p-3">
                            Keterangan
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-outline-variant/20">
                    @forelse ($pengecekan->detailPengecekans as $detail)
                        <tr>
                            <td class="p-3 font-body-md text-primary">
                                {{ $detail->fasilitas?->nama_fasilitas ?? '-' }}
                            </td>

                            <td class="p-3 text-center whitespace-nowrap">
                                @if ($detail->kondisi === 'baik')
                                    <span class="inline-block px-3 py-1 rounded-full text-xs bg-success-container text-on-success-container">
                                        Baik
                                    </span>
                                @else
                                    <span class="inline-block px-3 py-1 rounded-full text-xs bg-error-container text-on-error-container">
                                        Rusak
                                    </span>
                                @endif
                            </td>

                            <td class="p-3 font-body-md text-on-surface-variant">
                                {{ $detail->keterangan ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="p-space-lg text-center text-on-surface-variant">
                                Belum ada detail checklist fasilitas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Dokumentasi Foto Pemeriksaan --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg shadow-brand-card">
        <h2 class="font-title-md text-primary font-bold mb-space-md">
            Dokumentasi Foto Pemeriksaan GO
        </h2>

        @if (count($fotoPengecekan) > 0)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-space-md">

                @foreach ($fotoPengecekan as $foto)
                    @php
                        $namaFoto = pathinfo($foto, PATHINFO_FILENAME);
                        $namaFoto = preg_replace('/_\d+$/', '', $namaFoto);

                        $labelFoto = match ($namaFoto) {
                            'umum' => 'Foto Umum Kamar',
                            'mebel' => 'Foto Mebel',
                            'tambahan' => 'Foto Tambahan',
                            'detail_temuan' => 'Foto Detail Temuan',
                            default => ucfirst(str_replace('_', ' ', $namaFoto)),
                        };
                    @endphp

                    <div class="rounded-xl overflow-hidden border border-outline-variant/30">
                        <img
                            src="{{ asset('storage/' . $foto) }}"
                            alt="{{ $labelFoto }}"
                            class="w-full h-64 object-cover"
                            loading="lazy"
                        >

                        <div class="p-3">
                            <p class="font-label-md text-primary">
                                {{ $labelFoto }}
                            </p>
                        </div>
                    </div>
                @endforeach

            </div>
        @else
            <div class="rounded-xl bg-surface-container-low p-space-lg text-center">
                <span class="material-symbols-outlined text-on-surface-variant text-4xl">
                    image_not_supported
                </span>
                <p class="font-body-md text-on-surface-variant mt-2">
                    Tidak ada dokumentasi foto pemeriksaan.
                </p>
            </div>
        @endif
    </div>

    {{-- Tombol Kembali --}}
    <div class="flex justify-end print:hidden">
        <a href="{{ route('go.riwayat-pengecekan.index') }}"
           class="inline-flex items-center gap-2 px-space-lg py-2.5 rounded-full bg-secondary text-on-secondary hover:bg-secondary/90 font-label-md transition-colors">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span>
            Kembali ke Riwayat
        </a>
    </div>

</div>
@endsection
