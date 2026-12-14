<?php

namespace App\Http\Requests\GO;

use App\Models\PengajuanCheckout;
use Illuminate\Foundation\Http\FormRequest;

class SimpanPengecekanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['GO', 'General Officer']) ?? false;
    }

    public function rules(): array
    {
        return ['kamar_dikosongkan' => [$this->routeIs('go.pengecekan-kamar.selesai') ? 'accepted' : 'nullable'], 'catatan' => ['nullable', 'string', 'max:2000'], 'fasilitas' => ['required', 'array'],
            'fasilitas.*.kondisi' => [$this->routeIs('go.pengecekan-kamar.selesai') ? 'required' : 'nullable', 'in:baik,rusak'], 'fasilitas.*.catatan' => ['nullable', 'string', 'max:1000'],
            'fasilitas.*.foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'rfid_valid' => ['prohibited'], 'kunci_fisik' => ['prohibited'], 'checklist_a' => ['prohibited'], 'checklist_b' => ['prohibited'], 'checklist_c' => ['prohibited']];
    }

    public function after(): array
    {
        return [function ($validator) {
            $checkout = PengajuanCheckout::with('penempatanKamar.kamar.fasilitas')->findOrFail($this->route('id'));
            $ids = $checkout->penempatanKamar->kamar->fasilitas->modelKeys();
            $input = $this->input('fasilitas', []);
            if (! is_array($input)) {
                return;
            }
            $submitted = array_map('intval', array_keys($input));
            if (array_diff($submitted, $ids)) {
                $validator->errors()->add('fasilitas', 'Fasilitas harus sesuai kamar yang diperiksa.');
            }
            if ($this->routeIs('go.pengecekan-kamar.selesai') && (! $ids || array_diff($ids, $submitted))) {
                $validator->errors()->add('fasilitas', 'Seluruh fasilitas kamar harus diperiksa sebelum pemeriksaan diselesaikan.');
            }
        }];
    }
}
