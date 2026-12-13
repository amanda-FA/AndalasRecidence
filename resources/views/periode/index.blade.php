@extends('layouts.app')

@section('title', 'Periode Pendaftaran - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary">
            calendar_month
        </span>
        <span class="font-label-md text-label-md">
            Layanan Pendaftaran Hunian
        </span>
    </div>
@endsection

@section('content')
<div class="flex flex-col gap-space-xl" data-management data-index-url="{{ route('periode.index') }}">
    <p data-save-feedback hidden role="status" class="rounded-xl bg-success-container text-success p-4"></p>
    {{-- Header --}}
    <section class="bg-surface-container-lowest rounded-2xl p-space-lg lg:p-space-xl shadow-sm">
        <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-space-lg">
            <div>
                <div class="flex items-center gap-space-xs text-secondary mb-space-sm">
                    <span class="material-symbols-outlined text-[18px]">
                        calendar_month
                    </span>
                    <span class="font-caption-sm-medium text-caption-sm-medium uppercase tracking-wider">
                        Portal Admin Layanan
                    </span>
                </div>

                <h1 class="font-headline-lg text-headline-lg text-on-surface">
                    Kelola Periode Pendaftaran Hunian
                </h1>

                <p class="mt-space-sm text-on-surface-variant max-w-2xl">
                    Kelola jadwal penerimaan, pantau jumlah pendaftar,
                    dan atur status pembukaan pendaftaran hunian.
                </p>
            </div>

            <button type="button"
                    id="tambah-periode" data-add-record
                    class="flex items-center justify-center gap-space-xs px-space-lg py-3 bg-secondary text-on-secondary rounded-xl font-label-md text-label-md shadow-sm hover:bg-secondary/90 whitespace-nowrap cursor-pointer">
                <span class="material-symbols-outlined text-[20px]">
                    add_circle
                </span>
                Tambah Periode
            </button>
        </div>
    </section>

    {{-- Ringkasan --}}
    <section class="grid grid-cols-1 md:grid-cols-3 gap-space-lg"
             aria-label="Ringkasan periode">
        @php
            $cards = [
                [
                    'key' => 'total', 'label' => 'Total Periode',
                    'nilai' => $ringkasan['total'],
                    'ikon' => 'calendar_month',
                    'warna' => 'text-primary',
                    'latar_ikon' => 'bg-surface-container-low text-secondary',
                ],
                [
                    'key' => 'aktif', 'label' => 'Pendaftaran Dibuka',
                    'nilai' => $ringkasan['aktif'],
                    'ikon' => 'event_available',
                    'warna' => 'text-success',
                    'latar_ikon' => 'bg-success-container text-success',
                ],
                [
                    'key' => 'pendaftar', 'label' => 'Total Pendaftar',
                    'nilai' => $ringkasan['pendaftar'],
                    'ikon' => 'group',
                    'warna' => 'text-secondary',
                    'latar_ikon' => 'bg-surface-container-low text-secondary',
                ],
            ];
        @endphp

        @foreach ($cards as $card)
            <div class="rounded-2xl bg-surface-container-lowest border border-outline-variant/10 p-4 sm:p-5 shadow-sm flex items-center justify-between gap-3 min-w-0">
                <div class="min-w-0">
                    <p class="text-[11px] leading-[17px] font-medium uppercase tracking-wider text-on-surface-variant min-h-[34px]">
                        {{ $card['label'] }}
                    </p>
                    <p data-summary="{{ $card['key'] }}" class="text-[30px] leading-9 font-semibold mt-2 {{ $card['warna'] }}">
                        {{ number_format($card['nilai'], 0, ',', '.') }}
                    </p>
                </div>
                <span class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 {{ $card['latar_ikon'] }}">
                    <span class="material-symbols-outlined text-[24px]" aria-hidden="true">{{ $card['ikon'] }}</span>
                </span>
            </div>
        @endforeach
    </section>

    {{-- Banner dan lokasi --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-space-lg">
        <section class="lg:col-span-2 relative overflow-hidden rounded-2xl bg-primary-container text-on-primary shadow-sm">
            <div class="flex flex-col md:flex-row h-full">
                <div class="flex-1 p-space-lg lg:p-space-xl">
                    <div class="flex items-center gap-space-xs text-secondary-fixed-dim mb-space-sm">
                        <span class="material-symbols-outlined text-[18px]">
                            apartment
                        </span>
                        <span class="font-caption-sm-medium text-caption-sm-medium uppercase tracking-wider">
                            Andalas Residence
                        </span>
                    </div>

                    <h2 class="font-headline-md text-headline-md">
                        Penerimaan Penghuni Asrama
                    </h2>

                    <p class="mt-space-sm text-secondary-fixed-dim font-body-md text-body-md">
                        Kelola pembukaan periode pendaftaran hunian
                        melalui portal Andalas Residence.
                    </p>

                    <div class="flex flex-wrap gap-space-sm mt-space-lg">
                        <span class="inline-flex items-center gap-space-xs rounded-lg bg-primary/30 px-3 py-2 font-caption-sm text-caption-sm">
                            <span class="material-symbols-outlined text-[18px]">
                                calendar_month
                            </span>
                            Jadwal Pendaftaran
                        </span>

                        <span class="inline-flex items-center gap-space-xs rounded-lg bg-primary/30 px-3 py-2 font-caption-sm text-caption-sm">
                            <span class="material-symbols-outlined text-[18px]">
                                groups
                            </span>
                            Informasi Pendaftar
                        </span>
                    </div>
                </div>

                <div class="md:w-2/5 min-h-48">
                    <img src="{{ asset('images/asramaunand.png') }}"
                         alt="Pemandangan kawasan asrama"
                         class="w-full h-56 md:h-full object-cover"
                         loading="lazy">
                </div>
            </div>
        </section>

        <section class="flex flex-col rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
            <div class="flex items-center justify-between gap-space-sm mb-space-md">
                <h2 class="font-title-md text-title-md text-on-surface">
                    Ringkasan Lokasi
                </h2>
                <span class="w-9 h-9 rounded-xl bg-surface-container-low text-secondary flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[20px]">
                        location_on
                    </span>
                </span>
            </div>

            <img src="{{ asset('images/asramaunand.png') }}"
                 alt="Foto kawasan asrama"
                 class="w-full h-36 object-cover rounded-xl"
                 loading="lazy">

            <div class="mt-space-md">
                <p class="font-label-md text-label-md text-on-surface">
                    Kawasan Asrama Universitas Andalas
                </p>
                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                    Kampus Limau Manis, Padang
                </p>
            </div>

            <a href="https://www.bing.com/maps/search?name=Asrama+Bright+UNAND&amp;mepi=0%7E%7EEmbedded%7ELargeMapLink&amp;FORM=MPSRPL&amp;style=r&amp;ss=id.ypid%3AB2B2538D1F239573&amp;q=Asrama+Hijau+Universitas+Andalas&amp;ppois=-0.9335286617279053_100.43058776855469_Asrama+Bright+UNAND&amp;cp=-0.917797%7E100.454987&amp;lvl=18.6"
               target="_blank"
               rel="noopener noreferrer"
               class="flex items-center justify-center gap-space-xs mt-space-lg rounded-xl bg-surface-container-low text-secondary px-space-md py-3 font-label-md text-label-md hover:bg-surface-container transition-colors">
                <span class="material-symbols-outlined text-[20px]">
                    location_on
                </span>
                Lihat Lokasi Asrama
                <span class="material-symbols-outlined text-[16px]">
                    open_in_new
                </span>
            </a>
        </section>
    </div>

    {{-- Informasi --}}
    <section class="bg-primary-container text-on-primary rounded-2xl p-space-lg shadow-sm">
        <div class="flex items-start gap-space-md">
            <span class="material-symbols-outlined text-secondary-fixed-dim text-[28px]">
                info
            </span>
            <div>
                <h2 class="font-title-md text-title-md">
                    Atur jadwal pembukaan periode
                </h2>
                <p class="text-secondary-fixed-dim mt-1">
                    Label Dibuka muncul ketika status periode dibuka dan
                    tanggal hari ini berada dalam rentang pendaftaran.
                    Periode bertanggal mendatang berlabel Terjadwal.
                </p>
            </div>
        </div>
    </section>


    <section class="bg-surface-container-lowest rounded-2xl shadow-sm">
        <div class="p-space-lg"><h2 class="font-headline-sm">Daftar Periode Pendaftaran</h2><p class="text-caption-sm text-on-surface-variant mt-1">Cari dan kelola periode pendaftaran hunian.</p></div>
        <form data-table-filter action="{{ route('periode.index') }}" method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-3 px-space-lg pb-space-lg">
            <div><label for="cari-periode" class="sr-only">Cari nama periode</label><input id="cari-periode" type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Cari nama periode..." class="w-full bg-surface-container-low rounded-xl p-3 outline-none focus:ring-2 focus:ring-secondary"></div>
            <div><label for="filter-tahun" class="sr-only">Tahun akademik</label><select id="filter-tahun" name="tahun" class="w-full bg-surface-container-low rounded-xl p-3"><option value="">Semua Tahun Akademik</option>@foreach ($tahunList as $tahun)<option value="{{ $tahun }}" @selected(request('tahun') === $tahun)>{{ $tahun }}</option>@endforeach</select></div>
            <div><label for="filter-akses" class="sr-only">Akses pendaftaran</label><select id="filter-akses" name="akses" class="w-full bg-surface-container-low rounded-xl p-3"><option value="">Semua Akses Pendaftaran</option>@foreach (['dibuka' => 'Dibuka', 'terjadwal' => 'Terjadwal', 'ditutup' => 'Ditutup', 'berakhir' => 'Berakhir'] as $value => $label)<option value="{{ $value }}" @selected(request('akses') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="flex gap-3"><button type="submit" class="rounded-xl bg-secondary text-on-secondary px-5 py-3 cursor-pointer">Cari</button><button type="button" data-reset-filter class="rounded-xl bg-surface-container px-4 py-3 cursor-pointer">Reset</button></div>
        </form>
        <p data-table-loading role="status" hidden class="px-space-lg pb-3 text-secondary">Memuat periode...</p><p data-table-error role="alert" hidden class="px-space-lg pb-3 text-error"></p>
        <div data-table-results>@include('periode._table')</div>
    </section>
    <dialog id="periode-dialog" data-editor class="app-dialog management-dialog rounded-2xl bg-white text-on-surface shadow-2xl" aria-labelledby="periode-dialog-title" aria-describedby="periode-dialog-description">
        <form data-editor-form data-store-url="{{ route('periode.store') }}" method="POST" action="{{ route('periode.store') }}" enctype="multipart/form-data" class="flex flex-col max-h-[90dvh]">
            @csrf
            <header class="flex items-start justify-between gap-4 p-space-lg border-b border-surface-container shrink-0">
                <div><p class="text-[11px] uppercase tracking-widest font-medium text-secondary mb-2">Pendaftaran Hunian</p><h2 id="periode-dialog-title" data-editor-title data-create-title="Tambah Periode Pendaftaran" data-edit-title="Edit Periode Pendaftaran" class="font-headline-sm text-headline-sm text-primary">Tambah Periode Pendaftaran</h2><p id="periode-dialog-description" class="text-caption-sm text-on-surface-variant mt-1.5">Atur tahun akademik, jadwal, dan kategori penerimaan penghuni.</p></div>
                <button type="button" data-close-editor aria-label="Tutup formulir" class="w-9 h-9 rounded-xl bg-surface-container-low text-on-surface-variant shrink-0 flex items-center justify-center cursor-pointer"><span class="material-symbols-outlined text-[20px]" aria-hidden="true">close</span></button>
            </header>
            <div class="management-dialog-body p-space-lg sm:p-space-xl overflow-y-auto min-h-0 flex flex-col gap-5">
            <div data-form-errors role="alert" hidden class="rounded-xl p-4 bg-error-container text-on-error-container whitespace-pre-line"></div>
            @php $input = 'w-full bg-surface-container-low rounded-xl p-3 outline-none focus:ring-2 focus:ring-secondary'; @endphp
            <div class="grid sm:grid-cols-2 gap-space-md">
                <div class="sm:col-span-2"><label for="nama_periode" class="block mb-2">Nama Periode</label><input id="nama_periode" name="nama_periode" required maxlength="100" class="{{ $input }}"></div>
                <div><label for="tahun_akademik" class="block mb-2">Tahun Akademik</label><input id="tahun_akademik" name="tahun_akademik" required maxlength="9" pattern="[0-9]{4}/[0-9]{4}" placeholder="2026/2027" title="Tahun akhir harus satu tahun setelah tahun awal." class="{{ $input }}"></div>
                <div><label for="status" class="block mb-2">Status Periode</label><select id="status" name="status" required class="{{ $input }}"><option value="ditutup">Ditutup</option><option value="dibuka">Dibuka</option></select></div>
                <div><label for="tanggal_buka" class="block mb-2">Tanggal Buka</label><input id="tanggal_buka" name="tanggal_buka" type="date" required class="{{ $input }}"></div>
                <div><label for="tanggal_tutup" class="block mb-2">Tanggal Tutup</label><input id="tanggal_tutup" name="tanggal_tutup" type="date" required class="{{ $input }}"></div>
                <fieldset class="sm:col-span-2"><legend class="font-label-md mb-3">Kategori Client</legend><div class="flex flex-wrap gap-4">@foreach (\App\Models\JenisClient::PERIOD_REQUIRED_CATEGORIES as $category)<label class="inline-flex items-center gap-2"><input type="checkbox" name="kategori_client[]" value="{{ $category }}" checked class="w-4 h-4 accent-secondary">{{ \App\Models\JenisClient::CATEGORIES[$category] }}</label>@endforeach</div></fieldset>
                <div class="sm:col-span-2">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <label for="dokumen_kipk" class="font-label-md">Daftar NIM Penerima KIP-K (CSV)</label>
                        <a href="{{ asset('samples/daftar_nim_kipk_dummy.csv') }}" download class="text-caption-sm font-medium text-secondary hover:underline">Unduh Contoh CSV (30 baris)</a>
                    </div>
                    <input id="dokumen_kipk" name="dokumen_kipk" type="file" accept=".csv,.txt" class="{{ $input }} file:mr-4 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-secondary file:text-on-secondary file:font-label-md file:cursor-pointer">
                    <p class="text-caption-sm text-on-surface-variant mt-1.5">Format kolom: <code>nim,nama</code>. Jika diunggah, sistem otomatis menolak pendaftar KIP-K yang NIM-nya tidak ada dalam daftar ini.</p>
                </div>
            </div>
            <p class="bg-surface-container-low rounded-xl p-4 text-caption-sm text-on-surface-variant">Status Dibuka hanya menerima pendaftaran kategori yang dipilih selama rentang tanggal pendaftaran. Kategori lain dapat mendaftar tanpa periode.</p>
            </div>
            <footer class="flex justify-end gap-3 p-space-lg border-t border-surface-container bg-white shrink-0"><button type="button" data-close-editor class="rounded-xl bg-surface-container-low text-on-surface-variant px-4 py-2.5 text-label-md cursor-pointer">Batal</button><button type="submit" class="rounded-xl bg-secondary text-on-secondary px-5 py-2.5 text-label-md font-semibold hover:bg-on-secondary-fixed-variant cursor-pointer disabled:opacity-50">Simpan Periode</button></footer>
        </form>
    </dialog>
</div>
@endsection
