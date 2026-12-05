@extends('layouts.landing')

@section('content')
<section id="beranda" class="landing-hero">
    <img src="{{ asset('images/asramaunand.png') }}" alt="Pemandangan kawasan asrama Universitas Andalas" class="landing-hero-photo" fetchpriority="high">
    <div class="landing-hero-shade"></div>
    <div class="landing-container landing-hero-inner">
        <div class="landing-hero-copy"><span class="landing-eyebrow light"><i></i> SELAMAT DATANG DI ANDALAS RESIDENCE</span><h1>Ruang nyaman.<br>Cerita baru.<br><em>Langkah besar.</em></h1><p>Temukan hunian di lingkungan Universitas Andalas dan kelola kebutuhan asramamu dalam satu tempat. Awali perjalanan kampus dari sini.</p><div class="landing-hero-buttons"><a class="landing-button" href="#hunian">Jelajahi Hunian <span class="material-symbols-outlined" aria-hidden="true">north_east</span></a><a class="landing-button landing-button-outline" href="#pendaftaran">Lihat Pendaftaran <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></a></div></div>
        <div class="landing-hero-location"><span class="material-symbols-outlined" aria-hidden="true">location_on</span><div><strong>Di tengah lingkungan kampus.</strong><small>Universitas Andalas · Limau Manis, Padang</small></div></div>
    </div>
    <a href="#hunian" class="landing-scroll-cue" aria-label="Gulir ke pilihan hunian"><span></span>KENALI HUNIANMU</a>
</section>
<div class="landing-container landing-statistics" aria-label="Ringkasan hunian dari data sistem">@foreach ([[$buildingCount, 'Gedung hunian', 'apartment'], [$roomCount, 'Kamar terdaftar', 'meeting_room'], [$typeCount, 'Pilihan tipe kamar', 'bed']] as [$number, $label, $icon])<div><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span><strong>{{ number_format($number, 0, ',', '.') }}</strong><p>{{ $label }}</p></div>@endforeach</div>

<section id="hunian" class="landing-section landing-container">
    <div class="landing-section-heading"><div><span class="landing-eyebrow">TEMUKAN TEMPATMU</span><h2>Hunian yang sesuai<br>dengan <em>kebutuhanmu.</em></h2><p>Kenali pilihan gedung, fasilitas, dan tipe kamar sebelum menentukan hunian.</p></div><a href="{{ route('hunian.index') }}" class="landing-text-link">Lihat semua hunian <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></a></div>
    <div class="residence-grid">@forelse ($buildings as $building) @include('landing._building-card') @empty<div class="landing-empty"><span class="material-symbols-outlined" aria-hidden="true">apartment</span><h3>Informasi hunian sedang disiapkan</h3><p>Katalog akan tampil setelah data gedung tersedia.</p></div>@endforelse</div>
</section>

<section id="pendaftaran" class="landing-registration-section">
    <div class="landing-container"><div class="landing-section-heading"><div><span class="landing-eyebrow">MULAI PERJALANANMU</span><h2>Satu langkah menuju<br><em>hunian barumu.</em></h2><p>Periksa jadwal penerimaan dan siapkan pendaftaranmu melalui portal Client.</p></div><div class="landing-registration-info"><span class="material-symbols-outlined" aria-hidden="true">event_available</span><p>Periode dan status mengikuti<br>informasi pendaftaran terkini.</p></div></div>
        @unless ($hasOpenPeriod)<div class="landing-period-notice"><span class="material-symbols-outlined" aria-hidden="true">info</span>Belum ada periode pendaftaran yang sedang dibuka. Jadwal yang tersedia dapat dilihat di bawah.</div>@endunless
        <div class="landing-period-grid">
            @forelse ($periods as $period)
                <article class="landing-period-card">
                    <div class="landing-period-card-top">
                        <span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>
                        <span class="landing-period-status status-{{ $period['status'] === 'Dibuka' ? 'open' : ($period['status'] === 'Akan Datang' ? 'upcoming' : 'closed') }}"><i></i>{{ $period['status'] }}</span>
                    </div>
                    <p class="landing-period-year">TAHUN AKADEMIK {{ $period['tahun'] }}</p>
                    <h3>{{ $period['nama'] }}</h3>
                    <dl>
                        <div><dt>Pembukaan</dt><dd>{{ $period['buka']->locale('id')->translatedFormat('d M Y') }}</dd></div>
                        <div><dt>Penutupan</dt><dd>{{ $period['tutup']->locale('id')->translatedFormat('d M Y') }}</dd></div>
                    </dl>
                    @if ($period['status'] === 'Dibuka')
                        @if (auth()->check() && ! auth()->user()->hasRole('Client'))
                            <a href="{{ route('portal') }}" class="landing-button">Buka Portal <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></a>
                            <p class="landing-period-inactive">Pendaftaran hunian diperuntukkan bagi akun Client.</p>
                        @else
                            <a href="{{ route('pendaftaran.create') }}" class="landing-button">Daftar Sekarang <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></a>
                        @endif
                    @else
                        <p class="landing-period-inactive">{{ $period['status'] === 'Akan Datang' ? 'Pendaftaran dapat diakses saat periode dibuka.' : 'Pendaftaran untuk periode ini telah ditutup.' }}</p>
                    @endif
                </article>
            @empty
                <div class="landing-empty"><span class="material-symbols-outlined" aria-hidden="true">calendar_month</span><h3>Jadwal pendaftaran belum tersedia</h3><p>Silakan kunjungi halaman ini kembali untuk melihat informasi periode berikutnya.</p></div>
            @endforelse
        </div>
        @if ($categories->isNotEmpty())<div class="landing-categories"><p>Kategori Client dalam sistem <small>Persyaratan pendaftaran mengikuti ketentuan layanan.</small></p><div>@foreach ($categories as $category)<span>{{ $category }}</span>@endforeach</div></div>@endif
    </div>
