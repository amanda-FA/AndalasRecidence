<?php

function delivery_identifier(string $name): string
{
    if (!preg_match('/\A[A-Za-z0-9_]+\z/', $name)) throw new RuntimeException('Unsupported identifier.');
    return '`'.$name.'`';
}

function delivery_rows_hash(array $rows): string
{
    foreach ($rows as &$row) ksort($row);
    unset($row);
    usort($rows, fn($a, $b) => strcmp(serialize($a), serialize($b)));
    return hash('sha256', serialize($rows));
}

function delivery_canonical_schema(string $sql): string
{
    $keys = []; $rest = [];
    foreach (explode("\n", $sql) as $line) {
        if (preg_match('/^\s*(KEY |UNIQUE KEY )/', $line)) $keys[] = trim($line, " \t,");
        else $rest[] = rtrim($line, ',');
    }
    sort($keys);
    return hash('sha256', json_encode([$rest, $keys], JSON_THROW_ON_ERROR));
}

function delivery_snapshot(PDO $pdo): array
{
    $pdo->exec('SET TRANSACTION READ ONLY'); $pdo->beginTransaction();
    try {
        $tables = $pdo->query('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($tables as $table) {
            if ($table['ENGINE'] !== 'InnoDB') throw new RuntimeException('Only InnoDB base tables supported.');
            $name = $table['TABLE_NAME']; $quoted = delivery_identifier($name);
            $rows = $pdo->query('SELECT * FROM '.$quoted)->fetchAll(PDO::FETCH_ASSOC);
            $create = $pdo->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM)[1];
            $out[$name] = ['create' => $create, 'rows' => $rows];
        }
        return $out;
    } finally { $pdo->rollBack(); }
}

function delivery_same_table_names(array $expected, array $actual): bool
{
    // MariaDB ORDER BY can collate names differently from PHP ksort.
    return count($expected) === count($actual) && array_diff_key($expected, $actual) === [];
}

function delivery_snapshot_matches(array $expected, array $actual): bool
{
    if (!delivery_same_table_names($expected, $actual)) return false;
    foreach ($expected as $name => $table) {
        if (delivery_canonical_schema($table['create']) !== delivery_canonical_schema($actual[$name]['create'])
            || delivery_rows_hash($table['rows']) !== delivery_rows_hash($actual[$name]['rows'])) return false;
    }
    return true;
}

function delivery_read_snapshot(string $path): array
{
    $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $rows = unserialize(base64_decode($data['tables_serialized'], true), ['allowed_classes' => false]);
    if (!is_array($rows)) throw new RuntimeException('Invalid snapshot.');
    return $rows;
}

