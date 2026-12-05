@extends('layouts.app')
@section('title', 'Detail Pekerjaan Teknisi')
@section('content')
@php
    $workStages = collect($report['stages'] ?? [])->slice(2)->values();
    $selectedStage = $workStages->last(fn ($stage) => $stage['done']) ?? $workStages->first();
    $initialPhoto = $report['stages'][0]['photos'][0]['src'] ?? $report['foto'] ?? null;
    $canContinue = in_array($report['status_perbaikan'], ['ditugaskan', 'dalam_pengerjaan', 'diproses', 'tertunda']);
    $stageTime = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB' : 'Waktu belum tercatat';
@endphp
<div class="w-full max-w-[1440px] mx-auto space-y-6" data-technician-detail>
    <a href="{{ route('teknisi.kerusakan.index') }}" class="inline-flex items-center gap-2 text-secondary font-semibold"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Kembali ke daftar pekerjaan</a>
    <header class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-caption-sm font-semibold text-secondary">{{ $report['nomor_tiket'] }}</p><h1 class="font-headline-md text-headline-md text-primary mt-2">Detail Pelaporan Kerusakan</h1></div><span class="rounded-full px-4 py-2 text-caption-sm font-semibold {{ $report['status_badge']['class'] }}">{{ $report['status_badge']['label'] }}</span></header>
    @if ($errors->any())<div role="alert" class="rounded-xl bg-error-container text-on-error-container p-4">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section class="rounded-2xl bg-white p-6 sm:p-8 border border-outline-variant/10 shadow-sm" aria-labelledby="technician-report-title">
        <div class="flex flex-wrap items-center justify-between gap-4"><h2 id="technician-report-title" class="font-headline-sm text-headline-sm text-primary">Informasi Pelaporan</h2><button type="button" data-document-preview data-url="{{ $initialPhoto }}" data-mime="image/jpeg" data-title="Foto Kondisi Awal Kerusakan" @disabled(!$initialPhoto) class="inline-flex items-center gap-2 rounded-xl bg-surface-container-low text-secondary px-4 py-3 text-caption-sm font-semibold cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"><span class="material-symbols-outlined text-[18px]" aria-hidden="true">visibility</span>Preview Foto Laporan</button></div>
        <dl class="grid sm:grid-cols-2 xl:grid-cols-3 gap-6 mt-6">@foreach (['Pelapor' => $report['pelapor_nama'], 'Kontak Pelapor' => $report['pelapor_telepon'] ?? '-', 'Waktu Pelaporan' => $report['tanggal_lapor'].' '.($report['waktu_pelaporan'] ?? ''), 'Fasilitas' => $report['fasilitas_nama'], 'Lokasi' => $report['lokasi_lengkap'] ?? $report['gedung_nama'], 'Teknisi Penanggung Jawab' => $report['teknisi_nama'] ?? $teknisi->nama_lengkap] as $label => $value)<div><dt class="text-caption-sm text-on-surface-variant">{{ $label }}</dt><dd class="mt-2 text-label-md font-medium text-primary">{{ $value ?: '-' }}</dd></div>@endforeach</dl>
        <div class="mt-6 pt-5 border-t border-surface-container"><h3 class="font-semibold text-primary">Deskripsi Laporan</h3><p class="mt-3 text-body-md leading-6 whitespace-pre-line text-on-surface-variant">{{ $report['deskripsi'] }}</p></div>
    </section>
    <section class="rounded-2xl bg-white p-6 sm:p-8 border border-outline-variant/10 shadow-sm" aria-labelledby="technician-workflow-title">
        <h2 id="technician-workflow-title" class="font-headline-sm text-headline-sm text-primary">Pelacakan Alur Kerja</h2><p class="text-body-md text-on-surface-variant mt-2">Pilih tahap yang telah terlaksana untuk melihat waktu, catatan, dan dokumentasi pekerjaan.</p>
        <ol class="repair-progress mt-6" aria-label="Tahap pekerjaan teknisi">
            @foreach ($workStages as $stage)
                <li class="repair-progress-item {{ $stage['done'] ? 'is-done' : '' }} {{ $stage['key'] === ($selectedStage['key'] ?? null) ? 'is-selected' : '' }}"><button type="button" data-technician-stage="{{ $stage['key'] }}" aria-pressed="{{ $stage['key'] === ($selectedStage['key'] ?? null) ? 'true' : 'false' }}" aria-controls="technician-stage-detail" @disabled(!$stage['done']) class="repair-progress-button"><span class="repair-progress-dot"><span class="material-symbols-outlined" aria-hidden="true">{{ $stage['done'] ? 'check' : 'schedule' }}</span></span><span class="block font-semibold text-title-md text-primary">{{ $stage['title'] }}</span><span class="block mt-2 text-caption-sm text-on-surface-variant">{{ $stage['done'] ? $stageTime($stage['time']) : 'Belum terlaksana' }}</span></button></li>
            @endforeach
        </ol>
        <section id="technician-stage-detail" class="mt-6 rounded-2xl bg-surface-container-low/60 p-5 sm:p-6" aria-live="polite"><div class="flex flex-wrap items-center justify-between gap-3"><h3 data-technician-stage-title class="text-title-md font-semibold text-primary">{{ $selectedStage['title'] ?? 'Riwayat Pekerjaan' }}</h3><p data-technician-stage-time class="text-caption-sm text-secondary">{{ $stageTime($selectedStage['time'] ?? null) }}</p></div><p data-technician-stage-note class="text-body-md text-on-surface-variant mt-3 whitespace-pre-line">{{ $selectedStage['note'] ?? '' }}</p><div data-technician-stage-photos class="grid sm:grid-cols-2 gap-4 mt-5">@foreach ($selectedStage['photos'] ?? [] as $photo)<button type="button" data-document-preview data-url="{{ $photo['src'] }}" data-mime="image/jpeg" data-title="{{ $photo['title'] }}" class="cursor-zoom-in"><img src="{{ $photo['src'] }}" alt="{{ $photo['title'] }}" class="rounded-xl w-full h-60 object-cover"></button>@endforeach</div></section>
        <div id="work-actions" class="mt-6 pt-6 border-t border-surface-container flex flex-wrap items-center justify-between gap-4"><p class="text-body-md text-on-surface-variant">{{ $canContinue ? 'Lengkapi foto dan catatan untuk melanjutkan ke tahap berikutnya.' : ($report['status_perbaikan'] === 'selesai' ? 'Pekerjaan telah selesai diperbaiki.' : 'Pekerjaan ini tidak dapat dilanjutkan.') }}</p>@if ($canContinue)<button type="button" data-start-repair="work-{{ $report['id_laporan'] }}" class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-secondary text-on-secondary font-semibold cursor-pointer">Lanjutkan Pekerjaan<span class="material-symbols-outlined text-[20px]" aria-hidden="true">arrow_forward</span></button>@endif</div>
    </section>
    @include('teknisi.kerusakan._work-modal')
    <script type="application/json" data-technician-report>@json($report)</script>
</div>
@endsection
