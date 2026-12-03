@extends('layouts.app')

@section('title', 'Profil General Officer - Andalas Residence')

@section('navbar-left')
    <div class="flex items-center gap-space-sm text-on-surface">
        <span class="material-symbols-outlined text-secondary text-[22px]">person</span>
        <span class="font-title-md text-title-md">Profil Saya</span>
    </div>
@endsection

@section('content')
<div class="w-full max-w-[1100px] mx-auto flex flex-col gap-space-lg">

    {{-- Header --}}
    <div class="flex flex-col gap-1">
        <h1 class="font-headline-md text-headline-md lg:text-[28px] text-primary font-bold">Profil Saya</h1>
        <p class="font-body-md text-body-md text-on-surface-variant">Kelola informasi kontak operasional dan keamanan akun General Officer Anda.</p>
    </div>

    {{-- Identity Card --}}
    <div class="rounded-2xl bg-gradient-to-br from-primary-container via-[#18265e] to-secondary text-on-primary p-space-xl shadow-brand-card flex items-center gap-space-lg flex-wrap">
        <div class="w-18 h-18 rounded-full bg-white/15 border border-white/25 flex items-center justify-center shrink-0">
            <span class="font-headline-lg text-[28px] text-on-primary">{{ strtoupper(substr(auth()->user()->nama_lengkap ?? 'G', 0, 1)) }}</span>
        </div>
        <div class="flex-1 min-w-[200px]">
            <h2 class="font-headline-sm text-[22px] text-on-primary font-bold mb-1">{{ auth()->user()->nama_lengkap ?? '-' }}</h2>
            <p class="font-body-md text-primary-fixed mb-space-sm">{{ auth()->user()->email ?? '-' }}</p>
            <div class="flex gap-space-sm flex-wrap">
                <span class="font-label-md text-[12px] bg-white/15 border border-white/20 text-on-primary px-3.5 py-1 rounded-full">General Officer (GO)</span>
                <span class="font-label-md text-[12px] bg-emerald-500/20 border border-emerald-400/30 text-emerald-200 px-3.5 py-1 rounded-full">Aktif</span>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-space-lg">

        {{-- Contact Info Form --}}
        <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-brand-card overflow-hidden">
            <div class="p-space-lg border-b border-outline-variant/25">
                <h3 class="font-title-md text-title-md text-primary flex items-center gap-space-sm">
                    <span class="material-symbols-outlined text-secondary text-[22px]">badge</span>
                    <span>Informasi Kontak Operasional</span>
                </h3>
            </div>

            <form action="{{ route('go.profil.update') }}" method="POST" class="p-space-lg flex flex-col gap-space-md">
                @csrf
                @method('PUT')

                <div>
                    <label class="font-label-md text-label-md text-on-surface-variant block mb-1">Nama Lengkap</label>
                    <input type="text" name="nama_lengkap" value="{{ old('nama_lengkap', auth()->user()->nama_lengkap) }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                    @error('nama_lengkap')
                        <span class="font-caption-sm text-caption-sm text-error mt-1 block">{{ $message }}</span>
                    @enderror
                </div>

                <div>
                    <label class="font-label-md text-label-md text-on-surface-variant block mb-1">No. Handphone / WhatsApp</label>
                    <input type="tel" name="no_hp" value="{{ old('no_hp', auth()->user()->no_hp) }}"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                    @error('no_hp')
                        <span class="font-caption-sm text-caption-sm text-error mt-1 block">{{ $message }}</span>
                    @enderror
                </div>

                <div>
                    <label class="font-label-md text-label-md text-on-surface-variant block mb-1">Email Institusi</label>
                    <input type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                    @error('email')
                        <span class="font-caption-sm text-caption-sm text-error mt-1 block">{{ $message }}</span>
                    @enderror
                </div>

                <button type="submit" class="inline-flex items-center justify-center gap-2 px-space-lg py-2.5 rounded-full bg-secondary hover:bg-secondary/90 text-on-secondary font-label-md text-label-md font-semibold shadow-brand-action cursor-pointer self-start transition-all">
                    <span class="material-symbols-outlined text-[18px]">save</span>
                    <span>Simpan Perubahan</span>
                </button>
            </form>
        </div>

        {{-- Password Change Form --}}
        <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-brand-card overflow-hidden">
            <div class="p-space-lg border-b border-outline-variant/25">
                <h3 class="font-title-md text-title-md text-primary flex items-center gap-space-sm">
                    <span class="material-symbols-outlined text-secondary text-[22px]">lock</span>
                    <span>Perbarui Kata Sandi</span>
                </h3>
            </div>

            <form action="{{ route('go.profil.password') }}" method="POST" class="p-space-lg flex flex-col gap-space-md">
                @csrf
                @method('PUT')

                <div>
                    <label class="font-label-md text-label-md text-on-surface-variant block mb-1">Kata Sandi Saat Ini</label>
                    <input type="password" name="current_password" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                    @error('current_password')
                        <span class="font-caption-sm text-caption-sm text-error mt-1 block">{{ $message }}</span>
                    @enderror
                </div>

                <div>
                    <label class="font-label-md text-label-md text-on-surface-variant block mb-1">Kata Sandi Baru</label>
                    <input type="password" name="password" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                    @error('password')
                        <span class="font-caption-sm text-caption-sm text-error mt-1 block">{{ $message }}</span>
                    @enderror
                </div>

                <div>
                    <label class="font-label-md text-label-md text-on-surface-variant block mb-1">Konfirmasi Kata Sandi Baru</label>
                    <input type="password" name="password_confirmation" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-outline-variant/50 bg-surface-container-low text-body-md text-primary outline-none focus:ring-2 focus:ring-secondary">
                </div>

                <button type="submit" class="inline-flex items-center justify-center gap-2 px-space-lg py-2.5 rounded-full bg-secondary hover:bg-secondary/90 text-on-secondary font-label-md text-label-md font-semibold shadow-brand-action cursor-pointer self-start transition-all">
                    <span class="material-symbols-outlined text-[18px]">key</span>
                    <span>Ubah Password</span>
                </button>
            </form>
        </div>
    </div>

    {{-- Logout --}}
    <div class="pt-space-md border-t border-outline-variant/25">
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="inline-flex items-center gap-2 px-space-lg py-2.5 rounded-full border border-error text-error hover:bg-error hover:text-on-error font-label-md text-label-md font-semibold cursor-pointer transition-colors">
                <span class="material-symbols-outlined text-[18px]">logout</span>
                <span>Keluar dari Sistem</span>
            </button>
        </form>
    </div>
</div>
@endsection
