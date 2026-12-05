<div class="overflow-x-auto">
    <table class="w-full text-left">
        <thead class="bg-surface-container-low text-on-surface-variant text-caption-sm uppercase"><tr>@foreach (['No', 'Nama Karyawan', 'Email / Username', 'Nomor Telepon', 'Role', 'Status', 'Aksi'] as $heading)<th class="p-space-md" scope="col">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody class="divide-y divide-surface-container">
            @forelse ($accounts as $account)
                @php $record = $account->only(['nama_lengkap', 'email', 'username', 'no_hp', 'id_role', 'status_aktif']); @endphp
                <tr class="hover:bg-surface-container-low/50">
                    <td class="p-space-md">{{ $accounts->firstItem() + $loop->index }}</td>
                    <td class="p-space-md font-label-md text-primary">{{ $account->nama_lengkap }}</td>
                    <td class="p-space-md"><p>{{ $account->email }}</p><p class="text-caption-sm text-on-surface-variant mt-1">{{ $account->username }}</p></td>
                    <td class="p-space-md whitespace-nowrap">{{ $account->no_hp ?: '—' }}</td>
                    <td class="p-space-md">{{ $account->role->nama_role }}</td>
                    <td class="p-space-md"><span class="rounded-full px-3 py-1 text-caption-sm whitespace-nowrap {{ $account->status_aktif ? 'bg-success-container text-success' : 'bg-surface-container text-on-surface-variant' }}">{{ $account->status_aktif ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td class="p-space-md">
                        <div class="flex items-center gap-2">
                            <button type="button" data-edit-record data-record="{{ json_encode($record) }}" data-url="{{ route('accounts.update', $account) }}" aria-label="Detail dan edit akun {{ $account->nama_lengkap }}" title="Detail dan edit akun" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-[#4B4FB8] hover:bg-[#4B4FB8]/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4B4FB8] cursor-pointer">@include('partials.detail-icon')</button>
                            <button type="button" data-delete-record data-url="{{ route('accounts.destroy', $account) }}" data-message="Nonaktifkan akun {{ $account->nama_lengkap }}? Akun tidak dapat login dan riwayat aktivitas tetap tersimpan." @disabled(! $account->status_aktif) aria-label="Hapus akun {{ $account->nama_lengkap }}" title="Hapus akun" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-error hover:bg-error/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-error cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"><span class="material-symbols-outlined text-[22px]" aria-hidden="true">delete</span></button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-space-xl text-center text-on-surface-variant"><span class="material-symbols-outlined block text-[36px] mb-2">person_search</span>Tidak ada akun karyawan yang ditemukan.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="p-space-lg border-t border-outline-variant/20"><p class="text-caption-sm text-on-surface-variant mb-3">Menampilkan {{ $accounts->firstItem() ?? 0 }}–{{ $accounts->lastItem() ?? 0 }} dari {{ $accounts->total() }} akun</p>{{ $accounts->links() }}</div>
