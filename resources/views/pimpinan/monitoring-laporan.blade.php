@extends('layouts.app')

@section('title', 'Monitoring Kerusakan Fasilitas - Pimpinan Andalas Residence')

@push('styles')
<style>
    @media print {
        @page {
            size: A4 portrait;
            margin: 1.2cm 1cm 1.2cm 1cm;
        }
        body {
            background-color: #ffffff !important;
            color: #000000 !important;
            font-family: 'Times New Roman', Times, serif !important;
            font-size: 10pt !important;
        }
        .print\:hidden {
            display: none !important;
        }
        .print\:block {
            display: block !important;
        }
        .print-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5pt;
        }
        .print-table th, .print-table td {
            border: 1px solid #222222 !important;
            padding: 4px 6px !important;
            vertical-align: top;
        }
        .print-table th {
            background-color: #f1f5f9 !important;
            font-weight: bold;
            text-align: center;
        }
        .kop-border {
            border-bottom: 3px double #000000 !important;
        }
    }
</style>
@endpush

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]">monitoring</span>
        <span class="font-label-md text-label-md font-semibold">Monitoring Kerusakan Fasilitas</span>
    </div>
@endsection

@section('content')
@php
    $filters = $filters ?? [
        'status' => 'semua',
        'gedung_id' => 'semua',
        'periode' => 'semua',
        'search' => '',
    ];
    $periodeLabels = [
        'semua' => 'Seluruh Periode',
        'hari_ini' => 'Hari Ini',
        '7_hari' => '7 Hari Terakhir',
        '30_hari' => '30 Hari Terakhir',
        'bulan_ini' => 'Bulan Ini',
    ];
@endphp

