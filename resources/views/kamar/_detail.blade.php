@php $type = $kamar->getRelation('tipeKamar'); $unknown = $occupants->whereNull('nomor_bed'); @endphp
<div class="space-y-6">
    <section class="rounded-2xl bg-surface-container-low p-5 sm:p-6">
        <p class="text-caption-sm text-secondary uppercase font-semibold">{{ $kamar->gedung->nama_gedung }}</p>
        <h2 class="font-headline-md text-headline-md text-primary mt-2">Kamar {{ $kamar->nomor_kamar }}</h2>
        <dl class="grid grid-cols-2 lg:grid-cols-3 gap-5 mt-6">
            @foreach (['Tipe Kamar' => $type?->label, 'Lantai' => $kamar->lantai, 'Kapasitas' => $type?->kapasitas.' orang', 'Bed Terisi' => $occupants->count(), 'Harga per Pendaftar' => $kamar->tarif > 0 ? 'Mulai Rp '.number_format($kamar->tarif, 0, ',', '.').' / '.($type->satuan_tarif ?? 'tahun').' / orang' : 'Belum ditetapkan', 'Status Kamar' => ucfirst($kamar->status)] as $label => $value)
                <div><dt class="text-caption-sm text-on-surface-variant">{{ $label }}</dt><dd class="font-semibold text-primary mt-1 break-words">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <div class="flex flex-wrap gap-2 mt-5">@foreach ($kamar->fasilitas as $facility)<span class="bg-white px-3 py-2 rounded-lg text-caption-sm">{{ $facility->nama_fasilitas }}</span>@endforeach</div>
    </section>
    <section>
        <h2 class="font-headline-sm text-headline-sm text-primary mb-5">Daftar Bed &amp; Penghuni</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($kamar->beds->where('nomor_bed', '<=', ($type?->kapasitas ?? 0)) as $bed)
                @php $people = $occupants->where('nomor_bed', $bed->nomor_bed); @endphp
                <article class="rounded-xl p-5 border {{ $people->isNotEmpty() ? 'border-secondary/30 bg-surface-container-low' : 'border-outline-variant/30' }}">
                    <h3 class="font-semibold text-primary">Bed {{ $bed->label }}</h3>
                    <p class="text-caption-sm mt-2 {{ $people->isNotEmpty() ? 'text-secondary' : 'text-on-surface-variant' }}">{{ $people->isNotEmpty() ? 'Terisi' : ($unknown->isNotEmpty() ? 'Perlu pendataan bed' : ($bed->status_operasional !== 'layak' ? ucfirst($bed->status_operasional) : (in_array($kamar->status_kamar, ['perbaikan', 'dalam_perbaikan']) ? 'Tidak tersedia (perbaikan)' : 'Tersedia'))) }}</p>
                    @foreach ($people as $person)<p class="font-medium mt-3">{{ $person->pendaftaranHunian?->client?->pengguna?->nama_lengkap }}</p>@endforeach
                </article>
            @endforeach
        </div>
        @if ($unknown->isNotEmpty())<div class="bg-surface-container-low p-4 rounded-xl mt-5"><h3 class="font-semibold">Penghuni dengan nomor bed belum tercatat</h3>@foreach ($unknown as $person)<p class="mt-2">{{ $person->pendaftaranHunian?->client?->pengguna?->nama_lengkap }}</p>@endforeach</div>@endif
    </section>
</div>
