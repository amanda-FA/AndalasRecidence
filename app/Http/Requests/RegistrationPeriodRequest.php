<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrationPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Admin Layanan') ?? false;
    }

    public function rules(): array
    {
        return [
            'nama_periode' => ['required', 'string', 'max:100'],
            'tahun_akademik' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (! preg_match('/\A([0-9]{4})\/([0-9]{4})\z/', $value, $years)
                    || (int) $years[2] !== (int) $years[1] + 1) {
                    $fail('Tahun akademik harus berformat YYYY/YYYY dengan tahun akhir satu tahun setelah tahun awal, misalnya 2026/2027.');
                }
            }],
            'tanggal_buka' => ['required', 'date_format:Y-m-d'],
            'tanggal_tutup' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal_buka'],
            'status' => ['required', Rule::in(['dibuka', 'ditutup'])],
            'kategori_client' => ['missing'],
            'dokumen_kipk' => ['nullable', 'file', 'mimes:csv,txt', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal_tutup.after_or_equal' => 'Tanggal tutup tidak boleh sebelum tanggal buka.',
            'kategori_client.missing' => 'Setiap periode berlaku untuk Maba KIP-K dan Maba Reguler; kategori tidak dapat dipilih.',
            'dokumen_kipk.mimes' => 'Dokumen daftar NIM KIP-K harus berformat CSV atau TXT.',
            'dokumen_kipk.max' => 'Ukuran dokumen daftar NIM KIP-K maksimal 5 MB.',
        ];
    }
}
