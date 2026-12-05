<div class="overflow-x-auto">
    <table class="w-full text-left">
        <thead class="bg-surface-container-low text-on-surface-variant font-caption-sm-medium text-caption-sm uppercase"><tr>@foreach (['Nama Periode', 'Tahun Akademik', 'Tanggal Buka', 'Tanggal Tutup', 'Pendaftar', 'Akses', 'Aksi'] as $heading)<th scope="col" class="p-space-md">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody class="divide-y divide-surface-container">
        @forelse ($periodes as $periode)
            @php
                $labelAkses = $periode->status !== 'dibuka' ? 'Ditutup' : (today()->lt($periode->tanggal_buka) ? 'Terjadwal' : (today()->gt($periode->tanggal_tutup) ? 'Berakhir' : 'Dibuka'));
                $warnaAkses = $labelAkses === 'Dibuka' ? 'bg-secondary text-on-secondary' : 'bg-surface-container text-on-surface-variant';
                $record = $periode->only(['nama_periode', 'tahun_akademik', 'status']);
                $record['tanggal_buka'] = $periode->tanggal_buka->toDateString();
                $record['tanggal_tutup'] = $periode->tanggal_tutup->toDateString();
                $record['kategori_client'] = $periode->kategori_client ?? \App\Models\JenisClient::PERIOD_REQUIRED_CATEGORIES;
                $bolehHapus = $periode->status === 'ditutup' && $periode->pendaftaran_hunians_count === 0;
            @endphp
            <tr class="hover:bg-surface-container-low/60">
                <td class="p-space-md"><p class="font-label-md text-primary">{{ $periode->nama_periode }}</p><p class="text-caption-sm text-on-surface-variant mt-1">{{ collect($record['kategori_client'])->map(fn ($category) => \App\Models\JenisClient::CATEGORIES[$category] ?? $category)->join(', ') }}</p></td>
                <td class="p-space-md whitespace-nowrap">{{ $periode->tahun_akademik }}</td>
                <td class="p-space-md whitespace-nowrap">{{ $periode->tanggal_buka->format('d/m/Y') }}</td>
                <td class="p-space-md whitespace-nowrap">{{ $periode->tanggal_tutup->format('d/m/Y') }}</td>
                <td class="p-space-md font-label-md text-secondary">{{ number_format($periode->pendaftaran_hunians_count, 0, ',', '.') }}</td>
                <td class="p-space-md"><span class="inline-flex px-3 py-1 rounded-full whitespace-nowrap text-caption-sm {{ $warnaAkses }}">{{ $labelAkses }}</span></td>
                <td class="p-space-md">
                    <div class="flex items-center gap-2">
                        <button type="button" data-edit-record data-record="{{ json_encode($record) }}" data-url="{{ route('periode.update', $periode) }}" aria-label="Detail dan edit periode {{ $periode->nama_periode }}" title="Detail dan edit periode" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-[#4B4FB8] hover:bg-[#4B4FB8]/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4B4FB8] cursor-pointer">@include('partials.detail-icon')</button>
                        <button type="button" data-delete-record data-url="{{ route('periode.destroy', $periode) }}" data-message="Hapus periode {{ $periode->nama_periode }}?" @disabled(! $bolehHapus) aria-label="Hapus periode {{ $periode->nama_periode }}" title="{{ $bolehHapus ? 'Hapus periode' : 'Hanya periode ditutup tanpa pendaftar yang dapat dihapus' }}" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-error hover:bg-error/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-error cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"><span class="material-symbols-outlined text-[22px]" aria-hidden="true">delete</span></button>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-space-xl text-center text-on-surface-variant"><span class="material-symbols-outlined block text-[36px] mb-2">search_off</span>Tidak ada periode yang ditemukan.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="p-space-lg bg-surface-container-low/50"><p class="text-caption-sm text-on-surface-variant mb-3">Menampilkan {{ $periodes->firstItem() ?? 0 }}–{{ $periodes->lastItem() ?? 0 }} dari {{ $periodes->total() }} periode</p>{{ $periodes->links() }}</div>
