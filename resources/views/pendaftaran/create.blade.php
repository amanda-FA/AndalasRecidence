@extends('layouts.app')

@section('title', 'Pendaftaran Hunian - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary">
            assignment
        </span>
        <span class="font-label-md text-label-md">
            Layanan Hunian Client
        </span>
    </div>
@endsection

@section('content')
@php
    $inputClass = 'w-full rounded-xl bg-surface-container-low px-4 py-3 text-on-surface outline-none focus:ring-2 focus:ring-secondary';

    $genderProfil = match (strtolower($client->jenis_kelamin ?? '')) {
        'l', 'laki-laki', 'laki laki', 'putra' => 'laki-laki',
        'p', 'perempuan', 'putri' => 'perempuan',
        default => '',
    };

    $genderTerpilih = old('jenis_kelamin', $genderProfil);

    $wajibPeriode = $wajibPeriode ?? $client->jenisClient->requiresRegistrationPeriod();
    $bisaMengirim = (!$wajibPeriode || $periodes->isNotEmpty())
        && (!$bolehMemilihTipe || $roomChoices->isNotEmpty())
        && $jenisBerkas->isNotEmpty();
@endphp

<div class="w-full max-w-[1280px] mx-auto">
    {{-- Judul --}}
    <div class="mb-space-xl">
        <div class="flex items-center gap-space-xs text-secondary mb-space-sm">
            <span class="material-symbols-outlined text-[20px]">
                edit_document
            </span>
            <span class="font-caption-sm-medium text-caption-sm-medium uppercase tracking-wider">
                Portal Pendaftaran Hunian
            </span>
        </div>

        <h1 class="font-headline-lg text-headline-lg text-on-surface">
            Formulir Pendaftaran Hunian
        </h1>

        <p class="text-on-surface-variant mt-space-sm max-w-3xl">
            Periksa identitas akun, lengkapi data diri dan pilihan
            pendaftaran, lalu lampirkan berkas untuk diverifikasi
            Admin Layanan.
        </p>
    </div>

    {{-- Notifikasi keberhasilan pendaftaran --}}
    @if (session('success'))
        <div role="status" class="rounded-2xl border border-green-200 bg-green-50 p-6 mb-6">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-green-600 text-[30px]">check_circle</span>
                </div>
                <div class="flex-1">
                    <h2 class="text-lg font-bold text-green-800">Pendaftaran Berhasil Dikirim!</h2>
                    <p class="text-sm text-green-700 mt-2">{{ session('success') }}</p>
                    <span class="inline-flex items-center gap-2 rounded-full bg-amber-100 px-3 py-1 text-sm font-medium text-amber-800 mt-4">
                        <span class="material-symbols-outlined text-[18px]">schedule</span>
                        Menunggu Verifikasi
                    </span>
                    <p class="text-sm text-green-700 mt-4">Silakan menunggu hasil pemeriksaan berkas dan verifikasi dari Admin Layanan sebelum melanjutkan ke tahap berikutnya.</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Kesalahan validasi --}}
    @if ($errors->any())
        <div role="alert"
             class="rounded-2xl bg-error-container text-on-error-container p-space-lg mb-space-lg">
            <p class="font-label-md text-label-md mb-space-sm">
                Pengajuan belum berhasil dikirim
            </p>

            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($wajibPeriode && $periodes->isEmpty())
        <div role="status"
             class="rounded-xl bg-surface-container p-space-lg mb-space-lg">
            Saat ini belum terdapat periode pendaftaran yang dibuka untuk kategori Anda.
        </div>
    @endif

    @if ($bolehMemilihTipe && $tipeKamars->isEmpty())
        <div role="status"
             class="rounded-xl bg-surface-container p-space-lg mb-space-lg">
            Pilihan tipe kamar belum tersedia.
        </div>
    @endif

    <form action="{{ route('pendaftaran.store') }}"
          method="POST"
          enctype="multipart/form-data" data-loading-form
          class="grid grid-cols-1 xl:grid-cols-3 gap-space-lg items-start">
        @csrf

        <div class="xl:col-span-2 min-w-0 flex flex-col gap-space-lg">
            {{-- Bagian A: Data diri --}}
            <section class="rounded-2xl bg-surface-container-lowest shadow-sm overflow-hidden">
                <div class="flex items-start justify-between gap-space-md p-space-lg bg-surface-container-low">
                    <div class="flex items-start gap-space-sm">
                        <span class="w-10 h-10 flex items-center justify-center rounded-xl bg-primary-container text-on-primary shrink-0">
                            <span class="material-symbols-outlined">
                                badge
                            </span>
                        </span>

                        <div>
                            <h2 class="font-title-md text-title-md text-primary">
                                Bagian A: Data Diri Pendaftar
                            </h2>
                            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                                Pastikan identitas dan alamat yang diisi benar.
                            </p>
                        </div>
                    </div>

                    <span class="hidden md:inline-flex rounded-full bg-surface-container-lowest px-3 py-1 text-secondary font-caption-sm text-caption-sm">
                        Profil Client
                    </span>
                </div>

                <div class="p-space-lg grid grid-cols-1 md:grid-cols-2 gap-space-md">
                    <div class="md:col-span-2">
                        <label for="nama_akun"
                               class="block font-label-md text-label-md mb-space-xs">
                            Nama Lengkap
                        </label>

                        <input id="nama_akun"
                               type="text"
                               readonly
                               value="{{ $client->pengguna->nama_lengkap }}"
                               class="{{ $inputClass }}">

                        <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                            Mengikuti identitas akun yang login.
                        </p>
                    </div>

                    <div>
                        <label for="nomor_identitas"
                               class="block font-label-md text-label-md mb-space-xs">
                            Nomor Identitas / NIM
                            <span class="text-error">*</span>
                        </label>

                        <input id="nomor_identitas"
                               name="nomor_identitas"
                               type="text"
                               maxlength="50"
                               readonly
                               aria-describedby="nomor-identitas-help"
                               value="{{ $client->nomor_identitas }}"
                               class="{{ $inputClass }}">
                        <p id="nomor-identitas-help" class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">Mengikuti NIM / nomor identitas pada profil akun.</p>
                    </div>

                    <div>
                        <label for="kategori_akun"
                               class="block font-label-md text-label-md mb-space-xs">
                            Kategori Pendaftar
                        </label>

                        <input id="kategori_akun"
                               type="text"
                               readonly
                               value="{{ $client->jenisClient?->jenis ?? 'Belum ditentukan' }}"
                               class="{{ $inputClass }}">
                    </div>

                    <fieldset>
                        <legend class="font-label-md text-label-md mb-space-xs">
                            Jenis Kelamin
                            <span class="text-error">*</span>
                        </legend>

                        <div class="flex flex-wrap gap-space-sm">
                            <label class="flex items-center gap-2 bg-surface-container-low rounded-xl px-4 py-3 cursor-pointer">
                                <input type="radio"
                                       name="jenis_kelamin"
                                       value="laki-laki"
                                       required
                                       @checked($genderTerpilih === 'laki-laki') @disabled($genderProfil && $genderProfil !== 'laki-laki')
                                       class="accent-secondary">

                                <span>Laki-laki</span>
                            </label>

                            <label class="flex items-center gap-2 bg-surface-container-low rounded-xl px-4 py-3 cursor-pointer">
                                <input type="radio"
                                       name="jenis_kelamin"
                                       value="perempuan"
                                       required
                                       @checked($genderTerpilih === 'perempuan') @disabled($genderProfil && $genderProfil !== 'perempuan')
                                       class="accent-secondary">

                                <span>Perempuan</span>
                            </label>
                        </div>
                    </fieldset>

                    <div>
                        <label for="pekerjaan"
                               class="block font-label-md text-label-md mb-space-xs">
                            Pekerjaan (opsional)
                        </label>

                        <input id="pekerjaan"
                               name="pekerjaan"
                               type="text"
                               maxlength="100"
                               value="{{ old('pekerjaan', $client->pekerjaan) }}"
                               placeholder="Contoh: Mahasiswa"
                               class="{{ $inputClass }}">
                    </div>

                    <div>
                        <label for="email_akun"
                               class="block font-label-md text-label-md mb-space-xs">
                            Email Akun
                        </label>

                        <input id="email_akun"
                               type="email"
                               readonly
                               value="{{ $client->pengguna->email }}"
                               class="{{ $inputClass }}">
                    </div>

                    <div>
                        <label for="hp_akun"
                               class="block font-label-md text-label-md mb-space-xs">
                            Nomor HP Akun
                        </label>

                        <input id="hp_akun"
                               type="text"
                               readonly
                               value="{{ $client->pengguna->no_hp }}"
                               placeholder="Belum diisi"
                               class="{{ $inputClass }}">
                    </div>

                    <div class="md:col-span-2">
                        <label for="alamat_asal"
                               class="block font-label-md text-label-md mb-space-xs">
                            Alamat Asal
                            <span class="text-error">*</span>
                        </label>

                        <textarea id="alamat_asal"
                                  name="alamat_asal"
                                  rows="3"
                                  maxlength="2000"
                                  required
                                  class="{{ $inputClass }}">{{ old('alamat_asal', $client->alamat_asal) }}</textarea>
                    </div>
                </div>
            </section>

            {{-- Bagian B: Pilihan pendaftaran --}}
            <section class="rounded-2xl bg-surface-container-lowest shadow-sm overflow-hidden">
                <div class="flex items-start gap-space-sm p-space-lg bg-surface-container-low">
                    <span class="w-10 h-10 flex items-center justify-center rounded-xl bg-primary-container text-on-primary shrink-0">
                        <span class="material-symbols-outlined">
                            calendar_month
                        </span>
                    </span>

                    <div>
                        <h2 class="font-title-md text-title-md text-primary">
                            Bagian B: Pilihan Pendaftaran
                        </h2>
                        <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                            {{ $wajibPeriode ? 'Pilih periode yang sedang menerima pengajuan.' : 'Kategori Anda dapat mendaftar hunian kapan saja tanpa periode pendaftaran.' }}
                        </p>
                    </div>
                </div>

                <div class="p-space-lg flex flex-col gap-space-lg">
                    @if ($wajibPeriode)
                    <div>
                        <label for="id_periode"
                               class="block font-label-md text-label-md mb-space-xs">
                            Periode Pendaftaran
                            <span class="text-error">*</span>
                        </label>

                        <select id="id_periode"
                                name="id_periode"
                                required
                                class="{{ $inputClass }}">
                            <option value="">Pilih periode</option>

                            @foreach ($periodes as $periode)
                                <option value="{{ $periode->id_periode }}"
                                        @selected((string) old('id_periode') === (string) $periode->id_periode)>
                                    {{ $periode->nama_periode }}
                                    — {{ $periode->tahun_akademik }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    @else
                        <p class="text-on-surface-variant">Pendaftaran tanpa periode.</p>
                    @endif

                    @if ($bolehMemilihTipe)
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div><label for="id_gedung" class="block font-label-md text-label-md mb-2">Gedung Hunian <span class="text-error">*</span></label><select id="id_gedung" name="id_gedung" required class="{{ $inputClass }}"><option value="">Pilih gedung</option>@foreach ($roomChoices->unique('building_id') as $choice)<option value="{{ $choice['building_id'] }}" @selected((string)old('id_gedung') === (string)$choice['building_id'])>{{ $choice['building'] }}</option>@endforeach</select></div>
                            <div><label for="id_tipeKamar" class="block font-label-md text-label-md mb-2">Tipe Kamar <span class="text-error">*</span></label><select id="id_tipeKamar" name="id_tipeKamar" required class="{{ $inputClass }}"><option value="">Pilih tipe kamar</option>@foreach ($tipeKamars as $type)<option value="{{ $type->id_tipeKamar }}" @selected((string)old('id_tipeKamar') === (string)$type->id_tipeKamar)>{{ $type->label }}</option>@endforeach</select></div>
                        </div>
                        <p id="petunjuk-tipe" class="text-caption-sm text-on-surface-variant mt-3">Gedung mengikuti kategori dan jenis kelamin Client. Nomor kamar dan bed ditentukan Admin Layanan.</p>
                    @else
                        <div class="flex items-start gap-space-sm rounded-xl bg-surface-container-low p-space-md">
                            <span class="material-symbols-outlined text-secondary">
                                info
                            </span>

                            <div>
                                <p class="font-label-md text-label-md">
                                    Gedung dan kamar ditentukan Admin Layanan
                                </p>

                                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                                    Kategori {{ $client->jenisClient?->jenis }}
                                    dapat mengajukan pendaftaran tanpa
                                    memilih gedung dan kamar.
                                </p>
                            </div>
                        </div>
                    @endif

                    {{-- Perkiraan Tanggal Masuk & Durasi Harian --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-surface-container">
                        <div>
                            <label for="rencana_masuk" class="block font-label-md text-label-md mb-2">
                                {{ $bolehMemilihTipe ? 'Rencana / Perkiraan Tanggal Masuk' : 'Perkiraan Tanggal Masuk' }} <span class="text-error">*</span>
                            </label>
                            <input id="rencana_masuk"
                                   name="rencana_masuk"
                                   type="date"
                                   min="{{ today()->toDateString() }}"
                                   value="{{ old('rencana_masuk', today()->toDateString()) }}"
                                   required
                                   class="{{ $inputClass }}">
                            <p class="text-caption-sm text-on-surface-variant mt-1">
                                Pilih perkiraan tanggal mulai menempati asrama.
                            </p>
                        </div>

                        @if ($bolehMemilihTipe)
                            <div id="durasi-hari-wrap" class="hidden">
                                <label for="durasi_hari" class="block font-label-md text-label-md mb-2">
                                    Durasi Menginap (Hari) <span class="text-error">*</span>
                                </label>
                                <input id="durasi_hari"
                                       name="durasi_hari"
                                       type="number"
                                       min="1"
                                       max="365"
                                       value="{{ old('durasi_hari', 1) }}"
                                       disabled
                                       class="{{ $inputClass }}">
                                <p id="estimasi-harian" class="text-caption-sm text-secondary font-medium mt-1"></p>
                            </div>
                        @endif
                    </div>

                    @if ($bolehMemilihTipe)
                        <div id="kalender-harian-wrap" class="hidden cal-card select-none">
                            <div class="cal-header">
                                <div>
                                    <p class="font-label-md text-label-md text-primary" style="margin:0;">Pilih Rentang Tanggal</p>
                                    <p class="text-caption-sm text-on-surface-variant" style="margin:2px 0 0;">Seret (drag) atau klik tanggal masuk &amp; keluar</p>
                                </div>
                            </div>

                            <div class="cal-nav">
                                <button type="button" id="cal-prev" class="cal-nav-btn" aria-label="Bulan sebelumnya">
                                    <span class="material-symbols-outlined text-[18px]">chevron_left</span>
                                </button>
                                <div class="cal-selects">
                                    <select id="cal-month-select" class="cal-select">
                                        @foreach (['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $idx => $namaBulan)
                                            <option value="{{ $idx }}">{{ $namaBulan }}</option>
                                        @endforeach
                                    </select>
                                    <select id="cal-year-select" class="cal-select">
                                        @for ($y = (int) today()->year; $y <= (int) today()->year + 2; $y++)
                                            <option value="{{ $y }}">{{ $y }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <button type="button" id="cal-next" class="cal-nav-btn" aria-label="Bulan berikutnya">
                                    <span class="material-symbols-outlined text-[18px]">chevron_right</span>
                                </button>
                            </div>

                            <div class="cal-weekdays">
                                <span>Min</span><span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span>
                            </div>
                            <div id="cal-grid" class="cal-grid"></div>

                            <div id="cal-range-info" class="cal-footer"></div>
                        </div>
                    @endif
                </div>
            </section>

            {{-- Bagian C: Berkas --}}
            <section class="rounded-2xl bg-surface-container-lowest shadow-sm overflow-hidden">
                <div class="flex items-start justify-between gap-space-md p-space-lg bg-surface-container-low">
                    <div class="flex items-start gap-space-sm">
                        <span class="w-10 h-10 flex items-center justify-center rounded-xl bg-primary-container text-on-primary shrink-0">
                            <span class="material-symbols-outlined">
                                cloud_upload
                            </span>
                        </span>

                        <div>
                            <h2 class="font-title-md text-title-md text-primary">
                                Bagian C: Unggah Berkas Persyaratan
                            </h2>

                            <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-1">
                                PDF, JPG, JPEG, atau PNG.
                                Maksimal 10 MB per file.
                            </p>
                        </div>
                    </div>

                    <span id="jumlah-berkas"
                          class="shrink-0 rounded-full bg-surface-container-lowest px-3 py-1 text-secondary font-caption-sm text-caption-sm"
                          aria-live="polite">
                        0 dipilih
                    </span>
                </div>

                <div class="p-space-lg">
                    <p class="text-on-surface-variant mb-space-md">
                        Lengkapi unggahan Kartu Keluarga (KK), KTP, dan Hasil Tes Kesehatan. Berkas akan diperiksa setelah pengajuan dikirim.
                    </p>

                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                        @foreach ($jenisBerkas as $jenis)
                        <div class="rounded-xl border border-outline-variant/40 bg-surface-container-low p-4">
                            <label for="berkas-{{ $jenis->id_jenis_berkas }}" class="block font-semibold text-primary mb-3">{{ $jenis->nama_berkas }} <span class="text-error">*</span></label>
                            <input type="hidden" name="id_jenis_berkas[{{ $jenis->id_jenis_berkas }}]" value="{{ $jenis->id_jenis_berkas }}">
                            <input id="berkas-{{ $jenis->id_jenis_berkas }}" name="berkas[{{ $jenis->id_jenis_berkas }}]" type="file" accept=".pdf,.jpg,.jpeg,.png" required data-registration-document class="block w-full text-caption-sm file:bg-secondary file:text-on-secondary file:border-0 file:rounded-lg file:px-3 file:py-2 file:mr-2">
                            <p class="text-caption-sm text-on-surface-variant mt-3">PDF, JPG, JPEG, PNG. Maksimal 10 MB.</p>
                            @error('berkas.'.$jenis->id_jenis_berkas)<p class="text-caption-sm text-error mt-2">{{ $message }}</p>@enderror
                        </div>
                        @endforeach
                    </div>
                    @if ($jenisBerkas->isEmpty())<p class="text-error mt-3">Jenis berkas belum tersedia. Hubungi Admin Layanan.</p>@endif
                    <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-space-md">
                        Jika formulir belum terkirim karena kesalahan input,
                        pilih kembali berkas sebelum mengirim ulang.
                    </p>
                </div>
            </section>

            {{-- Persetujuan --}}
            <section class="rounded-2xl bg-surface-container-lowest p-space-lg shadow-sm">
                <label class="flex items-start gap-space-sm cursor-pointer">
                    <input type="checkbox"
                           name="persetujuan"
                           value="1"
                           required
                           @checked(old('persetujuan'))
                           class="mt-1 accent-secondary">

                    <span class="font-body-md text-body-md text-on-surface-variant">
                        Saya menyatakan bahwa informasi dan berkas yang
                        dikirim benar serta bersedia mengikuti proses
                        verifikasi pendaftaran hunian.
                    </span>
                </label>
            </section>
        </div>

        {{-- Ringkasan kanan --}}
        <aside class="min-w-0 xl:sticky xl:top-24 flex flex-col gap-space-lg">
            <section class="relative rounded-2xl bg-surface-container-lowest shadow-sm overflow-hidden">
                <div class="h-1 bg-secondary"></div>

                <div class="p-space-lg">
                    <h2 class="flex items-center gap-space-sm font-title-md text-title-md">
                        <span class="material-symbols-outlined text-secondary">
                            receipt_long
                        </span>
                        Ringkasan Pendaftaran
                    </h2>

                    <dl class="flex flex-col gap-space-md mt-space-lg">
                        <div>
                            <dt class="font-caption-sm text-caption-sm text-on-surface-variant">
                                Pendaftar
                            </dt>
                            <dd class="font-label-md text-label-md mt-1">
                                {{ $client->pengguna->nama_lengkap }}
                            </dd>
                        </div>

                        <div>
                            <dt class="font-caption-sm text-caption-sm text-on-surface-variant">
                                Kategori
                            </dt>
                            <dd class="mt-1">
                                {{ $client->jenisClient?->jenis ?? 'Belum ditentukan' }}
                            </dd>
                        </div>

                        <div>
                            <dt class="font-caption-sm text-caption-sm text-on-surface-variant">
                                Periode
                            </dt>
                            <dd id="ringkasan-periode" class="mt-1">
                                Belum dipilih
                            </dd>
                        </div>

                        <div>
                            <dt class="font-caption-sm text-caption-sm text-on-surface-variant">
                                Pilihan Kamar
                            </dt>
                            <dd id="ringkasan-tipe" class="mt-1">
                                {{ $bolehMemilihTipe ? 'Belum dipilih' : 'Ditentukan Admin Layanan' }}
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-space-sm">
                            <dt class="font-caption-sm text-caption-sm text-on-surface-variant">
                                Lampiran
                            </dt>
                            <dd id="ringkasan-berkas"
                                class="font-label-md text-label-md text-secondary">
                                0 berkas
                            </dd>
                        </div>
                    </dl>

                    <div class="rounded-xl bg-surface-container-low p-space-md mt-space-lg text-on-surface-variant font-caption-sm text-caption-sm">
                        Pengiriman formulir belum menetapkan kamar
                        atau menjamin ketersediaan tempat tidur.
                        Pengajuan akan diperiksa oleh Admin Layanan.
                    </div>

                    <button type="submit"
                            id="kirim-pendaftaran"
                            data-bisa-mengirim="{{ $bisaMengirim ? '1' : '0' }}"
                            @disabled(!$bisaMengirim)
                            class="w-full flex items-center justify-center gap-space-xs mt-space-lg rounded-xl bg-secondary text-on-secondary px-4 py-3 font-label-md text-label-md hover:bg-secondary/90 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                        Kirim Pendaftaran
                        <span class="material-symbols-outlined text-[20px]">
                            arrow_forward
                        </span>
                    </button>
                </div>
            </section>

            <section class="rounded-2xl bg-surface-container-low p-space-lg">
                <h2 class="flex items-center gap-space-sm font-label-md text-label-md text-primary">
                    <span class="material-symbols-outlined text-secondary">
                        help_outline
                    </span>
                    Sebelum Mengirim
                </h2>

                <p class="font-caption-sm text-caption-sm text-on-surface-variant mt-space-sm">
                    Periksa identitas, pilihan periode, dan keterbacaan
                    lampiran. Hubungi Admin Layanan jika data kategori
                    pada akunmu belum sesuai.
                </p>
            </section>
        </aside>
    </form>

</div>
@endsection

@push('styles')
<style>
    .cal-card {
        max-width: 380px;
        background: #ffffff;
        border: 1px solid #dde1ff;
        border-radius: 16px;
        padding: 18px;
        box-shadow: 0 2px 12px rgba(18, 32, 86, 0.06);
    }
    .cal-header {
        margin-bottom: 12px;
    }
    .cal-nav {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 14px;
    }
    .cal-selects {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .cal-select {
        background: #f3f2ff;
        color: #000a39;
        border: none;
        border-radius: 8px;
        padding: 6px 10px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        outline: none;
    }
    .cal-nav-btn {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: #f3f2ff;
        color: #000a39;
        border: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
    .cal-nav-btn:hover, .cal-select:hover {
        background: #e5e7ff;
    }
    .cal-weekdays, .cal-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
    }
    .cal-weekdays {
        text-align: center;
        font-size: 12px;
        font-weight: 600;
        color: #767680;
        margin-bottom: 6px;
    }
    .cal-grid {
        row-gap: 4px;
    }
    .cal-day {
        height: 36px;
        width: 100%;
        border: none;
        background: transparent;
        font-size: 13px;
        font-weight: 500;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: background-color 0.12s ease;
    }
    .cal-day--normal {
        color: #151a32;
        border-radius: 9999px;
        cursor: pointer;
    }
    .cal-day--normal:hover {
        background: #ececff;
    }
    .cal-day--today {
        box-shadow: inset 0 0 0 1.5px #4750c7;
        font-weight: 700;
    }
    .cal-day--disabled {
        color: #c6c5d1;
        cursor: not-allowed;
    }
    .cal-day--single {
        background: #4750c7;
        color: #ffffff;
        font-weight: 700;
        border-radius: 9999px;
        cursor: pointer;
    }
    .cal-day--start {
        background: #4750c7;
        color: #ffffff;
        font-weight: 700;
        border-radius: 9999px 0 0 9999px;
        cursor: pointer;
    }
    .cal-day--end {
        background: #4750c7;
        color: #ffffff;
        font-weight: 700;
        border-radius: 0 9999px 9999px 0;
        cursor: pointer;
    }
    .cal-day--range {
        background: #e5e7ff;
        color: #2d36ae;
        font-weight: 600;
        border-radius: 0;
        cursor: pointer;
    }
    .cal-footer {
        margin-top: 14px;
        padding-top: 10px;
        border-top: 1px solid #ececff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        font-size: 12px;
        color: #45464f;
    }
</style>
@endpush

@push('scripts')
<script>
    (() => {
        const periode = document.getElementById('id_periode');
        const tipe = document.getElementById('id_tipeKamar');
        const gedung = document.getElementById('id_gedung');
        const tanggalMasuk = document.getElementById('rencana_masuk');
        const durasiHariWrap = document.getElementById('durasi-hari-wrap');
        const durasiHariInput = document.getElementById('durasi_hari');
        const estimasiHarian = document.getElementById('estimasi-harian');
        const calWrap = document.getElementById('kalender-harian-wrap');
        const calGrid = document.getElementById('cal-grid');
        const calMonthSelect = document.getElementById('cal-month-select');
        const calYearSelect = document.getElementById('cal-year-select');
        const calPrev = document.getElementById('cal-prev');
        const calNext = document.getElementById('cal-next');
        const calRangeInfo = document.getElementById('cal-range-info');
        const roomChoices = @json($roomChoices);
        const petunjukTipe = document.getElementById('petunjuk-tipe');
        const genderInputs = document.querySelectorAll(
            'input[name="jenis_kelamin"]'
        );

        const inputsBerkas = [...document.querySelectorAll('[data-registration-document]')];
        const jumlahBerkas = document.getElementById('jumlah-berkas');
        const jenisBerkas = @json($jenisBerkas);

        const ringkasanPeriode = document.getElementById('ringkasan-periode');
        const ringkasanTipe = document.getElementById('ringkasan-tipe');
        const ringkasanBerkas = document.getElementById('ringkasan-berkas');

        const tombolKirim = document.getElementById('kirim-pendaftaran');
        const bisaMengirimDasar =
            tombolKirim.dataset.bisaMengirim === '1';

        function teksPilihan(select) {
            if (!select.value) return 'Belum dipilih';

            return select.selectedOptions[0].textContent
                .replace(/\s+/g, ' ')
                .trim();
        }

        function perbaruiRingkasan() {
            ringkasanPeriode.textContent = periode ? teksPilihan(periode) : 'Tanpa periode';

            if (tipe) {
                ringkasanTipe.textContent = tipe?.value ? `${teksPilihan(gedung)} / ${teksPilihan(tipe)}` : 'Belum dipilih';
                tombolKirim.disabled = !bisaMengirimDasar || !tipe?.value || !gedung?.value;
            }
        }

        function setOptions(select, items, placeholder, selected) {
            select.replaceChildren(new Option(placeholder, ''));
            items.forEach(item => select.add(new Option(item.label, String(item.value))));
            select.value = items.some(item => String(item.value) === String(selected)) ? String(selected) : '';
            select.disabled = items.length === 0;
        }

        function saringTipe() {
            if (!tipe) { tombolKirim.disabled = !bisaMengirimDasar; perbaruiRingkasan(); return; }
            const gender = document.querySelector('input[name="jenis_kelamin"]:checked')?.value;
            const allowed = gender === 'laki-laki' ? ['putra','campuran'] : gender === 'perempuan' ? ['putri','campuran'] : [];
            const options = roomChoices.filter(room => allowed.includes(room.gender));
            const keepBuilding = gedung.value, keepType = tipe.value;
            const buildings = [...new Map(options.map(room => [room.building_id, {value:room.building_id,label:room.building}])).values()];
            setOptions(gedung, buildings, gender ? 'Pilih gedung' : 'Pilih jenis kelamin dahulu', keepBuilding);
            const inBuilding = options.filter(room => String(room.building_id) === gedung.value);
            const types = [...new Map(inBuilding.map(room => [room.type_id, {value:room.type_id,label:`${room.type} (${room.capacity} orang) - Rp ${Number(room.rate).toLocaleString('id-ID')} / ${room.unit}`}])).values()];
            setOptions(tipe, types, 'Pilih tipe kamar', keepType);
            const selected = inBuilding.find(room => String(room.type_id) === tipe.value);
            petunjukTipe.textContent = selected ? `Kapasitas ${selected.capacity} orang. Harga Rp ${Number(selected.rate).toLocaleString('id-ID')} per ${selected.unit} / orang. Nomor kamar dan bed ditentukan Admin Layanan.` : 'Pilih gedung dan tipe kamar sesuai kategori dan jenis kelamin Client.';
            perbaruiDurasiHarian(selected);
            perbaruiRingkasan();
        }

        const todayStr = '{{ today()->toDateString() }}';
        let calViewYear = new Date((tanggalMasuk?.value || todayStr) + 'T00:00:00').getFullYear();
        let calViewMonth = new Date((tanggalMasuk?.value || todayStr) + 'T00:00:00').getMonth();
        let isDragging = false;
        let dragStart = null;
        let dragEnd = null;
        let pendingClickStart = null;
        let currentSelectedRoom = null;

        function toDateStr(d) {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${y}-${m}-${day}`;
        }

        function parseDateStr(str) {
            return new Date(str + 'T00:00:00');
        }

        function diffDays(startStr, endStr) {
            const ms = parseDateStr(endStr) - parseDateStr(startStr);
            return Math.round(ms / 86400000);
        }

        function addDaysStr(str, days) {
            const d = parseDateStr(str);
            d.setDate(d.getDate() + days);
            return toDateStr(d);
        }

        function renderCalendar() {
            if (!calGrid) return;

            const monthDate = new Date(calViewYear, calViewMonth, 1);
            if (calMonthSelect) calMonthSelect.value = String(calViewMonth);
            if (calYearSelect) calYearSelect.value = String(calViewYear);

            const firstDay = monthDate.getDay();
            const daysInMonth = new Date(calViewYear, calViewMonth + 1, 0).getDate();

            const startVal = isDragging && dragStart && dragEnd
                ? (dragStart <= dragEnd ? dragStart : dragEnd)
                : (tanggalMasuk?.value || todayStr);
            const durVal = Math.max(1, parseInt(durasiHariInput?.value || '1', 10));
            const endVal = isDragging && dragStart && dragEnd
                ? (dragStart <= dragEnd ? dragEnd : dragStart)
                : addDaysStr(startVal, durVal);

            calGrid.innerHTML = '';

            for (let i = 0; i < firstDay; i++) {
                const empty = document.createElement('div');
                calGrid.appendChild(empty);
            }

            for (let day = 1; day <= daysInMonth; day++) {
                const dateStr = toDateStr(new Date(calViewYear, calViewMonth, day));
                const isDisabled = dateStr < todayStr;
                const isToday = dateStr === todayStr;
                const isStart = dateStr === startVal;
                const isEnd = dateStr === endVal;
                const inRange = dateStr > startVal && dateStr < endVal;

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = day;
                btn.dataset.date = dateStr;
                btn.disabled = isDisabled;

                let cls = 'cal-day ';
                if (isDisabled) {
                    cls += 'cal-day--disabled';
                } else if (isStart && isEnd) {
                    cls += 'cal-day--single';
                } else if (isStart) {
                    cls += 'cal-day--start';
                } else if (isEnd) {
                    cls += 'cal-day--end';
                } else if (inRange) {
                    cls += 'cal-day--range';
                } else {
                    cls += 'cal-day--normal' + (isToday ? ' cal-day--today' : '');
                }
                btn.className = cls;

                if (!isDisabled) {
                    btn.addEventListener('mousedown', (e) => {
                        e.preventDefault();
                        isDragging = true;
                        dragStart = dateStr;
                        dragEnd = dateStr;
                        renderCalendar();
                    });
                    btn.addEventListener('mouseenter', () => {
                        if (!isDragging) return;
                        dragEnd = dateStr;
                        renderCalendar();
                    });
                }

                calGrid.appendChild(btn);
            }

            if (calRangeInfo) {
                const activeDays = Math.max(1, diffDays(startVal, endVal));
                const sFmt = parseDateStr(startVal).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
                const eFmt = parseDateStr(endVal).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
                calRangeInfo.innerHTML = `<span><strong class="text-primary">${sFmt}</strong> &rarr; <strong class="text-primary">${eFmt}</strong></span><span class="px-2.5 py-0.5 rounded-full bg-secondary/10 text-secondary font-semibold">${activeDays} hari</span>`;
            }
        }

        function applyRange(startStr, endStr) {
            const days = Math.max(1, diffDays(startStr, endStr));
            if (tanggalMasuk) tanggalMasuk.value = startStr;
            if (durasiHariInput) durasiHariInput.value = days;
            perbaruiDurasiHarian(currentSelectedRoom);
        }

        window.addEventListener('mouseup', () => {
            if (!isDragging) return;
            isDragging = false;
            if (dragStart && dragEnd) {
                if (dragStart !== dragEnd) {
                    const s = dragStart <= dragEnd ? dragStart : dragEnd;
                    const e = dragStart <= dragEnd ? dragEnd : dragStart;
                    pendingClickStart = null;
                    applyRange(s, e);
                } else {
                    if (!pendingClickStart || dragStart < pendingClickStart) {
                        pendingClickStart = dragStart;
                        applyRange(dragStart, addDaysStr(dragStart, 1));
                    } else if (dragStart === pendingClickStart) {
                        pendingClickStart = null;
                        applyRange(dragStart, addDaysStr(dragStart, 1));
                    } else {
                        const s = pendingClickStart;
                        pendingClickStart = null;
                        applyRange(s, dragStart);
                    }
                }
            }
            dragStart = null;
            dragEnd = null;
            renderCalendar();
        });

        calPrev?.addEventListener('click', () => {
            const today = parseDateStr(todayStr);
            if (calViewYear === today.getFullYear() && calViewMonth <= today.getMonth()) return;
            calViewMonth--;
            if (calViewMonth < 0) {
                calViewMonth = 11;
                calViewYear--;
            }
            renderCalendar();
        });

        calNext?.addEventListener('click', () => {
            calViewMonth++;
            if (calViewMonth > 11) {
                calViewMonth = 0;
                calViewYear++;
            }
            renderCalendar();
        });

        calMonthSelect?.addEventListener('change', () => {
            calViewMonth = parseInt(calMonthSelect.value, 10);
            renderCalendar();
        });

        calYearSelect?.addEventListener('change', () => {
            calViewYear = parseInt(calYearSelect.value, 10);
            renderCalendar();
        });

        function perbaruiDurasiHarian(selected) {
            currentSelectedRoom = selected || null;
            if (!durasiHariWrap || !durasiHariInput) return;
            const isHarian = selected && selected.unit === 'hari';
            durasiHariWrap.classList.toggle('hidden', !isHarian);
            calWrap?.classList.toggle('hidden', !isHarian);
            durasiHariInput.disabled = !isHarian;
            durasiHariInput.required = Boolean(isHarian);

            if (!isHarian) {
                if (estimasiHarian) estimasiHarian.textContent = '';
                return;
            }

            const days = Math.max(1, parseInt(durasiHariInput.value || '1', 10));
            const total = days * Number(selected.rate || 0);
            let keluarText = '';
            if (tanggalMasuk?.value) {
                const startDate = parseDateStr(tanggalMasuk.value);
                if (!Number.isNaN(startDate.getTime())) {
                    startDate.setDate(startDate.getDate() + days);
                    keluarText = ` • Perkiraan keluar: ${startDate.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })}`;
                }
            }
            if (estimasiHarian) {
                estimasiHarian.textContent = `Estimasi total: Rp ${total.toLocaleString('id-ID')} (${days} hari)${keluarText}`;
            }
            renderCalendar();
        }

        periode?.addEventListener('change', perbaruiRingkasan);
        gedung?.addEventListener('change', saringTipe);
        tipe?.addEventListener('change', saringTipe);
        durasiHariInput?.addEventListener('input', saringTipe);
        tanggalMasuk?.addEventListener('change', () => {
            if (tanggalMasuk.value) {
                const d = parseDateStr(tanggalMasuk.value);
                if (!Number.isNaN(d.getTime())) {
                    calViewYear = d.getFullYear();
                    calViewMonth = d.getMonth();
                }
            }
            saringTipe();
        });

        genderInputs.forEach(input => {
            input.addEventListener('change', saringTipe);
        });

        inputsBerkas.forEach(input => input.addEventListener('change', () => {
            const count = inputsBerkas.filter(item => item.files.length).length;
            jumlahBerkas.textContent = `${count} dipilih`;
            ringkasanBerkas.textContent = `${count} berkas`;
            input.setCustomValidity(input.files[0]?.size > 10 * 1024 * 1024 ? 'Ukuran berkas maksimal 10 MB.' : '');
        }));

        saringTipe();
    })();
</script>
@endpush