function delivery_expected_housing(PDO $b, array $snapshot, array $approvedMigrations): array
{
    $expected = [];
    $all = static function ($unused, $table) use ($snapshot): array { return $snapshot[$table]['rows']; };
    $compare = static function ($table, $rows) use (&$expected): void { $expected[$table] = $rows; };
    $baseManifest = array_fill_keys(array_keys($snapshot), []);
$special=['migrations','periode_pendaftaran','pendaftaran_hunian','penempatan_kamar','tipe_kamar','fasilitas'];
foreach(array_keys($baseManifest) as $table)if(!in_array($table,$special,true))$compare($table,$all($b,$table));
$periods=$all($b,'periode_pendaftaran');foreach($periods as &$r)unset($r['kategori_client']);unset($r);$compare('periode_pendaftaran',$periods);
$registrations=$all($b,'pendaftaran_hunian');$placements=$all($b,'penempatan_kamar');$hand=['jadwal_kunci_mulai','jadwal_kunci_selesai','lokasi_kunci','penanggung_jawab','kontak_penanggung_jawab'];
foreach($registrations as $reg){$source=[];foreach($hand as $key)if($reg[$key]!==null&&$reg[$key]!=='')$source[$key]=$reg[$key];if(!$source)continue;foreach($placements as &$pl){if($pl['id_pendaftaran']!=$reg['id_pendaftaran'])continue;$ok=true;foreach($source as $key=>$v)if($pl[$key]!==null&&$pl[$key]!==''&&(string)$pl[$key]!== (string)$v)$ok=false;if(!$ok)continue;foreach($source as $key=>$v)if($pl[$key]===null||$pl[$key]==='')$pl[$key]=$v;}unset($pl);}
foreach($registrations as &$r){$r['rencana_masuk']=$r['tanggal_masuk'];$r['satuan_hunian']=null;unset($r['tanggal_masuk'],$r['id_kamar']);foreach($hand as $key)unset($r[$key]);}unset($r);$compare('pendaftaran_hunian',$registrations);
foreach($placements as &$r){$r['batas_akhir_hunian']=$r['rencana_keluar'];unset($r['rencana_keluar']);}unset($r);$compare('penempatan_kamar',$placements);
$types=$all($b,'tipe_kamar');foreach($types as &$r)unset($r['tarif']);unset($r);$compare('tipe_kamar',$types);
$rows=$b->query('SELECT * FROM fasilitas ORDER BY id_fasilitas')->fetchAll(PDO::FETCH_ASSOC);$masters=[];$names=[];$kinds=[];$inventory=[];$key=$b->prepare('SELECT HEX(WEIGHT_STRING(CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci))');$squish=fn($s)=>preg_replace('/\s+/u',' ',trim($s));
foreach($rows as $r)if($r['id_gedung']===null&&$r['id_kamar']===null&&$r['id_fasilitas_acuan']===null){$id=$r['id_fasilitas'];$masters[$id]=true;$name=$squish($r['nama_fasilitas']);$key->execute([$name]);$names[$key->fetchColumn()]=$id;$kinds[$id]=['id_jenis_fasilitas'=>$id,'nama_fasilitas'=>$name,'lingkup'=>$r['lingkup'],'aktif'=>$r['aktif']];}
$next=max(array_column($rows,'id_fasilitas')?:[0])+1;
foreach($rows as $r){if(isset($masters[$r['id_fasilitas']]))continue;$scope=$r['id_kamar']!==null?'kamar':'gedung';$kind=$r['id_fasilitas_acuan'];if($kind===null){$name=$squish($r['nama_fasilitas']);$key->execute([$name]);$nameKey=$key->fetchColumn();$kind=$names[$nameKey]??null;if($kind===null){$kind=$next++;$names[$nameKey]=$kind;$kinds[$kind]=['id_jenis_fasilitas'=>$kind,'nama_fasilitas'=>$name,'lingkup'=>$scope,'aktif'=>$r['aktif']];}}
$r['id_jenis_fasilitas']=$kind;$r['label_unit']=$r['nama_fasilitas']===$kinds[$kind]['nama_fasilitas']?null:$r['nama_fasilitas'];if($scope==='kamar')$r['id_gedung']=null;unset($r['id_fasilitas_acuan'],$r['nama_fasilitas'],$r['lingkup']);$inventory[]=$r;}
$compare('fasilitas',$inventory);$compare('jenis_fasilitas',array_values($kinds));

    $ledger = $snapshot['migrations']['rows'];
    $next = (int)$b->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='migrations'")->fetchColumn();
    $batch = max(array_column($ledger, 'batch')) + 1;
    foreach (array_keys($approvedMigrations) as $name) {
        $ledger[] = ['id' => $next++, 'migration' => $name, 'batch' => $batch];
    }
    $expected['migrations'] = $ledger;
    ksort($expected);
    return $expected;
}

// Before destructive restoration, reject any unexplained committed changes.
// Stable values are derived per row from the approved before/after transform.
function delivery_restore_safe(array $before, array $expected, array $current, bool $resuming = false): bool
{
    if (!$resuming && array_diff(array_keys($before), array_keys($current))) return false;
    foreach ($current as $table => $state) {
        if (!isset($before[$table]) && !isset($expected[$table])) return false;
        $old = $before[$table]['rows'] ?? []; $new = $expected[$table] ?? [];
        $key = null;
        $ddl = $before[$table]['create'] ?? $state['create'];
        if (preg_match('/PRIMARY KEY \(`([^`]+)`\)/', $ddl, $m)) $key = $m[1];
        if ($key === null) {
            // Composite tables are unchanged in this plan.
            if (delivery_rows_hash($old) !== delivery_rows_hash($state['rows'])) return false;
            continue;
        }
        $oldMap = array_column($old, null, $key); $newMap = array_column($new, null, $key);
        foreach ($state['rows'] as $row) {
            $id = $row[$key];
            if (!isset($oldMap[$id]) && !isset($newMap[$id])) return false;
            $a = $oldMap[$id] ?? $newMap[$id]; $z = $newMap[$id] ?? $a;
            foreach ($row as $field => $value) {
                if (array_key_exists($field, $a) && array_key_exists($field, $z)) {
                    if ($value !== $a[$field] && $value !== $z[$field]) return false;
                } elseif (array_key_exists($field, $a) && $value !== $a[$field]) return false;
                elseif (array_key_exists($field, $z) && $value !== null && $value !== $z[$field]) return false;
            }
        }
        // Historical rows may disappear only where the approved transform removes them.
        $present = array_column($state['rows'], null, $key);
        if (!$resuming) foreach (array_intersect_key($oldMap, $newMap) as $id => $row) if (!isset($present[$id])) return false;
    }
    return true;
}
