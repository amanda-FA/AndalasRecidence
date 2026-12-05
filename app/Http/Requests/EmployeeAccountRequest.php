<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class EmployeeAccountRequest extends FormRequest
{
    public const ROLES = ['Teknisi', 'GO', 'Fasilitator'];

    public function authorize(): bool
    {
        return $this->user()?->hasRole('Admin Layanan') ?? false;
    }

    public function rules(): array
    {
        $employee = $this->route('akun');

        return [
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('pengguna', 'email')->ignore($employee?->id_pengguna, 'id_pengguna')],
            'username' => ['required', 'string', 'max:50', 'regex:/\A[A-Za-z0-9_.-]+\z/', Rule::unique('pengguna', 'username')->ignore($employee?->id_pengguna, 'id_pengguna')],
            'no_hp' => ['nullable', 'string', 'regex:/\A[0-9]{11,13}\z/'],
            'id_role' => ['required', 'integer', Rule::in(Role::whereIn('nama_role', self::ROLES)->pluck('id_role'))],
            'status_aktif' => ['required', 'boolean'],
            'password' => [$employee ? 'nullable' : 'required', 'confirmed', Password::min(8)],
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
            'no_hp.regex' => 'Nomor telepon harus terdiri dari 11–13 digit angka (0–9).',
            'id_role.in' => 'Pilih role Teknisi, GO, atau Fasilitator.',
        ];
    }
}
