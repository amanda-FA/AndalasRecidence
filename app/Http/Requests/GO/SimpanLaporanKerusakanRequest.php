<?php

namespace App\Http\Requests\GO;

use App\Models\Fasilitas;
use App\Models\PengajuanCheckout;
use Illuminate\Foundation\Http\FormRequest;

class SimpanLaporanKerusakanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && (auth()->user()->hasRole('GO') || auth()->user()->hasRole('General Officer'));
    }

    public function rules(): array
    {
        return [
            'id_fasilitas' => 'nullable|exists:fasilitas,id_fasilitas',
            'id_pengajuan' => 'nullable|exists:pengajuan_checkout,id_pengajuan',
            'sumber_temuan' => 'nullable|in:checkout,routine,resident',
            'id_gedung' => 'nullable|required_without:id_fasilitas|exists:gedung,id_gedung',
            'id_kamar' => 'nullable|exists:kamar,id_kamar',
            'penghuni_terkait' => 'nullable|string|max:255',
            'kategori_kerusakan' => 'nullable|string|max:50',
            'nama_komponen' => 'nullable|required_without:id_fasilitas|string|max:150',
            'judul_kerusakan' => 'required|string|max:255',
            'deskripsi' => 'required|string|min:10|max:3000',
            'tingkat_urgensi' => 'nullable|in:reguler,mendesak,darurat',
            'dampak_operasional' => 'nullable|in:sedang,kritis',
            'kode_aset' => 'nullable|string|max:100',
            'tim_teknisi' => 'prohibited',
            'catatan_disposisi' => 'nullable|string|max:1000',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
            'foto_jarak_dekat' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
            'foto_sudut_ruang' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
            'foto_ruang' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
            'foto_tambahan' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
        ];
    }

    public function messages(): array
    {
        return [
            'id_gedung.required_without' => 'Nama Asrama / Gedung wajib dipilih.',
            'id_gedung.exists' => 'Gedung yang dipilih tidak valid di database.',
            'nama_komponen.required_without' => 'Nama spesifik komponen / unit yang rusak wajib diisi.',
            'id_fasilitas.exists' => 'Fasilitas yang dipilih tidak valid di database.',
            'judul_kerusakan.required' => 'Ringkasan judul masalah wajib diisi.',
            'deskripsi.required' => 'Uraian gejala kerusakan wajib diisi.',
            'deskripsi.min' => 'Uraian gejala minimal berisi 10 karakter.',
            'foto.image' => 'File foto bukti harus berupa gambar valid (jpg, jpeg, png, webp).',
            'foto.max' => 'Ukuran file foto maksimal 10 MB.',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if (! $this->filled('id_pengajuan')) {
                return;
            }
            $checkout = PengajuanCheckout::find($this->input('id_pengajuan'));
            $facility = Fasilitas::find($this->input('id_fasilitas'));
            if (! $checkout || ! $facility || $facility->id_kamar !== $checkout->penempatanKamar?->id_kamar
                || ! in_array($checkout->status_pengajuan, ['diajukan', 'audit_go', 'dalam_pengecekan'], true)) {
                $validator->errors()->add('id_fasilitas', 'Fasilitas harus berasal dari kamar pada pengajuan yang sedang diperiksa.');
            }
        }];
    }
}
