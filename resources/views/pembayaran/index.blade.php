@extends('layouts.app')

@section('title', 'Pembayaran Hunian - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary">
            payments
        </span>
        <span class="font-label-md text-label-md">
            Pembayaran Hunian
        </span>
    </div>
@endsection

@section('content')

@php
    $terverifikasi =
        $pendaftaran?->status_pendaftaran === 'terverifikasi';

    $total = $terverifikasi
        ? $pembayaran?->jumlah
        : null;

    $statusBayar = $pembayaran?->status_pembayaran;
    $statusMidtrans = $pembayaran?->midtrans_status;
    $sudahLunas = $statusBayar === 'lunas';
    $sandboxBerhasil = $statusMidtrans === 'settlement' && $pembayaran?->paid_at !== null;
    $vaGagal = in_array($statusMidtrans, ['expire', 'cancel', 'deny'], true);
    $vaTersedia = $terverifikasi && $statusMidtrans === 'pending'
        && filled($pembayaran?->va_number);
    $vaKedaluwarsa = $vaTersedia && $pembayaran->expired_at
        && \Illuminate\Support\Carbon::parse($pembayaran->expired_at)->isPast();


    $pembiayaanKhusus = in_array($status, [
        'pembiayaan_kipk',
        'pembiayaan_pihak_ketiga',
        'pembiayaan_penyelenggara',
    ], true);

    $namaKategori = match ($kategori) {
        'reguler' => 'Maba Lokal NON KIP-K',
        'kipk' => 'Maba Lokal KIP-K',
        's1_non_maba' => 'Mahasiswa S1 Non Maba',
        'international_private' => 'Internasional/S2/S3 pribadi',
        'international_funded' => 'Internasional/S2/S3 ditanggung',
        'guest' => 'Non Mahasiswa (UMUM)',
        'summer_course' => 'Summer Course',
        default => 'Belum diketahui',
    };

    $label = match (true) {
        !$pendaftaran => 'Belum Mendaftar',
        !$terverifikasi => ucfirst(str_replace('_', ' ', $status)),

        $statusBayar === 'menunggu_kipk' =>
            'Menunggu Pembiayaan KIP-K',

        $status === 'pembiayaan_kipk' =>
            'Pembiayaan KIP-K',

        $status === 'pembiayaan_pihak_ketiga' =>
            'Pembiayaan Pihak Ketiga',

        $status === 'pembiayaan_penyelenggara' =>
            'Pembiayaan Penyelenggara',

        $status === 'pembayaran_belum_diaktifkan' =>
            'Pembayaran Belum Diaktifkan',

        $status === 'kategori_belum_dikenali' =>
            'Kategori Belum Dikenali',

        $sandboxBerhasil => 'Pembayaran Sandbox Berhasil',
        $vaGagal => 'Transaksi VA Tidak Aktif',
        $sudahLunas => 'Lunas',
        $vaKedaluwarsa => 'VA Kedaluwarsa — Perlu Verifikasi',
        $vaTersedia => 'Menunggu Pembayaran VA',
        $statusBayar === 'simulasi_lunas' =>
            'Lunas (Simulasi)',

        $statusBayar === 'simulasi_gagal' =>
            'Gagal (Simulasi)',

        $statusBayar === 'menunggu' =>
            'Menunggu Pembayaran',

        $pembayaran !== null =>
            ucfirst(str_replace('_', ' ', $statusBayar)),

        $status === 'tarif_belum_tersedia' =>
            'Tarif Belum Tersedia',

        default => 'Tagihan Belum Diterbitkan',
    };

    $ikon = match (true) {
        !$pendaftaran => 'assignment',
        !$terverifikasi => 'pending_actions',
        $pembiayaanKhusus => 'verified_user',
        $status === 'pembayaran_belum_diaktifkan' => 'schedule',
        $status === 'kategori_belum_dikenali' => 'help',
        $sandboxBerhasil => 'check_circle',
        $vaGagal => 'error',
        $sudahLunas => 'check_circle',
        $vaKedaluwarsa => 'warning',
        $vaTersedia => 'hourglass_top',
        $statusBayar === 'simulasi_lunas' => 'check_circle',
        $statusBayar === 'simulasi_gagal' => 'error',
        $statusBayar === 'menunggu' => 'hourglass_top',
        $status === 'tarif_belum_tersedia' => 'warning',
        default => 'receipt_long',
    };

    $warnaBadge = match (true) {
        !$terverifikasi => 'bg-slate-100 text-slate-700',
        $pembiayaanKhusus => 'bg-blue-100 text-blue-800',
        $status === 'pembayaran_belum_diaktifkan' =>
            'bg-amber-100 text-amber-800',
        $sandboxBerhasil => 'bg-green-100 text-green-800',
        $vaGagal => 'bg-red-100 text-red-800',
        $sudahLunas => 'bg-green-100 text-green-800',
        $vaKedaluwarsa => 'bg-red-100 text-red-800',
        $vaTersedia => 'bg-amber-100 text-amber-800',
        $statusBayar === 'simulasi_lunas' =>
            'bg-green-100 text-green-800',
        $statusBayar === 'simulasi_gagal' =>
            'bg-red-100 text-red-800',
        $statusBayar === 'menunggu' =>
            'bg-amber-100 text-amber-800',
        default => 'bg-surface-container-lowest text-primary',
    };

    $deskripsi = match (true) {
        !$pendaftaran =>
            'Silakan melakukan pendaftaran hunian terlebih dahulu.',

        !$terverifikasi =>
            'Pembayaran tersedia setelah pendaftaran terverifikasi.',

        $sandboxBerhasil => 'Pembayaran pengujian berhasil diverifikasi melalui Midtrans. Bukan pelunasan resmi.',
        $vaGagal => 'Transaksi VA berakhir. Pembayaran ulang belum tersedia.',
        $sudahLunas => 'Tagihan tercatat lunas.',
        $vaKedaluwarsa => 'Batas waktu VA telah lewat. Status gateway perlu diperiksa sebelum pembayaran ulang.',
        $vaTersedia => 'Virtual Account tersedia untuk pengujian melalui simulator Midtrans.',
        $statusBayar === 'simulasi_lunas' =>
            'Simulasi pembayaran berhasil. Tidak ada transaksi uang sungguhan.',

        $statusBayar === 'simulasi_gagal' =>
            'Simulasi pembayaran gagal. Silakan lakukan pengujian kembali.',

        $statusBayar === 'menunggu' =>
            'Tagihan telah diterbitkan dan menunggu pembayaran melalui Midtrans Sandbox.',

        $statusBayar === 'menunggu_kipk' =>
            'Invoice Rp0 sementara. Pembiayaan KIP-K belum dinyatakan lunas.',

        $pesan !== null => $pesan,

        default =>
            'Nominal pembayaran mengikuti tarif hunian yang berlaku.',
    };

    $namaMetode = match ($pembayaran?->metode_bayar) {
        'virtual_account' => 'BNI Virtual Account (Sandbox)',
        'simulasi_va' => 'Virtual Account (Simulasi)',
        'simulasi_qris' => 'QRIS (Simulasi)',
        'simulasi_loket' => 'Loket (Simulasi)',
        'belum_dipilih' => 'Belum dipilih',
        'kipk' => 'Pembiayaan KIP-K',
        default => $pembayaran?->metode_bayar ?? 'Belum tersedia',
    };
@endphp

<div class="w-full max-w-[1280px] mx-auto flex flex-col gap-space-lg">
    @if (session('success'))
        <div role="status" class="rounded-xl bg-green-50 text-green-800 p-4">{{ session('success') }}</div>
    @endif
    @if (session('warning'))
        <div role="status" class="rounded-xl bg-amber-50 text-amber-800 p-4">{{ session('warning') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-xl bg-red-50 text-red-800 p-4">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif


    {{-- Informasi pendaftaran --}}
    <div class="rounded-xl bg-surface-container p-space-md
                flex items-start gap-3">

        <span class="material-symbols-outlined text-secondary">
            info
        </span>

        <div>
            @if (!$pendaftaran)

                Silakan
                <a href="{{ route('pendaftaran.create') }}"
                   class="underline text-secondary">
                    mendaftar hunian
                </a>
                terlebih dahulu.

            @elseif (!$terverifikasi)

                Tagihan belum tersedia karena pendaftaran
                belum terverifikasi.

            @elseif ($pesan)

                {{ $pesan }}

            @else

                Tarif hunian ditentukan berdasarkan gedung,
                tipe kamar, kategori penghuni, dan satuan
                penyewaan yang berlaku.

            @endif
        </div>
    </div>

    {{-- Hero pembayaran --}}
    <section class="rounded-2xl bg-primary-container
                    text-on-primary p-space-lg lg:p-space-xl shadow-sm">

        <div class="flex flex-col lg:flex-row lg:items-center
                    justify-between gap-space-lg">

            <div>

                <span id="status-badge"
                      role="status"
                      class="inline-flex items-center gap-1 rounded-full
                             px-3 py-1 font-caption-sm-medium
                             text-caption-sm-medium {{ $warnaBadge }}">

                    <span id="status-icon"
                          class="material-symbols-outlined text-[16px]">
                        {{ $ikon }}
                    </span>

                    <span id="status-label">
                        {{ $label }}
                    </span>
                </span>

                <h1 class="font-headline-lg text-headline-lg mt-space-md">
                    Pembayaran Sewa Hunian
                </h1>

                <p class="text-secondary-fixed-dim mt-space-sm">
                    Referensi pembayaran:
                    <strong>
                        {{ $pembayaran && $terverifikasi
                            ? $pembayaran->id_pembayaran
                            : 'Belum tersedia' }}
                    </strong>
                </p>

                <p id="status-description"
                   class="text-secondary-fixed-dim mt-space-xs max-w-2xl">
                    {{ $deskripsi }}
                </p>

            </div>

            <div class="rounded-xl bg-primary/40 p-space-lg lg:min-w-56">

                <p class="font-caption-sm text-caption-sm
                          text-secondary-fixed-dim">
                    {{ $statusBayar === 'menunggu_kipk' && $terverifikasi ? 'Invoice Sementara KIP-K' : 'Total Tagihan Tercatat' }}
                </p>

                <p class="font-headline-md text-headline-md mt-1">

                    @if ($total !== null)

                        Rp {{ number_format($total, 0, ',', '.') }}

                    @elseif ($pembiayaanKhusus)

                        Skema Khusus

                    @else

                        Belum diterbitkan

                    @endif

                </p>

                <p class="font-caption-sm text-caption-sm
                          text-secondary-fixed-dim mt-space-sm">
                    Midtrans Sandbox — khusus pengujian
                </p>

            </div>

        </div>
    </section>

    <div class="grid grid-cols-1 xl:grid-cols-5
                gap-space-lg items-start">

        {{-- Kolom utama --}}
        <div class="xl:col-span-3 min-w-0 flex flex-col gap-space-lg">

            {{-- Rincian tagihan --}}
            <section class="rounded-2xl bg-surface-container-lowest
                            p-space-lg shadow-sm">

                <h2 class="flex items-center gap-space-sm
                           font-title-md text-title-md">

                    <span class="material-symbols-outlined text-secondary">
                        receipt_long
                    </span>

                    Rincian Tagihan
                </h2>

                <div class="mt-space-lg divide-y divide-outline-variant">

                    <div class="flex justify-between gap-4 py-3">
                        <span class="text-on-surface-variant">
                            Kategori penghuni
                        </span>
                        <span class="font-medium text-right">
                            {{ $namaKategori }}
                        </span>
                    </div>

                    <div class="flex justify-between gap-4 py-3">
                        <span class="text-on-surface-variant">
                            Gedung
                        </span>
                        <span class="font-medium text-right">
                            {{ $pendaftaran?->kamar?->gedung?->nama_gedung
                                ?? 'Belum tersedia' }}
                        </span>
                    </div>

                    <div class="flex justify-between gap-4 py-3">
                        <span class="text-on-surface-variant">
                            Tipe kamar
                        </span>
                        <span class="font-medium text-right">
                            {{ $pendaftaran?->tipeKamar?->nama_tipe
                                ?? 'Belum tersedia' }}
                        </span>
                    </div>

                    <div class="flex justify-between gap-4 py-3">
                        <span class="text-on-surface-variant">
                            Nomor kamar
                        </span>
                        <span class="font-medium text-right">
                            {{ $pendaftaran?->kamar?->nomor_kamar
                                ?? 'Belum tersedia' }}
                        </span>
                    </div>

                    <div class="flex justify-between gap-4 py-3">
                        <span class="text-on-surface-variant">
                            Skema pembayaran
                        </span>
                        <span class="font-medium text-right">

                            {{ $skema['satuan'] ?? 'Menunggu ketentuan' }}

                        </span>
                    </div>

                </div>

                @if ($kategori === 'guest' && $terverifikasi)
                    <div class="mt-space-md text-sm text-on-surface-variant">
                        <p>Tanggal masuk: {{ $pendaftaran->tanggal_masuk ?? 'Belum tersedia' }}</p>
                        <p>Rencana keluar: {{ $pendaftaran->rencana_keluar ?? 'Belum tersedia' }}</p>
                    </div>
                @endif

                <div class="rounded-xl bg-surface-container-low
                            p-space-md mt-space-lg">

                    <p class="font-label-md text-label-md">
                        {{ $total !== null
                            ? ($statusBayar === 'menunggu_kipk' ? 'Invoice Sementara KIP-K' : 'Nominal Tagihan')
                            : 'Estimasi Biaya Hunian' }}
                    </p>

                    <p class="font-headline-md text-headline-md
                              text-primary mt-2">

                        @if ($total !== null)

                            Rp {{ number_format($total, 0, ',', '.') }}

                        @elseif ($tarif !== null)

                            Rp {{ number_format($tarif, 0, ',', '.') }}

                        @elseif ($pembiayaanKhusus)

                            Pembiayaan Khusus

                        @else

                            Belum tersedia

                        @endif

                    </p>

                    <p class="text-on-surface-variant mt-2">

                        @if ($total !== null)

                            @if ($statusBayar === 'menunggu_kipk')
                                Nominal Rp0 bersifat sementara, bukan bukti pelunasan.
                            @else
                                Nominal mengikuti tagihan yang telah tersimpan dalam sistem.
                            @endif

                        @elseif ($pembiayaanKhusus)

                            {{ $pesan }}

                        @elseif ($tarif !== null)

                            Nominal berdasarkan tarif gedung
                            dan tipe kamar yang berlaku.

                        @else

                            Biaya hunian belum dapat ditampilkan.

                        @endif

                    </p>

                </div>

            </section>

            {{-- Metode pembayaran --}}
            <section class="rounded-2xl bg-surface-container-lowest
                            p-space-lg shadow-sm">

                <h2 class="flex items-center gap-space-sm
                           font-title-md text-title-md">

                    <span class="material-symbols-outlined text-secondary">
                        payments
                    </span>

                    Metode Pembayaran
                </h2>

                @if ($pembiayaanKhusus)

                    <div class="mt-space-lg rounded-xl bg-blue-50
                                text-blue-800 p-4 flex items-start gap-3">

                        <span class="material-symbols-outlined">
                            verified_user
                        </span>

                        <div>
                            <p class="font-semibold">
                                {{ $label }}
                            </p>

                            <p class="mt-1">
                                {{ $pesan }}
                            </p>

                            <p class="mt-2 text-sm">
                                Hubungi Admin Layanan untuk
                                konfirmasi ketentuan pembiayaan.
                            </p>
                        </div>

                    </div>

                    @if ($kategori === 'kipk' && $dapatTerbitkanTagihan && $isLocal)
                        <form method="POST" action="{{ route('pembayaran.terbitkan') }}" class="mt-space-lg">
                            @csrf
                            <input type="hidden" name="id_pendaftaran" value="{{ $pendaftaran->id_pendaftaran }}">
                            <button type="submit" class="w-full rounded-xl bg-secondary text-on-secondary px-4 py-3 font-medium">
                                Terbitkan Invoice Sementara KIP-K (Pengujian)
                            </button>
                        </form>
                    @endif

                @elseif ($status === 'pembayaran_belum_diaktifkan')

                    <div class="mt-space-lg rounded-xl bg-amber-50
                                text-amber-800 p-4">

                        <p class="font-semibold">
                            Pembayaran belum tersedia
                        </p>

                        <p class="mt-1">
                            {{ $pesan }}
                        </p>

                    </div>

                @elseif (!$terverifikasi)

                    <div class="mt-space-lg rounded-xl
                                bg-surface-container-low p-4">

                        Pembayaran belum dapat dilakukan sebelum
                        pendaftaran terverifikasi.

                    </div>

                @elseif ($status === 'tarif_belum_tersedia'
                    || $status === 'kategori_belum_dikenali')

                    <div class="mt-space-lg rounded-xl bg-amber-50
                                text-amber-800 p-4">

                        {{ $pesan ?? 'Pembayaran belum tersedia.' }}

                    </div>

                @elseif ($sandboxBerhasil)
                    <div class="mt-space-lg rounded-xl bg-green-50 text-green-800 p-4">
                        <p class="font-semibold">Pembayaran Sandbox Berhasil</p>
                        <p class="mt-2">Rp {{ number_format($pembayaran->jumlah, 0, ',', '.') }}</p>
                        <p class="mt-2 text-sm">Status Midtrans: settlement</p>
                        <p class="text-sm">Order ID: {{ $pembayaran->midtrans_order_id }}</p>
                        <p class="text-sm">Waktu settlement (WIB): {{ $pembayaran->paid_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}</p>
                        <p class="mt-2 text-sm">Tidak ada uang sungguhan yang ditransfer. Tagihan resmi belum lunas.</p>
                    </div>
                @elseif ($vaGagal)
                    <div class="mt-space-lg rounded-xl bg-red-50 text-red-800 p-4">
                        Status Midtrans: {{ $statusMidtrans }}. Pembayaran ulang belum tersedia.
                    </div>
                @elseif ($statusBayar === 'simulasi_lunas')

                    <div class="mt-space-lg rounded-xl bg-green-50
                                text-green-800 p-4 flex items-start gap-3">

                        <span class="material-symbols-outlined text-3xl">
                            check_circle
                        </span>

                        <div>
                            <p class="font-semibold">
                                Simulasi Pembayaran Berhasil
                            </p>

                            <p class="mt-1">
                                Hasil simulasi telah tersimpan
                                dalam sistem.
                            </p>

                            <p class="mt-2 text-sm">
                                Ini bukan bukti pelunasan resmi.
                                Tidak ada uang yang ditransfer.
                            </p>
                        </div>

                    </div>

                @elseif (!$isLocal)
                    <div class="mt-space-lg rounded-xl bg-surface-container-low p-4">
                        Pembayaran Sandbox hanya tersedia di lingkungan lokal.
                    </div>

                @elseif ($dapatTerbitkanTagihan)

                    <div class="mt-space-lg rounded-xl bg-amber-50
                                text-amber-800 p-4">

                        Mode pengujian. Jangan melakukan
                        transfer uang sungguhan.

                    </div>

                    <form method="POST"
                          action="{{ route('pembayaran.terbitkan') }}"
                          class="mt-space-lg">

                        @csrf

                        <input type="hidden"
                               name="id_pendaftaran"
                               value="{{ $pendaftaran->id_pendaftaran }}">

                        <button type="submit"
                                class="w-full rounded-xl bg-secondary
                                       text-on-secondary px-4 py-3
                                       font-medium flex items-center
                                       justify-center gap-2">

                            <span class="material-symbols-outlined">
                                receipt_long
                            </span>

                            Terbitkan Tagihan

                        </button>

                    </form>

                @elseif ($sudahLunas)
                    <div class="mt-space-lg rounded-xl bg-green-50 text-green-800 p-4">
                        Tagihan tercatat lunas.
                    </div>
                @elseif ($vaTersedia && ($dapatBuatVA ?? false))
                    <div class="mt-space-lg rounded-xl bg-surface-container-low p-4 flex flex-col gap-3">
                        <div class="flex items-center justify-between gap-3">
                            <span class="font-semibold">BNI Virtual Account</span>
                            <span class="rounded-full bg-amber-100 text-amber-800 px-3 py-1 text-xs">Sandbox</span>
                        </div>
                        <p class="text-sm text-on-surface-variant">Nomor Virtual Account</p>
                        <input id="nomor-va" readonly value="{{ $pembayaran->va_number }}"
                               class="w-full rounded-xl bg-surface-container-lowest px-4 py-3 font-mono text-lg" aria-label="Nomor Virtual Account">
                        <button type="button" id="salin-va" class="rounded-xl border border-outline-variant px-4 py-2 font-medium">Salin Nomor VA</button>
                        <p id="salin-va-info" role="status" class="text-sm"></p>
                        <p class="text-sm">Order ID: {{ $pembayaran->midtrans_order_id }}</p>
                        @if ($pembayaran->expired_at)
                            <p class="text-sm">Batas waktu: {{ $pembayaran->expired_at }}</p>
                        @endif
                        @if ($vaKedaluwarsa)
                            <p class="rounded-xl bg-red-50 text-red-800 p-3">Batas waktu telah lewat. Jangan bayar atau membuat VA baru sebelum status transaksi diperiksa.</p>
                        @else
                            <a href="https://simulator.sandbox.midtrans.com/" target="_blank" rel="noopener noreferrer"
                               class="rounded-xl bg-secondary text-on-secondary px-4 py-3 text-center font-medium">Buka Simulator Midtrans</a>
                            <p class="text-sm">Gunakan simulator, bukan aplikasi mobile banking atau ATM sungguhan.</p>
                        @endif
                        <p id="status-sync-info" role="status" class="rounded-xl bg-amber-50 text-amber-800 p-3 text-sm">Memeriksa status pembayaran otomatis...</p>
                        <button type="button" id="cek-status-va" class="rounded-xl border border-outline-variant px-4 py-2 font-medium">Periksa Status Pembayaran</button>
                    </div>
                    <script>
                        document.getElementById('salin-va').addEventListener('click', async function () {
                            const input = document.getElementById('nomor-va');
                            const info = document.getElementById('salin-va-info');
                            try {
                                await navigator.clipboard.writeText(input.value);
                                info.textContent = 'Nomor VA berhasil disalin.';
                            } catch (error) {
                                input.focus(); input.select();
                                info.textContent = 'Silakan salin nomor VA secara manual.';
                            }
                        });
                        (() => {
                            const button = document.getElementById('cek-status-va');
                            const info = document.getElementById('status-sync-info');
                            let busy = false;
                            let stopped = false;
                            let timer;
                            async function sync() {
                                if (busy || stopped) return;
                                clearTimeout(timer);
                                busy = true;
                                button.disabled = true;
                                try {
                                    const response = await fetch(@json(route('pembayaran.status')), {
                                        method: 'POST',
                                        credentials: 'same-origin',
                                        headers: {
                                            'Accept': 'application/json',
                                            'Content-Type': 'application/json',
                                            'X-CSRF-TOKEN': @json(csrf_token())
                                        },
                                        body: JSON.stringify({id_pembayaran: @json($pembayaran->id_pembayaran)})
                                    });
                                    if ([401, 403, 404, 409, 419].includes(response.status)) {
                                        stopped = true;
                                        info.textContent = 'Pemeriksaan dihentikan. Muat ulang halaman.';
                                        return;
                                    }
                                    if (!response.ok) throw new Error('sync failed');
                                    const data = await response.json();
                                    if (['settlement', 'expire', 'cancel', 'deny'].includes(data.midtrans_status)) {
                                        stopped = true;
                                        window.location.reload();
                                        return;
                                    }
                                    info.textContent = 'Menunggu pembayaran. Status diperiksa otomatis setiap 10 detik.';
                                } catch (error) {
                                    info.textContent = 'Status belum dapat diperiksa. Sistem akan mencoba kembali.';
                                } finally {
                                    busy = false;
                                    button.disabled = stopped;
                                    if (!stopped) timer = setTimeout(sync, 10000);
                                }
                            }
                            button.addEventListener('click', sync);
                            sync();
                        })();
                    </script>
                @elseif ($dapatBuatVA ?? false)
                    <div class="mt-space-lg rounded-xl bg-amber-50 text-amber-800 p-4">
                        Mode Sandbox. Jangan melakukan transfer uang sungguhan.
                    </div>
                    <form method="POST" action="{{ route('pembayaran.virtual-account') }}"
                          class="flex flex-col gap-space-md mt-space-lg">
                        @csrf
                        <input type="hidden" name="id_pendaftaran" value="{{ $pendaftaran->id_pendaftaran }}">
                        <label for="bank" class="font-medium">Pilih bank</label>
                        <select id="bank" name="bank" required class="rounded-xl bg-surface-container-low px-4 py-3">
                            <option value="bni">BNI Virtual Account</option>
                        </select>
                        <button type="submit" class="rounded-xl bg-secondary text-on-secondary px-4 py-3 font-medium flex items-center justify-center gap-2">
                            <span class="material-symbols-outlined">payments</span>
                            {{ $pembayaran?->midtrans_order_id ? 'Lanjutkan Permintaan VA' : 'Buat Virtual Account' }}
                        </button>
                    </form>

                @else

                    <div class="mt-space-lg rounded-xl
                                bg-surface-container-low p-4">

                        Tidak ada tindakan pembayaran
                        yang tersedia saat ini.

                    </div>

                @endif

                @if ($pembayaran && $terverifikasi)

                    <div class="mt-space-lg border-t
                                border-outline-variant pt-4">

                        <p class="text-on-surface-variant">
                            Metode pembayaran tercatat
                        </p>

                        <p class="font-medium mt-1">
                            {{ $namaMetode }}
                        </p>

                    </div>

                @endif

            </section>

            {{-- Panduan pembayaran --}}
            @if (($skema['jenis'] ?? null) === 'mandiri')

                <section class="rounded-2xl bg-surface-container-lowest
                                p-space-lg shadow-sm">

                    <h2 class="flex items-center gap-space-sm
                               font-title-md text-title-md mb-space-lg">

                        <span class="material-symbols-outlined text-secondary">
                            help_outline
                        </span>

                        Panduan Pembayaran

                    </h2>

                    <div class="flex flex-col gap-space-sm">

                        <details class="rounded-xl
                                        bg-surface-container-low p-space-md">

                            <summary class="font-label-md text-label-md
                                            cursor-pointer">
                                Virtual Account
                            </summary>

                            <p class="text-on-surface-variant mt-space-sm">
                                Terbitkan tagihan, pilih BNI, lalu buat Virtual Account. Gunakan nomor VA pada simulator Midtrans Sandbox.
                            </p>

                        </details>

                        <details class="rounded-xl
                                        bg-surface-container-low p-space-md">

                            <summary class="font-label-md text-label-md
                                            cursor-pointer">
                                QRIS
                            </summary>

                            <p class="text-on-surface-variant mt-space-sm">
                                QRIS belum diaktifkan. Pengujian saat ini menggunakan BNI Virtual Account.
                            </p>

                        </details>

                        <details class="rounded-xl
                                        bg-surface-container-low p-space-md">

                            <summary class="font-label-md text-label-md
                                            cursor-pointer">
                                Pembayaran melalui Loket
                            </summary>

                            <p class="text-on-surface-variant mt-space-sm">
                                Pembayaran melalui loket belum tersedia pada integrasi ini.
                            </p>

                        </details>

                        <details class="rounded-xl
                                        bg-surface-container-low p-space-md">

                            <summary class="font-label-md text-label-md
                                            cursor-pointer">
                                Status Pembayaran
                            </summary>

                            <p class="text-on-surface-variant mt-space-sm">
                                Status diperiksa otomatis dari Midtrans selama halaman pembayaran VA terbuka. Sandbox bukan pelunasan resmi.
                            </p>

                        </details>

                    </div>

                </section>

            @endif

        </div>

        {{-- Kolom informasi pendaftar --}}
        <div class="xl:col-span-2 min-w-0 flex flex-col gap-space-lg">

            <section class="rounded-2xl bg-surface-container-lowest
                            p-space-lg shadow-sm">

                <h2 class="font-title-md text-title-md mb-space-lg">
                    Data Pendaftar
                </h2>

                <dl class="flex flex-col gap-space-md">

                    <div>
                        <dt class="font-caption-sm text-caption-sm
                                   text-on-surface-variant">
                            Nama Akun
                        </dt>

                        <dd class="font-label-md text-label-md mt-1">
                            {{ auth()->user()->nama_lengkap }}
                        </dd>
                    </div>

                    <div>
                        <dt class="font-caption-sm text-caption-sm
                                   text-on-surface-variant">
                            Email
                        </dt>

                        <dd class="mt-1 break-all">
                            {{ auth()->user()->email }}
                        </dd>
                    </div>

                    <div>
                        <dt class="font-caption-sm text-caption-sm
                                   text-on-surface-variant">
                            Nomor Identitas
                        </dt>

                        <dd class="mt-1">
                            {{ $client->nomor_identitas ?? '-' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="font-caption-sm text-caption-sm
                                   text-on-surface-variant">
                            Kategori Penghuni
                        </dt>

                        <dd class="mt-1">
                            {{ $namaKategori }}
                        </dd>
                    </div>

                    <div>
                        <dt class="font-caption-sm text-caption-sm
                                   text-on-surface-variant">
                            Kamar
                        </dt>

                        <dd class="mt-1">
                            {{ $pendaftaran?->kamar?->gedung?->nama_gedung
                                ?? 'Belum tersedia' }}

                            —

                            {{ $pendaftaran?->kamar?->nomor_kamar
                                ?? 'Belum tersedia' }}
                        </dd>
                    </div>

                </dl>

                <img src="{{ asset('images/asramaunand.png') }}"
                     alt="Kawasan asrama Universitas Andalas"
                     class="w-full h-40 object-cover rounded-xl mt-space-lg"
                     loading="lazy">

            </section>

            {{-- Bantuan --}}
            <section class="rounded-2xl bg-surface-container-low
                            p-space-lg">

                <h2 class="flex items-center gap-space-sm
                           font-label-md text-label-md">

                    <span class="material-symbols-outlined text-secondary">
                        support_agent
                    </span>

                    Bantuan Pembayaran

                </h2>

                <p class="font-caption-sm text-caption-sm
                          text-on-surface-variant mt-space-sm">

                    Hubungi Admin Layanan untuk informasi
                    mengenai tarif, tagihan, dan ketentuan
                    pembiayaan hunian.

                </p>

            </section>

        </div>

    </div>

</div>

@endsection
