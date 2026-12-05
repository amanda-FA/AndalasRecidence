@if ($gedung->maps_url)
<section class="bg-white rounded-2xl border border-outline-variant/20 p-6 space-y-4">
    <h2 class="font-title-md text-primary">Lokasi Gedung</h2>
    <iframe title="Peta {{ $gedung->nama_gedung }}" src="{{ $gedung->maps_embed_url }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" class="w-full h-72 rounded-xl border-0" allowfullscreen></iframe>
    <a href="{{ $gedung->maps_url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 font-semibold text-secondary"><span class="material-symbols-outlined" aria-hidden="true">location_on</span>Buka di Google Maps</a>
</section>
@else
<p class="rounded-xl bg-surface-container-low p-4 text-on-surface-variant">Titik koordinat gedung belum diisi.</p>
@endif
