@php
    $gedung = $gedung ?? null;
@endphp

<div class="flex flex-col gap-space-lg">
    {{-- Bagian 1: Identitas & Informasi Umum --}}
    <section class="bg-surface-container-lowest rounded-xl p-space-xl shadow-sm flex flex-col gap-space-lg">
        <div class="pb-space-sm border-b border-surface-container">
            <h2 class="font-title-md text-title-md text-primary">Identitas &amp; Informasi Umum</h2>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant">Konfigurasi label resmi dan kode unik inventaris gedung.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
            <div class="flex flex-col gap-1.5 md:col-span-2">
                <label class="font-label-md text-label-md text-primary flex items-center justify-between" for="nama">
                    <span>Nama Gedung Resmi <span class="text-error">*</span></span>
                    <span class="font-caption-sm text-caption-sm text-outline">Maks. 100 Karakter</span>
                </label>
                <input class="w-full px-space-md py-3 rounded-lg bg-surface-container-low text-on-surface font-body-md text-body-md focus:bg-surface-container-lowest outline-none focus:ring-2 focus:ring-secondary/30 transition-all placeholder:text-outline"
                       id="nama" name="nama" value="{{ old('nama', $gedung?->nama) }}" placeholder="Contoh: Gedung Rusunawa Mandiri" required type="text">
            </div>

            <div class="flex flex-col gap-1.5">
                <label class="font-label-md text-label-md text-primary" for="kode">
                    Kode Gedung Unik
                </label>
                <input class="w-full px-space-md py-3 rounded-lg bg-surface-container-low text-on-surface font-body-md-medium text-body-md-medium focus:bg-surface-container-lowest outline-none focus:ring-2 focus:ring-secondary/30 uppercase tracking-wider transition-all placeholder:text-outline"
                       id="kode" name="kode" value="{{ old('kode', $gedung?->kode) }}" placeholder="Contoh: GD-UNAND-E" type="text">
            </div>

            <div class="flex flex-col gap-1.5">
                <label class="font-label-md text-label-md text-primary" for="peruntukan">
                    Peruntukan Hunian <span class="text-error">*</span>
                </label>
                <div class="relative">
                    @php $peruntukanVal = old('peruntukan', $gedung?->peruntukan ?? 'putra'); @endphp
                    <select class="w-full px-space-md py-3 rounded-lg bg-surface-container-low text-on-surface font-body-md text-body-md focus:bg-surface-container-lowest outline-none focus:ring-2 focus:ring-secondary/30 transition-all appearance-none cursor-pointer" id="peruntukan" name="peruntukan">
                        <option value="putra" {{ $peruntukanVal === 'putra' ? 'selected' : '' }}>Khusus Putra</option>
                        <option value="putri" {{ $peruntukanVal === 'putri' ? 'selected' : '' }}>Khusus Putri</option>
                        <option value="campuran" {{ $peruntukanVal === 'campuran' ? 'selected' : '' }}>Campuran</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-3.5 top-1/2 -translate-y-1/2 text-outline pointer-events-none text-[20px]">expand_more</span>
                </div>
            </div>

        </div>
    </section>

    {{-- Bagian 2: Spesifikasi Fisik & Kapasitas --}}
    <section class="bg-surface-container-lowest rounded-xl p-space-xl shadow-sm flex flex-col gap-space-lg">
        <div class="pb-space-sm border-b border-surface-container">
            <h2 class="font-title-md text-title-md text-primary">Spesifikasi Fisik &amp; Kapasitas</h2>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant">Parameter volumetrik daya tampung dan lokasi geografis klaster.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-space-md">
            <div class="md:col-span-2 lg:col-span-4 flex flex-col gap-2">
                <label for="koordinat" class="font-label-md text-primary">Titik Koordinat Google Maps</label>
                <input id="koordinat" name="koordinat" type="text" maxlength="100" value="{{ old('koordinat', $gedung?->latitude !== null && $gedung?->longitude !== null ? $gedung->latitude.', '.$gedung->longitude : '') }}" placeholder="-0.9175531783646158, 100.45330081273018" aria-describedby="koordinat-help{{ $errors->has('koordinat') ? ' koordinat-error' : '' }}" @error('koordinat') aria-invalid="true" @enderror class="w-full rounded-xl bg-surface-container-low p-3 outline-none focus:ring-2 focus:ring-secondary/30">
                <p id="koordinat-help" class="text-caption-sm text-on-surface-variant">Klik kanan titik gedung di Google Maps, salin koordinatnya, lalu tempel langsung di sini.</p>
                @error('koordinat')<p id="koordinat-error" class="text-caption-sm text-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2 lg:col-span-4 flex flex-col gap-2"><label for="lokasi_pengambilan_kunci" class="font-label-md text-primary">Lokasi Pengambilan Kunci</label><input id="lokasi_pengambilan_kunci" name="lokasi_pengambilan_kunci" maxlength="255" value="{{ old('lokasi_pengambilan_kunci', $gedung?->lokasi_pengambilan_kunci) }}" placeholder="Contoh: Pos pengelola di lantai dasar" class="w-full rounded-xl bg-surface-container-low p-3"><p class="text-caption-sm text-on-surface-variant">Jika dikosongkan, lokasi menggunakan pos pengambilan kunci beserta nama gedung.</p></div>
            <div class="flex flex-col gap-1.5">
                <label class="font-label-md text-label-md text-primary" for="jumlah_lantai">Jumlah Lantai <span class="text-error">*</span></label>
                <div class="relative">
                    <input class="w-full pl-space-md pr-10 py-3 rounded-lg bg-surface-container-low text-on-surface font-body-md text-body-md focus:bg-surface-container-lowest outline-none focus:ring-2 focus:ring-secondary/30 transition-all" id="jumlah_lantai" name="jumlah_lantai" max="20" min="1" required type="number" value="{{ old('jumlah_lantai', $gedung?->jumlah_lantai ?? 4) }}">
                    <span class="absolute right-3 top-1/2 -translate-y-1/2 font-caption-sm text-caption-sm text-outline">Lt</span>
                </div>
            </div>

            <div class="flex flex-col gap-1.5">
                <label class="font-label-md text-label-md text-primary" for="jumlah_kamar">Jumlah Kamar <span class="text-error">*</span></label>
                <div class="relative">
                    <input class="w-full pl-space-md pr-12 py-3 rounded-lg bg-surface-container-low text-on-surface font-body-md text-body-md focus:bg-surface-container-lowest outline-none focus:ring-2 focus:ring-secondary/30 transition-all" id="jumlah_kamar" name="jumlah_kamar" min="0" required type="number" value="{{ old('jumlah_kamar', $gedung?->jumlah_kamar ?? 0) }}">
                    <span class="absolute right-3 top-1/2 -translate-y-1/2 font-caption-sm text-caption-sm text-outline">Unit</span>
                </div>
            </div>

            <div class="flex flex-col gap-1.5 lg:col-span-2">
                <label class="font-label-md text-label-md text-primary" for="kapasitas_bed">Kapasitas Tempat Tidur (Bed) <span class="text-error">*</span></label>
                <div class="relative">
                    <input class="w-full pl-space-md pr-16 py-3 rounded-lg bg-surface-container-low text-on-surface font-body-md text-body-md focus:bg-surface-container-lowest outline-none focus:ring-2 focus:ring-secondary/30 transition-all" id="kapasitas_bed" min="0" readonly type="number" value="{{ $gedung ? $gedung->kamars->sum('kapasitas_bed') : 0 }}">
                    <span class="absolute right-3 top-1/2 -translate-y-1/2 font-caption-sm text-caption-sm text-outline">Orang</span>
                </div>
            </div>
        </div>
    </section>

    {{-- Bagian 3: Penghuni Yang Eligible --}}
    @php
        $jenisClients = $jenisClients ?? collect();
        $selectedEligibleClients = collect(old('eligible_jenis_clients', $gedung?->eligibleJenisClients?->pluck('id_jenis_client')->all() ?? []))
            ->map(fn ($id) => (int) $id)
            ->all();
    @endphp
    <section class="bg-surface-container-lowest rounded-2xl p-space-lg md:p-space-xl shadow-sm flex flex-col gap-space-md">
        <div class="pb-space-md border-b border-surface-container">
            <h2 class="font-headline-sm text-headline-sm text-primary">Penghuni Yang Eligible</h2>
            <p class="text-caption-sm text-on-surface-variant mt-1">Centang kategori penghuni/client yang diperbolehkan menempati gedung ini.</p>
        </div>

        <input type="hidden" name="eligible_clients_present" value="1">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach ($jenisClients as $jc)
                <label class="flex items-center gap-3 p-4 rounded-xl bg-surface-container-low hover:bg-surface-container transition-colors cursor-pointer select-none">
                    <input
                        type="checkbox"
                        name="eligible_jenis_clients[]"
                        value="{{ $jc->id_jenis_client }}"
                        @checked(in_array((int) $jc->id_jenis_client, $selectedEligibleClients, true))
                        class="w-5 h-5 shrink-0 rounded accent-secondary cursor-pointer"
                    >
                    <span class="text-body-md font-medium text-primary break-words">{{ $jc->jenis }}</span>
                </label>
            @endforeach
        </div>
        @error('eligible_jenis_clients')
            <p class="text-caption-sm text-error" role="alert">{{ $message }}</p>
        @enderror
    </section>

    @include('partials.facility-selector', ['facilityTitle' => 'Fasilitas Bersama & Proteksi', 'facilityDescription' => 'Pilih fasilitas bersama yang tersedia di gedung ini.'])

    {{-- Bagian 4: Foto & Deskripsi --}}
    <section class="bg-surface-container-lowest rounded-xl p-space-xl shadow-sm flex flex-col gap-space-lg">
        <div class="pb-space-sm border-b border-surface-container">
            <h2 class="font-title-md text-title-md text-primary">Foto Tampak Depan &amp; Deskripsi Gedung</h2>
            <p class="font-caption-sm text-caption-sm text-on-surface-variant">Opsional: unggah foto tampak depan (JPG, PNG, atau WebP maks. 2 MB) dan catatan gedung.</p>
        </div>

        <div class="flex flex-col gap-1.5">
            <label class="font-label-md text-label-md text-primary" for="foto">Foto Tampak Depan Gedung</label>
            <input class="w-full p-2.5 rounded-lg bg-surface-container-low text-on-surface font-body-md text-body-md file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-secondary file:text-on-secondary file:font-label-md file:cursor-pointer" id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp" data-building-photo-input aria-describedby="foto-help{{ $errors->has('foto') ? ' foto-error' : '' }}" @error('foto') aria-invalid="true" @enderror>
            <p id="foto-help" class="text-caption-sm text-on-surface-variant">{{ $gedung?->foto ? 'Gambar saat ini tetap digunakan jika kamu tidak memilih gambar baru.' : 'Foto akan tampil pada daftar gedung dan halaman hunian.' }}</p>
            @error('foto')<p id="foto-error" class="text-caption-sm text-error" role="alert">{{ $message }}</p>@enderror
            <figure data-building-photo-preview-wrap @if (! $gedung?->foto_url) hidden @endif class="mt-3 max-w-xl overflow-hidden rounded-xl border border-outline-variant/30 bg-surface-container-low">
                <img data-building-photo-preview @if ($gedung?->foto_url) src="{{ $gedung->foto_url }}" @endif alt="Pratinjau foto gedung" class="w-full h-56 object-contain" data-current-photo="{{ $gedung?->foto_url ?? '' }}">
                <figcaption class="px-4 py-2 text-caption-sm text-on-surface-variant">Pratinjau foto gedung</figcaption>
            </figure>
        </div>

        <div class="flex flex-col gap-1.5">
            <label class="font-label-md text-label-md text-primary" for="deskripsi">Deskripsi Ringkas Gedung</label>
            <textarea class="w-full p-space-md rounded-lg bg-surface-container-low text-on-surface font-body-md text-body-md focus:bg-surface-container-lowest outline-none focus:ring-2 focus:ring-secondary/30 transition-all placeholder:text-outline" id="deskripsi" name="deskripsi" placeholder="Tuliskan spesifikasi umum bangunan, peruntukan semester mahasiswa, atau ketentuan khusus penghuni..." rows="4">{{ old('deskripsi', $gedung?->deskripsi) }}</textarea>
        </div>
    </section>
</div>