</section>

<section id="fitur" class="landing-section landing-container">
    <div class="landing-section-heading centered"><div><span class="landing-eyebrow">LEBIH MUDAH, LEBIH TERHUBUNG</span><h2>Kebutuhan hunianmu,<br><em>dalam satu portal.</em></h2><p>Informasi dan layanan yang menemani perjalananmu sebagai penghuni.</p></div></div>
    <div class="landing-features">@foreach ([['domain', 'Kenali gedung & kamar', 'Temukan informasi fasilitas, tipe kamar, dan ketersediaan hunian sebelum mendaftar.'], ['edit_document', 'Pendaftaran online', 'Akses periode yang dibuka dan ajukan pendaftaran melalui akun Client.'], ['account_balance_wallet', 'Informasi pembayaran', 'Akses halaman pembayaran hunian melalui portal penghuni.'], ['home_pin', 'Penempatan kamar', 'Lihat lokasi kamar aktif serta riwayat penempatan dan perpindahanmu.'], ['build_circle', 'Laporan kerusakan', 'Laporkan fasilitas bermasalah dan pantau status penanganannya.'], ['logout', 'Check-out & administrasi', 'Pengajuan keluar hunian dan surat administrasi menjadi bagian pengembangan layanan.']] as $feature)<article><span class="landing-feature-icon material-symbols-outlined" aria-hidden="true">{{ $feature[0] }}</span><h3>{{ $feature[1] }}</h3><p>{{ $feature[2] }}</p>@if ($loop->last)<span class="landing-coming-soon">Dalam pengembangan</span>@endif</article>@endforeach</div>
</section>

<section id="tentang" class="landing-about-section"><div class="landing-container landing-about-grid"><div class="landing-about-image"><img src="{{ asset('images/asramaunand.png') }}" alt="Lingkungan hijau kawasan asrama Universitas Andalas" loading="lazy"><div><span class="material-symbols-outlined" aria-hidden="true">school</span><p>Bagian dari perjalananmu<br>di <strong>Universitas Andalas.</strong></p></div></div><div class="landing-about-copy"><span class="landing-eyebrow">TENTANG ANDALAS RESIDENCE</span><h2>Lebih dekat dengan<br>kehidupan <em>kampus.</em></h2><p>Andalas Residence menghadirkan informasi hunian dan layanan asrama di lingkungan Universitas Andalas. Dari mengenali kamar hingga memantau layanan penghuni, semuanya dimulai dari informasi yang mudah diakses.</p><p>Jelajahi hunian secara terbuka. Saat siap mendaftar, gunakan akun Client untuk mengakses layanan sesuai kebutuhanmu.</p><a href="{{ route('hunian.index') }}" class="landing-text-link">Kenali pilihan hunian <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></a></div></div></section>

<section class="landing-container landing-final-cta"><div><span class="landing-eyebrow light">LANGKAH BERIKUTNYA DIMULAI DI SINI</span><h2>Siap menemukan<br>hunian untuk ceritamu?</h2><p>Lihat pilihannya. Kenali fasilitasnya. Mulai perjalananmu.</p></div><a href="{{ route('hunian.index') }}" class="landing-button">Jelajahi Hunian <span class="material-symbols-outlined" aria-hidden="true">north_east</span></a></section>
@endsection