{{-- ========================================================================= --}}
{{-- 1. TAMPILAN INTERAKTIF WEB (Disembunyikan Otomatis Saat Dicetak / Print)   --}}
{{-- ========================================================================= --}}
<div class="max-w-6xl mx-auto w-full flex flex-col gap-space-lg print:hidden">

    {{-- Title & Action Bar --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-md">
        <div>
            <h1 class="font-headline-lg text-headline-lg text-primary tracking-tight">Monitoring Kerusakan Fasilitas</h1>
            <p class="font-body-md text-body-md text-on-surface-variant mt-1">Pemantauan rekapitulasi status penanganan fasilitas di seluruh asrama.</p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-space-md py-2 rounded-lg bg-surface-container-lowest text-primary shadow-sm hover:bg-surface-container-low transition-all font-label-md text-label-md cursor-pointer border border-outline-variant/10">
                <span class="material-symbols-outlined text-[18px]">print</span>
                <span>Cetak Rekap</span>
            </button>
        </div>
    </div>

    {{-- 4 Stat Summary Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-space-md">
        <div class="bg-surface-container-lowest p-space-md rounded-xl shadow-sm flex flex-col justify-between">
            <span class="font-caption-sm-medium text-caption-sm-medium text-on-surface-variant uppercase tracking-wider">Total Laporan</span>
            <div class="mt-2 flex items-baseline gap-2">
                <span class="font-headline-lg text-headline-lg text-primary font-bold">{{ $kpi['total_laporan'] }}</span>
                <span class="font-caption-sm text-caption-sm text-on-surface-variant">Tiket</span>
            </div>
        </div>

        <div class="bg-surface-container-lowest p-space-md rounded-xl shadow-sm flex flex-col justify-between">
            <span class="font-caption-sm-medium text-caption-sm-medium text-on-surface-variant uppercase tracking-wider">Selesai Diperbaiki</span>
            <div class="mt-2 flex items-baseline justify-between">
                <div class="flex items-baseline gap-2">
                    <span class="font-headline-lg text-headline-lg text-success font-bold">{{ $kpi['selesai'] }}</span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">Tiket</span>
                </div>
                <span class="text-caption-sm font-semibold text-success">{{ $kpi['persen_selesai'] }}%</span>
            </div>
        </div>

        <div class="bg-surface-container-lowest p-space-md rounded-xl shadow-sm flex flex-col justify-between">
            <span class="font-caption-sm-medium text-caption-sm-medium text-on-surface-variant uppercase tracking-wider">Sedang Dikerjakan</span>
            <div class="mt-2 flex items-baseline gap-2">
                <span class="font-headline-lg text-headline-lg text-[#99620a] font-bold">{{ $kpi['dalam_pengerjaan'] }}</span>
                <span class="font-caption-sm text-caption-sm text-on-surface-variant">Tiket</span>
            </div>
        </div>

        <div class="bg-surface-container-lowest p-space-md rounded-xl shadow-sm flex flex-col justify-between">
            <span class="font-caption-sm-medium text-caption-sm-medium text-on-surface-variant uppercase tracking-wider">Menunggu / Tertunda</span>
            <div class="mt-2 flex items-baseline gap-2">
                <span class="font-headline-lg text-headline-lg text-secondary font-bold">{{ $kpi['menunggu'] + $kpi['tertunda'] }}</span>
                <span class="font-caption-sm text-caption-sm text-on-surface-variant">Tiket</span>
            </div>
        </div>
    </div>

    {{-- Rekapitulasi per Gedung --}}
    @if ($rekapGedung->isNotEmpty())
        <div class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm border border-outline-variant/10">
            <h2 class="font-title-md text-title-md text-primary font-semibold mb-3">Distribusi Penanganan per Gedung</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-space-sm">
                @foreach ($rekapGedung as $gedung)
                    <div class="p-3 bg-surface-container-low rounded-lg flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <strong class="text-primary text-[13px]">{{ $gedung['nama_gedung'] }}</strong>
                            <span class="text-[11px] font-semibold text-secondary">{{ $gedung['total'] }} Laporan</span>
                        </div>
                        <div class="mt-2 flex items-center justify-between text-caption-sm text-on-surface-variant">
                            <span>Selesai: <strong class="text-success">{{ $gedung['selesai'] }}</strong></span>
                            <span>Proses: <strong class="text-[#99620a]">{{ $gedung['dalam_proses'] }}</strong></span>
                            <span>Penyelesaian: <strong class="text-primary">{{ $gedung['tingkat_selesai'] }}%</strong></span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Tabel Laporan Terkini --}}
    <div class="bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden border border-outline-variant/10 flex flex-col">
        <form method="GET" action="{{ route('pimpinan.monitoring-kerusakan.index') }}" class="p-space-md flex flex-col lg:flex-row lg:items-center justify-between gap-space-sm border-b border-surface-container">
            <h2 class="font-title-md text-title-md text-primary font-semibold shrink-0">Daftar Laporan Terkini</h2>

            <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto">
                <input id="search-monitoring" name="search" value="{{ $filters['search'] }}" type="search" placeholder="Cari tiket, gedung, fasilitas..." class="px-3 py-1.5 bg-surface-container-low rounded-lg font-body-md text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary/20 w-full sm:w-52">

                <select name="gedung_id" id="filter-gedung-monitoring" onchange="this.form.submit()" class="px-3 py-1.5 bg-surface-container-low rounded-lg font-body-md text-body-md text-on-surface outline-none cursor-pointer">
                    <option value="semua">Semua Gedung</option>
                    @foreach ($gedungs as $g)
                        <option value="{{ $g->id_gedung }}" @selected((string) $filters['gedung_id'] === (string) $g->id_gedung)>{{ $g->nama_gedung }}</option>
                    @endforeach
                </select>

                <select name="periode" id="filter-periode-monitoring" onchange="this.form.submit()" class="px-3 py-1.5 bg-surface-container-low rounded-lg font-body-md text-body-md text-on-surface outline-none cursor-pointer">
                    @foreach ($periodeLabels as $pVal => $pLabel)
                        <option value="{{ $pVal }}" @selected($filters['periode'] === $pVal)>{{ $pLabel }}</option>
                    @endforeach
                </select>

                <select name="status" id="filter-status-monitoring" onchange="this.form.submit()" class="px-3 py-1.5 bg-surface-container-low rounded-lg font-body-md text-body-md text-on-surface outline-none cursor-pointer">
                    <option value="semua" @selected($filters['status'] === 'semua')>Semua Status</option>
                    <option value="selesai" @selected($filters['status'] === 'selesai')>Selesai</option>
                    <option value="dalam_pengerjaan" @selected($filters['status'] === 'dalam_pengerjaan')>Dalam Pengerjaan</option>
                    <option value="diajukan" @selected($filters['status'] === 'diajukan')>Menunggu</option>
                    <option value="tertunda" @selected($filters['status'] === 'tertunda')>Tertunda</option>
                </select>

                @if ($filters['status'] !== 'semua' || $filters['gedung_id'] !== 'semua' || $filters['periode'] !== 'semua' || $filters['search'] !== '')
                    <a href="{{ route('pimpinan.monitoring-kerusakan.index') }}" class="px-2.5 py-1.5 rounded-lg bg-surface-container text-on-surface-variant hover:text-primary text-[12px] font-medium transition-colors">
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-body-md border-collapse">
                <thead class="bg-surface-container-low text-on-surface-variant text-[11px] uppercase font-semibold">
                    <tr>
                        <th class="py-2.5 px-space-md w-28">ID Tiket</th>
                        <th class="py-2.5 px-space-md w-28">Tgl Lapor</th>
                        <th class="py-2.5 px-space-md">Fasilitas &amp; Kendala</th>
                        <th class="py-2.5 px-space-md w-40">Lokasi Hunian</th>
                        <th class="py-2.5 px-space-md w-36">Pelapor</th>
                        <th class="py-2.5 px-space-md w-40">Teknisi</th>
                        <th class="py-2.5 px-space-md text-center w-28">Status</th>
                        <th class="py-2.5 px-space-md text-center w-20">Aksi</th>
                    </tr>
                </thead>
                <tbody id="rows-monitoring" class="divide-y divide-surface-container">
                    @forelse ($reports as $item)
                        <tr class="monitoring-row hover:bg-surface-container-low/30 transition-colors"
                            data-keyword="{{ strtolower($item['nomor_tiket'] . ' ' . $item['gedung_nama'] . ' ' . $item['fasilitas_nama'] . ' ' . $item['deskripsi'] . ' ' . $item['pelapor_nama']) }}"
                            data-status="{{ $item['status_perbaikan'] }}">
                            <td class="py-3 px-space-md font-mono text-[13px] font-semibold text-secondary">
                                {{ $item['nomor_tiket'] }}
                            </td>
                            <td class="py-3 px-space-md text-[13px] text-on-surface">
                                {{ $item['tanggal_lapor'] }}
                            </td>
                            <td class="py-3 px-space-md">
                                <div class="font-medium text-primary text-[13px]">{{ $item['fasilitas_nama'] }}</div>
                                <div class="text-[12px] text-on-surface-variant line-clamp-1">{{ $item['deskripsi'] }}</div>
                            </td>
                            <td class="py-3 px-space-md text-[13px]">
                                <div class="text-primary font-medium">{{ $item['gedung_nama'] }}</div>
                                <div class="text-[11px] text-outline">{{ $item['kamar_nomor'] }}</div>
                            </td>
                            <td class="py-3 px-space-md text-[13px] text-on-surface">
                                {{ $item['pelapor_nama'] }}
                            </td>
                            <td class="py-3 px-space-md text-[13px] text-on-surface">
                                {{ $item['teknisi_nama'] }}
                            </td>
                            <td class="py-3 px-space-md text-center">
                                <span class="inline-block px-2 py-0.5 rounded text-[11px] font-medium {{ $item['status_badge'] }}">
                                    {{ $item['status_label'] }}
                                </span>
                            </td>
                            <td class="py-3 px-space-md text-center">
                                <button type="button"
                                    data-open-repair="{{ $item['id_laporan'] }}"
                                    aria-label="Lihat Detail Laporan {{ $item['nomor_tiket'] }}" class="w-10 h-10 rounded-full inline-flex items-center justify-center text-secondary cursor-pointer">
                                    @include('partials.detail-icon')
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 px-space-md text-center text-on-surface-variant text-body-md">
                                Data laporan kerusakan tidak tersedia untuk kriteria yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div id="monitoring-empty-js" hidden class="py-8 px-space-md text-center text-on-surface-variant text-caption-sm">
            Data tidak ditemukan untuk kata kunci pencarian tersebut.
        </div>

        <div class="px-space-md py-2.5 border-t border-surface-container flex items-center justify-between text-[11px] text-on-surface-variant bg-surface-container-lowest">
            <span>Total laporan ditampilkan: <strong id="monitoring-visible-count" class="text-primary">{{ $reports->count() }}</strong></span>
            <span>Data diambil langsung dari basis data pelaporan kerusakan</span>
        </div>
    </div>

</div>

{{-- ========================================================================= --}}
{{-- 2. DOKUMEN CETAK RESMI (Hanya Muncul Saat Mencetak / PDF - Resmi & Rapi)    --}}
{{-- ========================================================================= --}}
<div class="hidden print:block font-serif text-black leading-tight">

    {{-- Kop Surat Resmi Universitas Andalas --}}
    <div class="flex items-center justify-between pb-3 mb-4 kop-border">
        <div class="flex items-center gap-4">
            <img src="{{ asset('images/logo_unand.png') }}" alt="Logo Universitas Andalas" class="w-16 h-20 object-contain shrink-0">
            <div>
                <h4 class="text-[10pt] uppercase tracking-wider font-semibold text-gray-800">KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI</h4>
                <h2 class="text-[14pt] font-bold uppercase tracking-wider text-black">UNIVERSITAS ANDALAS</h2>
                <h3 class="text-[12pt] font-bold uppercase text-black">UPT ASRAMA MAHASISWA (ANDALAS RESIDENCE)</h3>
                <p class="text-[8.5pt] text-gray-700 italic">Gedung Pengelola Asrama, Kampus Limau Manis, Padang 25163 | Telp: (0751) 71181 | Laman: asrama.unand.ac.id</p>
            </div>
        </div>
    </div>

    {{-- Judul Laporan Formal --}}
    <div class="text-center my-4">
        <h1 class="text-[13pt] font-bold uppercase underline tracking-wide">REKAPITULASI PEMANTAUAN KERUSAKAN FASILITAS ASRAMA</h1>
        <p class="text-[9.5pt] text-gray-800 mt-1">
            Nomor Dokumen: AR/MNT-KERUSAKAN/{{ date('Y/m') }}/01 &bull;
            Periode: {{ $periodeLabels[$filters['periode']] ?? 'Seluruh Periode' }} &bull;
            Tanggal Cetak: {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d F Y') }}
        </p>
    </div>

    {{-- I. Ringkasan Penanganan Fasilitas --}}
    <div class="mb-4">
        <h5 class="text-[10pt] font-bold uppercase mb-1.5">I. RINGKASAN PENANGANAN FASILITAS EKSEKUTIF</h5>
        <table class="print-table">
            <thead>
                <tr>
                    <th>Total Laporan</th>
                    <th>Selesai Diperbaiki</th>
                    <th>Sedang Dikerjakan</th>
                    <th>Menunggu / Tertunda</th>
                    <th>Tingkat Penyelesaian (%)</th>
                </tr>
            </thead>
            <tbody>
                <tr class="text-center font-medium">
                    <td>{{ $kpi['total_laporan'] }} Tiket</td>
                    <td>{{ $kpi['selesai'] }} Tiket</td>
                    <td>{{ $kpi['dalam_pengerjaan'] }} Tiket</td>
                    <td>{{ $kpi['menunggu'] + $kpi['tertunda'] }} Tiket</td>
                    <td><strong>{{ $kpi['persen_selesai'] }}%</strong></td>
                </tr>
            </tbody>
        </table>
    </div>

    {{-- II. Distribusi per Gedung --}}
    @if ($rekapGedung->isNotEmpty())
        <div class="mb-4">
            <h5 class="text-[10pt] font-bold uppercase mb-1.5">II. REKAPITULASI PENANGANAN PER GEDUNG ASRAMA</h5>
            <table class="print-table">
                <thead>
                    <tr>
                        <th class="w-8">No</th>
                        <th>Nama Gedung Asrama</th>
                        <th class="w-24">Total Laporan</th>
                        <th class="w-24">Selesai</th>
                        <th class="w-28">Dalam Proses</th>
                        <th class="w-28">Penyelesaian (%)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rekapGedung as $index => $gedung)
                        <tr>
                            <td class="text-center">{{ $index + 1 }}</td>
                            <td>{{ $gedung['nama_gedung'] }}</td>
                            <td class="text-center">{{ $gedung['total'] }}</td>
                            <td class="text-center">{{ $gedung['selesai'] }}</td>
                            <td class="text-center">{{ $gedung['dalam_proses'] }}</td>
                            <td class="text-center font-semibold">{{ $gedung['tingkat_selesai'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- III. Rincian Laporan Kerusakan --}}
    <div class="mb-6">
        <h5 class="text-[10pt] font-bold uppercase mb-1.5">III. RINCIAN STATUS TIKET KERUSAKAN FASILITAS</h5>
        <table class="print-table">
            <thead>
                <tr>
                    <th class="w-7">No</th>
                    <th class="w-24">No. Tiket</th>
                    <th class="w-20">Tgl Lapor</th>
                    <th>Fasilitas &amp; Kendala Kerusakan</th>
                    <th class="w-32">Lokasi Hunian</th>
                    <th class="w-28">Pelapor</th>
                    <th class="w-32">Teknisi</th>
                    <th class="w-20">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reports as $index => $item)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="text-center font-mono font-semibold text-[9pt]">{{ $item['nomor_tiket'] }}</td>
                        <td class="text-center text-[9pt]">{{ $item['tanggal_lapor'] }}</td>
                        <td>
                            <strong>{{ $item['fasilitas_nama'] }}</strong><br>
                            <span class="text-[8.5pt] text-gray-700">{{ $item['deskripsi'] }}</span>
                        </td>
                        <td>{{ $item['gedung_nama'] }}<br><span class="text-[8.5pt] text-gray-700">{{ $item['kamar_nomor'] }}</span></td>
                        <td>{{ $item['pelapor_nama'] }}</td>
                        <td>{{ $item['teknisi_nama'] }}</td>
                        <td class="text-center font-semibold">{{ $item['status_label'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center py-4">Data laporan kerusakan tidak tersedia.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Kolom Pengesahan Tanda Tangan Resmi --}}
    <div class="mt-8 pt-2 flex justify-between text-[10pt]" style="page-break-inside: avoid;">
        <div class="text-center w-64">
            <p>Mengetahui,</p>
            <p class="font-bold">Koordinator Sarana &amp; Fasilitas</p>
            <div class="h-20"></div>
            <p class="font-bold underline">Rahadian Triputra, S.T., M.T.</p>
            <p class="text-[8.5pt]">NIP. 198503152010121002</p>
        </div>
        <div class="text-center w-64">
            <p>Padang, {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d F Y') }}</p>
            <p class="font-bold">Kepala UPT Asrama Mahasiswa</p>
            <div class="h-20"></div>
            <p class="font-bold underline">{{ auth()->user()?->nama_lengkap ?? 'Prof. Dr. Ir. H. Mansyur, M.T.' }}</p>
            <p class="text-[8.5pt]">NIP. 197405201999031001</p>
        </div>
    </div>

</div>

{{-- Modal Detail Laporan Kerusakan (Read-Only Pimpinan) --}}
<div id="modal-detail-laporan" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs print:hidden">
    <div class="bg-surface-container-lowest rounded-xl max-w-2xl w-full max-h-[90vh] flex flex-col shadow-xl border border-outline-variant/10 overflow-hidden">

        {{-- Header Modal --}}
        <div class="p-space-md border-b border-surface-container flex items-center justify-between bg-surface-container-low/40">
            <div class="flex items-center gap-2">
                <span id="modal-nomor-tiket" class="font-mono text-title-md font-bold text-primary">TKT-XXXX</span>
                <span id="modal-status-badge" class="px-2 py-0.5 rounded text-[11px] font-medium">Status</span>
            </div>
            <button type="button" onclick="closeDetailLaporan()" class="p-1 text-on-surface-variant hover:text-primary rounded-lg transition-colors cursor-pointer">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>

        {{-- Body Modal (Scrollable) --}}
        <div class="p-space-md overflow-y-auto flex flex-col gap-space-md text-[13px]">
            {{-- Info Pokok --}}
            <div class="grid grid-cols-2 gap-3 bg-surface-container-low/40 p-3 rounded-lg">
                <div>
                    <span class="text-caption-sm text-on-surface-variant block">Pelapor &amp; Kontak</span>
                    <strong id="modal-pelapor" class="text-primary block">-</strong>
                    <span id="modal-kontak-pelapor" class="text-[11px] text-outline block">-</span>
                </div>
                <div>
                    <span class="text-caption-sm text-on-surface-variant block">Lokasi Hunian</span>
                    <strong id="modal-gedung" class="text-primary block">-</strong>
                    <span id="modal-kamar" class="text-[11px] text-outline block">-</span>
                </div>
                <div>
                    <span class="text-caption-sm text-on-surface-variant block">Teknisi Penanggung Jawab</span>
                    <strong id="modal-teknisi" class="text-primary block">-</strong>
                </div>
                <div>
                    <span class="text-caption-sm text-on-surface-variant block">Target Batas Waktu (SLA)</span>
                    <span id="modal-sla" class="text-secondary font-medium block">-</span>
                </div>
            </div>

            {{-- Fasilitas & Kendala --}}
            <div>
                <span class="text-caption-sm text-on-surface-variant block mb-1">Fasilitas yang Dilaporkan</span>
                <strong id="modal-fasilitas" class="text-primary block text-[14px]">-</strong>
                <p id="modal-deskripsi" class="mt-1 text-on-surface bg-surface-container-low/30 p-2.5 rounded border border-surface-container/60 leading-relaxed"></p>
            </div>

            {{-- Dokumentasi Foto & Bukti Perbaikan --}}
            <div id="modal-dokumentasi-wrapper" class="hidden grid-cols-1 sm:grid-cols-2 gap-3">
                <div id="modal-foto-awal-box" hidden class="bg-surface-container-low/30 p-2.5 rounded border border-surface-container/60">
                    <span class="text-caption-sm text-on-surface-variant block font-medium mb-1.5">Foto Kondisi Awal</span>
                    <a id="modal-foto-awal-link" href="#" target="_blank" rel="noopener">
                        <img id="modal-foto-awal-img" src="" alt="Foto Kondisi Awal" class="max-h-48 w-full object-contain bg-surface-container-low rounded">
                    </a>
                </div>
                <div id="modal-bukti-perbaikan-box" hidden class="bg-surface-container-low/30 p-2.5 rounded border border-surface-container/60">
                    <span class="text-caption-sm text-on-surface-variant block font-medium mb-1.5">Bukti Perbaikan Teknisi</span>
                    <a id="modal-bukti-perbaikan-link" href="#" target="_blank" rel="noopener" hidden>
                        <img id="modal-bukti-perbaikan-img" src="" alt="Bukti Perbaikan" class="max-h-48 w-full object-contain bg-surface-container-low rounded">
                    </a>
                    <a id="modal-bukti-perbaikan-pdf" href="#" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 px-3 py-2 rounded bg-surface-container text-secondary font-medium text-[12px] hover:underline" hidden>
                        <span class="material-symbols-outlined text-[16px]">picture_as_pdf</span>
                        <span>Buka Dokumen Bukti (.PDF)</span>
                    </a>
                </div>
            </div>

            {{-- Catatan Pengerjaan & Suku Cadang --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="bg-surface-container-low/30 p-2.5 rounded border border-surface-container/60">
                    <span class="text-caption-sm text-on-surface-variant block font-medium mb-1">Catatan Penanganan</span>
                    <p id="modal-catatan" class="text-[12px] text-on-surface leading-normal">-</p>
                </div>
                <div class="bg-surface-container-low/30 p-2.5 rounded border border-surface-container/60">
                    <span class="text-caption-sm text-on-surface-variant block font-medium mb-1">Komponen / Kebutuhan Suku Cadang</span>
                    <p id="modal-suku-cadang" class="text-[12px] text-on-surface leading-normal">-</p>
                </div>
            </div>

            {{-- Linimasa Perkembangan --}}
            <div>
                <span class="text-caption-sm text-on-surface-variant block font-medium mb-2">Linimasa Perkembangan Penanganan</span>
                <div id="modal-linimasa" class="flex flex-col gap-2"></div>
            </div>

            {{-- Notice Read-Only --}}
            <div class="p-2.5 bg-surface-container-low rounded text-[11px] text-on-surface-variant flex items-center gap-2">
                <span class="material-symbols-outlined text-[16px] text-secondary">visibility</span>
                <span>Akses Mode Baca: Pimpinan memantau perkembangan dan riwayat penanganan tanpa mengubah data tiket.</span>
            </div>
        </div>

        {{-- Footer Modal --}}
        <div class="p-3 border-t border-surface-container flex items-center justify-end bg-surface-container-low/40">
            <button type="button" onclick="closeDetailLaporan()" class="px-4 py-1.5 rounded-lg bg-surface-container-high text-primary hover:bg-surface-container-highest transition-colors text-[12px] font-medium cursor-pointer">
                Tutup
            </button>
        </div>

    </div>
</div>

@push('scripts')
<script>
    const searchInput = document.getElementById('search-monitoring');
    const rows = document.querySelectorAll('.monitoring-row');
    const emptyJs = document.getElementById('monitoring-empty-js');
    const visibleCountEl = document.getElementById('monitoring-visible-count');

    function filterMonitoringClientSide() {
        if (!searchInput || rows.length === 0) return;
        const q = searchInput.value.toLowerCase().trim();
        let visible = 0;

        rows.forEach(r => {
            const kw = r.dataset.keyword || '';
            const matchQ = !q || kw.includes(q);
            r.style.display = matchQ ? '' : 'none';
            if (matchQ) visible++;
        });

        if (visibleCountEl) visibleCountEl.textContent = visible;
        if (emptyJs) emptyJs.hidden = (visible > 0);
    }

    if (searchInput) {
        searchInput.addEventListener('input', filterMonitoringClientSide);
    }

    const modalDetail = document.getElementById('modal-detail-laporan');

    function openDetailLaporan(item) {
        document.getElementById('modal-nomor-tiket').textContent = item.nomor_tiket;

        const badge = document.getElementById('modal-status-badge');
        badge.textContent = item.status_label;
        badge.className = 'px-2 py-0.5 rounded text-[11px] font-medium ' + item.status_badge;

        document.getElementById('modal-pelapor').textContent = item.pelapor_nama;
        document.getElementById('modal-kontak-pelapor').textContent = item.kontak_pelapor || '-';
        document.getElementById('modal-gedung').textContent = item.gedung_nama;
        document.getElementById('modal-kamar').textContent = item.kamar_nomor;
        document.getElementById('modal-teknisi').textContent = item.teknisi_nama;
        document.getElementById('modal-sla').textContent = item.sla_target || 'Target SLA: 24 Jam';
        document.getElementById('modal-fasilitas').textContent = item.fasilitas_nama;
        document.getElementById('modal-deskripsi').textContent = item.deskripsi;
        document.getElementById('modal-catatan').textContent = item.catatan_penanganan || 'Belum ada catatan khusus.';
        document.getElementById('modal-suku-cadang').textContent = item.kebutuhan_suku_cadang || 'Tidak membutuhkan suku cadang khusus.';

        // Dokumentasi Foto & Bukti
        const docWrapper = document.getElementById('modal-dokumentasi-wrapper');
        const fotoAwalBox = document.getElementById('modal-foto-awal-box');
        const fotoAwalLink = document.getElementById('modal-foto-awal-link');
        const fotoAwalImg = document.getElementById('modal-foto-awal-img');
        const buktiBox = document.getElementById('modal-bukti-perbaikan-box');
        const buktiLink = document.getElementById('modal-bukti-perbaikan-link');
        const buktiImg = document.getElementById('modal-bukti-perbaikan-img');
        const buktiPdf = document.getElementById('modal-bukti-perbaikan-pdf');

        const hasFoto = Boolean(item.foto);
        const hasBukti = Boolean(item.bukti_perbaikan_url);
        docWrapper.classList.toggle('hidden', !(hasFoto || hasBukti));
        docWrapper.classList.toggle('grid', hasFoto || hasBukti);

        if (hasFoto) {
            fotoAwalBox.hidden = false;
            fotoAwalLink.href = item.foto;
            fotoAwalImg.src = item.foto;
        } else {
            fotoAwalBox.hidden = true;
            fotoAwalImg.removeAttribute('src');
        }

        if (hasBukti) {
            buktiBox.hidden = false;
            if (item.bukti_is_pdf) {
                buktiLink.hidden = true;
                buktiPdf.hidden = false;
                buktiPdf.href = item.bukti_perbaikan_url;
            } else {
                buktiPdf.hidden = true;
                buktiLink.hidden = false;
                buktiLink.href = item.bukti_perbaikan_url;
                buktiImg.src = item.bukti_perbaikan_url;
            }
        } else {
            buktiBox.hidden = true;
            buktiLink.hidden = true;
            buktiPdf.hidden = true;
            buktiImg.removeAttribute('src');
        }

        // Render linimasa
        const timelineContainer = document.getElementById('modal-linimasa');
        timelineContainer.innerHTML = '';
        if (item.linimasa && Array.isArray(item.linimasa)) {
            item.linimasa.forEach(step => {
                const el = document.createElement('div');
                el.className = 'flex items-start justify-between gap-2 p-2 rounded bg-surface-container-low/50 text-[12px]';

                let dotColor = 'bg-outline';
                if (step.status === 'selesai') dotColor = 'bg-success';
                else if (step.status === 'proses') dotColor = 'bg-[#99620a]';
                else if (step.status === 'tertunda') dotColor = 'bg-error';

                el.innerHTML = `
                    <div class="flex items-start gap-2">
                        <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 ${dotColor}"></span>
                        <div>
                            <span class="font-medium text-primary block">${step.tahap}</span>
                            ${step.keterangan ? `<span class="text-[11px] text-on-surface-variant block">${step.keterangan}</span>` : ''}
                        </div>
                    </div>
                    <span class="text-on-surface-variant text-[11px] whitespace-nowrap">${step.waktu}</span>
                `;
                timelineContainer.appendChild(el);
            });
        }

        modalDetail.classList.remove('hidden');
    }

    function closeDetailLaporan() {
        modalDetail.classList.add('hidden');
    }

    modalDetail.addEventListener('click', function(e) {
        if (e.target === modalDetail) {
            closeDetailLaporan();
        }
    });
</script>
@endpush
@include('partials.repair-timeline-dialog')
<script type="application/json" data-repair-records>@json($reports->values())</script>
@endsection
