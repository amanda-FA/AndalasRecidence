@extends('layouts.app')
@section('title', 'Detail Verifikasi Pendaftaran - Andalas Residence')
@section('content')
<div class="space-y-6">
    <a href="{{ route('verifikasi-pendaftaran.index') }}" class="inline-flex items-center gap-2 text-secondary font-semibold"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Kembali ke daftar verifikasi</a>
    <h1 class="font-headline-md text-primary">Detail Verifikasi Pendaftaran</h1>
    @include('verifikasi-pendaftaran._detail')
</div>
@endsection
