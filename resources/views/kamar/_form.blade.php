@php
    $kamar = $kamar ?? null;
    $building = $kamar?->gedung ?? $gedungs->firstWhere('id_gedung', (int) ($selectedGedungId ?? 0));
    $type = $kamar?->getRelationValue('tipeKamar');
    $rateCategory = old('kategori_tarif', $type && (str_starts_with($type->nama_tipe,'Umum') || $type->satuan_tarif === 'bulan') ? 'umum' : 'mahasiswa');
    $officialRate = $type && $building ? app(\App\Services\HousingRateService::class)->find($building->id_gedung,$type->id_tipeKamar,$rateCategory,$type->satuan_tarif) : null;
    $input = 'w-full rounded-xl bg-surface-container-low px-4 py-3 outline-none focus:ring-2 focus:ring-secondary';
@endphp
<div class="flex flex-col gap-space-lg">
    <section class="bg-surface-container-lowest rounded-2xl p-space-lg md:p-space-xl shadow-sm space-y-space-lg">
        <div class="pb-4 border-b border-surface-container"><h2 class="font-headline-sm text-headline-sm text-primary">Identitas &amp; Penempatan Kamar</h2><p class="text-caption-sm text-on-surface-variant mt-1">Gedung mengikuti lokasi yang sedang dikelola.</p></div>
        <input type="hidden" name="gedung_id" value="{{ $building?->id_gedung }}">
        <div class="grid md:grid-cols-2 gap-4">
            <div><label for="gedung-display" class="block mb-2 font-label-md">Pilih Gedung</label><input id="gedung-display" readonly value="{{ $building?->nama_gedung }}" class="{{ $input }} opacity-75" aria-readonly="true"></div>
            <div><label for="nomor_kamar" class="block mb-2 font-label-md">Nomor Kamar <span class="text-error">*</span></label><input id="nomor_kamar" name="nomor_kamar" required maxlength="20" value="{{ old('nomor_kamar', $kamar?->nomor_kamar) }}" class="{{ $input }}"></div>
            <div><label for="lantai" class="block mb-2 font-label-md">Tingkat Lantai <span class="text-error">*</span></label><select id="lantai" name="lantai" required class="{{ $input }}">@for ($floor = 1; $floor <= ($building?->jumlah_lantai ?? 0); $floor++)<option value="{{ $floor }}" @selected((int) old('lantai', $kamar?->lantai ?? 1) === $floor)>Lantai {{ $floor }}</option>@endfor</select></div>
            <div><label for="status" class="block mb-2 font-label-md">Status Kamar <span class="text-error">*</span></label><select id="status" name="status" required class="{{ $input }}"><option value="tersedia" @selected(old('status', $kamar?->status_kamar) !== 'perbaikan')>Operasional (Tersedia / Penuh)</option><option value="perbaikan" @selected(old('status', $kamar?->status_kamar) === 'perbaikan')>Dalam Perbaikan</option></select></div>
        </div>
    </section>
    <section class="bg-surface-container-lowest rounded-2xl p-space-lg md:p-space-xl shadow-sm space-y-space-lg">
        <div class="pb-4 border-b border-surface-container"><h2 class="font-headline-sm text-headline-sm text-primary">Tipe, Kapasitas &amp; Harga</h2><p class="text-caption-sm text-on-surface-variant mt-1">Harga berlaku untuk satu pendaftar sesuai satuan yang dipilih.</p></div>
        <div class="grid md:grid-cols-2 gap-4">
            <div><label for="tipe_kamar" class="block mb-2 font-label-md">Tipe Kamar <span class="text-error">*</span></label><select id="tipe_kamar" name="tipe_kamar" required class="{{ $input }}">@foreach (\App\Models\TipeKamar::NAMES as $name)<option value="{{ $name }}" @selected(old('tipe_kamar', $type?->label ?? 'Standar') === $name)>{{ $name }}</option>@endforeach</select></div>
            <div><label for="kapasitas_bed" class="block mb-2 font-label-md">Kapasitas Kamar (Orang) <span class="text-error">*</span></label><input id="kapasitas_bed" name="kapasitas_bed" type="number" min="1" max="20" required value="{{ old('kapasitas_bed', $type?->kapasitas ?? 2) }}" class="{{ $input }}"></div>
            <div><label for="kategori_tarif" class="block mb-2 font-label-md">Kategori Tarif</label><select id="kategori_tarif" name="kategori_tarif" class="{{ $input }}" required>@foreach(['mahasiswa'=>'Mahasiswa','umum'=>'Umum'] as $value=>$label)<option value="{{ $value }}" @selected($rateCategory === $value)>{{ $label }}</option>@endforeach</select></div>
            <div><label for="tarif" class="block mb-2 font-label-md">Harga untuk Satu Pendaftar (Rp) <span class="text-error">*</span></label><input id="tarif" name="tarif" type="number" min="1" max="9999999999" step="1" required value="{{ old('tarif', $officialRate ? (int) $officialRate->nominal : null) }}" class="{{ $input }}"></div>
            <div><label for="satuan_tarif" class="block mb-2 font-label-md">Satuan Harga</label><select id="satuan_tarif" name="satuan_tarif" required class="{{ $input }}">@foreach (['tahun' => 'Per tahun / orang', 'bulan' => 'Per bulan / orang', 'hari' => 'Per hari / orang'] as $value => $label)<option value="{{ $value }}" @selected(old('satuan_tarif', $type?->satuan_tarif ?? 'tahun') === $value)>{{ $label }}</option>@endforeach</select></div>
        </div>
    </section>
    <label class="flex items-start gap-3 text-caption-sm"><input type="checkbox" name="konfirmasi_perubahan_tarif" value="1" @checked(old('konfirmasi_perubahan_tarif'))><span>Saya mengonfirmasi perubahan tarif resmi berlaku untuk seluruh kamar dengan kombinasi gedung, tipe, kategori dan satuan yang sama. Nominal tagihan yang telah dibuat tetap dipertahankan.</span></label>
    @error('konfirmasi_perubahan_tarif')<p class="text-error text-caption-sm" role="alert">{{ $message }}</p>@enderror
    @include('partials.facility-selector' , ['facilityTitle' => 'Kelengkapan Fasilitas Kamar', 'facilityDescription' => 'Pilih fasilitas yang terpasang di kamar ini.'])
</div>
