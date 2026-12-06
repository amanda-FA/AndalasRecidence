<div class="space-y-6">
    <section class="rounded-2xl bg-surface-container-low p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div><h3 class="font-title-md text-primary">{{ $placement->kamar?->gedung?->nama_gedung ?? 'Gedung belum tercatat' }}</h3><p class="mt-2 text-on-surface-variant">Kamar {{ $placement->kamar?->nomor_kamar ?? '-' }}@if ($placement->nomor_bed) / Bed {{ chr(64 + $placement->nomor_bed) }}@endif</p></div>
            <span class="rounded-full bg-success-container text-success px-3 py-1.5 text-caption-sm font-semibold">Sudah Check-out</span>
        </div>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-5 mt-5">
            @foreach ([
                'Nama Penghuni' => $registration->client->pengguna->nama_lengkap,
                'NIM / Nomor Identitas' => $registration->client->nomor_identitas,
                'Kategori Client' => $registration->client->jenisClient?->jenis,
                'Periode' => $registration->periode?->nama_periode ?? 'Tanpa periode',
                'Tipe Kamar' => $placement->kamar?->getRelation('tipeKamar')?->label,
                'Tanggal Masuk' => $placement->tanggal_masuk?->format('d M Y'),
                'Tanggal Check-out' => $placement->tanggal_keluar?->format('d M Y'),
                'Ditempatkan Oleh' => $placement->admin?->nama_lengkap,
                'Diverifikasi Oleh' => $checkout?->fasilitator?->nama_lengkap,
                'Alasan Check-out' => $checkout?->alasan,
            ] as $label => $value)
                <div><dt class="text-caption-sm text-on-surface-variant">{{ $label }}</dt><dd class="font-medium text-primary mt-1 break-words">{{ $value ?: '-' }}</dd></div>
            @endforeach
        </dl>
    </section>
    <section aria-labelledby="placement-documents-title">
        <h3 id="placement-documents-title" class="font-title-md text-primary">Dokumen Hunian</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
            @forelse ($documents as $document)
                <article class="rounded-xl border border-outline-variant/20 p-5">
                    <h4 class="font-semibold text-primary">{{ $document['title'] }}</h4>
                    <p class="text-caption-sm text-on-surface-variant mt-2 break-words">{{ $document['letter']->nomor_surat }}</p>
                    <p class="text-caption-sm text-on-surface-variant mt-1">Terbit {{ $document['letter']->tanggal_terbit->format('d M Y') }}</p>
                    <div class="flex flex-wrap gap-2 mt-4">@include('partials.document-actions', ['documentUrl' => $document['url'], 'documentMime' => 'application/pdf', 'documentTitle' => $document['title'], 'letterPreview' => true])</div>
                </article>
            @empty
                <p class="sm:col-span-2 rounded-xl border border-outline-variant/20 p-5 text-on-surface-variant">Belum ada surat yang tersedia untuk penempatan ini.</p>
            @endforelse
        </div>
    </section>
</div>
