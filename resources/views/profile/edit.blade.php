@extends('layouts.app')
@section('title', 'Pengaturan Profil - Andalas Residence')
@section('content')
@php $input = 'w-full rounded-xl bg-surface-container-low p-3 outline-none focus:ring-2 focus:ring-secondary'; @endphp
<div class="max-w-4xl mx-auto space-y-space-lg">
    <div><p class="text-secondary text-caption-sm uppercase font-semibold">Akun Saya</p><h1 class="font-headline-lg text-primary mt-2">Pengaturan Profil</h1><p class="text-on-surface-variant mt-2">Perbarui informasi pribadi dan kontak Anda.</p></div>
    <form method="POST" action="{{ route('profile.update') }}" data-loading-form class="bg-surface-container-lowest p-space-lg md:p-space-xl rounded-2xl shadow-sm space-y-space-lg">
        @csrf @method('PUT')
        <div class="rounded-xl bg-surface-container-low p-4"><span class="text-on-surface-variant">Role: </span><strong>{{ $user->role?->nama_role }}</strong>@if ($user->client)<p class="text-caption-sm text-on-surface-variant mt-1">Kategori: {{ $user->client->jenisClient?->jenis }}</p>@endif</div>
        <div class="grid sm:grid-cols-2 gap-space-md">
            <div><label for="profile-name" class="block mb-2 font-label-md">Nama Lengkap</label><input id="profile-name" name="nama_lengkap" value="{{ old('nama_lengkap', $user->nama_lengkap) }}" required maxlength="150" autocomplete="name" class="{{ $input }}"></div>
            <div><label for="profile-username" class="block mb-2 font-label-md">Username</label><input id="profile-username" name="username" value="{{ old('username', $user->username) }}" required maxlength="50" pattern="[a-zA-Z0-9_-]+" autocomplete="username" class="{{ $input }}"></div>
            <div><label for="profile-email" class="block mb-2 font-label-md">Email</label><input id="profile-email" name="email" type="email" value="{{ old('email', $user->email) }}" required maxlength="150" autocomplete="email" class="{{ $input }}"></div>
            <div><label for="profile-phone" class="block mb-2 font-label-md">Nomor WhatsApp / Telepon</label><input id="profile-phone" name="no_hp" type="tel" value="{{ old('no_hp', $user->no_hp) }}" data-digits inputmode="numeric" pattern="[0-9]{11,13}" minlength="11" maxlength="13" title="Gunakan 11–13 digit angka (0–9)." autocomplete="tel" class="{{ $input }}"><p class="text-caption-sm text-on-surface-variant mt-1">11–13 digit angka, contoh 081234567890.</p></div>
            @if ($user->hasRole('Client') && $user->client)
                <div><label for="profile-identity" class="block mb-2 font-label-md">NIM / Nomor Identitas</label><input id="profile-identity" name="nomor_identitas" value="{{ old('nomor_identitas', $user->client->nomor_identitas) }}" data-digits inputmode="numeric" pattern="[0-9]{1,16}" maxlength="16" class="{{ $input }}"></div>
                <div><label for="profile-gender" class="block mb-2 font-label-md">Jenis Kelamin</label><select id="profile-gender" name="jenis_kelamin" class="{{ $input }}"><option value="">Pilih jenis kelamin</option>@foreach (['laki-laki' => 'Laki-laki', 'perempuan' => 'Perempuan'] as $value => $label)<option value="{{ $value }}" @selected(old('jenis_kelamin', $user->client->jenis_kelamin) === $value)>{{ $label }}</option>@endforeach</select></div>
                <div><label for="profile-job" class="block mb-2 font-label-md">Pekerjaan</label><input id="profile-job" name="pekerjaan" maxlength="100" value="{{ old('pekerjaan', $user->client->pekerjaan) }}" class="{{ $input }}"></div>
                <div class="sm:col-span-2"><label for="profile-address" class="block mb-2 font-label-md">Alamat Asal</label><textarea id="profile-address" name="alamat_asal" maxlength="2000" rows="3" class="{{ $input }}">{{ old('alamat_asal', $user->client->alamat_asal) }}</textarea></div>
            @endif
        </div>
        <section class="border-t border-outline-variant/30 pt-space-lg"><h2 class="font-headline-sm text-primary">Ubah Kata Sandi</h2><p class="text-caption-sm text-on-surface-variant mt-1 mb-4">Isi bagian ini jika ingin mengganti kata sandi.</p><div class="grid sm:grid-cols-2 gap-space-md">
            <div class="sm:col-span-2"><label for="current-password" class="block mb-2">Kata Sandi Saat Ini</label><input id="current-password" type="password" name="current_password" autocomplete="current-password" class="{{ $input }}"></div>
            <div><label for="new-password" class="block mb-2">Kata Sandi Baru</label><input id="new-password" type="password" name="password" minlength="8" autocomplete="new-password" class="{{ $input }}"></div>
            <div><label for="confirm-password" class="block mb-2">Konfirmasi Kata Sandi Baru</label><input id="confirm-password" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" class="{{ $input }}"></div>
        </div></section>
        <div class="flex justify-end"><button type="submit" class="rounded-xl bg-secondary text-on-secondary px-6 py-3 font-label-md cursor-pointer disabled:opacity-50">Simpan Perubahan</button></div>
    </form>
</div>
@endsection
