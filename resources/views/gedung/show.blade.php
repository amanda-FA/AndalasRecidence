@extends('layouts.app')
@section('title', 'Detail Gedung - '.$gedung->nama_gedung)
@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <a href="{{ route('gedung.index') }}" class="inline-flex items-center gap-2 text-secondary"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Kembali ke daftar gedung</a>
    <section class="bg-white rounded-2xl p-6 md:p-8 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-secondary uppercase text-caption-sm font-semibold">Detail Gedung</p><h1 class="font-headline-md text-headline-md text-primary mt-2">{{ $gedung->nama_gedung }}</h1><p class="text-on-surface-variant mt-2">{{ $gedung->peruntukan_label }}</p></div></div>
        @if ($gedung->foto_url)<img src="{{ $gedung->foto_url }}" alt="Foto {{ $gedung->nama_gedung }}" class="w-full max-h-80 object-cover rounded-xl mt-6">@endif
        <dl class="grid sm:grid-cols-3 gap-5 mt-6"><div><dt class="text-caption-sm text-on-surface-variant">Jumlah Lantai</dt><dd class="font-semibold mt-1">{{ $gedung->jumlah_lantai }}</dd></div><div><dt class="text-caption-sm text-on-surface-variant">Kamar Terdaftar</dt><dd class="font-semibold mt-1">{{ $gedung->kamars->count() }}</dd></div><div><dt class="text-caption-sm text-on-surface-variant">Lokasi Pengambilan Kunci</dt><dd class="font-semibold mt-1">{{ $gedung->lokasi_kunci }}</dd></div><div class="sm:col-span-3"><dt class="text-caption-sm text-on-surface-variant">Kategori Penghuni</dt><dd class="mt-1">{{ $gedung->eligibleJenisClients->pluck('jenis')->join(', ') ?: 'Belum ditentukan' }}</dd></div></dl>
        <p class="mt-5 whitespace-pre-line text-on-surface-variant">{{ $gedung->keterangan }}</p>
        <div class="flex flex-wrap gap-2 mt-4">@foreach ($gedung->fasilitas as $facility)<span class="bg-surface-container-low rounded-lg px-3 py-2 text-caption-sm">{{ $facility->nama_fasilitas }}</span>@endforeach</div>
    </section>
    @include('partials.building-map')
    <section class="bg-white rounded-2xl shadow-sm overflow-hidden"><h2 class="p-6 font-headline-sm text-headline-sm text-primary">Daftar Kamar</h2><div class="overflow-x-auto"><table class="w-full text-left"><thead class="bg-surface-container-low"><tr>@foreach (['Kamar', 'Lantai', 'Tipe', 'Kapasitas', 'Bed Terisi', 'Kondisi Hunian', 'Aksi'] as $label)<th class="p-4">{{ $label }}</th>@endforeach</tr></thead><tbody>
        @forelse ($rooms as $room)
        @php $type = $room->getRelation('tipeKamar'); @endphp
        <tr class="border-t border-surface-container"><td class="p-4 font-semibold">{{ $room->nomor_kamar }}</td><td class="p-4">{{ $room->lantai }}</td><td class="p-4">{{ $type?->label }}</td><td class="p-4">{{ $type?->kapasitas }} orang</td><td class="p-4">{{ $room->occupied }}</td><td class="p-4"><span class="rounded-full px-3 py-1 text-caption-sm {{ $room->occupied ? 'bg-secondary-fixed text-secondary' : 'bg-success-container text-success' }}">{{ $room->status_kamar === 'perbaikan' ? 'Perbaikan' : ($room->occupied ? ($room->occupied >= ($type?->kapasitas ?? 0) ? 'Terisi / Penuh' : 'Terisi sebagian') : 'Tersedia / Kosong') }}</span></td><td class="p-4"><a href="{{ route('kamar.show', $room) }}" data-room-detail aria-haspopup="dialog" class="inline-flex text-secondary" aria-label="Detail kamar {{ $room->nomor_kamar }}">@include('partials.detail-icon')</a></td></tr>
        @empty<tr><td colspan="7" class="p-8 text-center text-on-surface-variant">Belum ada kamar di gedung ini.</td></tr>@endforelse
    </tbody></table></div><div class="p-6">{{ $rooms->links() }}</div></section>
</div>
@include('partials.room-detail-dialog')
@endsection
