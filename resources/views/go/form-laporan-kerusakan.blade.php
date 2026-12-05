@extends('layouts.app')

@section('title', 'Pengajuan Laporan Kerusakan Fasilitas - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]">build</span>
        <div class="flex flex-col">
            <span class="font-title-md text-title-md text-primary tracking-tight leading-snug">Andalas Residence</span>
            <span class="font-caption-sm text-caption-sm text-on-surface-variant leading-none">Portal General Officer</span>
        </div>
    </div>
@endsection

@section('content')
@php
    $user = auth()->user();
    $initials = collect(explode(' ', trim($user->nama_lengkap ?? 'GO')))
        ->filter()
        ->take(2)
        ->map(fn ($w) => strtoupper(substr($w, 0, 1)))
        ->implode('');

    $bedLetter = $penempatan?->nomor_bed ? chr(64 + $penempatan->nomor_bed) : 'A';
    $defaultSumber = old('sumber_temuan', $checkout ? 'checkout' : 'routine');
    $defaultKategori = old('kategori_kerusakan', match (true) {
        str_contains(strtolower($komponen ?? ''), 'ac') => 'ac',
        str_contains(strtolower($komponen ?? ''), 'listrik') => 'listrik',
        str_contains(strtolower($komponen ?? ''), 'sanitasi') => 'plumbing',
        str_contains(strtolower($komponen ?? ''), 'pintu') => 'pintu_kunci',
        str_contains(strtolower($komponen ?? ''), 'tidur') || str_contains(strtolower($komponen ?? ''), 'lemari') || str_contains(strtolower($komponen ?? ''), 'meja') => 'mebel',
        str_contains(strtolower($komponen ?? ''), 'dinding') || str_contains(strtolower($komponen ?? ''), 'jendela') => 'struktur',
        default => 'ac',
    });

    $categories = [
        ['key' => 'ac', 'label' => 'AC & Pendingin', 'sub' => 'HVAC System', 'icon' => 'ac_unit'],
        ['key' => 'listrik', 'label' => 'Kelistrikan & Sakelar', 'sub' => 'MCB & Socket', 'icon' => 'power'],
        ['key' => 'plumbing', 'label' => 'Plumbing & Sanitasi', 'sub' => 'Pipa & Kran Kamar', 'icon' => 'water_drop'],
        ['key' => 'pintu_kunci', 'label' => 'Pintu & Kunci', 'sub' => 'Handle & Engsel', 'icon' => 'sensor_door'],
        ['key' => 'mebel', 'label' => 'Mebel & Perabot', 'sub' => 'Kasur, Meja, Lemari', 'icon' => 'chair'],
        ['key' => 'struktur', 'label' => 'Struktur Bangunan', 'sub' => 'Cat, Plafon, Lantai', 'icon' => 'foundation'],
    ];

    $residentDisplay = $checkout && $pengguna
        ? ($pengguna->nama_lengkap . ($client?->nomor_identitas ? ' (NIM: ' . $client->nomor_identitas . ')' : ''))
        : 'Umum / Tidak Terikat Penghuni';
@endphp

<div class="flex flex-col w-full max-w-[1280px] mx-auto pb-space-2xl">

    {{-- Top Navigation Context / Breadcrumb Bar --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-space-md mb-space-lg">
        <div class="flex flex-col gap-space-xs">
            <div class="flex items-center gap-2 font-caption-sm text-caption-sm text-on-surface-variant flex-wrap">
                <a class="hover:text-secondary transition-colors flex items-center gap-1" href="{{ route('go.dashboard') }}">
                    <span class="material-symbols-outlined text-[16px]">home</span>
                    <span>Beranda</span>
                </a>
                <span class="material-symbols-outlined text-[14px]">chevron_right</span>
                <a class="hover:text-secondary transition-colors" href="{{ route('go.laporan-kerusakan.index') }}">Laporan Kerusakan</a>
                <span class="material-symbols-outlined text-[14px]">chevron_right</span>
                <span class="text-secondary font-caption-sm-medium text-caption-sm-medium">Buat Laporan Kerusakan Baru</span>
            </div>

            <div class="flex items-center gap-space-sm mt-1 flex-wrap">
                <h1 class="font-headline-md text-headline-md text-primary tracking-tight">Pengajuan Laporan Kerusakan Fasilitas</h1>
                <span class="px-2.5 py-0.5 rounded-full bg-surface-container-high text-secondary font-label-md text-[11px] uppercase tracking-wider">Formulir GO</span>
            </div>

            <p class="font-body-md text-body-md text-on-surface-variant max-w-4xl">
                Catat temuan kerusakan fisik, mebel, maupun instalasi MEP kamar atau area bersama asrama untuk segera diverifikasi dan ditindaklanjuti oleh teknisi pemeliharaan kampus.
            </p>
        </div>

        <div class="flex items-center gap-space-sm flex-shrink-0 flex-wrap">
            @if ($checkout)
                <a class="inline-flex items-center gap-space-xs px-space-md py-2.5 rounded-xl bg-surface-container-lowest border border-outline-variant/30 text-on-surface font-label-md text-label-md hover:bg-surface-container transition-all shadow-sm"
                   href="{{ route('go.pengecekan-kamar.show', $checkout->id_pengajuan) }}">
                    <span class="material-symbols-outlined text-[18px] text-on-surface-variant">arrow_back</span>
                    <span>Kembali ke Pengecekan</span>
                </a>
            @else
                <a class="inline-flex items-center gap-space-xs px-space-md py-2.5 rounded-xl bg-surface-container-lowest border border-outline-variant/30 text-on-surface font-label-md text-label-md hover:bg-surface-container transition-all shadow-sm"
                   href="{{ route('go.laporan-kerusakan.index') }}">
                    <span class="material-symbols-outlined text-[18px] text-on-surface-variant">arrow_back</span>
                    <span>Kembali ke Daftar</span>
                </a>
            @endif

            <a class="inline-flex items-center gap-space-xs px-space-md py-2.5 rounded-xl bg-surface-container text-secondary font-label-md text-label-md hover:bg-surface-container-high transition-colors shadow-sm"
               href="{{ route('go.laporan-kerusakan.index') }}">
                <span class="material-symbols-outlined text-[18px]">history</span>
                <span>Daftar Tiket GO</span>
            </a>
        </div>
    </div>

    {{-- Quick Info Bar / Context Badge Notification --}}
    <div class="mb-space-lg bg-surface-container-low p-space-md rounded-xl flex flex-col md:flex-row md:items-center justify-between gap-space-md shadow-sm border border-outline-variant/20">
        <div class="flex items-center gap-space-md">
            <div class="w-10 h-10 rounded-xl bg-secondary-container text-on-secondary-container flex items-center justify-center flex-shrink-0 shadow-sm">
                <span class="material-symbols-outlined text-[22px]">{{ $checkout ? 'assignment_turned_in' : 'build_circle' }}</span>
            </div>
            <div class="flex flex-col">
                @if ($checkout)
                    <span class="font-label-md text-label-md text-on-surface">Terintegrasi dengan Modul Inspeksi Checkout</span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">
                        Formulir telah otomatis dipra-isi dengan data kamar &amp; identitas mahasiswa berdasarkan tiket inspeksi aktif <strong>{{ $nomorAudit }}</strong>.
                    </span>
                @else
                    <span class="font-label-md text-label-md text-on-surface">Pelaporan Mandiri General Officer (GO)</span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">
                        Pilih sumber temuan, gedung, kamar, serta fasilitas yang mengalami kendala untuk menerbitkan tiket ke tim teknisi.
                    </span>
                @endif
            </div>
        </div>
        <div class="flex items-center gap-2 self-start md:self-auto shrink-0">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-surface-container-lowest text-secondary font-caption-sm-medium text-caption-sm-medium shadow-sm">
                <span class="w-2 h-2 rounded-full bg-secondary"></span>
                {{ $checkout ? 'Status Auto-Sync: Terhubung' : 'Mode: Tiket Baru GO' }}
            </span>
        </div>
    </div>

    {{-- Main Multi-section Form --}}
    <form id="damageReportForm"
          action="{{ route('go.laporan-kerusakan.store') }}"
          method="POST"
          enctype="multipart/form-data"
          class="flex flex-col gap-space-lg">
        @csrf
        @if ($checkout)
            <input type="hidden" name="id_pengajuan" value="{{ $checkout->id_pengajuan }}">
            <div class="rounded-2xl bg-white p-5 mb-5"><label for="checkout-report-facility" class="block font-semibold text-primary mb-2">Fasilitas Kamar *</label><select id="checkout-report-facility" name="id_fasilitas" required class="w-full rounded-xl bg-surface-container-low p-3" onchange="document.getElementById('nama_komponen_input').value = this.selectedOptions[0]?.textContent || ''"><option value="">Pilih fasilitas yang diperiksa</option>@foreach($kamar->fasilitas as $facility)<option value="{{ $facility->id_fasilitas }}" @selected(old('id_fasilitas') == $facility->id_fasilitas)>{{ $facility->nama_fasilitas }}</option>@endforeach</select></div>
        @endif

        {{-- Section 1: Asal Sumber Temuan & Lokasi Fasilitas --}}
        <section class="bg-surface-container-lowest rounded-xl p-space-lg sm:p-space-xl shadow-sm border border-outline-variant/20 flex flex-col gap-space-lg">
            <div class="flex items-center justify-between gap-space-sm flex-wrap">
                <div class="flex items-center gap-space-sm">
                    <div class="w-8 h-8 rounded-lg bg-primary-container text-on-primary flex items-center justify-center font-label-md text-label-md font-bold shrink-0">1</div>
                    <div class="flex flex-col">
                        <h2 class="font-title-md text-title-md text-primary">Asal Sumber Temuan &amp; Lokasi Fasilitas</h2>
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">Tentukan rujukan aktivitas pemeriksaan dan detail presisi unit kamar</span>
                    </div>
                </div>
                <span class="font-caption-sm-medium text-caption-sm-medium text-secondary bg-surface-container-low px-3 py-1 rounded-full">Identifikasi Ruang</span>
            </div>

            {{-- Sumber Temuan Segmented Selection --}}
            <div class="flex flex-col gap-2">
                <label class="font-label-md text-label-md text-on-surface">Sumber Awal Temuan Kerusakan <span class="text-error">*</span></label>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-space-sm">
                    <label class="relative flex items-center gap-3 p-space-md rounded-xl bg-surface-container-low hover:bg-surface-container has-[:checked]:bg-surface-container-high has-[:checked]:ring-1 has-[:checked]:ring-secondary/40 cursor-pointer transition-all shadow-sm">
                        <input class="w-4 h-4 text-secondary accent-secondary" name="sumber_temuan" type="radio" value="checkout" {{ $defaultSumber === 'checkout' ? 'checked' : '' }}>
                        <div class="flex flex-col">
                            <span class="font-label-md text-label-md text-primary flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[18px] text-secondary">fact_check</span>
                                Inspeksi Check-Out Kamar
                            </span>
                            <span class="font-caption-sm text-caption-sm text-secondary font-medium">
                                {{ $nomorAudit ? 'Ref: ' . $nomorAudit : 'Audit penghuni keluar' }}
                            </span>
                        </div>
                    </label>

                    <label class="relative flex items-center gap-3 p-space-md rounded-xl bg-surface-container-low hover:bg-surface-container has-[:checked]:bg-surface-container-high has-[:checked]:ring-1 has-[:checked]:ring-secondary/40 cursor-pointer transition-all shadow-sm">
                        <input class="w-4 h-4 text-secondary accent-secondary" name="sumber_temuan" type="radio" value="routine" {{ $defaultSumber === 'routine' ? 'checked' : '' }}>
                        <div class="flex flex-col">
                            <span class="font-label-md text-label-md text-on-surface flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[18px] text-on-surface-variant">checklist</span>
                                Pemeriksaan Rutin GO
                            </span>
                            <span class="font-caption-sm text-caption-sm text-on-surface-variant">Patroli berkala asrama</span>
                        </div>
                    </label>

                    <label class="relative flex items-center gap-3 p-space-md rounded-xl bg-surface-container-low hover:bg-surface-container has-[:checked]:bg-surface-container-high has-[:checked]:ring-1 has-[:checked]:ring-secondary/40 cursor-pointer transition-all shadow-sm">
                        <input class="w-4 h-4 text-secondary accent-secondary" name="sumber_temuan" type="radio" value="resident" {{ $defaultSumber === 'resident' ? 'checked' : '' }}>
                        <div class="flex flex-col">
                            <span class="font-label-md text-label-md text-on-surface flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[18px] text-on-surface-variant">record_voice_over</span>
                                Laporan Langsung Penghuni
                            </span>
                            <span class="font-caption-sm text-caption-sm text-on-surface-variant">Aduan meja piket GO</span>
                        </div>
                    </label>
                </div>
            </div>

            {{-- Location Coordinates Grid --}}
            <div id="location-grid" class="grid grid-cols-1 {{ $defaultSumber === 'routine' ? 'md:grid-cols-2' : 'md:grid-cols-3' }} gap-space-lg">
                {{-- Gedung Dropdown --}}
                <div class="flex flex-col gap-1.5">
                    <label class="font-label-md text-label-md text-on-surface" for="building_select">Nama Asrama / Gedung <span class="text-error">*</span></label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">apartment</span>
                        <select id="building_select"
                                name="id_gedung"
                                required
                                class="w-full pl-10 pr-10 py-2.5 rounded-xl bg-surface-container-low text-on-surface font-body-md text-body-md outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-secondary transition-all appearance-none cursor-pointer">
                            <option value="">-- Pilih Gedung Asrama --</option>
                            @foreach ($gedungs as $g)
                                <option value="{{ $g->id_gedung }}"
                                    {{ (string) old('id_gedung', $gedung?->id_gedung) === (string) $g->id_gedung ? 'selected' : '' }}>
                                    {{ $g->nama_gedung }}
                                </option>
                            @endforeach
                        </select>
                        <span class="material-symbols-outlined absolute right-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">expand_more</span>
                    </div>
                    <span id="building_hint" class="font-caption-sm text-caption-sm text-on-surface-variant">
                        {{ $gedung?->keterangan ?: 'Zona Kampus Universitas Andalas' }}
                    </span>
                </div>

                {{-- Kamar / Area --}}
                <div class="flex flex-col gap-1.5">
                    <label class="font-label-md text-label-md text-on-surface" for="room_select">Nomor Kamar / Area Gedung</label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">meeting_room</span>
                        <select id="room_select"
                                name="id_kamar"
                                class="w-full pl-10 pr-10 py-2.5 rounded-xl bg-surface-container-low text-on-surface font-body-md text-body-md outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-secondary transition-all appearance-none cursor-pointer font-medium">
                            <option value="">Area Bersama / Fasilitas Gedung</option>
                            @if ($gedung)
                                @foreach ($gedung->kamars as $km)
                                    <option value="{{ $km->id_kamar }}"
                                        {{ (string) old('id_kamar', $kamar?->id_kamar) === (string) $km->id_kamar ? 'selected' : '' }}>
                                        Kamar {{ $km->nomor_kamar }} (Lantai {{ $km->lantai }})
                                    </option>
                                @endforeach
                            @endif
                        </select>
                        <span class="material-symbols-outlined absolute right-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">expand_more</span>
                    </div>
                    <span id="room_hint" class="font-caption-sm text-caption-sm text-on-surface-variant">
                        {{ $kamar ? 'Lantai ' . $kamar->lantai . ($penempatan ? ' • Bed ' . $bedLetter : '') : 'Pilih kamar atau area umum gedung' }}
                    </span>
                </div>

                {{-- Nama Penghuni Terkait (Disembunyikan bila Pemeriksaan Rutin GO) --}}
                <div id="resident-field-wrapper" class="{{ $defaultSumber === 'routine' ? 'hidden' : 'flex' }} flex-col gap-1.5">
                    <label class="font-label-md text-label-md text-on-surface" for="resident_input">Mahasiswa Penghuni Terkait</label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">badge</span>
                        <input id="resident_input"
                               type="text"
                               name="penghuni_terkait"
                               value="{{ old('penghuni_terkait', $residentDisplay) }}"
                               {{ $checkout ? 'readonly' : '' }}
                               {{ $defaultSumber === 'routine' ? 'disabled' : '' }}
                               class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-surface-container-low text-on-surface font-body-md text-body-md outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-secondary transition-all">
                    </div>
                    <span id="resident_hint" class="font-caption-sm text-caption-sm text-on-surface-variant">
                        {{ $checkout ? ($client?->pekerjaan ?? 'Terisi otomatis dari data pengajuan check-out') : 'Terisi otomatis sesuai penghuni aktif kamar yang dipilih' }}
                    </span>
                </div>
            </div>
        </section>

        {{-- Section 2: Klasifikasi & Komponen Fasilitas Rusak --}}
        <section class="bg-surface-container-lowest rounded-xl p-space-lg sm:p-space-xl shadow-sm border border-outline-variant/20 flex flex-col gap-space-lg">
            <div class="flex items-center justify-between gap-space-sm flex-wrap">
                <div class="flex items-center gap-space-sm">
                    <div class="w-8 h-8 rounded-lg bg-primary-container text-on-primary flex items-center justify-center font-label-md text-label-md font-bold shrink-0">2</div>
                    <div class="flex flex-col">
                        <h2 class="font-title-md text-title-md text-primary">Klasifikasi &amp; Komponen Fasilitas Rusak</h2>
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">Pilih rumpun instalasi, aset inventaris, serta parameter urgensi</span>
                    </div>
                </div>
                <span class="font-caption-sm-medium text-caption-sm-medium text-secondary bg-surface-container-low px-3 py-1 rounded-full">Katalog Aset</span>
            </div>

            {{-- Kategori Kerusakan: Grid Kartu Berikon --}}
            <div class="flex flex-col gap-2">
                <div class="flex items-center justify-between">
                    <label class="font-label-md text-label-md text-on-surface">Kategori Sistem Fasilitas <span class="text-error">*</span></label>
                    <span class="font-caption-sm text-caption-sm text-secondary">Pilih 1 kategori utama</span>
                </div>

                <div id="category-grid" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-space-sm">
                    @foreach ($categories as $cat)
                        @php $isCatSelected = $defaultKategori === $cat['key']; @endphp
                        <label class="category-card flex flex-col items-center text-center p-3.5 rounded-xl cursor-pointer transition-all shadow-sm group {{ $isCatSelected ? 'bg-surface-container-high ring-1 ring-secondary/40' : 'bg-surface-container-low hover:bg-surface-container' }}">
                            <input type="radio" name="kategori_kerusakan" value="{{ $cat['key'] }}" class="sr-only category-radio" {{ $isCatSelected ? 'checked' : '' }}>
                            <div class="category-icon-box w-12 h-12 rounded-xl flex items-center justify-center mb-2 transition-transform group-hover:scale-105 {{ $isCatSelected ? 'bg-secondary text-on-secondary shadow-sm' : 'bg-surface-container text-on-surface-variant' }}">
                                <span class="material-symbols-outlined text-[26px]">{{ $cat['icon'] }}</span>
                            </div>
                            <span class="category-label font-label-md text-label-md {{ $isCatSelected ? 'text-primary font-bold' : 'text-on-surface' }}">{{ $cat['label'] }}</span>
                            <span class="category-sub font-caption-sm text-[11px] {{ $isCatSelected ? 'text-secondary' : 'text-on-surface-variant' }} mt-0.5">{{ $cat['sub'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- Specific Asset Details & Urgent Selector Grid --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg items-start">
                <div class="lg:col-span-5 flex flex-col gap-1.5">
                    <label class="font-label-md text-label-md text-on-surface" for="nama_komponen_input">Nama Spesifik Komponen / Unit <span class="text-error">*</span></label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">hvac</span>
                        <input id="nama_komponen_input"
                               name="nama_komponen"
                               type="text"
                               required
                               value="{{ old('nama_komponen') }}"
                               placeholder="Misal: Unit Indoor AC Split Daikin 1/2 PK"
                               class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-surface-container-low text-on-surface font-body-md text-body-md outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-secondary transition-all font-medium">
                    </div>
                    @error('nama_komponen')
                        <span class="font-caption-sm text-caption-sm text-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="lg:col-span-3 flex flex-col gap-1.5">
                    <label class="font-label-md text-label-md text-on-surface" for="asset_code_tag">Kode Inventaris Aset</label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">inventory_2</span>
                        <input id="asset_code_tag"
                               name="kode_aset"
                               type="text"
                               value="{{ old('kode_aset') }}"
                               placeholder="Misal: AST-MNP-AC-0202"
                               class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-surface-container-low text-on-surface font-body-md text-body-md outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-secondary transition-all font-mono font-medium">
                    </div>
                </div>

                <div class="lg:col-span-4 flex flex-col gap-1.5">
                    <label class="font-label-md text-label-md text-on-surface">Tingkat Urgensi / SLA Penanganan <span class="text-error">*</span></label>
                    @php $urgensiVal = old('tingkat_urgensi', 'mendesak'); @endphp
                    <div class="grid grid-cols-3 gap-2">
                        <label class="flex flex-col items-center justify-center p-2.5 rounded-xl bg-surface-container-low hover:bg-surface-container has-[:checked]:bg-surface-container-high has-[:checked]:ring-1 has-[:checked]:ring-secondary/40 cursor-pointer transition-all">
                            <input class="sr-only" name="tingkat_urgensi" type="radio" value="reguler" {{ $urgensiVal === 'reguler' ? 'checked' : '' }}>
                            <span class="font-label-md text-caption-sm text-on-surface">Reguler</span>
                            <span class="font-caption-sm text-[11px] text-on-surface-variant">1-2 hari kerja</span>
                        </label>

                        <label class="flex flex-col items-center justify-center p-2.5 rounded-xl bg-surface-container-low hover:bg-surface-container has-[:checked]:bg-surface-container-high has-[:checked]:ring-1 has-[:checked]:ring-secondary/40 cursor-pointer transition-all shadow-sm">
                            <input class="sr-only" name="tingkat_urgensi" type="radio" value="mendesak" {{ $urgensiVal === 'mendesak' ? 'checked' : '' }}>
                            <div class="flex items-center gap-1">
                                <span class="w-2 h-2 rounded-full bg-secondary"></span>
                                <span class="font-label-md text-caption-sm text-primary font-bold">Mendesak</span>
                            </div>
                            <span class="font-caption-sm text-[11px] text-secondary font-medium">&lt; 6 Jam Respon</span>
                        </label>

                        <label class="flex flex-col items-center justify-center p-2.5 rounded-xl bg-surface-container-low hover:bg-surface-container has-[:checked]:bg-error-container/50 has-[:checked]:ring-1 has-[:checked]:ring-error/40 cursor-pointer transition-all">
                            <input class="sr-only" name="tingkat_urgensi" type="radio" value="darurat" {{ $urgensiVal === 'darurat' ? 'checked' : '' }}>
                            <span class="font-label-md text-caption-sm text-error">Darurat</span>
                            <span class="font-caption-sm text-[11px] text-on-surface-variant">&lt; 1 Jam Tanggap</span>
                        </label>
                    </div>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">Pilih tingkat prioritas respon teknisi berdasarkan dampak kerusakan.</span>
                </div>
            </div>
        </section>

        {{-- Section 3: Rincian Kronologi & Diagnosa Awal GO --}}
        <section class="bg-surface-container-lowest rounded-xl p-space-lg sm:p-space-xl shadow-sm border border-outline-variant/20 flex flex-col gap-space-lg">
            <div class="flex items-center justify-between gap-space-sm flex-wrap">
                <div class="flex items-center gap-space-sm">
                    <div class="w-8 h-8 rounded-lg bg-primary-container text-on-primary flex items-center justify-center font-label-md text-label-md font-bold shrink-0">3</div>
                    <div class="flex flex-col">
                        <h2 class="font-title-md text-title-md text-primary">Rincian Kronologi &amp; Diagnosa Awal GO</h2>
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">Berikan gambaran teknis objektif untuk mempermudah persiapan teknisi</span>
                    </div>
                </div>
                <span class="font-caption-sm-medium text-caption-sm-medium text-secondary bg-surface-container-low px-3 py-1 rounded-full">Diagnosa Lapangan</span>
            </div>

            {{-- Judul Laporan --}}
            <div class="flex flex-col gap-1.5">
                <label class="font-label-md text-label-md text-on-surface" for="report_title">Ringkasan Judul Masalah <span class="text-error">*</span></label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">title</span>
                    <input id="report_title"
                           name="judul_kerusakan"
                           type="text"
                           required
                           value="{{ old('judul_kerusakan') }}"
                           placeholder="Misal: AC Indoor Menetes Deras & Pembekuan Pipa Evaporator"
                           class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-surface-container-low text-on-surface font-body-md text-body-md outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-secondary transition-all font-medium">
                </div>
                @error('judul_kerusakan')
                    <span class="font-caption-sm text-caption-sm text-error">{{ $message }}</span>
                @enderror
            </div>

            {{-- Deskripsi Gejala --}}
            <div class="flex flex-col gap-1.5">
                <div class="flex items-center justify-between">
                    <label class="font-label-md text-label-md text-on-surface" for="symptom_description">Uraian Gejala Kerusakan &amp; Hasil Pengujian GO <span class="text-error">*</span></label>
                    <span id="desc-char-counter" class="font-caption-sm text-caption-sm text-on-surface-variant">0 / 3000 karakter</span>
                </div>
                <textarea id="symptom_description"
                          name="deskripsi"
                          rows="4"
                          required
                          minlength="10"
                          maxlength="3000"
                          placeholder="Jelaskan hasil pengujian di lapangan (gejala, durasi pengujian, posisi kerusakan, dan kondisi komponen sekitar)..."
                          class="w-full p-space-md rounded-xl bg-surface-container-low text-on-surface font-body-md text-body-md outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-secondary transition-all resize-y leading-relaxed">{{ old('deskripsi') }}</textarea>
                @error('deskripsi')
                    <span class="font-caption-sm text-caption-sm text-error">{{ $message }}</span>
                @enderror
                <span class="font-caption-sm text-caption-sm text-on-surface-variant">Minimal 10 karakter. Sertakan hasil pengujian fisik agar teknisi membawa suku cadang yang tepat.</span>
            </div>

            {{-- Estimasi Dampak --}}
            <div class="flex flex-col gap-2">
                <label class="font-label-md text-label-md text-on-surface">Estimasi Dampak Operasional Terhadap Kamar</label>
                @php $dampakVal = old('dampak_operasional', 'sedang'); @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 gap-space-sm">
                    <label class="flex items-center gap-3 p-space-md rounded-xl bg-surface-container-low hover:bg-surface-container has-[:checked]:bg-surface-container-high has-[:checked]:ring-1 has-[:checked]:ring-secondary/40 cursor-pointer shadow-sm transition-all">
                        <input class="w-4 h-4 text-secondary accent-secondary" name="dampak_operasional" type="radio" value="sedang" {{ $dampakVal === 'sedang' ? 'checked' : '' }}>
                        <div class="flex flex-col">
                            <span class="font-label-md text-label-md text-primary font-medium">Mengganggu Kenyamanan / Perlu Perbaikan Terjadwal</span>
                            <span class="font-caption-sm text-caption-sm text-on-surface-variant">Fasilitas terdampak namun kamar masih aman untuk ditempati</span>
                        </div>
                    </label>
                    <label class="flex items-center gap-3 p-space-md rounded-xl bg-surface-container-low hover:bg-surface-container has-[:checked]:bg-error-container/40 has-[:checked]:ring-1 has-[:checked]:ring-error/40 cursor-pointer shadow-sm transition-all">
                        <input class="w-4 h-4 text-error accent-error" name="dampak_operasional" type="radio" value="kritis" {{ $dampakVal === 'kritis' ? 'checked' : '' }}>
                        <div class="flex flex-col">
                            <span class="font-label-md text-label-md text-on-surface font-medium">Kamar Tidak Layak Huni Penuh (Butuh Relokasi / Tutup Kamar)</span>
                            <span class="font-caption-sm text-caption-sm text-on-surface-variant">Pilih jika kondisi membahayakan atau kamar tidak dapat dipakai</span>
                        </div>
                    </label>
                </div>
            </div>
        </section>

        {{-- Section 4: Dokumentasi Foto Bukti Kerusakan --}}
        <section class="bg-surface-container-lowest rounded-xl p-space-lg sm:p-space-xl shadow-sm border border-outline-variant/20 flex flex-col gap-space-lg">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-xs">
                <div class="flex items-center gap-space-sm">
                    <div class="w-8 h-8 rounded-lg bg-primary-container text-on-primary flex items-center justify-center font-label-md text-label-md font-bold shrink-0">4</div>
                    <div class="flex flex-col">
                        <h2 class="font-title-md text-title-md text-primary">Dokumentasi Foto Bukti Kerusakan (GO)</h2>
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">Unggah foto bukti close-up komponen dan sudut lebar kamar (maks. 10 MB per foto)</span>
                    </div>
                </div>
                <span id="photo-count-badge" class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-surface-container text-secondary font-caption-sm-medium text-caption-sm-medium w-fit">
                    <span class="material-symbols-outlined text-[16px]">photo_camera</span>
                    <span>0 Foto Dipilih</span>
                </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-space-md">
                @php
                    $damagePhotoSlots = [
                        ['name' => 'foto', 'badge' => 'Foto 1 - Close Up', 'title' => 'Foto Jarak Dekat Komponen', 'sub' => 'Fokus pada titik kerusakan / nomor seri', 'icon' => 'center_focus_strong'],
                        ['name' => 'foto_ruang', 'badge' => 'Foto 2 - Sudut Lebar', 'title' => 'Foto Sudut Lebar Kamar', 'sub' => 'Posisi unit terhadap perabot & ruang', 'icon' => 'crop_landscape'],
                        ['name' => 'foto_tambahan', 'badge' => 'Foto 3 - Opsional', 'title' => 'Unggah Foto Tambahan', 'sub' => 'Dokumentasi pendukung tambahan', 'icon' => 'add_photo_alternate'],
                    ];
                @endphp

                @foreach ($damagePhotoSlots as $slot)
                    <div class="damage-photo-card group relative rounded-xl overflow-hidden bg-surface-container-low border border-outline-variant/25 shadow-sm flex flex-col">
                        <div class="relative w-full h-48 overflow-hidden bg-surface-container flex items-center justify-center">
                            <img src="" alt="{{ $slot['title'] }}" class="preview-img hidden w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">

                            <label class="upload-placeholder w-full h-full flex flex-col items-center justify-center text-center p-space-md cursor-pointer hover:bg-surface-container-high/50 transition-colors">
                                <div class="w-12 h-12 rounded-xl bg-surface-container-lowest text-secondary flex items-center justify-center mb-2 shadow-xs">
                                    <span class="material-symbols-outlined text-[26px]">{{ $slot['icon'] }}</span>
                                </div>
                                <span class="font-label-md text-label-md text-primary">{{ $slot['title'] }}</span>
                                <span class="font-caption-sm text-[11px] text-on-surface-variant mt-0.5 max-w-[200px]">{{ $slot['sub'] }}</span>
                                <span class="mt-2.5 px-3 py-1 rounded-full bg-surface-container-lowest text-secondary font-label-md text-[11px] shadow-xs">Pilih Berkas JPG/PNG</span>
                                <input id="go-damage-{{ $slot['name'] }}" type="file" name="{{ $slot['name'] }}" accept="image/*" data-upload-preview data-max-photo-mb="10" class="hidden damage-file-input" onchange="handleDamagePhoto(this)">
                            </label>

                            <div class="preview-overlay hidden absolute inset-0 bg-gradient-to-t from-primary/85 via-transparent to-transparent pointer-events-none"></div>

                            <div class="absolute top-2 left-2 px-2 py-0.5 rounded-lg bg-primary-container/85 backdrop-blur-md text-on-primary font-caption-sm text-[11px] flex items-center gap-1">
                                <span class="material-symbols-outlined text-[14px]">{{ $slot['icon'] }}</span>
                                <span>{{ $slot['badge'] }}</span>
                            </div>

                            <button type="button"
                                    onclick="clearDamagePhoto(this)"
                                    class="remove-photo-btn hidden absolute top-2 right-2 w-7 h-7 rounded-lg bg-surface/90 text-error hover:bg-error hover:text-on-error items-center justify-center transition-colors cursor-pointer">
                                <span class="material-symbols-outlined text-[16px]">delete</span>
                            </button>

                            <div class="preview-meta hidden absolute bottom-2 left-3 right-3 text-on-primary pointer-events-none">
                                <p class="file-title font-caption-sm-medium text-caption-sm-medium truncate">-</p>
                                <span class="file-size font-caption-sm text-[11px] text-surface-container-highest">-</span>
                            </div>
                        </div>

                        <div class="px-3 py-2 flex flex-wrap gap-2"><button type="button" data-camera-target="go-damage-{{ $slot['name'] }}" class="rounded-xl bg-white text-secondary px-3 py-2 text-caption-sm">Ambil Foto</button><button type="button" data-preview-input="go-damage-{{ $slot['name'] }}" disabled class="rounded-xl bg-white text-secondary px-3 py-2 text-caption-sm disabled:opacity-40">Preview Foto</button></div>
                        <div class="p-space-sm bg-surface-container-low flex items-center justify-between border-t border-outline-variant/15">
                            <span class="status-text font-caption-sm text-caption-sm text-on-surface-variant flex items-center gap-1">
                                <span class="material-symbols-outlined text-[14px]">photo</span>
                                Belum diunggah
                            </span>
                            <button type="button"
                                    onclick="triggerDamageFile(this)"
                                    class="text-secondary font-label-md text-caption-sm hover:underline cursor-pointer">
                                Pilih / Ganti
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="p-space-md rounded-xl bg-surface-container-high/60 flex items-start gap-space-sm">
                <span class="material-symbols-outlined text-secondary text-[20px] flex-shrink-0 mt-0.5">info</span>
                <div class="flex flex-col">
                    <span class="font-label-md text-label-md text-primary">Panduan Standar Dokumentasi Foto GO:</span>
                    <p class="font-caption-sm text-caption-sm text-on-surface leading-relaxed">
                        Pastikan foto memiliki pencahayaan cukup dan nomor kode seri/QR aset terlihat jika memungkinkan. Foto ini akan menjadi acuan teknisi pemeliharaan untuk membawa suku cadang yang presisi.
                    </p>
                </div>
            </div>
        </section>

        {{-- Section 5: Rekomendasi Disposisi Teknisi --}}
        <section class="bg-surface-container-lowest rounded-xl p-space-lg sm:p-space-xl shadow-sm border border-outline-variant/20 flex flex-col gap-space-lg">
            <div class="flex items-center justify-between gap-space-sm flex-wrap">
                <div class="flex items-center gap-space-sm">
                    <div class="w-8 h-8 rounded-lg bg-primary-container text-on-primary flex items-center justify-center font-label-md text-label-md font-bold shrink-0">5</div>
                    <div class="flex flex-col">
                        <h2 class="font-title-md text-title-md text-primary">Rekomendasi Disposisi Teknis</h2>
                        <span class="font-caption-sm text-caption-sm text-on-surface-variant">Penetapan penugasan divisi teknis dan kebutuhan peralatan di lapangan</span>
                    </div>
                </div>
                <span class="font-caption-sm-medium text-caption-sm-medium text-secondary bg-surface-container-low px-3 py-1 rounded-full">Disposisi Teknisi</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-space-lg">
                <div class="flex flex-col gap-1.5">
                    <label class="font-label-md text-label-md text-on-surface">Distribusi Teknisi</label>
                    <p class="rounded-xl bg-surface-container-low p-4 text-on-surface-variant">Sistem menentukan teknisi aktif berdasarkan beban kerja paling sedikit. Nama penanggung jawab akan tampil setelah laporan tersimpan.</p>
                </div>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">Tiket otomatis masuk ke antrean modul Teknisi Pemeliharaan.</span>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="font-label-md text-label-md text-on-surface" for="technician_notes">Catatan Peralatan / Suku Cadang untuk Teknisi</label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-3 text-[20px] text-on-surface-variant pointer-events-none">build</span>
                        <input id="technician_notes"
                               name="catatan_disposisi"
                               type="text"
                               value="{{ old('catatan_disposisi') }}"
                               placeholder="Misal: Bawa tangga lipat 2m, pompa drainase, atau kunci pas..."
                               class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-surface-container-low text-on-surface font-body-md text-body-md outline-none focus:bg-surface-container-lowest focus:ring-2 focus:ring-secondary transition-all font-medium">
                    </div>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">Pesan ini disematkan pada deskripsi tiket untuk persiapan teknisi lapangan.</span>
                </div>
            </div>
        </section>

        {{-- Section 6: Ringkasan Pengesahan Petugas GO --}}
        <div class="bg-surface-container-low rounded-xl p-space-md flex flex-col md:flex-row md:items-center justify-between gap-space-md shadow-sm border border-outline-variant/20">
            <div class="flex items-center gap-space-md">
                <div class="w-12 h-12 rounded-full bg-primary text-on-primary flex items-center justify-center font-bold text-headline-sm flex-shrink-0">
                    {{ $initials ?: 'GO' }}
                </div>
                <div class="flex flex-col">
                    <span class="font-label-md text-label-md text-primary">Petugas Pelapor: {{ $user->nama_lengkap ?? 'Petugas GO' }}</span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant">
                        General Officer (GO) &bull; ID Staf: GO-{{ str_pad((string) ($user->id_pengguna ?? 1), 3, '0', STR_PAD_LEFT) }}
                    </span>
                </div>
            </div>
            <div class="flex items-center gap-2 text-on-surface-variant font-caption-sm">
                <span class="material-symbols-outlined text-[16px] text-secondary">schedule</span>
                <span>Waktu Pengisian: {{ now('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} WIB</span>
            </div>
        </div>

        {{-- Section 7: Sticky Footer Action Bar --}}
        <div class="sticky bottom-4 z-30 bg-surface-container-lowest/95 backdrop-blur-md border border-outline-variant/30 rounded-xl p-space-md shadow-xl flex flex-col sm:flex-row items-center justify-between gap-space-md">
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <span class="w-2.5 h-2.5 rounded-full bg-secondary"></span>
                <span class="font-caption-sm-medium text-caption-sm-medium text-on-surface">
                    Tiket berstatus <strong class="text-secondary">Diajukan</strong> saat diterbitkan dan langsung terlihat oleh Teknisi &amp; Pimpinan.
                </span>
            </div>

            <div class="flex items-center gap-space-sm w-full sm:w-auto justify-end">
                <a href="{{ $checkout ? route('go.pengecekan-kamar.show', $checkout->id_pengajuan) : route('go.laporan-kerusakan.index') }}"
                   class="px-space-md py-2.5 rounded-xl bg-surface-container text-on-surface font-label-md text-label-md hover:bg-surface-container-high transition-colors">
                    Batal
                </a>

                <button type="submit"
                        class="px-space-lg py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md text-label-md hover:bg-secondary/90 transition-all shadow-md flex items-center gap-2 group cursor-pointer">
                    <span>Kirim &amp; Terbitkan Tiket Kerusakan</span>
                    <span class="material-symbols-outlined text-[18px] group-hover:translate-x-0.5 transition-transform">send</span>
                </button>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
    const GEDUNG_DATA = @json($gedungJson);

    function syncCategoryCards() {
        document.querySelectorAll('.category-card').forEach(card => {
            const radio = card.querySelector('.category-radio');
            const iconBox = card.querySelector('.category-icon-box');
            const label = card.querySelector('.category-label');
            const sub = card.querySelector('.category-sub');

            if (radio && radio.checked) {
                card.className = 'category-card flex flex-col items-center text-center p-3.5 rounded-xl cursor-pointer transition-all shadow-sm group bg-surface-container-high ring-1 ring-secondary/40';
                if (iconBox) iconBox.className = 'category-icon-box w-12 h-12 rounded-xl flex items-center justify-center mb-2 transition-transform group-hover:scale-105 bg-secondary text-on-secondary shadow-sm';
                if (label) label.className = 'category-label font-label-md text-label-md text-primary font-bold';
                if (sub) sub.className = 'category-sub font-caption-sm text-[11px] text-secondary mt-0.5';
            } else {
                card.className = 'category-card flex flex-col items-center text-center p-3.5 rounded-xl cursor-pointer transition-all shadow-sm group bg-surface-container-low hover:bg-surface-container';
                if (iconBox) iconBox.className = 'category-icon-box w-12 h-12 rounded-xl flex items-center justify-center mb-2 transition-transform group-hover:scale-105 bg-surface-container text-on-surface-variant';
                if (label) label.className = 'category-label font-label-md text-label-md text-on-surface';
                if (sub) sub.className = 'category-sub font-caption-sm text-[11px] text-on-surface-variant mt-0.5';
            }
        });
    }

    function updatePhotoCounter() {
        const inputs = document.querySelectorAll('.damage-file-input');
        let count = 0;
        inputs.forEach(i => {
            if (i.files && i.files.length > 0) count++;
        });
        const badge = document.getElementById('photo-count-badge');
        if (badge) {
            badge.innerHTML = `<span class="material-symbols-outlined text-[16px]">${count > 0 ? 'verified' : 'photo_camera'}</span><span>${count} Foto Dipilih</span>`;
        }
    }

    function triggerDamageFile(btn) {
        const card = btn.closest('.damage-photo-card');
        const input = card?.querySelector('.damage-file-input');
        if (input) input.click();
    }

    function handleDamagePhoto(input) {
        const card = input.closest('.damage-photo-card');
        if (!card || !input.files || !input.files[0]) return;

        const file = input.files[0];
        const img = card.querySelector('.preview-img');
        const placeholder = card.querySelector('.upload-placeholder');
        const overlay = card.querySelector('.preview-overlay');
        const meta = card.querySelector('.preview-meta');
        const removeBtn = card.querySelector('.remove-photo-btn');
        const statusText = card.querySelector('.status-text');
        const titleEl = card.querySelector('.file-title');
        const sizeEl = card.querySelector('.file-size');

        const reader = new FileReader();
        reader.onload = function (e) {
            if (img) {
                img.src = e.target.result;
                img.classList.remove('hidden');
            }
            placeholder?.classList.add('hidden');
            overlay?.classList.remove('hidden');
            meta?.classList.remove('hidden');
            if (removeBtn) {
                removeBtn.classList.remove('hidden');
                removeBtn.classList.add('flex');
            }
        };
        reader.readAsDataURL(file);

        if (titleEl) titleEl.textContent = file.name;
        if (sizeEl) sizeEl.textContent = (file.size / (1024 * 1024)).toFixed(2) + ' MB';
        if (statusText) {
            statusText.innerHTML = '<span class="material-symbols-outlined text-[14px] text-secondary">check_circle</span> Foto siap diunggah';
        }
        updatePhotoCounter();
    }

    function clearDamagePhoto(btn) {
        const card = btn.closest('.damage-photo-card');
        if (!card) return;
        const input = card.querySelector('.damage-file-input');
        const img = card.querySelector('.preview-img');
        const placeholder = card.querySelector('.upload-placeholder');
        const overlay = card.querySelector('.preview-overlay');
        const meta = card.querySelector('.preview-meta');
        const statusText = card.querySelector('.status-text');

        if (input) { input.value = ''; input.dispatchEvent(new Event('change', { bubbles: true })); }
        if (img) {
            img.src = '';
            img.classList.add('hidden');
        }
        placeholder?.classList.remove('hidden');
        overlay?.classList.add('hidden');
        meta?.classList.add('hidden');
        btn.classList.add('hidden');
        btn.classList.remove('flex');
        if (statusText) {
            statusText.innerHTML = '<span class="material-symbols-outlined text-[14px]">photo</span> Belum diunggah';
        }
        updatePhotoCounter();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.category-radio').forEach(r => {
            r.addEventListener('change', syncCategoryCards);
        });
        syncCategoryCards();

        // Live character counter for description
        const descEl = document.getElementById('symptom_description');
        const counterEl = document.getElementById('desc-char-counter');
        if (descEl && counterEl) {
            const updateCounter = () => {
                counterEl.textContent = `${descEl.value.length} / 3000 karakter`;
            };
            descEl.addEventListener('input', updateCounter);
            updateCounter();
        }

        const hasLockedCheckout = @json((bool) $checkout);
        const lockedResidentText = @json($residentDisplay);
        const buildingSelect = document.getElementById('building_select');
        const roomSelect = document.getElementById('room_select');
        const residentWrapper = document.getElementById('resident-field-wrapper');
        const residentInput = document.getElementById('resident_input');
        const residentHint = document.getElementById('resident_hint');
        const locationGrid = document.getElementById('location-grid');
        const buildingHint = document.getElementById('building_hint');
        const roomHint = document.getElementById('room_hint');

        function syncOccupantForSelectedRoom() {
            if (!residentInput) return;
            if (hasLockedCheckout) {
                residentInput.value = lockedResidentText;
                return;
            }
            const g = GEDUNG_DATA[buildingSelect?.value];
            const km = g?.kamars.find(x => String(x.id) === String(roomSelect?.value));
            if (km) {
                residentInput.value = km.penghuni;
                if (residentHint) residentHint.textContent = 'Terisi otomatis dari data penempatan aktif kamar terpilih';
            } else {
                residentInput.value = 'Umum / Area Bersama Gedung';
                if (residentHint) residentHint.textContent = 'Area bersama tidak terikat pada penghuni kamar tertentu';
            }
        }

        function syncSumberTemuan() {
            const selected = document.querySelector('input[name="sumber_temuan"]:checked')?.value || 'routine';
            const isRoutine = selected === 'routine';

            if (residentWrapper && locationGrid && residentInput) {
                if (isRoutine) {
                    residentWrapper.classList.add('hidden');
                    residentWrapper.classList.remove('flex');
                    residentInput.disabled = true;
                    locationGrid.classList.remove('md:grid-cols-3');
                    locationGrid.classList.add('md:grid-cols-2');
                } else {
                    residentWrapper.classList.remove('hidden');
                    residentWrapper.classList.add('flex');
                    residentInput.disabled = false;
                    locationGrid.classList.remove('md:grid-cols-2');
                    locationGrid.classList.add('md:grid-cols-3');
                    syncOccupantForSelectedRoom();
                }
            }
        }

        document.querySelectorAll('input[name="sumber_temuan"]').forEach(radio => {
            radio.addEventListener('change', syncSumberTemuan);
        });
        syncSumberTemuan();

        buildingSelect?.addEventListener('change', function () {
            const g = GEDUNG_DATA[this.value];
            if (!roomSelect) return;
            roomSelect.innerHTML = '<option value="">Area Bersama / Fasilitas Gedung</option>';
            if (g) {
                if (buildingHint) buildingHint.textContent = g.keterangan || 'Asrama Universitas Andalas';
                g.kamars.forEach(k => {
                    const opt = document.createElement('option');
                    opt.value = k.id;
                    opt.textContent = `Kamar ${k.nomor} (Lantai ${k.lantai})`;
                    roomSelect.appendChild(opt);
                });
            }
            if (roomHint) roomHint.textContent = 'Pilih kamar atau area umum gedung';
            syncOccupantForSelectedRoom();
        });

        roomSelect?.addEventListener('change', function () {
            const g = GEDUNG_DATA[buildingSelect?.value];
            const km = g?.kamars.find(x => String(x.id) === String(this.value));
            if (roomHint) {
                roomHint.textContent = km ? `Lantai ${km.lantai} • Kamar ${km.nomor}` : 'Area Bersama / Umum Gedung';
            }
            syncOccupantForSelectedRoom();
        });
    });
</script>
@endpush
@endsection
