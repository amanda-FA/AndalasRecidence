<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $user = $this->user();

        return [
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:50', 'regex:/\A[A-Za-z0-9_.-]+\z/', Rule::unique('pengguna', 'username')->ignore($user->id_pengguna, 'id_pengguna')],
            'email' => ['required', 'email', 'max:150', Rule::unique('pengguna', 'email')->ignore($user->id_pengguna, 'id_pengguna')],
            'no_hp' => ['nullable', 'string', 'regex:/\A[0-9]{11,13}\z/'],
            'nomor_identitas' => [$user->hasRole('Client') ? 'nullable' : 'prohibited', 'string', 'max:16', 'regex:/\A[0-9]+\z/'],
            'jenis_kelamin' => [$user->hasRole('Client') ? 'nullable' : 'prohibited', Rule::in(['laki-laki', 'perempuan'])],
            'pekerjaan' => [$user->hasRole('Client') ? 'nullable' : 'prohibited', 'string', 'max:100'],
            'alamat_asal' => [$user->hasRole('Client') ? 'nullable' : 'prohibited', 'string', 'max:2000'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
            'current_password' => ['required_with:password', 'nullable', 'current_password'],
            'id_role' => ['prohibited'],
            'role' => ['prohibited'],
            'status_aktif' => ['prohibited'],
            'id_jenis_client' => ['prohibited'],
            'status_KIPK' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
            'no_hp.regex' => 'Nomor WhatsApp harus terdiri dari 11–13 digit angka (0–9).',
            'nomor_identitas.regex' => 'NIM / nomor identitas hanya boleh berisi angka (0–9).',
            'nomor_identitas.max' => 'NIM / nomor KTP tidak boleh lebih dari 16 digit.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
        ];
    }
}
