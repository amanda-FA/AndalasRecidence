<?php

namespace App\Http\Controllers;

use App\Http\Requests\EmployeeAccountRequest;
use App\Models\Pengguna;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccountManagementController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(EmployeeAccountRequest::ROLES)],
        ]);
        $query = Pengguna::with('role')->whereHas('role', fn ($q) => $q->whereIn('nama_role', EmployeeAccountRequest::ROLES));
        if (filled($filter['q'] ?? null)) {
            $term = '%'.$filter['q'].'%';
            $query->where(fn ($q) => $q->where('nama_lengkap', 'like', $term)->orWhere('email', 'like', $term)->orWhere('username', 'like', $term)->orWhere('no_hp', 'like', $term));
        }
        if (filled($filter['role'] ?? null)) {
            $query->whereHas('role', fn ($q) => $q->where('nama_role', $filter['role']));
        }
        $accounts = $query->orderBy('nama_lengkap')->orderBy('id_pengguna')->paginate(10)->withQueryString();
        if ($request->expectsJson()) {
            return response()->json(['html' => view('accounts._table', compact('accounts'))->render()]);
        }

        return view('accounts.index', ['accounts' => $accounts, 'roles' => Role::whereIn('nama_role', EmployeeAccountRequest::ROLES)->get()]);
    }

    public function store(EmployeeAccountRequest $request)
    {
        $data = Arr::except($request->validated(), ['password_confirmation']);
        Pengguna::create($data);

        return $this->saved($request, 'Akun karyawan berhasil ditambahkan.', 201);
    }

    public function update(EmployeeAccountRequest $request, Pengguna $akun)
    {
        DB::transaction(function () use ($request, $akun) {
            $locked = Pengguna::whereKey($akun->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureEmployee($locked);
            $data = Arr::except($request->validated(), ['password_confirmation']);
            if (empty($data['password'])) {
                unset($data['password']);
            }
            $locked->update($data);
        });

        return $this->saved($request, 'Akun karyawan berhasil diperbarui.');
    }

    public function destroy(Request $request, Pengguna $akun)
    {
        DB::transaction(function () use ($akun) {
            $locked = Pengguna::whereKey($akun->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureEmployee($locked);
            // Riwayat laporan, penugasan, dan pengecekan tetap menunjuk akun ini.
            $locked->update(['status_aktif' => false]);
        });

        return $this->saved($request, 'Akun dinonaktifkan. Riwayat aktivitas tetap tersimpan.');
    }

    private function ensureEmployee(Pengguna $akun): void
    {
        abort_unless($akun->hasRole(EmployeeAccountRequest::ROLES), 403, 'Akun ini tidak dapat dikelola melalui manajemen akun karyawan.');
    }

    private function saved(Request $request, string $message, int $status = 200)
    {
        return $request->expectsJson() ? response()->json(['message' => $message], $status)
            : redirect()->route('accounts.index')->with('success', $message);
    }
}
