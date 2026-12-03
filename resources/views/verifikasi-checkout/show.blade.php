
@extends('layouts.app')

@section('title', 'Detail Verifikasi Check-out')

@section('navbar-left')
    <div class="flex flex-col">
        <span class="font-title-md text-title-md text-primary">
            Detail Verifikasi Check-out
        </span>
        <span class="font-caption-sm text-caption-sm text-on-surface-variant">
            Pemeriksaan pengajuan check-out dan bebas asrama
        </span>
    </div>
@endsection

@section('content')
@php
    $penempatan = $pengajuan->penempatanKamar;
    $pendaftaran = $penempatan?->pendaftaranHunian;
    $client = $pendaftaran?->client;
    $pengguna = $client?->pengguna;
    $kamar = $penempatan?->kamar;
    $pengecekan = $pengajuan->pengecekan;
    $surat = $pengajuan->suratBebasAsrama;

    // Status pengajuan
    $statusLabel = match ($pengajuan->status_pengajuan) {
        'diajukan' => 'Diajukan',
        'audit_go' => 'Sedang Diperiksa GO',
        'menunggu_persetujuan' => 'Menunggu Verifikasi',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        default => ucfirst(str_replace('_', ' ', $pengajuan->status_pengajuan)),
    };

    $statusClass = match ($pengajuan->status_pengajuan) {
        'diajukan', 'audit_go', 'menunggu_persetujuan'
            => 'bg-amber-100 text-amber-700',
        'disetujui'
            => 'bg-green-100 text-green-700',
        'ditolak'
            => 'bg-error-container text-error',
        default
            => 'bg-surface-container text-on-surface-variant',
    };

    // Catatan pemeriksaan GO
    $catatanPemeriksaan = trim((string) ($pengecekan?->catatan ?? ''));

    if ($catatanPemeriksaan === 'Menunggu audit fisik oleh Petugas General Office (GO).') {
        $catatanPemeriksaan = '';
    }

    // Status RFID
    $rfidLabel = match ($pengecekan?->rfid_valid) {
        'valid' => 'Valid',
        'kendala' => 'Ada Kendala',
        default => 'Belum Diverifikasi',
    };

    $rfidClass = match ($pengecekan?->rfid_valid) {
        'valid' => 'bg-green-100 text-green-700',
        'kendala' => 'bg-red-100 text-red-700',
        default => 'bg-surface-container text-on-surface-variant',
    };

    // Kondisi kunci fisik
    $kunciLabel = match ($pengecekan?->kunci_fisik) {
        'lengkap' => 'Lengkap',
        'sebagian' => 'Sebagian',
        'hilang' => 'Hilang',
        default => 'Belum Diverifikasi',
    };

    $kunciClass = match ($pengecekan?->kunci_fisik) {
        'lengkap' => 'bg-green-100 text-green-700',
        'sebagian' => 'bg-amber-100 text-amber-700',
        'hilang' => 'bg-red-100 text-red-700',
        default => 'bg-surface-container text-on-surface-variant',
    };

    // Normalisasi status pemeriksaan GO
    $statusPengecekan = strtolower(trim(
        (string) ($pengecekan?->status_verifikasi ?? '')
    ));

    // Pemeriksaan harus selesai sebelum Fasilitator mengambil keputusan
    $siapDiverifikasi = $pengecekan &&
        $statusPengecekan === 'selesai';
@endphp

