@extends('layouts.app')
@section('title', 'Perbaikan Dokumen Pendaftaran')
@section('content')
<div class="max-w-5xl mx-auto space-y-6"><a href="{{ route('penempatan.index') }}" class="text-secondary">Kembali ke Riwayat Pendaftaran</a><h1 class="font-headline-md text-headline-md text-primary">Perbaikan Dokumen Pendaftaran</h1><div class="bg-surface-container-low rounded-xl p-5"><h2 class="font-semibold">Alasan Perlu Perbaikan</h2><p class="whitespace-pre-line mt-2">{{ $registration->catatan_verifikasi }}</p></div>
<form action="{{ route('pendaftaran.documents.update', $registration) }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-2xl p-6 space-y-5" data-loading-form>@csrf @method('PUT')
    <p class="text-on-surface-variant">Unggah dokumen yang perlu diperbaiki. Dokumen lainnya tetap tersimpan.</p>
    @foreach ($types as $type)
    @php $document = $registration->berkasPendaftarans->where('id_jenis_berkas', $type->id_jenis_berkas)->sortByDesc('id_berkas')->first(); @endphp
    <div class="rounded-xl bg-surface-container-low p-4"><label for="fix-document-{{ $type->id_jenis_berkas }}" class="font-semibold block mb-3">{{ $type->nama_berkas }}</label>@if($document)<button type="button" data-document-preview data-url="{{ route('pendaftaran.document', [$registration, $document]) }}" data-mime="{{ pathinfo($document->path_file, PATHINFO_EXTENSION) }}" data-title="{{ $type->nama_berkas }}" class="block text-secondary mb-3">Preview dokumen tersimpan</button>@endif<input id="fix-document-{{ $type->id_jenis_berkas }}" type="file" name="berkas[{{ $type->id_jenis_berkas }}]" accept=".pdf,.jpg,.jpeg,.png" data-registration-document class="w-full"><p class="text-caption-sm text-on-surface-variant mt-2">PDF, JPG, JPEG, PNG. Maksimal 10 MB.</p></div>
    @endforeach
    <div class="flex justify-end"><button type="submit" class="rounded-xl bg-secondary text-on-secondary px-5 py-3">Kirim Perbaikan Dokumen</button></div>
</form></div>
@endsection
