
@extends('layouts.app')

@section('title', 'Pengecekan Kamar - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]">door_open</span>
        <span class="font-title-md text-title-md">Pengecekan Kamar</span>
    </div>
@endsection

@section('content')
<div class="w-full max-w-[1280px] mx-auto flex flex-col gap-space-lg">

    {{-- Header --}}
    <div class="flex flex-col gap-1">
        <h1 class="font-headline-md text-headline-md lg:text-[28px] text-primary font-bold">
            Antrean Pengecekan Kamar
        </h1>
        <p class="font-body-md text-body-md text-on-surface-variant">
            Kelola antrean inspeksi kamar mahasiswa yang telah mengajukan check-out.
        </p>
    </div>

    {{-- Banner SOP Kewenangan GO --}}
    <div class="rounded-2xl bg-secondary-fixed/50 border border-secondary/25 p-space-lg flex items-start gap-space-md">
        <div class="w-11 h-11 rounded-xl bg-secondary/15 text-secondary flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[24px]">gavel</span>
        </div>
        <div>
            <h2 class="font-title-md text-title-md text-primary font-bold mb-1">
                Standar Operasional Prosedur (SOP) Kewenangan GO
            </h2>
            <p class="font-body-md text-body-md text-on-surface-variant leading-relaxed">
                General Officer (GO) berwenang melakukan inspeksi fisik kamar, verifikasi serah terima kunci &amp; kartu RFID, serta mencatat tiket kerusakan.
                GO tidak menerbitkan SKBA secara langsung — seluruh hasil audit otomatis diteruskan ke
                <strong>Fasilitator Asrama</strong> untuk verifikasi akhir dan penerbitan SKBA.
            </p>
        </div>
    </div>

    {{-- Panduan 3 Tahap Audit --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-space-md">

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card flex items-start gap-space-md">
            <div class="w-10 h-10 rounded-full bg-secondary text-on-secondary flex items-center justify-center font-bold shrink-0">
                1
            </div>
            <div>
                <span class="font-title-md text-title-md text-primary block">
                    Inspeksi Fisik Kamar
                </span>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                    Periksa kondisi fisik bangunan, perabot, serta kelistrikan &amp; AC sesuai checklist 3 bagian.
                </p>
            </div>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card flex items-start gap-space-md">
            <div class="w-10 h-10 rounded-full bg-secondary text-on-secondary flex items-center justify-center font-bold shrink-0">
                2
            </div>
            <div>
                <span class="font-title-md text-title-md text-primary block">
                    Serah Terima RFID &amp; Kunci
                </span>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                    Validasi kartu akses RFID di reader petugas serta cek kelengkapan kunci fisik asrama.
                </p>
            </div>
        </div>

        <div class="bg-surface-container-lowest rounded-2xl p-space-lg border border-outline-variant/30 shadow-brand-card flex items-start gap-space-md">
            <div class="w-10 h-10 rounded-full bg-secondary text-on-secondary flex items-center justify-center font-bold shrink-0">
                3
            </div>
            <div>
                <span class="font-title-md text-title-md text-primary block">
                    Penerusan ke Fasilitator
                </span>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                    Finalisasi audit agar diteruskan ke Fasilitator untuk persetujuan check-out &amp; SKBA.
                </p>
            </div>
        </div>

    </div>

    {{-- Filter & Sorting Terpadu --}}
    <form method="GET"
          action="{{ route('go.pengecekan-kamar.index') }}"
          class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-md grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-space-md items-end shadow-brand-card">

        <div>
            <label class="font-label-md text-label-md text-on-surface-variant block mb-1">
                Cari Mahasiswa / Kamar
            </label>
            <input type="text"
                   name="search"
                   value="{{ request('search') }}"
                   placeholder="Nama, username, atau no. kamar..."
                   class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
        </div>

        <div>
            <label class="font-label-md text-label-md text-on-surface-variant block mb-1">
                Gedung Asrama
            </label>
            <select name="gedung"
                    onchange="this.form.submit()"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                <option value="all">Semua Gedung</option>
                @foreach ($gedungList as $id => $nama)
                    <option value="{{ $id }}" {{ $gedungFilter == $id ? 'selected' : '' }}>
                        {{ $nama }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="font-label-md text-label-md text-on-surface-variant block mb-1">
                Status Audit
            </label>
            <select name="status"
                    onchange="this.form.submit()"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                <option value="">Semua Antrean Aktif</option>
                <option value="menunggu" {{ $statusFilter == 'menunggu' ? 'selected' : '' }}>
                    Menunggu Pengecekan
                </option>
                <option value="sedang_diperiksa" {{ $statusFilter == 'sedang_diperiksa' ? 'selected' : '' }}>
                    Dalam Pengecekan
                </option>
            </select>
        </div>

        <div class="flex gap-space-sm items-end">
            <div class="flex-1">
                <label class="font-label-md text-label-md text-on-surface-variant block mb-1">
                    Urutkan
                </label>
                <select name="sort"
                        onchange="this.form.submit()"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                    <option value="terbaru" {{ $sort == 'terbaru' ? 'selected' : '' }}>
                        Terbaru
                    </option>
                    <option value="terlama" {{ $sort == 'terlama' ? 'selected' : '' }}>
                        Terlama / Terdekat
                    </option>
                </select>
            </div>

            <button type="submit"
                    class="px-4 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md text-label-md cursor-pointer hover:bg-secondary/90 transition-colors">
                Filter
            </button>
        </div>
    </form>

    {{-- Antrean Table --}}
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-brand-card overflow-hidden">

        <div class="p-space-lg border-b border-outline-variant/25 flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm">
            <div>
                <h2 class="font-headline-sm text-[18px] text-primary font-bold">
                    Daftar Antrean Pengecekan
                </h2>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-0.5">
                    Pengajuan yang pemeriksaannya sudah selesai otomatis dipindahkan ke halaman
                    <a href="{{ route('go.riwayat-pengecekan.index') }}"
                       class="text-secondary font-semibold hover:underline">
                        Riwayat Pengecekan
                    </a>.
                </p>
            </div>

            <span class="font-caption-sm text-caption-sm text-on-surface-variant">
                {{ $antrean->count() }} antrean aktif
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse">
                <thead>
                    <tr class="border-b border-outline-variant/25 bg-surface-container-low/40">
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Mahasiswa
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Gedung
                        </th>
                        <th class="font-label-md text-label-md text-on-surface-variant px-space-md py-space-sm text-left">
                            Kamar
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
                    @forelse ($antrean as $item)
                        @php
                            $namaMhs = is_array($item)
                                ? ($item['nama'] ?? '-')
                                : ($item->pengguna->nama_lengkap ?? '-');

                            $namaGedung = is_array($item)
                                ? ($item['gedung'] ?? '-')
                                : ($item->gedung->nama_gedung ?? '-');

                            $nomorKmr = is_array($item)
                                ? ($item['kamar'] ?? '-')
                                : ($item->kamar->nomor_kamar ?? '-');

                            $tglCheckout = is_array($item)
                                ? ($item['tanggal_checkout_formatted'] ?? '-')
                                : (\Carbon\Carbon::parse($item->tanggal_checkout ?? now())->format('d M Y'));

                            $statusVal = is_array($item)
                                ? ($item['status'] ?? 'menunggu')
                                : ($item->status ?? 'menunggu');

                            $idPengajuan = is_array($item)
                                ? ($item['id_pengajuan'] ?? null)
                                : ($item->id_pengajuan ?? null);

                            $badgeClass = match ($statusVal) {
                                'sedang_diperiksa', 'dalam_pengecekan'
                                    => 'bg-secondary/15 text-secondary',
                                default
                                    => 'bg-amber-500/15 text-amber-800',
                            };

                            $statusLabel = match ($statusVal) {
                                'sedang_diperiksa', 'dalam_pengecekan'
                                    => 'Dalam Pengecekan',
                                default
                                    => 'Menunggu Pengecekan',
                            };
                        @endphp

                        <tr class="hover:bg-surface-container-low/30 transition-colors">
                            <td class="px-space-md py-space-sm">
                                <div class="flex items-center gap-space-sm">
                                    <div class="w-9 h-9 rounded-full bg-primary text-on-primary flex items-center justify-center shrink-0">
                                        <span class="font-label-md text-label-md">
                                            {{ strtoupper(substr($namaMhs, 0, 1)) }}
                                        </span>
                                    </div>

                                    <div>
                                        <span class="font-body-md text-body-md text-primary font-medium block">
                                            {{ $namaMhs }}
                                        </span>
                                        <span class="font-caption-sm text-[11px] font-mono text-on-surface-variant">
                                            {{ $item['no_audit'] ?? '' }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            <td class="font-body-md text-body-md text-primary px-space-md py-space-sm">
                                {{ $namaGedung }}
                            </td>

                            <td class="font-body-md text-body-md text-primary px-space-md py-space-sm">
                                {{ $nomorKmr }}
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
                                @if ($statusVal === 'menunggu')
                                    <form action="{{ route('go.pengecekan-kamar.mulai', $idPengajuan) }}"
                                          method="POST"
                                          class="inline">
                                        @csrf
                                        <button type="submit"
                                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-secondary hover:bg-secondary/90 text-on-secondary font-label-md text-label-md cursor-pointer transition-colors">
                                            <span class="material-symbols-outlined text-[18px]">
                                                play_arrow
                                            </span>
                                            <span>Mulai</span>
                                        </button>
                                    </form>

                                @elseif (in_array($statusVal, ['sedang_diperiksa', 'dalam_pengecekan'], true))
                                    <a href="{{ route('go.pengecekan-kamar.show', $idPengajuan) }}"
                                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-primary hover:bg-primary/90 text-on-primary font-label-md text-label-md transition-colors">
                                        <span class="material-symbols-outlined text-[18px]">
                                            edit_note
                                        </span>
                                        <span>Lanjutkan</span>
                                    </a>
                                @endif
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="6" class="p-space-2xl text-center">
                                <span class="material-symbols-outlined text-on-surface-variant/50 text-[48px] block mb-space-sm">
                                    inbox
                                </span>
                                <span class="font-body-md text-body-md text-on-surface-variant">
                                    Belum ada antrean pengecekan kamar.
                                </span>
                                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                                    Semua pengajuan yang sudah selesai diperiksa dapat dilihat melalui Riwayat Pengecekan.
                                </p>
                                <a href="{{ route('go.riwayat-pengecekan.index') }}"
                                   class="inline-flex items-center gap-1 mt-3 text-secondary font-semibold hover:underline">
                                    Lihat Riwayat Pengecekan
                                    <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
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
