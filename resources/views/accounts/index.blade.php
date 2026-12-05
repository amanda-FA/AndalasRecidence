@extends('layouts.app')
@section('title', 'Manajemen Akun - Andalas Residence')
@section('content')
@php $input = 'w-full rounded-xl bg-surface-container-low p-3 outline-none focus:ring-2 focus:ring-secondary'; @endphp
<div data-management data-index-url="{{ route('accounts.index') }}" class="space-y-space-lg">
    <p data-save-feedback role="status" hidden class="rounded-xl bg-success-container text-success px-5 py-4"></p>
    <section class="bg-surface-container-lowest rounded-2xl p-space-lg lg:p-space-xl shadow-sm">
        <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-space-lg">
            <div>
                <div class="flex items-center gap-space-xs text-secondary mb-space-sm">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">manage_accounts</span>
                    <span class="font-caption-sm-medium text-caption-sm-medium uppercase tracking-wider">Portal Admin Layanan</span>
                </div>
                <h1 class="font-headline-lg text-headline-lg text-on-surface">Manajemen Akun</h1>
                <p class="mt-space-sm text-on-surface-variant max-w-2xl">Kelola akun Teknisi, General Officer (GO), dan Fasilitator.</p>
            </div>
            <button type="button" data-add-record class="flex items-center justify-center gap-space-xs px-space-lg py-3 bg-secondary text-on-secondary rounded-xl font-label-md text-label-md shadow-sm hover:bg-secondary/90 whitespace-nowrap cursor-pointer">
                <span class="material-symbols-outlined text-[20px]" aria-hidden="true">person_add</span>
                Tambah Akun
            </button>
        </div>
    </section>
    <section class="bg-surface-container-lowest rounded-2xl shadow-sm">
        <form data-table-filter action="{{ route('accounts.index') }}" method="GET" class="p-space-lg flex flex-wrap gap-3">
            <div class="flex-1 min-w-56"><label for="account-search" class="sr-only">Cari akun karyawan</label><input id="account-search" type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Cari nama, email, username, atau telepon..." class="{{ $input }}"></div>
            <div><label for="account-role" class="sr-only">Filter role</label><select id="account-role" name="role" class="{{ $input }}"><option value="">Semua Role</option>@foreach ($roles as $role)<option value="{{ $role->nama_role }}" @selected(request('role') === $role->nama_role)>{{ $role->nama_role }}</option>@endforeach</select></div>
            <button type="submit" class="rounded-xl bg-secondary text-on-secondary px-5 py-3 cursor-pointer">Cari</button><button type="button" data-reset-filter class="rounded-xl bg-surface-container px-4 py-3 cursor-pointer">Reset</button>
        </form>
        <p data-table-loading role="status" hidden class="px-space-lg pb-3 text-secondary">Memuat akun…</p>
        <p data-table-error role="alert" hidden class="px-space-lg pb-3 text-error"></p>
        <div data-table-results>@include('accounts._table')</div>
    </section>
    <dialog data-editor class="app-dialog management-dialog rounded-2xl bg-white text-on-surface shadow-2xl" aria-labelledby="account-dialog-title" aria-describedby="account-dialog-description">
        <form data-editor-form data-store-url="{{ route('accounts.store') }}" method="POST" action="{{ route('accounts.store') }}" class="flex flex-col max-h-[90dvh]">
            @csrf
            <header class="flex items-start justify-between gap-4 p-space-lg border-b border-surface-container shrink-0">
                <div><p class="text-[11px] uppercase tracking-widest font-medium text-secondary mb-2">Manajemen Akun</p><h2 id="account-dialog-title" data-editor-title data-create-title="Tambah Akun Karyawan" data-edit-title="Edit Akun Karyawan" class="font-headline-sm text-headline-sm text-primary">Tambah Akun Karyawan</h2><p id="account-dialog-description" class="text-caption-sm text-on-surface-variant mt-1.5">Lengkapi informasi karyawan dan tentukan hak akses akunnya.</p></div>
                <button type="button" data-close-editor aria-label="Tutup formulir" class="w-9 h-9 rounded-xl bg-surface-container-low text-on-surface-variant shrink-0 flex items-center justify-center cursor-pointer"><span class="material-symbols-outlined text-[20px]" aria-hidden="true">close</span></button>
            </header>
            <div class="management-dialog-body p-space-lg sm:p-space-xl overflow-y-auto min-h-0 flex flex-col gap-5">
            <div data-form-errors role="alert" hidden class="rounded-xl p-4 bg-error-container text-on-error-container whitespace-pre-line"></div>
            <div class="grid sm:grid-cols-2 gap-space-md">
                <div><label for="employee-name" class="block mb-2">Nama Karyawan</label><input id="employee-name" name="nama_lengkap" required maxlength="150" class="{{ $input }}"></div>
                <div><label for="employee-username" class="block mb-2">Username</label><input id="employee-username" name="username" required maxlength="50" pattern="[a-zA-Z0-9_-]+" autocomplete="off" class="{{ $input }}"></div>
                <div><label for="employee-email" class="block mb-2">Email</label><input id="employee-email" name="email" type="email" required maxlength="150" class="{{ $input }}"></div>
                <div><label for="employee-phone" class="block mb-2">Nomor Telepon</label><input id="employee-phone" name="no_hp" type="tel" data-digits inputmode="numeric" pattern="[0-9]{11,13}" minlength="11" maxlength="13" title="Gunakan 11–13 digit angka." class="{{ $input }}"></div>
                <div><label for="employee-role" class="block mb-2">Role</label><select id="employee-role" name="id_role" required class="{{ $input }}"><option value="">Pilih role</option>@foreach ($roles as $role)<option value="{{ $role->id_role }}">{{ $role->nama_role }}</option>@endforeach</select></div>
                <div><label for="employee-active" class="block mb-2">Status Akun</label><select id="employee-active" name="status_aktif" required class="{{ $input }}"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
                <div><label for="employee-password" class="block mb-2">Kata Sandi</label><input id="employee-password" name="password" type="password" minlength="8" data-required-on-create autocomplete="new-password" class="{{ $input }}"><p class="text-caption-sm text-on-surface-variant mt-1">Minimal 8 karakter. Saat edit, kosongkan jika tidak diganti.</p></div>
                <div><label for="employee-password-confirm" class="block mb-2">Konfirmasi Kata Sandi</label><input id="employee-password-confirm" name="password_confirmation" type="password" minlength="8" data-required-on-create autocomplete="new-password" class="{{ $input }}"></div>
            </div>
            </div>
            <footer class="flex justify-end gap-3 p-space-lg border-t border-surface-container bg-white shrink-0"><button type="button" data-close-editor class="rounded-xl bg-surface-container-low text-on-surface-variant px-4 py-2.5 text-label-md cursor-pointer">Batal</button><button type="submit" class="rounded-xl bg-secondary text-on-secondary px-5 py-2.5 text-label-md font-semibold hover:bg-on-secondary-fixed-variant cursor-pointer disabled:opacity-50">Simpan Akun</button></footer>
        </form>
    </dialog>
</div>
@endsection
