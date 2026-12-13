<section class="rounded-2xl bg-surface-container-lowest border border-outline-variant/10 shadow-sm overflow-hidden" aria-labelledby="placement-history-title">
    <header class="flex flex-wrap items-center justify-between gap-3 p-space-lg">
        <div><h2 id="placement-history-title" class="font-headline-sm text-headline-sm text-primary">Riwayat Penempatan Kamar</h2><p class="text-caption-sm text-on-surface-variant mt-2">Perkembangan pendaftaran hingga penempatan dan riwayat hunian Anda.</p></div>
        <span class="rounded-lg bg-surface-container-low text-secondary text-caption-sm px-3 py-2">{{ $riwayatHunian->count() }} catatan hunian</span>
    </header>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-space-lg pb-space-lg">
        <div class="flex flex-col sm:flex-row gap-3"><select id="placement-period-filter" aria-label="Filter tahun akademik" class="h-11 rounded-xl bg-surface-container-low px-3 text-label-md"><option value="semua">Semua Tahun Akademik</option>@foreach ($tahunList as $tahun)<option value="{{ $tahun }}">{{ $tahun }}</option>@endforeach</select><select id="placement-status-filter" aria-label="Filter status hunian" class="h-11 rounded-xl bg-surface-container-low px-3 text-label-md"><option value="semua">Semua Status</option>@foreach ($statuses as $value => $status)<option value="{{ $value }}">{{ $status['label'] }}</option>@endforeach</select></div>
        <button id="placement-reset-filter" type="button" class="text-secondary text-caption-sm self-start sm:self-center cursor-pointer">Reset filter</button>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-left">
        <thead class="bg-surface-container-low text-on-surface-variant text-caption-sm uppercase"><tr>@foreach (['Tanggal Pendaftaran', 'Gedung / Kamar', 'Periode', 'Masa Hunian', 'Status', 'Admin', 'Aksi'] as $heading)<th scope="col" class="p-4">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody class="divide-y divide-surface-container">
        @foreach ($riwayatHunian as $item)
            @php
                $status = $statuses[$item['status']];
                $rowDueDate = $item['rencana_keluar_date'] ?? null;
                $rowCheckoutDue = ! $item['is_registration'] && $item['status'] === 'aktif' && $item['tanggal_keluar'] === null && $rowDueDate !== null && $rowDueDate <= ($today ?? today('Asia/Jakarta')->toDateString());
                $rowCheckoutOverdue = $rowCheckoutDue && $rowDueDate < ($today ?? today('Asia/Jakarta')->toDateString());
            @endphp
            <tr data-placement-row @if($item['id_penempatan']) data-placement-id="{{ $item['id_penempatan'] }}" @endif data-period="{{ $item['tahun_akademik'] }}" data-status="{{ $item['status'] }}" class="{{ $rowCheckoutOverdue ? 'bg-error-container/40' : ($rowCheckoutDue ? 'bg-amber-50' : ($item['status'] === 'aktif' ? 'bg-success-container/30' : '')) }}">
                <td class="p-4 whitespace-nowrap">{{ $item['tanggal_daftar'] ? \Illuminate\Support\Carbon::parse($item['tanggal_daftar'])->format('d M Y') : '—' }}</td>
                <td class="p-4"><p class="font-semibold text-primary">{{ $item['nama_gedung'] }}</p><p class="text-caption-sm text-on-surface-variant mt-1">@if($item['nomor_kamar'])Kamar {{ $item['nomor_kamar'] }} · Lantai {{ $item['lantai'] }}@else{{ $item['nama_tipe'] ?: 'Kamar belum ditetapkan' }}@endif</p></td>
                <td class="p-4"><p class="font-medium">{{ $item['nama_periode'] }}</p><p class="text-caption-sm text-on-surface-variant mt-1">{{ $item['tahun_akademik'] }}</p></td>
                <td class="p-4 whitespace-nowrap"><p>{{ $tanggal($item['tanggal_masuk']) }}</p><p class="text-caption-sm {{ $rowCheckoutDue ? ($rowCheckoutOverdue ? 'text-error font-semibold' : 'text-amber-800 font-semibold') : 'text-on-surface-variant' }} mt-1">s.d. {{ $item['tanggal_keluar'] ? $tanggal($item['tanggal_keluar']) : ($item['rencana_keluar'] ?: 'Belum ditentukan') }}</p></td>
                <td class="p-4"><span class="inline-flex rounded-full px-3 py-1 text-caption-sm font-semibold whitespace-nowrap {{ $rowCheckoutOverdue ? 'bg-error-container text-error' : ($rowCheckoutDue ? 'bg-amber-100 text-amber-900' : $status['warna']) }}">{{ $rowCheckoutDue ? 'Harus Check-out' : $status['label'] }}</span></td>
                <td class="p-4 text-caption-sm">{{ $item['admin'] }}</td>
                <td class="p-4">@if($rowCheckoutDue)<a href="{{ route('checkout.index') }}" class="inline-flex rounded-xl px-3 py-2 text-caption-sm font-semibold whitespace-nowrap {{ $rowCheckoutOverdue ? 'bg-error text-on-error' : 'bg-amber-700 text-white' }}">{{ ($item['has_pending_checkout'] ?? false) ? 'Pantau Check-out' : 'Ajukan Check-out' }}</a>@elseif(!$item['is_registration'] && $item['status'] === 'selesai' && $item['tanggal_keluar'])<button type="button" data-placement-detail="{{ route('penempatan.show', $item['id_penempatan']) }}" aria-label="Lihat detail riwayat penempatan" title="Lihat detail" aria-haspopup="dialog" aria-controls="placement-detail-dialog" class="inline-flex h-10 w-10 items-center justify-center rounded-full text-secondary hover:bg-surface-container-low cursor-pointer">@include('partials.detail-icon')</button>@elseif($item['is_registration'] && $item['status'] === 'perlu_perbaikan')<a href="{{ route('pendaftaran.documents.edit', $item['id_pendaftaran']) }}" class="inline-flex rounded-xl bg-surface-container-low text-secondary px-3 py-2 text-caption-sm font-semibold">Perbaiki Dokumen</a>@elseif($item['is_registration'] && $item['status'] === 'menunggu_pembayaran')<a href="{{ route('pembayaran.index') }}" class="inline-flex rounded-xl bg-secondary text-on-secondary px-3 py-2 text-caption-sm font-semibold">Pembayaran</a>@else<span class="text-outline">—</span>@endif</td>
            </tr>
        @endforeach
        <tr id="placement-history-empty" hidden><td colspan="7" class="p-10 text-center text-on-surface-variant">Belum ada riwayat hunian yang sesuai filter.</td></tr>
        </tbody>
    </table></div>
    <footer class="border-t border-surface-container p-4"><p id="placement-history-count" role="status" aria-live="polite" class="text-caption-sm text-on-surface-variant">Menampilkan {{ $riwayatHunian->count() }} catatan hunian</p></footer>
</section>