<div class="flex flex-col gap-space-lg">

    {{-- Notifikasi Error --}}
    @if ($errors->any())
        <div class="p-4 rounded-xl bg-red-100 text-red-800 border border-red-200">
            <p class="font-semibold mb-1">Terjadi kesalahan:</p>
            <ul class="list-disc list-inside text-sm">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-space-md">
        <div>
            <h1 class="font-headline-lg text-headline-lg text-primary">
                Detail Pengajuan Check-out
            </h1>
            <p class="text-on-surface-variant mt-1">
                Periksa informasi penghuni dan hasil pemeriksaan kamar.
            </p>
        </div>

        <a href="{{ route('fasilitator.verifikasi-checkout.index') }}"
           class="px-space-md py-2.5 rounded-xl border border-outline-variant text-primary text-sm text-center">
            Kembali ke Daftar
        </a>
    </div>

    {{-- Status Pengajuan --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg">
        <p class="text-sm text-on-surface-variant">Status Pengajuan</p>

        <div class="mt-2">
            <span class="inline-block px-3 py-1 rounded-full text-sm font-semibold {{ $statusClass }}">
                {{ $statusLabel }}
            </span>
        </div>
    </div>

    {{-- Informasi Keputusan Fasilitator --}}
    @if ($pengajuan->status_pengajuan === 'ditolak')
        <div class="bg-red-50 rounded-2xl border border-red-200 p-space-lg">
            <h2 class="font-title-md text-red-700 mb-2">
                Alasan Penolakan
            </h2>

            <p class="text-sm text-red-800">
                {{ $pengajuan->alasan_penolakan ?? 'Tidak ada alasan penolakan.' }}
            </p>
        </div>
    @endif

    @if ($pengajuan->fasilitator)
        <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg">
            <h2 class="font-title-md text-title-md text-primary mb-2">
                Informasi Verifikasi Fasilitator
            </h2>

            <p class="text-sm text-on-surface-variant">
                Diverifikasi oleh
            </p>

            <p class="font-semibold">
                {{ $pengajuan->fasilitator->nama_lengkap }}
            </p>

            <p class="text-sm text-on-surface-variant mt-2">
                Tanggal Verifikasi
            </p>

            <p class="font-semibold">
                {{ $pengajuan->tangal_verifikasi
                    ? \Carbon\Carbon::parse($pengajuan->tangal_verifikasi)->format('d M Y')
                    : '-' }}
            </p>
        </div>
    @endif

    {{-- Informasi Penghuni --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg">
        <h2 class="font-title-md text-title-md text-primary mb-space-md">
            Informasi Penghuni
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
            <div>
                <p class="text-sm text-on-surface-variant">Nama Lengkap</p>
                <p class="font-semibold">
                    {{ $pengguna?->nama_lengkap ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-on-surface-variant">NIM / Nomor Identitas</p>
                <p class="font-semibold">
                    {{ $client?->nomor_identitas ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-on-surface-variant">Gedung</p>
                <p class="font-semibold">
                    {{ $kamar?->gedung?->nama_gedung ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-on-surface-variant">Nomor Kamar</p>
                <p class="font-semibold">
                    {{ $kamar?->nomor_kamar ?? '-' }}
                </p>
            </div>
        </div>
    </div>

    {{-- Informasi Pengajuan --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg">
        <h2 class="font-title-md text-title-md text-primary mb-space-md">
            Informasi Pengajuan
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
            <div>
                <p class="text-sm text-on-surface-variant">Tanggal Pengajuan</p>
                <p class="font-semibold">
                    {{ $pengajuan->tanggal_pengajuan?->format('d M Y') ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-on-surface-variant">Rencana Tanggal Keluar</p>
                <p class="font-semibold">
                    {{ $pengajuan->tanggal_rencanaKeluar?->format('d M Y') ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-on-surface-variant">Alasan Check-out</p>
                <p class="font-semibold">
                    {{ $pengajuan->alasan ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-on-surface-variant">Nominal Deposit</p>
                <p class="font-semibold">
                    Rp{{ number_format((float) $pengajuan->nominal_deposit, 0, ',', '.') }}
                </p>
            </div>
        </div>
    </div>

    {{-- Hasil Pemeriksaan GO --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg">
        <h2 class="font-title-md text-title-md text-primary mb-space-md">
            Hasil Pemeriksaan General Office
        </h2>

        @if ($pengecekan)

            <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md mb-space-md">

                <div>
                    <p class="text-sm text-on-surface-variant">Petugas Pemeriksa</p>
                    <p class="font-semibold">
                        {{ $pengecekan->pengguna?->nama_lengkap ?? '-' }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-on-surface-variant">Tanggal Pemeriksaan</p>
                    <p class="font-semibold">
                        {{ $pengecekan->tanggal_cek?->format('d M Y') ?? '-' }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-on-surface-variant">Kondisi Kamar</p>
                    <p class="font-semibold">
                        {{ $pengecekan->kondisi_kamar
                            ? ucfirst(str_replace('_', ' ', $pengecekan->kondisi_kamar))
                            : 'Belum diperiksa' }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-on-surface-variant">Status Pemeriksaan</p>
                    <p class="font-semibold">
                        {{ ucfirst(str_replace('_', ' ', $pengecekan->status_verifikasi ?? '-')) }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-on-surface-variant">Status RFID</p>
                    <span class="inline-block mt-1 px-3 py-1 rounded-full text-sm font-semibold {{ $rfidClass }}">
                        {{ $rfidLabel }}
                    </span>
                </div>

                <div>
                    <p class="text-sm text-on-surface-variant">Kondisi Kunci Fisik</p>
                    <span class="inline-block mt-1 px-3 py-1 rounded-full text-sm font-semibold {{ $kunciClass }}">
                        {{ $kunciLabel }}
                    </span>
                </div>

            </div>

            {{-- Catatan Pemeriksaan --}}
            <div class="mb-space-md">
                <p class="text-sm text-on-surface-variant">
                    Catatan Pemeriksaan
                </p>

                <p class="font-semibold">
                    {{ $catatanPemeriksaan !== ''
                        ? $catatanPemeriksaan
                        : 'Tidak ada catatan pemeriksaan.' }}
                </p>
            </div>

            {{-- Detail Kondisi Fasilitas --}}
            <h3 class="font-semibold text-on-surface mb-3">
                Detail Kondisi Fasilitas
            </h3>

            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-surface-container text-on-surface-variant">
                        <tr>
                            <th class="px-space-md py-3">Fasilitas</th>
                            <th class="px-space-md py-3">Kondisi</th>
                            <th class="px-space-md py-3">Keterangan</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-outline-variant/30">
                        @forelse ($pengecekan->detailPengecekans as $detail)
                            <tr>
                                <td class="px-space-md py-3">
                                    {{ $detail->fasilitas?->nama_fasilitas ?? '-' }}
                                </td>

                                <td class="px-space-md py-3">
                                    {{ ucfirst($detail->kondisi ?? '-') }}
                                </td>

                                <td class="px-space-md py-3">
                                    {{ $detail->keterangan ?? '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-space-md py-5 text-center text-on-surface-variant">
                                    Belum ada detail pemeriksaan fasilitas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        @else
            <p class="text-sm text-on-surface-variant">
                Belum terdapat data pemeriksaan dari General Office.
            </p>
        @endif

        {{-- Dokumentasi Foto Pemeriksaan GO --}}
        <div class="mt-space-lg">
            <h3 class="font-semibold text-on-surface mb-3">
                Dokumentasi Foto Pemeriksaan GO
            </h3>

            @if (!empty($fotosPengecekan) && count($fotosPengecekan) > 0)

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-space-md">

                    @foreach ($fotosPengecekan as $foto)
                        @php
                            $namaFoto = pathinfo($foto, PATHINFO_FILENAME);

                            $labelFoto = match (true) {
                                str_starts_with($namaFoto, 'umum_') => 'Foto Umum Kamar',
                                str_starts_with($namaFoto, 'mebel_') => 'Foto Mebel',
                                str_starts_with($namaFoto, 'tambahan_') => 'Foto Tambahan',
                                str_starts_with($namaFoto, 'detail_temuan_') => 'Foto Detail Temuan',
                                default => ucwords(str_replace('_', ' ', $namaFoto)),
                            };
                        @endphp

                        <div class="border border-outline-variant/30 rounded-xl p-3 bg-surface-container-lowest">
                            <a href="{{ asset('storage/' . $foto) }}"
                               target="_blank"
                               rel="noopener noreferrer">

                                <img
                                    src="{{ asset('storage/' . $foto) }}"
                                    alt="{{ $labelFoto }}"
                                    class="w-full h-56 object-cover rounded-lg"
                                    loading="lazy"
                                >
                            </a>

                            <p class="mt-2 text-sm font-semibold text-on-surface">
                                {{ $labelFoto }}
                            </p>
                        </div>
                    @endforeach

                </div>

            @else
                <p class="text-sm text-on-surface-variant">
                    Belum ada dokumentasi foto pemeriksaan.
                </p>
            @endif
        </div>
    </div>

    {{-- Informasi SKBA --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg">
        <h2 class="font-title-md text-title-md text-primary mb-space-md">
            Surat Keterangan Bebas Asrama
        </h2>

        @if ($surat)

            <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
                <div>
                    <p class="text-sm text-on-surface-variant">Nomor Surat</p>
                    <p class="font-semibold">
                        {{ $surat->nomor_surat ?? '-' }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-on-surface-variant">Tanggal Terbit</p>
                    <p class="font-semibold">
                        {{ $surat->tanggal_terbit?->format('d M Y') ?? '-' }}
                    </p>
                </div>
            </div>

        @else
            <p class="text-sm text-on-surface-variant">
                SKBA belum diterbitkan.
            </p>
        @endif
    </div>

    {{-- Tindakan Verifikasi Fasilitator --}}
    @if ($pengajuan->status_pengajuan === 'menunggu_persetujuan')

        <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg">

            <h2 class="font-title-md text-title-md text-primary mb-2">
                Keputusan Verifikasi
            </h2>

            <p class="text-sm text-on-surface-variant mb-space-lg">
                Periksa seluruh hasil pemeriksaan General Office sebelum
                memberikan keputusan terhadap pengajuan check-out.
            </p>

            @if ($siapDiverifikasi)

                <div style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: 20px;">

                    {{-- Form Persetujuan --}}
                    <form
                        id="form-persetujuan"
                        action="{{ route('fasilitator.verifikasi-checkout.setujui', $pengajuan->id_pengajuan) }}"
                        method="POST"
                    >
                        @csrf

                        <button
                            type="button"
                            onclick="bukaModal('modal-persetujuan')"
                            style="display: inline-block; background-color: #16a34a; color: white; padding: 12px 20px; border-radius: 10px; font-weight: bold; cursor: pointer; border: none;"
                        >
                            Setujui Pengajuan
                        </button>
                    </form>

                    {{-- Tombol Tolak --}}
                    <button
                        type="button"
                        onclick="bukaModal('modal-penolakan')"
                        style="display: inline-block; background-color: #dc2626; color: white; padding: 12px 20px; border-radius: 10px; font-weight: bold; cursor: pointer; border: none;"
                    >
                        Tolak Pengajuan
                    </button>

                </div>

            @else

                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm mt-4">
                    Pemeriksaan General Office belum selesai. Pengajuan belum dapat disetujui atau ditolak.
                </div>

            @endif
        </div>

    @elseif ($pengajuan->status_pengajuan === 'disetujui')

        <div class="p-4 rounded-xl bg-green-50 border border-green-200 text-green-800">
            <p class="font-semibold">
                Pengajuan telah disetujui.
            </p>

            <p class="text-sm mt-1">
                Surat Keterangan Bebas Asrama telah diterbitkan oleh sistem.
            </p>
        </div>

    @elseif ($pengajuan->status_pengajuan === 'ditolak')

        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800">
            <p class="font-semibold">
                Pengajuan telah ditolak.
            </p>

            <p class="text-sm mt-1">
                Keputusan verifikasi telah disimpan dan pengajuan tidak dapat diproses ulang.
            </p>
        </div>

    @endif

</div>

{{-- MODAL KONFIRMASI PERSETUJUAN --}}
<div
    id="modal-persetujuan"
    style="display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.55); align-items: center; justify-content: center; padding: 20px;"
>
    <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="judul-modal-persetujuan"
        style="width: 100%; max-width: 460px; background: white; border-radius: 20px; padding: 28px; box-shadow: 0 25px 60px rgba(0,0,0,0.2); animation: modalMasuk 0.2s ease-out;"
    >
        <div style="width: 58px; height: 58px; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: #dcfce7; color: #15803d; margin-bottom: 20px;">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 6 9 17l-5-5"/>
                <path d="M12 22a10 10 0 1 0-10-10"/>
            </svg>
        </div>

        <h2 id="judul-modal-persetujuan" style="font-size: 20px; font-weight: 700; color: #172554; margin-bottom: 10px;">
            Konfirmasi Persetujuan
        </h2>

        <p style="font-size: 14px; line-height: 1.7; color: #64748b; margin-bottom: 24px;">
            Apakah Anda yakin ingin menyetujui pengajuan check-out ini?
            Setelah disetujui, sistem akan memproses penerbitan Surat Keterangan Bebas Asrama (SKBA).
        </p>

        <div style="display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 10px;">
            <button
                type="button"
                onclick="tutupModal('modal-persetujuan')"
                style="padding: 11px 18px; border: 1px solid #cbd5e1; border-radius: 10px; background: white; color: #475569; font-weight: 600; cursor: pointer;"
            >
                Batal
            </button>

            <button
                type="button"
                onclick="document.getElementById('form-persetujuan').submit()"
                style="padding: 11px 18px; border: none; border-radius: 10px; background: #16a34a; color: white; font-weight: 600; cursor: pointer;"
            >
                Ya, Setujui
            </button>
        </div>
    </div>
</div>

{{-- MODAL KONFIRMASI PENOLAKAN --}}
<div
    id="modal-penolakan"
    style="display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.55); align-items: center; justify-content: center; padding: 20px;"
>
    <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="judul-modal-penolakan"
        style="width: 100%; max-width: 500px; max-height: 90vh; overflow-y: auto; background: white; border-radius: 20px; padding: 28px; box-shadow: 0 25px 60px rgba(0,0,0,0.2); animation: modalMasuk 0.2s ease-out;"
    >
        <div style="width: 58px; height: 58px; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: #fee2e2; color: #dc2626; margin-bottom: 20px;">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <path d="m15 9-6 6"/>
                <path d="m9 9 6 6"/>
            </svg>
        </div>

        <h2 id="judul-modal-penolakan" style="font-size: 20px; font-weight: 700; color: #172554; margin-bottom: 10px;">
            Konfirmasi Penolakan
        </h2>

        <p style="font-size: 14px; line-height: 1.7; color: #64748b; margin-bottom: 18px;">
            Apakah Anda yakin ingin menolak pengajuan check-out ini?
            Mohon berikan alasan penolakan yang jelas sebagai dasar keputusan verifikasi.
        </p>

        <form
            id="form-penolakan"
            action="{{ route('fasilitator.verifikasi-checkout.tolak', $pengajuan->id_pengajuan) }}"
            method="POST"
        >
            @csrf

            <label for="alasan_penolakan" style="display: block; font-size: 14px; font-weight: 600; color: #334155; margin-bottom: 8px;">
                Alasan Penolakan
            </label>

            <textarea
                id="alasan_penolakan"
                name="alasan_penolakan"
                rows="4"
                required
                minlength="5"
                placeholder="Masukkan alasan penolakan pengajuan..."
                style="width: 100%; padding: 12px 14px; border: 1px solid #cbd5e1; border-radius: 10px; outline: none; resize: vertical; font-size: 14px; color: #334155; box-sizing: border-box;"
            >{{ old('alasan_penolakan') }}</textarea>

            @error('alasan_penolakan')
                <p style="font-size: 13px; color: #dc2626; margin-top: 6px;">
                    {{ $message }}
                </p>
            @enderror

            <div style="display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 10px; margin-top: 22px;">
                <button
                    type="button"
                    onclick="tutupModal('modal-penolakan')"
                    style="padding: 11px 18px; border: 1px solid #cbd5e1; border-radius: 10px; background: white; color: #475569; font-weight: 600; cursor: pointer;"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    style="padding: 11px 18px; border: none; border-radius: 10px; background: #dc2626; color: white; font-weight: 600; cursor: pointer;"
                >
                    Ya, Tolak Pengajuan
                </button>
            </div>
        </form>
    </div>
</div>

<style>
    @keyframes modalMasuk {
        from {
            opacity: 0;
            transform: translateY(12px) scale(0.98);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }
</style>

<script>
    function bukaModal(id) {
        const modal = document.getElementById(id);

        if (modal) {
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
    }

    function tutupModal(id) {
        const modal = document.getElementById(id);

        if (modal) {
            modal.style.display = 'none';
            document.body.style.overflow = '';
        }
    }

    // Tutup modal ketika area luar modal diklik
    document.querySelectorAll('#modal-persetujuan, #modal-penolakan').forEach(function(modal) {
        modal.addEventListener('click', function(event) {
            if (event.target === modal) {
                tutupModal(modal.id);
            }
        });
    });

    // Tutup modal menggunakan tombol Escape
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            tutupModal('modal-persetujuan');
            tutupModal('modal-penolakan');
        }
    });
</script>
@endsection
