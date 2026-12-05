@extends('layouts.app')
@section('title', 'Detail Kamar '.$kamar->nomor_kamar)
@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <a href="{{ route('gedung.show', $kamar->gedung) }}" class="inline-flex items-center gap-2 text-secondary"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Kembali ke detail gedung</a>
    <div class="bg-white rounded-2xl p-6 md:p-8 shadow-sm">@include('kamar._detail')</div>
</div>
@endsection
