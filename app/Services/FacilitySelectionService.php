<?php

namespace App\Services;

use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\JenisFasilitas;
use App\Models\Kamar;
use App\Models\PengajuanCheckout;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacilitySelectionService
{
    public const MAX_UNITS = 100;

    public static function rules(string $scope): array
    {
        return ['fasilitas' => ['sometimes', 'array', 'max:200'],
            'fasilitas.*' => ['required', 'integer', 'distinct', Rule::exists('jenis_fasilitas', 'id_jenis_fasilitas')->whereIn('lingkup', [$scope, 'keduanya'])],
            'jumlah_fasilitas' => ['sometimes', 'array', 'max:200'], 'jumlah_fasilitas.*' => ['required', 'integer', 'min:1', 'max:'.self::MAX_UNITS],
            'nonaktifkan_fasilitas' => ['sometimes', 'array', 'max:1000'], 'nonaktifkan_fasilitas.*' => ['required', 'integer', 'distinct'],
            'label_fasilitas' => ['sometimes', 'array', 'max:1000'], 'label_fasilitas.*' => ['nullable', 'string', 'max:100']];
    }

    public function formData(string $scope, Gedung|Kamar|null $owner = null): array
    {
        $existing = $owner ? $this->inventory($owner)->with('jenisFasilitas')->get() : collect();
        $options = JenisFasilitas::whereIn('lingkup', [$scope, 'keduanya'])->orderBy('nama_fasilitas')->get();

        return ['facilityScope' => $scope, 'facilityOptions' => $options, 'facilityInventory' => $existing,
            'selectedFacilityIds' => $existing->where('aktif', true)->pluck('id_jenis_fasilitas')->unique()->all(),
            'facilityQuantities' => $existing->where('aktif', true)->groupBy('id_jenis_fasilitas')->map->count()];
    }

    private function inventory(Gedung|Kamar $owner)
    {
        return $owner instanceof Kamar ? Fasilitas::where('id_kamar', $owner->id_kamar) : Fasilitas::where('id_gedung', $owner->id_gedung)->whereNull('id_kamar');
    }

    public function deleteUnusedInventory(Gedung|Kamar $owner): bool
    {
        $query = $this->inventory($owner);
        if ((clone $query)->where(fn ($item) => $item->whereHas('laporanKerusakans')->orWhereHas('detailPengecekans'))->exists()) {
            return false;
        }
        $query->delete();

        return true;
    }

    private function busy(Fasilitas $unit): bool
    {
        return $unit->laporanKerusakans()->whereNotIn('status_perbaikan', ['selesai', 'dibatalkan'])->exists()
            || ($unit->id_kamar && PengajuanCheckout::whereHas('penempatanKamar', fn ($q) => $q->where('id_kamar', $unit->id_kamar))->whereIn('status_pengajuan', ['diajukan', 'audit_go', 'dalam_pengecekan'])->exists());
    }

    public function sync(Gedung|Kamar $owner, array $ids, array $input = []): void
    {
        $scope = $owner instanceof Kamar ? 'kamar' : 'gedung';
        $existing = $this->inventory($owner)->lockForUpdate()->get();
        $catalog = JenisFasilitas::whereIn('lingkup', [$scope, 'keduanya'])->lockForUpdate()->get()->keyBy('id_jenis_fasilitas');
        foreach ($ids as $id) {
            if (! $catalog->has($id)) {
                throw ValidationException::withMessages(['fasilitas' => 'Pilihan fasilitas berubah. Muat ulang formulir.']);
            }
        }
        $retire = array_map('intval', $input['nonaktifkan_fasilitas'] ?? []);
        foreach ($retire as $id) {
            $unit = $existing->firstWhere('id_fasilitas', $id);
            if (! $unit || ! $unit->aktif || $this->busy($unit)) {
                throw ValidationException::withMessages(['nonaktifkan_fasilitas' => 'Unit tidak sesuai lokasi atau masih digunakan dalam proses aktif.']);
            }
        }
        foreach (($input['label_fasilitas'] ?? []) as $id => $label) {
            $unit = $existing->firstWhere('id_fasilitas', $id);
            if (! $unit) {
                throw ValidationException::withMessages(['label_fasilitas' => 'Unit tidak sesuai lokasi.']);
            }
            if (filled($label) && $this->inventory($owner)->where('label_unit', trim($label))->where('id_fasilitas', '!=', $id)->exists()) {
                throw ValidationException::withMessages(['label_fasilitas' => 'Label unit sudah digunakan pada lokasi ini.']);
            }
            $unit->update(['label_unit' => filled($label) ? trim($label) : null]);
        }
        foreach ($catalog as $id => $kind) {
            $all = $existing->where('id_jenis_fasilitas', $id);
            $active = $all->where('aktif', true);
            $selected = in_array((int) $id, array_map('intval', $ids), true);
            $target = $selected ? (int) ($input['jumlah_fasilitas'][$id] ?? max(1, $active->count())) : 0;
            if ($target > self::MAX_UNITS || ($selected && $target < 1)) {
                throw ValidationException::withMessages(['jumlah_fasilitas' => 'Jumlah unit harus 1?100.']);
            }
            $removed = $active->whereIn('id_fasilitas', $retire);
            if ($removed->count() !== max(0, $active->count() - $target)) {
                throw ValidationException::withMessages(['nonaktifkan_fasilitas' => 'Pilih tepat unit yang akan dinonaktifkan sesuai pengurangan jumlah.']);
            }
            foreach ($removed as $unit) {
                $unit->update(['aktif' => false]);
            }
            $add = max(0, $target - $active->count());
            if ($add && ! $kind->aktif) {
                throw ValidationException::withMessages(['fasilitas' => 'Master nonaktif tidak dapat digunakan untuk penambahan unit.']);
            }
            $usedLabels = $all->pluck('nama_fasilitas')->map(fn ($label) => mb_strtolower($label))->all();
            $number = 1;
            for ($n = 0; $n < $add; $n++) {
                do {
                    $label = mb_substr($kind->nama_fasilitas, 0, 90).' '.$number++;
                } while (in_array(mb_strtolower($label), $usedLabels, true));
                $usedLabels[] = mb_strtolower($label);
                Fasilitas::create(['id_jenis_fasilitas' => $id, 'id_gedung' => $owner instanceof Kamar ? null : $owner->id_gedung,
                    'id_kamar' => $owner instanceof Kamar ? $owner->id_kamar : null, 'label_unit' => $label, 'kondisi' => 'Baik', 'aktif' => true]);
            }
        }
    }
}
