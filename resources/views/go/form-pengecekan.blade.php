
@extends('layouts.app')

@section('title', 'Form Pengecekan Kamar - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]">checklist</span>
        <span class="font-label-md text-label-md">Audit Fisik &amp; Inventaris Kamar</span>
    </div>
@endsection

@section('content')
@php
    $bedLetter = $penempatan?->nomor_bed ? chr(64 + $penempatan->nomor_bed) : 'A';
    $tanggalKeluarFormatted = $checkout->tanggal_rencanaKeluar
        ? \Carbon\Carbon::parse($checkout->tanggal_rencanaKeluar)->translatedFormat('d F Y')
        : '-';
    $isAuditSelesai = $pengecekan && $pengecekan->status_verifikasi === 'selesai';

    // Ambil status RFID dan kunci dari database atau input lama.
    $rfidStatus = old('rfid_valid', $pengecekan?->rfid_valid);
    $kunciStatus = old('kunci_fisik', $pengecekan?->kunci_fisik);

    $statusPengajuanMap = [
        'diajukan' => ['label' => 'Menunggu Audit GO', 'class' => 'bg-amber-500/15 text-amber-800 border-amber-500/30'],
        'audit_go' => ['label' => 'Dalam Pemeriksaan GO', 'class' => 'bg-secondary/10 text-secondary border-secondary/20'],
        'dalam_pengecekan' => ['label' => 'Dalam Pemeriksaan GO', 'class' => 'bg-secondary/10 text-secondary border-secondary/20'],
        'menunggu_persetujuan' => ['label' => 'Menunggu Verifikasi Fasilitator', 'class' => 'bg-sky-500/15 text-sky-800 border-sky-500/30'],
        'disetujui' => ['label' => 'Disetujui Fasilitator', 'class' => 'bg-success-container text-on-success-container border-success/30'],
        'ditolak' => ['label' => 'Ditolak', 'class' => 'bg-error-container text-on-error-container border-error/30'],
    ];

    $statusBadgeInfo = $statusPengajuanMap[$checkout->status_pengajuan] ?? [
        'label' => ucfirst($checkout->status_pengajuan ?? 'Proses'),
        'class' => 'bg-surface-container text-on-surface-variant border-outline-variant/30'
    ];

    $sections = [
        [
            'title' => 'Bagian A: Kondisi Fisik Ruangan & Bangunan',
            'subtitle' => 'Pengecekan dinding, cat, plafon, pintu utama, handel, jendela kaca, dan ubin keramik.',
            'icon' => 'door_front',
            'fieldPrefix' => 'checklist_a',
            'items' => [
                [
                    'id' => 'dinding_plafon',
                    'num' => 1,
                    'nama' => 'Dinding, Cat, & Plafon Kamar',
                    'desc' => 'Dinding bersih tanpa coretan permanen, cat tidak mengelupas parah, plafon gypsum rapi tanpa bekas rembesan air.',
                    'icon' => 'wallpaper',
                    'keywords' => ['dinding', 'plafon'],
                ],
                [
                    'id' => 'pintu_handel',
                    'num' => 2,
                    'nama' => 'Pintu Utama, Kunci, & Handel',
                    'desc' => 'Daun pintu rapat, handel pintu kokoh, engsel tidak berderit, dan silinder kunci mekanis berfungsi sempurna.',
                    'icon' => 'door_sliding',
                    'keywords' => ['pintu', 'handel'],
                ],
                [
                    'id' => 'jendela_lantai',
                    'num' => 3,
                    'nama' => 'Jendela Kaca & Ubin Keramik',
                    'desc' => 'Kaca jendela utuh tanpa retak, gerendel/kait jendela mengunci rapat, keramik lantai bersih & tidak pecah.',
                    'icon' => 'grid_view',
                    'keywords' => ['jendela', 'keramik'],
                ],
            ],
        ],
        [
            'title' => 'Bagian B: Inventaris Perabot & Mebel Hunian',
            'subtitle' => 'Audit tempat tidur & kasur spring bed, lemari pakaian 2 pintu & kunci loker, serta meja belajar & kursi.',
            'icon' => 'chair',
            'fieldPrefix' => 'checklist_b',
            'items' => [
                [
                    'id' => 'tempat_tidur',
                    'num' => 4,
                    'nama' => 'Tempat Tidur & Kasur Spring Bed',
                    'desc' => 'Rangka bed kokoh, pegas kasur spring bed normal, dan matras bersih tanpa sobekan berat.',
                    'icon' => 'bed',
                    'keywords' => ['tempat tidur', 'dipan', 'kasur'],
                ],
                [
                    'id' => 'lemari_pakaian',
                    'num' => 5,
                    'nama' => 'Lemari Pakaian 2 Pintu & Kunci Loker',
                    'desc' => 'Engsel pintu lemari rapat, rel laci normal, gantungan baju utuh, dan kunci loker berfungsi.',
                    'icon' => 'dresser',
                    'keywords' => ['lemari'],
                ],
                [
                    'id' => 'meja_kursi',
                    'num' => 6,
                    'nama' => 'Meja Belajar & Kursi Mahasiswa',
                    'desc' => 'Permukaan meja belajar bersih dari goresan dalam, struktur kursi kokoh dan stabil.',
                    'icon' => 'table_restaurant',
                    'keywords' => ['meja', 'kursi'],
                ],
            ],
        ],
        [
            'title' => 'Bagian C: Kelistrikan, Pendingin Ruangan & Sanitasi',
            'subtitle' => 'Pengecekan unit AC split & remote AC, sakelar lampu/stop kontak/MCB, dan instalasi kamar mandi dalam.',
            'icon' => 'electrical_services',
            'fieldPrefix' => 'checklist_c',
            'items' => [
                [
                    'id' => 'ac_split',
                    'num' => 7,
                    'nama' => 'Unit AC Split & Remote AC',
                    'desc' => 'Daya hembus dingin, swing louvre, kebersihan filter, drainase pipa indoor tanpa tetesan, serta respon sensor remote AC.',
                    'icon' => 'ac_unit',
                    'keywords' => ['ac', 'pendingin'],
                ],
                [
                    'id' => 'kelistrikan',
                    'num' => 8,
                    'nama' => 'Sakelar Lampu / Stop Kontak / MCB',
                    'desc' => 'Lampu utama plafon hidup normal, sakelar presisi, stop kontak meja aman, dan MCB kamar stabil.',
                    'icon' => 'bolt',
                    'keywords' => ['kelistrikan', 'sakelar', 'lampu', 'mcb'],
                ],
                [
                    'id' => 'sanitasi',
                    'num' => 9,
                    'nama' => 'Instalasi Kamar Mandi Dalam & Sanitasi',
                    'desc' => 'Kran shower mengalir lancar, flush kloset berfungsi normal tanpa rembes, dan floor drain lancar.',
                    'icon' => 'shower',
                    'keywords' => ['kamar mandi', 'sanitasi'],
                ],
            ],
        ],
    ];

    $photoSlots = [
        [
            'key' => 'umum',
            'title' => '1. Sudut Tampak Umum Kamar',
            'desc' => 'Tampak keseluruhan ruang hunian & kebersihan lantai',
            'icon' => 'panorama',
        ],
        [
            'key' => 'detail_temuan',
            'title' => '2. Detail Kondisi / Unit AC',
            'desc' => 'Kondisi unit indoor AC atau titik kerusakan temuan',
            'icon' => 'ac_unit',
        ],
        [
            'key' => 'mebel',
            'title' => '3. Meja Belajar & Lemari Baju',
            'desc' => 'Kondisi permukaan meja, kursi, lemari & loker',
            'icon' => 'chair_alt',
        ],
        [
            'key' => 'tambahan',
            'title' => '4. Foto Bukti Tambahan',
            'desc' => 'Dokumentasi pendukung sanitasi / pintu / kunci (opsional)',
            'icon' => 'add_a_photo',
        ],
    ];
@endphp

<div class="w-full max-w-[1280px] mx-auto flex flex-col gap-space-lg">

    {{-- Navigasi & Header Operasional --}}
    <div class="flex flex-col gap-space-md">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm">
            <div class="flex items-center gap-space-sm flex-wrap">
                <a href="{{ route('go.pengecekan-kamar.index') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-surface-container-lowest border border-outline-variant/40 hover:bg-surface-container-low text-on-surface-variant hover:text-primary transition-colors text-label-md font-semibold shadow-xs">
                    <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                    <span>Kembali</span>
                </a>
                <span class="text-on-surface-variant/40">/</span>
                <a href="{{ route('go.pengecekan-kamar.index') }}" class="font-caption-sm text-caption-sm text-on-surface-variant hover:text-primary transition-colors">
                    Pengecekan Kamar
                </a>
                <span class="text-on-surface-variant/40">/</span>
                <span class="font-caption-sm-medium text-caption-sm-medium text-secondary">{{ $nomorAudit }}</span>
            </div>

            <div class="flex flex-wrap items-center gap-space-sm">
                <span class="px-3 py-1.5 rounded-full font-caption-sm-medium text-caption-sm-medium flex items-center gap-2 border {{ $isAuditSelesai ? 'bg-success-container text-on-success-container border-success/30' : 'bg-amber-500/15 text-amber-800 border-amber-500/30' }}">
                    <span class="w-2 h-2 rounded-full {{ $isAuditSelesai ? 'bg-success' : 'bg-amber-600 animate-pulse' }}"></span>
                    {{ $isAuditSelesai ? 'Audit Selesai & Terkirim' : 'Sedang Diperiksa / In Progress' }}
                </span>

                <div class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-surface-container-lowest border border-outline-variant/40 text-on-surface font-caption-sm-medium text-caption-sm-medium shadow-xs" title="Durasi Berjalan Audit Lapangan">
                    <span class="material-symbols-outlined text-[17px] text-secondary">timer</span>
                    <span id="timer" class="font-mono font-semibold">00:00:00</span>
                </div>
            </div>
        </div>

        <div class="flex flex-col md:flex-row md:items-end justify-between gap-space-sm pb-space-md border-b border-outline-variant/30">
            <div>
                <div class="flex items-center gap-space-sm flex-wrap">
                    <h1 class="font-headline-md text-headline-md lg:text-[28px] text-primary font-bold tracking-tight">
                        Formulir Pengecekan Kamar
                    </h1>
                    <span class="px-3 py-1 rounded-lg bg-secondary/10 border border-secondary/20 text-secondary font-mono text-[13px] font-bold">
                        {{ $nomorAudit }}
                    </span>
                </div>
                <p class="font-body-md text-body-md text-on-surface-variant mt-1">
                    Audit fisik inventaris kamar hunian, verifikasi akses RFID &amp; kunci, serta pencatatan kerusakan sebelum persetujuan check-out.
                </p>
            </div>
        </div>
    </div>

    {{-- Ringkasan Identitas Pengajuan & Alokasi Kamar --}}
    <section class="rounded-2xl bg-surface-container-lowest border border-outline-variant/30 p-space-lg shadow-brand-card">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm pb-space-md mb-space-md border-b border-outline-variant/20">
            <h2 class="font-title-md text-title-md text-primary flex items-center gap-2">
                <span class="material-symbols-outlined text-secondary text-[22px]">person_pin_circle</span>
                <span>Ringkasan Identitas Pengajuan &amp; Alokasi Kamar</span>
            </h2>
            <span class="inline-flex items-center px-3 py-1 rounded-full border text-[12px] font-semibold w-fit {{ $statusBadgeInfo['class'] }}">
                {{ $statusBadgeInfo['label'] }}
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-space-lg">
            {{-- Mahasiswa --}}
            <div class="flex items-start gap-space-sm p-space-sm rounded-xl bg-surface-container-low/50">
                <div class="w-11 h-11 rounded-xl bg-primary flex items-center justify-center text-on-primary font-bold text-base shrink-0">
                    {{ strtoupper(substr($pengguna->nama_lengkap ?? 'M', 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <span class="text-[11px] uppercase tracking-wider font-semibold text-on-surface-variant block">Mahasiswa Pemohon</span>
                    <span class="font-label-md text-label-md text-on-surface font-semibold block truncate" title="{{ $pengguna->nama_lengkap ?? '-' }}">
                        {{ $pengguna->nama_lengkap ?? '-' }}
                    </span>
                    <span class="font-caption-sm text-caption-sm text-secondary font-mono block">
                        NIM: {{ $client->nomor_identitas ?? '-' }}
                    </span>
                </div>
            </div>

            {{-- Alokasi Kamar --}}
            <div class="flex items-start gap-space-sm p-space-sm rounded-xl bg-surface-container-low/50">
                <div class="w-11 h-11 rounded-xl bg-secondary/10 flex items-center justify-center text-secondary shrink-0">
                    <span class="material-symbols-outlined text-[22px]">meeting_room</span>
                </div>
                <div class="min-w-0">
                    <span class="text-[11px] uppercase tracking-wider font-semibold text-on-surface-variant block">Alokasi Hunian</span>
                    <span class="font-label-md text-label-md text-on-surface font-semibold block truncate">
                        {{ $gedung->nama_gedung ?? '-' }}
                    </span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant block">
                        Kamar {{ $kamar->nomor_kamar ?? '-' }} &mdash; Bed {{ $bedLetter }}
                    </span>
                </div>
            </div>

            {{-- Jadwal Check-out --}}
            <div class="flex items-start gap-space-sm p-space-sm rounded-xl bg-surface-container-low/50">
                <div class="w-11 h-11 rounded-xl bg-secondary/10 flex items-center justify-center text-secondary shrink-0">
                    <span class="material-symbols-outlined text-[22px]">calendar_month</span>
                </div>
                <div class="min-w-0">
                    <span class="text-[11px] uppercase tracking-wider font-semibold text-on-surface-variant block">Jadwal Rencana Check-out</span>
                    <span class="font-label-md text-label-md text-on-surface font-semibold block">
                        {{ $tanggalKeluarFormatted }}
                    </span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant block">
                        Diajukan: {{ $checkout->tanggal_pengajuan ? \Carbon\Carbon::parse($checkout->tanggal_pengajuan)->translatedFormat('d M Y') : '-' }}
                    </span>
                </div>
            </div>

            {{-- Petugas Pemeriksa GO --}}
            <div class="flex items-start gap-space-sm p-space-sm rounded-xl bg-surface-container-low/50">
                <div class="w-11 h-11 rounded-xl bg-secondary/10 flex items-center justify-center text-secondary shrink-0">
                    <span class="material-symbols-outlined text-[22px]">badge</span>
                </div>
                <div class="min-w-0">
                    <span class="text-[11px] uppercase tracking-wider font-semibold text-on-surface-variant block">Petugas GO Pemeriksa</span>
                    <span class="font-label-md text-label-md text-on-surface font-semibold block truncate">
                        {{ $petugas->nama_lengkap ?? auth()->user()->nama_lengkap ?? 'Petugas GO' }}
                    </span>
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant block">
                        General Officer (GO)
                    </span>
                </div>
            </div>
        </div>
    </section>

    {{-- Form Audit Fisik Kamar --}}
    <form id="form-audit"
          action="{{ route('go.pengecekan-kamar.selesai', $checkout->id_pengajuan) }}"
          method="POST"
          enctype="multipart/form-data"
          class="flex flex-col gap-space-lg">
        @csrf

        {{-- Checklist Digital Pemeriksaan Fisik & Fasilitas Terstruktur --}}
        @foreach ($sections as $section)
            <section class="rounded-2xl bg-surface-container-lowest border border-outline-variant/30 p-space-lg shadow-brand-card">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm pb-space-md mb-space-sm border-b border-outline-variant/20">
                    <div class="flex items-center gap-space-sm">
                        <div class="w-10 h-10 rounded-xl bg-secondary/10 flex items-center justify-center text-secondary shrink-0">
                            <span class="material-symbols-outlined text-[22px]">{{ $section['icon'] }}</span>
                        </div>
                        <div>
                            <h2 class="font-headline-sm text-[18px] text-primary font-bold">{{ $section['title'] }}</h2>
                            <p class="font-caption-sm text-caption-sm text-on-surface-variant">{{ $section['subtitle'] }}</p>
                        </div>
                    </div>
                    <span class="px-3 py-1 rounded-full bg-surface-container text-on-surface-variant font-caption-sm-medium text-caption-sm-medium w-fit shrink-0">
                        {{ count($section['items']) }} Komponen
                    </span>
                </div>

                <div class="flex flex-col divide-y divide-outline-variant/20">
                    @foreach ($section['items'] as $item)
                        @php
                            $currentStatus = old(
                                $section['fieldPrefix'] . '.' . $item['id'],
                                $savedChecklist[$item['id']] ?? 'baik'
                            );

                            $matchedTicket = $tiketsTerkait->first(function ($t) use ($item) {
                                $haystack = strtolower(
                                    ($t->fasilitas?->nama_fasilitas ?? '') . ' ' .
                                    ($t->deskripsi ?? '')
                                );

                                foreach ($item['keywords'] as $kw) {
                                    if (str_contains($haystack, $kw)) {
                                        return true;
                                    }
                                }

                                return false;
                            });

                            if ($matchedTicket && !isset($savedChecklist[$item['id']])) {
                                $currentStatus = 'rusak_ringan';
                            }
                        @endphp

                        <div class="py-space-md flex flex-col gap-space-sm checklist-row" data-id="{{ $item['id'] }}">
                            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-space-md">
                                <div class="flex items-start gap-space-sm max-w-2xl">
                                    <div class="w-9 h-9 rounded-lg bg-surface-container-low flex items-center justify-center text-secondary shrink-0 mt-0.5">
                                        <span class="material-symbols-outlined text-[20px]">{{ $item['icon'] }}</span>
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-label-md text-label-md text-on-surface font-semibold">
                                                {{ $item['num'] }}. {{ $item['nama'] }}
                                            </span>
                                            <span class="damage-badge {{ $currentStatus !== 'baik' ? 'inline-flex' : 'hidden' }} items-center px-2 py-0.5 rounded-full bg-error-container text-on-error-container text-[10px] font-bold uppercase tracking-wide">
                                                Temuan Kendala
                                            </span>
                                        </div>
                                        <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-0.5 leading-relaxed">
                                            {{ $item['desc'] }}
                                        </p>
                                    </div>
                                </div>

                                {{-- Pilihan Status Komponen --}}
                                <div class="flex flex-wrap items-center gap-2 self-start lg:self-center shrink-0">
                                    <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-outline-variant/40 bg-surface-container-lowest hover:bg-surface-container-low has-[:checked]:border-secondary has-[:checked]:bg-secondary/10 has-[:checked]:text-secondary cursor-pointer transition-all text-label-md text-on-surface">
                                        <input type="radio"
                                               name="{{ $section['fieldPrefix'] }}[{{ $item['id'] }}]"
                                               value="baik"
                                               class="accent-secondary audit-radio"
                                               {{ $currentStatus === 'baik' ? 'checked' : '' }}
                                               required>
                                        <span>Baik</span>
                                    </label>

                                    <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-outline-variant/40 bg-surface-container-lowest hover:bg-amber-50 has-[:checked]:border-amber-600 has-[:checked]:bg-amber-500/15 has-[:checked]:text-amber-800 cursor-pointer transition-all text-label-md text-amber-700">
                                        <input type="radio"
                                               name="{{ $section['fieldPrefix'] }}[{{ $item['id'] }}]"
                                               value="rusak_ringan"
                                               class="accent-amber-600 audit-radio"
                                               {{ $currentStatus === 'rusak_ringan' ? 'checked' : '' }}>
                                        <span>Rusak / Bocor</span>
                                    </label>

                                    <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-outline-variant/40 bg-surface-container-lowest hover:bg-error-container/30 has-[:checked]:border-error has-[:checked]:bg-error-container/50 has-[:checked]:text-error cursor-pointer transition-all text-label-md text-error">
                                        <input type="radio"
                                               name="{{ $section['fieldPrefix'] }}[{{ $item['id'] }}]"
                                               value="rusak_berat"
                                               class="accent-error audit-radio"
                                               {{ $currentStatus === 'rusak_berat' ? 'checked' : '' }}>
                                        <span>Rusak Berat</span>
                                    </label>
                                </div>
                            </div>

                            {{-- Panel Tiket Kerusakan --}}
                            <div class="damage-action {{ $currentStatus !== 'baik' ? 'flex' : 'hidden' }} flex-col sm:flex-row sm:items-center justify-between gap-space-md rounded-xl bg-amber-500/10 border border-amber-500/35 p-space-md ml-0 sm:ml-11">
                                <div class="flex items-start gap-space-sm">
                                    <span class="material-symbols-outlined text-amber-700 text-[22px] mt-0.5 shrink-0">report_problem</span>
                                    <div>
                                        @if ($matchedTicket)
                                            @php
                                                $noTiketReal = '#TKT-' . now()->format('Y') . '-' . str_pad($matchedTicket->id_laporan, 4, '0', STR_PAD_LEFT);
                                            @endphp
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="font-label-md text-label-md text-amber-950 font-bold">
                                                    Terhubung ke Tiket: {{ $noTiketReal }}
                                                </span>
                                                <span class="px-2 py-0.5 rounded bg-error/15 text-error text-[10px] font-bold uppercase">
                                                    {{ str_replace('_', ' ', $matchedTicket->status_perbaikan ?? 'diajukan') }}
                                                </span>
                                            </div>
                                            <p class="font-caption-sm text-caption-sm text-amber-900 mt-0.5">
                                                {{ \Illuminate\Support\Str::limit($matchedTicket->deskripsi, 180) }}
                                            </p>
                                        @else
                                            <span class="font-label-md text-label-md text-amber-950 font-bold block">
                                                Temuan Kerusakan Terdeteksi pada {{ $item['nama'] }}
                                            </span>
                                            <p class="font-caption-sm text-caption-sm text-amber-900 mt-0.5">
                                                Buat tiket laporan kerusakan agar teknisi dapat menindaklanjuti perbaikan fasilitas ini.
                                            </p>
                                        @endif
                                    </div>
                                </div>

                                <a href="{{ route('go.laporan-kerusakan.create', ['pengajuan_id' => $checkout->id_pengajuan, 'komponen' => $item['id']]) }}"
                                   class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-error hover:bg-error/90 text-on-error text-[12px] font-bold shadow-xs transition-all whitespace-nowrap shrink-0">
                                    <span class="material-symbols-outlined text-[16px]">warning</span>
                                    <span>{{ $matchedTicket ? 'Lihat / Tambah Tiket Kerusakan' : 'Ajukan Laporan Kerusakan' }}</span>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        {{-- Verifikasi Serah Terima Akses & Kunci RFID --}}
        <section class="rounded-2xl bg-surface-container-lowest border border-outline-variant/30 p-space-lg shadow-brand-card">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm pb-space-md mb-space-md border-b border-outline-variant/20">
                <div class="flex items-center gap-space-sm">
                    <div class="w-10 h-10 rounded-xl bg-secondary/10 flex items-center justify-center text-secondary shrink-0">
                        <span class="material-symbols-outlined text-[22px]">contactless</span>
                    </div>
                    <div>
                        <h2 class="font-headline-sm text-[18px] text-primary font-bold">Verifikasi Serah Terima Akses &amp; Kunci RFID</h2>
                        <p class="font-caption-sm text-caption-sm text-on-surface-variant">
                            Validasi fisik dan frekuensi sensor kartu akses RFID penghuni serta serah terima kunci master fisik asrama.
                        </p>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-full bg-success-container text-on-success-container text-[11px] font-semibold w-fit">
                    Validasi Akses Keluar
                </span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-space-lg">
                {{-- Sensor & Kartu Akses RFID --}}
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low/40 p-space-md flex flex-col gap-space-md">
                    <div class="flex items-start justify-between gap-space-sm">
                        <div class="flex items-center gap-space-sm">
                            <div class="w-10 h-10 rounded-xl bg-primary text-on-primary flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-[20px]">nfc</span>
                            </div>
                            <div>
                                <span class="text-[11px] uppercase tracking-wider font-semibold text-on-surface-variant block">Kartu Akses RFID Penghuni</span>
                                <span class="font-mono text-body-md font-bold text-primary">{{ $rfidCode }}</span>
                            </div>
                        </div>
                        <span id="rfid-status-pill"
                              class="px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $rfidStatus === 'valid' ? 'bg-success-container text-on-success-container' : ($rfidStatus === 'kendala' ? 'bg-error-container text-on-error-container' : 'bg-surface-container text-on-surface-variant') }}">
                            {{ $rfidStatus === 'valid' ? 'Terbaca Valid di Reader Petugas' : ($rfidStatus === 'kendala' ? 'Kendala / Perlu Verifikasi' : 'Belum Diverifikasi') }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-space-sm">
                        <label class="flex items-center gap-2 p-3 rounded-xl border border-outline-variant/40 bg-surface-container-lowest has-[:checked]:border-secondary has-[:checked]:bg-secondary/10 cursor-pointer transition-all">
                            <input type="radio"
                                   name="rfid_valid"
                                   value="valid"
                                   class="accent-secondary access-radio"
                                   {{ $rfidStatus === 'valid' ? 'checked' : '' }}>
                            <div>
                                <span class="font-label-md text-label-md text-on-surface block">Terbaca Valid</span>
                                <span class="font-caption-sm text-caption-sm text-on-surface-variant block">Frekuensi terbaca &amp; diserahkan</span>
                            </div>
                        </label>

                        <label class="flex items-center gap-2 p-3 rounded-xl border border-outline-variant/40 bg-surface-container-lowest has-[:checked]:border-error has-[:checked]:bg-error-container/40 cursor-pointer transition-all">
                            <input type="radio"
                                   name="rfid_valid"
                                   value="kendala"
                                   class="accent-error access-radio"
                                   {{ $rfidStatus === 'kendala' ? 'checked' : '' }}>
                            <div>
                                <span class="font-label-md text-label-md text-error block">Bermasalah / Hilang</span>
                                <span class="font-caption-sm text-caption-sm text-on-surface-variant block">Tidak terbaca atau tertinggal</span>
                            </div>
                        </label>
                    </div>
                </div>

                {{-- Serah Terima Kunci Master Fisik Asrama --}}
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low/40 p-space-md flex flex-col gap-space-md">
                    <div class="flex items-start justify-between gap-space-sm">
                        <div class="flex items-center gap-space-sm">
                            <div class="w-10 h-10 rounded-xl bg-secondary text-on-secondary flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-[20px]">key</span>
                            </div>
                            <div>
                                <span class="text-[11px] uppercase tracking-wider font-semibold text-on-surface-variant block">Serah Terima Kunci Fisik Asrama</span>
                                <span class="font-label-md text-label-md font-bold text-primary">Kunci Kamar {{ $kamar->nomor_kamar ?? '-' }} &amp; Kunci Loker</span>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-space-sm">
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-outline-variant/40 bg-surface-container-lowest has-[:checked]:border-secondary has-[:checked]:bg-secondary/10 cursor-pointer transition-all">
                            <input type="radio"
                                   name="kunci_fisik"
                                   value="lengkap"
                                   class="accent-secondary access-radio"
                                   {{ $kunciStatus === 'lengkap' ? 'checked' : '' }}>
                            <span class="font-label-md text-label-md text-on-surface">Lengkap</span>
                        </label>

                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-outline-variant/40 bg-surface-container-lowest has-[:checked]:border-amber-600 has-[:checked]:bg-amber-500/15 cursor-pointer transition-all">
                            <input type="radio"
                                   name="kunci_fisik"
                                   value="sebagian"
                                   class="accent-amber-600 access-radio"
                                   {{ $kunciStatus === 'sebagian' ? 'checked' : '' }}>
                            <span class="font-label-md text-label-md text-amber-800">Sebagian</span>
                        </label>

                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-outline-variant/40 bg-surface-container-lowest has-[:checked]:border-error has-[:checked]:bg-error-container/40 cursor-pointer transition-all">
                            <input type="radio"
                                   name="kunci_fisik"
                                   value="hilang"
                                   class="accent-error access-radio"
                                   {{ $kunciStatus === 'hilang' ? 'checked' : '' }}>
                            <span class="font-label-md text-label-md text-error">Hilang</span>
                        </label>
                    </div>
                </div>
            </div>
        </section>

        {{-- Dokumentasi Foto Bukti Lapangan --}}
        <section class="rounded-2xl bg-surface-container-lowest border border-outline-variant/30 p-space-lg shadow-brand-card">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm pb-space-md mb-space-md border-b border-outline-variant/20">
                <div class="flex items-center gap-space-sm">
                    <div class="w-10 h-10 rounded-xl bg-secondary/10 flex items-center justify-center text-secondary shrink-0">
                        <span class="material-symbols-outlined text-[22px]">photo_library</span>
                    </div>
                    <div>
                        <h2 class="font-headline-sm text-[18px] text-primary font-bold">Dokumentasi Foto Bukti Lapangan</h2>
                        <p class="font-caption-sm text-caption-sm text-on-surface-variant">
                            Unggah dokumentasi kondisi riil kamar (maks. 5 MB per foto, format JPG/PNG/WEBP).
                        </p>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-full bg-surface-container text-on-surface-variant font-caption-sm-medium text-caption-sm-medium w-fit">
                    Grid 4 Slot Dokumentasi
                </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-space-md">
                @foreach ($photoSlots as $slot)
                    <div class="photo-slot-card rounded-xl border border-outline-variant/35 bg-surface-container-low/30 p-space-md flex flex-col justify-between gap-space-sm">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <span class="font-label-md text-label-md text-primary font-semibold">{{ $slot['title'] }}</span>
                                <span class="slot-badge px-2 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-[10px] font-semibold">
                                    Siap Unggah
                                </span>
                            </div>
                            <p class="font-caption-sm text-caption-sm text-on-surface-variant leading-snug">
                                {{ $slot['desc'] }}
                            </p>
                        </div>

                        <div class="slot-preview-box h-32 rounded-lg border border-dashed border-outline-variant/60 bg-surface-container-lowest flex flex-col items-center justify-center overflow-hidden relative">
                            <div class="slot-placeholder flex flex-col items-center justify-center text-on-surface-variant/60 p-2 text-center">
                                <span class="material-symbols-outlined text-[32px]">{{ $slot['icon'] }}</span>
                                <span class="font-caption-sm text-[11px] mt-1">Belum ada foto</span>
                            </div>
                            <img src="" alt="{{ $slot['title'] }}" class="slot-preview-img hidden w-full h-full object-cover">
                        </div>

                        <label class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-surface-container-lowest border border-outline-variant/40 hover:border-secondary hover:bg-secondary/5 text-[12px] font-semibold text-primary cursor-pointer transition-colors">
                            <span class="material-symbols-outlined text-[16px] text-secondary">upload</span>
                            <span class="slot-btn-text">Unggah Foto</span>
                            <input type="file"
                                   name="foto_lapangan[{{ $slot['key'] }}]"
                                   accept="image/*"
                                   class="hidden"
                                   onchange="previewPhotoSlot(this)">
                        </label>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Ringkasan Hasil Inspeksi, Catatan Lapangan & Alur Kewenangan --}}
        <section class="rounded-2xl bg-surface-container-lowest border border-outline-variant/30 p-space-lg shadow-brand-card flex flex-col gap-space-lg">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm pb-space-md border-b border-outline-variant/20">
                <div class="flex items-center gap-space-sm">
                    <div class="w-10 h-10 rounded-xl bg-secondary/10 flex items-center justify-center text-secondary shrink-0">
                        <span class="material-symbols-outlined text-[22px]">fact_check</span>
                    </div>
                    <div>
                        <h2 class="font-headline-sm text-[18px] text-primary font-bold">Ringkasan Hasil Inspeksi &amp; Alur Kewenangan</h2>
                        <p class="font-caption-sm text-caption-sm text-on-surface-variant">
                            Rekapitulasi otomatis hasil pemeriksaan 9 komponen kamar sebelum diteruskan ke Fasilitator Asrama.
                        </p>
                    </div>
                </div>
            </div>

            {{-- Kompilasi Metrik Live-Reactive --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-space-md">
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low/40 p-space-md">
                    <span class="font-caption-sm text-caption-sm text-on-surface-variant block">Total Komponen Diuji</span>
                    <span class="font-headline-sm text-[22px] text-primary font-bold mt-1 block">9 Komponen</span>
                </div>

                <div class="rounded-xl border border-success/25 bg-success-container/40 p-space-md">
                    <span class="font-caption-sm text-caption-sm text-on-success-container block">Kondisi Baik</span>
                    <span class="font-headline-sm text-[22px] text-on-success-container font-bold mt-1 block">
                        <span id="summary-baik">9</span> Komponen
                    </span>
                </div>

                <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-space-md">
                    <span class="font-caption-sm text-caption-sm text-amber-900 block">Temuan Kerusakan</span>
                    <span class="font-headline-sm text-[22px] text-amber-900 font-bold mt-1 block">
                        <span id="summary-rusak">0</span> Temuan
                    </span>
                </div>

                <div class="rounded-xl border border-secondary/25 bg-secondary/10 p-space-md">
                    <span class="font-caption-sm text-caption-sm text-secondary block">Status Kunci &amp; RFID</span>
                    <span id="summary-kunci" class="font-title-md text-[16px] text-primary font-bold mt-1.5 block">
                        {{ $rfidStatus && $kunciStatus
                            ? (($rfidStatus === 'valid' && $kunciStatus === 'lengkap') ? 'Lengkap & Valid' : 'Perlu Tindak Lanjut')
                            : 'Belum Diverifikasi' }}
                    </span>
                </div>
            </div>

            {{-- Catatan Hasil Audit Petugas Lapangan --}}
            <div>
                <label for="catatan-audit" class="font-label-md text-label-md text-primary font-semibold block mb-1">
                    Catatan Hasil Audit Petugas Lapangan
                </label>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant mb-2">
                    Tuliskan keterangan tambahan kondisi fisik kamar, nomor tiket kerusakan (bila ada), atau catatan serah terima bagi Fasilitator.
                </p>
                <textarea id="catatan-audit"
                          name="catatan"
                          rows="3"
                          placeholder="Contoh: Kamar dalam kondisi bersih dan terawat. Kunci kamar dan kartu RFID telah diserahkan lengkap..."
                          class="w-full rounded-xl bg-surface-container-low border border-outline-variant/40 p-space-md text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary resize-y">{{ old('catatan', $pengecekan->catatan ?? '') }}</textarea>
                <input type="hidden" name="kondisi_kamar" id="input-kondisi-kamar" value="{{ old('kondisi_kamar', $pengecekan->kondisi_kamar ?? 'baik') }}">
            </div>

            {{-- Penegasan Batas Kewenangan GO --}}
            <div class="rounded-xl bg-secondary-fixed/50 border border-secondary/25 p-space-md flex items-start gap-space-md">
                <div class="w-10 h-10 rounded-xl bg-secondary/15 text-secondary flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[22px]">gavel</span>
                </div>
                <div>
                    <h3 class="font-label-md text-label-md text-primary font-bold">Batas Kewenangan General Officer (GO)</h3>
                    <p class="font-body-md text-body-md text-on-surface-variant mt-0.5 leading-relaxed">
                        Hasil audit ini otomatis diteruskan ke <strong>Fasilitator Asrama</strong> untuk verifikasi akhir persetujuan check-out dan penerbitan <strong>Surat Keterangan Bebas Asrama (SKBA)</strong>.
                    </p>
                </div>
            </div>

            {{-- Bilah Tombol Aksi --}}
            <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-space-md pt-space-md border-t border-outline-variant/25">
                <button type="button"
                        onclick="submitDraft()"
                        class="inline-flex items-center justify-center gap-2 px-space-lg py-3 rounded-xl border border-outline-variant/50 bg-surface-container-lowest hover:bg-surface-container-low text-on-surface-variant font-label-md text-label-md font-semibold transition-colors cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">save</span>
                    <span>Batal &amp; Simpan Draf</span>
                </button>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-space-sm">
                    <a href="{{ route('go.laporan-kerusakan.create', ['pengajuan_id' => $checkout->id_pengajuan]) }}"
                       class="inline-flex items-center justify-center gap-2 px-space-lg py-3 rounded-xl border border-error/40 bg-error-container/30 hover:bg-error-container/60 text-error font-label-md text-label-md font-semibold transition-colors">
                        <span class="material-symbols-outlined text-[18px]">build_circle</span>
                        <span>Catat Kerusakan Terpisah</span>
                    </a>

                    <button type="submit"
                            class="inline-flex items-center justify-center gap-2 px-space-xl py-3 rounded-xl bg-secondary hover:bg-secondary/90 text-on-secondary font-label-md text-label-md font-semibold shadow-brand-action transition-all cursor-pointer">
                        <span class="material-symbols-outlined text-[18px]">send</span>
                        <span>Selesaikan Pengecekan &amp; Kirim ke Fasilitator</span>
                    </button>
                </div>
            </div>
        </section>
    </form>
</div>

@push('scripts')
<script>
    function submitDraft() {
        const form = document.getElementById('form-audit');
        if (!form) return;

        form.action = '{{ route('go.pengecekan-kamar.draft', $checkout->id_pengajuan) }}';
        form.submit();
    }

    function previewPhotoSlot(input) {
        const card = input.closest('.photo-slot-card');
        if (!card || !input.files || !input.files[0]) return;

        const file = input.files[0];
        const img = card.querySelector('.slot-preview-img');
        const placeholder = card.querySelector('.slot-placeholder');
        const badge = card.querySelector('.slot-badge');
        const btnText = card.querySelector('.slot-btn-text');

        const reader = new FileReader();

        reader.onload = function (e) {
            if (img && placeholder) {
                img.src = e.target.result;
                img.classList.remove('hidden');
                placeholder.classList.add('hidden');
            }
        };

        reader.readAsDataURL(file);

        if (badge) {
            badge.textContent = 'Foto Terlampir';
            badge.className = 'slot-badge px-2 py-0.5 rounded-full bg-success-container text-on-success-container text-[10px] font-semibold';
        }

        if (btnText) {
            btnText.textContent = 'Ganti Foto';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const rows = document.querySelectorAll('.checklist-row');
        const summaryBaik = document.getElementById('summary-baik');
        const summaryRusak = document.getElementById('summary-rusak');
        const summaryKunci = document.getElementById('summary-kunci');
        const kondisiInput = document.getElementById('input-kondisi-kamar');
        const rfidPill = document.getElementById('rfid-status-pill');

        function recalculateAuditSummary() {
            let baikCount = 0;
            let rusakCount = 0;
            let hasRusakBerat = false;
            let hasRusakRingan = false;

            rows.forEach(row => {
                const checkedRadio = row.querySelector('.audit-radio:checked');
                const damageAction = row.querySelector('.damage-action');
                const damageBadge = row.querySelector('.damage-badge');

                const val = checkedRadio ? checkedRadio.value : 'baik';

                if (val === 'baik') {
                    baikCount++;

                    if (damageAction) {
                        damageAction.classList.remove('flex');
                        damageAction.classList.add('hidden');
                    }

                    if (damageBadge) {
                        damageBadge.classList.remove('inline-flex');
                        damageBadge.classList.add('hidden');
                    }
                } else {
                    rusakCount++;

                    if (val === 'rusak_berat') hasRusakBerat = true;
                    if (val === 'rusak_ringan') hasRusakRingan = true;

                    if (damageAction) {
                        damageAction.classList.remove('hidden');
                        damageAction.classList.add('flex');
                    }

                    if (damageBadge) {
                        damageBadge.classList.remove('hidden');
                        damageBadge.classList.add('inline-flex');
                    }
                }
            });

            if (summaryBaik) summaryBaik.textContent = baikCount;
            if (summaryRusak) summaryRusak.textContent = rusakCount;

            if (kondisiInput) {
                kondisiInput.value = hasRusakBerat
                    ? 'rusak_berat'
                    : (hasRusakRingan ? 'rusak_ringan' : 'baik');
            }

            // Status RFID dan kunci.
            // Jika belum dipilih, jangan dianggap valid atau lengkap.
            const rfidChecked = document.querySelector('input[name="rfid_valid"]:checked');
            const kunciChecked = document.querySelector('input[name="kunci_fisik"]:checked');

            const isRfidSelected = !!rfidChecked;
            const isKunciSelected = !!kunciChecked;

            const isRfidOk = rfidChecked?.value === 'valid';
            const isKunciOk = kunciChecked?.value === 'lengkap';

            if (rfidPill) {
                if (!isRfidSelected) {
                    rfidPill.textContent = 'Belum Diverifikasi';
                    rfidPill.className = 'px-2.5 py-1 rounded-full bg-surface-container text-on-surface-variant text-[11px] font-semibold';
                } else if (isRfidOk) {
                    rfidPill.textContent = 'Terbaca Valid di Reader Petugas';
                    rfidPill.className = 'px-2.5 py-1 rounded-full bg-success-container text-on-success-container text-[11px] font-semibold';
                } else {
                    rfidPill.textContent = 'Kendala / Perlu Verifikasi';
                    rfidPill.className = 'px-2.5 py-1 rounded-full bg-error-container text-on-error-container text-[11px] font-semibold';
                }
            }

            if (summaryKunci) {
                if (!isRfidSelected || !isKunciSelected) {
                    summaryKunci.textContent = 'Belum Diverifikasi';
                } else if (isRfidOk && isKunciOk) {
                    summaryKunci.textContent = 'Lengkap & Valid';
                } else if (!isRfidOk && !isKunciOk) {
                    summaryKunci.textContent = 'Akses & Kunci Terkendala';
                } else if (!isRfidOk) {
                    summaryKunci.textContent = 'RFID Terkendala';
                } else {
                    summaryKunci.textContent = 'Kunci Belum Lengkap';
                }
            }
        }

        document.querySelectorAll('.audit-radio, .access-radio').forEach(el => {
            el.addEventListener('change', recalculateAuditSummary);
        });

        recalculateAuditSummary();

        // Running Audit Timer.
        let seconds = 0;
        const timerEl = document.getElementById('timer');

        setInterval(() => {
            seconds++;

            const h = String(Math.floor(seconds / 3600)).padStart(2, '0');
            const m = String(Math.floor((seconds % 3600) / 60)).padStart(2, '0');
            const s = String(seconds % 60).padStart(2, '0');

            if (timerEl) {
                timerEl.textContent = `${h}:${m}:${s}`;
            }
        }, 1000);
    });
</script>
@endpush
@endsection
