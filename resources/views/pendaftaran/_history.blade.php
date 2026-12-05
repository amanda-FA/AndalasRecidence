    @isset($riwayatPendaftaran)
    <section class="mt-space-xl bg-surface-container-lowest rounded-2xl shadow-sm" aria-labelledby="registration-history-title">
        <h2 id="registration-history-title" class="p-space-lg font-headline-sm text-primary">Riwayat Pendaftaran</h2>
        <div class="overflow-x-auto"><table class="w-full text-left"><thead class="bg-surface-container-low text-caption-sm text-on-surface-variant"><tr><th class="p-4">Tanggal Pendaftaran</th><th class="p-4">Periode</th><th class="p-4">Gedung / Tipe Kamar</th><th class="p-4">Status</th></tr></thead><tbody>
        @forelse ($riwayatPendaftaran as $record)
            <tr class="border-b border-surface-container"><td class="p-4 whitespace-nowrap">{{ $record->tanggal_daftar->format('d/m/Y H:i') }} WIB</td><td class="p-4">{{ $record->periode?->nama_periode ?? 'Tanpa periode' }}@if ($record->periode)<p class="text-caption-sm text-on-surface-variant">{{ $record->periode->tahun_akademik }}</p>@endif</td><td class="p-4">{{ $record->gedung ? $record->gedung->nama_gedung.' / '.$record->tipeKamar?->label : 'Ditempatkan Admin Layanan' }}</td><td class="p-4">@include('verifikasi-pendaftaran._status', ['status' => $record->status_pendaftaran]) @if($record->status_pendaftaran === 'perlu_perbaikan')<a href="{{ route('pendaftaran.documents.edit', $record) }}" class="block text-secondary mt-2 text-caption-sm font-semibold">Perbaiki Dokumen</a>@endif</td></tr>
        @empty
            <tr><td colspan="4" class="p-space-lg text-center text-on-surface-variant">Belum ada riwayat pendaftaran.</td></tr>
        @endforelse
        </tbody></table></div><div class="p-space-lg">{{ $riwayatPendaftaran->links() }}</div>
    </section>
    @endisset