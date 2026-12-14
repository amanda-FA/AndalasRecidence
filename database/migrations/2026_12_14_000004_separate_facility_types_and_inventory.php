<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private function fail(string $reason): never
    {
        throw new RuntimeException('Facility history requires review before migration: '.$reason);
    }

    public function up(): void
    {
        $version = DB::selectOne('SELECT VERSION() version')->version;
        $maria = stripos($version, 'MariaDB') !== false;
        preg_match('/(\d+\.\d+\.\d+)/', $version, $match);
        if (! $match || version_compare($match[1], $maria ? '10.2.1' : '8.0.16', '<')) {
            $this->fail('database version does not enforce CHECK constraints');
        }
        // All semantic conflicts are detected BEFORE MySQL DDL implicit commits.
        $rows = DB::table('fasilitas')->orderBy('id_fasilitas')->get()->keyBy('id_fasilitas');
        $rooms = DB::table('kamar')->pluck('id_gedung', 'id_kamar');
        $masters = $rows->filter(fn ($r) => $r->id_gedung === null && $r->id_kamar === null && $r->id_fasilitas_acuan === null);
        $kinds = [];
        $nameKeys = [];
        $inventory = [];
        $nameKey = function ($name) {
            return DB::selectOne('SELECT HEX(WEIGHT_STRING(CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci)) k', [$name])->k;
        };
        foreach ($masters as $id => $master) {
            $name = Str::squish($master->nama_fasilitas);
            if ($name === '' || ! in_array($master->lingkup, ['gedung', 'kamar', 'keduanya'], true)) {
                $this->fail('invalid master '.$id);
            }
            $key = $nameKey($name);
            if (isset($nameKeys[$key])) {
                $this->fail('colliding master names '.$id.' / '.$nameKeys[$key]);
            }
            if (DB::table('laporan_kerusakan')->where('id_fasilitas', $id)->exists()
                || DB::table('detail_pengecekan')->where('id_fasilitas', $id)->exists()) {
                $this->fail('master referenced by transaction '.$id);
            }
            if ($master->kondisi !== null && ! in_array(mb_strtolower(trim($master->kondisi)), ['', 'baik'], true)) {
                $this->fail('physical condition stored on master '.$id);
            }
            $kinds[$id] = ['id_jenis_fasilitas' => $id, 'nama_fasilitas' => $name, 'lingkup' => $master->lingkup, 'aktif' => $master->aktif];
            $nameKeys[$key] = $id;
        }
        $next = max(1, ((int) $rows->keys()->max()) + 1);
        foreach ($rows->except($masters->keys()->all()) as $id => $row) {
            $scope = $row->id_kamar !== null ? 'kamar' : 'gedung';
            if ($row->id_kamar === null && $row->id_gedung === null) {
                $this->fail('unlocated inventory '.$id);
            }
            if ($row->id_kamar !== null && (! isset($rooms[$row->id_kamar]) || ($row->id_gedung !== null && $rooms[$row->id_kamar] != $row->id_gedung))) {
                $this->fail('inconsistent room/building '.$id);
            }
            if ($row->lingkup !== null && $row->lingkup !== $scope) {
                $this->fail('inventory scope mismatch '.$id);
            }
            $name = Str::squish($row->nama_fasilitas);
            if ($name === '') {
                $this->fail('blank inventory name '.$id);
            }
            $kindId = $row->id_fasilitas_acuan;
            if ($kindId !== null && ! isset($kinds[$kindId])) {
                $this->fail('reference is not a master '.$id);
            }
            if ($kindId === null) {
                $key = $nameKey($name);
                $kindId = $nameKeys[$key] ?? null;
                if ($kindId === null) {
                    // Exact legacy inventory name and location provide evidence;
                    // never assign an unrelated generic/default master.
                    $kindId = $next++;
                    $kinds[$kindId] = ['id_jenis_fasilitas' => $kindId, 'nama_fasilitas' => $name, 'lingkup' => $scope, 'aktif' => $row->aktif];
                    $nameKeys[$key] = $kindId;
                }
            }
            if (! in_array($kinds[$kindId]['lingkup'], [$scope, 'keduanya'], true)) {
                $this->fail('master scope mismatch '.$id);
            }
            $inventory[$id] = ['id_jenis_fasilitas' => $kindId, 'id_gedung' => $scope === 'kamar' ? null : $row->id_gedung,
                'label_unit' => $row->nama_fasilitas === $kinds[$kindId]['nama_fasilitas'] ? null : $row->nama_fasilitas];
        }
        $floor = max((int) $rows->keys()->max() + 1, (int) (DB::selectOne("SELECT AUTO_INCREMENT n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fasilitas'")->n ?? 1));
        Schema::create('jenis_fasilitas', function (Blueprint $table) {
            $table->increments('id_jenis_fasilitas');
            $table->string('nama_fasilitas', 100)->collation('utf8mb4_unicode_ci')->unique();
            $table->string('lingkup', 10);
            $table->boolean('aktif')->default(true);
        });
        DB::statement("ALTER TABLE jenis_fasilitas ADD CONSTRAINT chk_jenis_fasilitas_lingkup CHECK (lingkup IN ('gedung','kamar','keduanya'))");
        Schema::table('fasilitas', function (Blueprint $table) {
            $table->unsignedInteger('id_jenis_fasilitas')->nullable();
            $table->string('label_unit', 100)->nullable();
        });
        DB::transaction(function () use ($kinds, $inventory) {
            foreach ($kinds as $kind) {
                DB::table('jenis_fasilitas')->insert($kind);
            }
            foreach ($inventory as $id => $attributes) {
                DB::table('fasilitas')->where('id_fasilitas', $id)->update($attributes);
            }
        });
        if (DB::table('fasilitas')->whereNotIn('id_fasilitas', $masters->keys()->all())->whereNull('id_jenis_fasilitas')->exists()) {
            $this->fail('incomplete mapping');
        }
        Schema::table('fasilitas', fn (Blueprint $table) => $table->dropForeign('fk_fasilitas_acuan'));
        DB::table('fasilitas')->whereIn('id_fasilitas', $masters->keys()->all())->delete();
        Schema::table('fasilitas', function (Blueprint $table) {
            $table->dropIndex('fasilitas_lingkup_index');
            $table->dropColumn(['id_fasilitas_acuan', 'nama_fasilitas', 'lingkup']);
            $table->unsignedInteger('id_jenis_fasilitas')->nullable(false)->change();
            $table->foreign('id_jenis_fasilitas', 'fk_fasilitas_jenis')->references('id_jenis_fasilitas')->on('jenis_fasilitas')->cascadeOnUpdate()->restrictOnDelete();
        });
        // MySQL forbids CHECK columns with ON UPDATE CASCADE referential
        // actions. Location PKs are stable; retain deletion protection and use
        // RESTRICT for updates so both the FK and XOR CHECK are enforceable.
        Schema::table('fasilitas', function (Blueprint $table) {
            $table->dropForeign('fk_fasilitas_gedung');
            $table->dropForeign('fk_fasilitas_kamar');
        });
        Schema::table('fasilitas', function (Blueprint $table) {
            $table->foreign('id_gedung', 'fk_fasilitas_gedung')->references('id_gedung')->on('gedung')->restrictOnUpdate()->restrictOnDelete();
            $table->foreign('id_kamar', 'fk_fasilitas_kamar')->references('id_kamar')->on('kamar')->restrictOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE fasilitas ADD CONSTRAINT chk_fasilitas_location CHECK ((id_gedung IS NOT NULL) <> (id_kamar IS NOT NULL))');
        DB::statement('ALTER TABLE fasilitas AUTO_INCREMENT = '.$floor);
    }

    public function down(): void
    {
        // The old schema cannot represent unique type IDs, multiple labelled
        // units and master/inventory ID collisions without inventing history.
        throw new RuntimeException('Use the verified database backup to restore the legacy facility schema; destructive automatic rollback is disabled.');
    }
};
