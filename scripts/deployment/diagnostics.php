<?php

// No Laravel bootstrap, environment/config loading, DB, shell execution or writes.
// All public output is constructed from enums/numbers/validated release IDs.
final class DeliveryDiagnostics
{
    private const PHASES = ['starting', 'acquiring_lock', 'lock_acquired', 'previous_release_check', 'worker_preflight', 'preflight_verified', 'backing_up', 'backup_verified', 'maintenance', 'writer_drain', 'database_backup', 'database_restore_validation', 'migrating_database', 'database_verified', 'activating', 'rebuilding_cache', 'health_check', 'complete', 'rolling_back', 'recovered', 'manual_recovery', 'manual_recovery_required', 'manual_recovery_interrupted'];
    private const EARLY = ['starting', 'acquiring_lock', 'lock_acquired', 'previous_release_check', 'worker_preflight', 'preflight_verified', 'backing_up', 'backup_verified'];
    private array $report = ['verdict' => 'GO', 'reasons' => [], 'processes' => [], 'releases' => [], 'recovery_readiness' => 'NOT_REQUESTED'];
    private array $processes = [];
    private bool $visible = false;
    private bool $processSafe = true;
    private bool $lockSafe = false;
    private bool $targetBackup = false;
    private bool $targetFound = false;
    private int $boot = 0;
    private int $hz = 0;
    private bool $tools = false;

    public function __construct(private string $base, private string $exclude, private int $owner, private string $purpose, private string $target, private string $http) {}

    private function reason(string $severity, string $code): void
    {
        $this->report['reasons'][] = $code;
        if ($severity === 'NO-GO' || ($severity === 'UNKNOWN' && $this->report['verdict'] === 'GO')) {
            $this->report['verdict'] = $severity;
        }
    }

    private static function releaseId(string $id): bool { return (bool) preg_match('/\A[a-f0-9]{40}-[0-9]+-[0-9]+\z/', $id); }

    private function json(string $path): array
    {
        if (is_link($path) || ! is_file($path) || filesize($path) > 2097152) { throw new RuntimeException(); }
        $data = json_decode((string) @file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($data)) { throw new RuntimeException(); }
        return $data;
    }

    private function file(string $root, string $name): string
    {
        if ($name === '' || str_contains($name, '..') || str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('/[\x00-\x1f]/', $name)) { throw new RuntimeException(); }
        $path = $root.'/'.$name;
        $real = realpath($path);
        if ($real === false || $real !== $path || ! str_starts_with($real, $root.'/') || is_link($path) || ! is_file($path)) { throw new RuntimeException(); }
        return $path;
    }

    private function snapshot(string $snapshot): void
    {
        foreach (explode("\n", $snapshot) as $line) {
            $p = explode("\t", $line);
            if ($p[0] === 'clock' && count($p) === 3) { $this->boot = (int) $p[1]; $this->hz = (int) $p[2]; }
            if ($p[0] === 'complete' && ($p[1] ?? '') === '1') { $this->visible = true; }
            if ($p[0] === 'tools' && ($p[1] ?? '') === '1') { $this->tools = true; }
            if ($p[0] !== 'process' || count($p) !== 8) { continue; }
            foreach ([1, 2, 3] as $i) { if (! ctype_digit($p[$i])) { throw new RuntimeException(); } }
            if (! preg_match('/\A[A-Za-z]\z/', $p[4]) || ($p[5] !== '-' && ! self::releaseId($p[5])) || ! in_array($p[6], ['0', '1'], true) || ! in_array($p[7], ['0', '1', 'deleted'], true)) { throw new RuntimeException(); }
            $this->processes[(int) $p[1]] = ['pid' => (int) $p[1], 'ppid' => (int) $p[2], 'start_ticks' => $p[3], 'state' => $p[4], 'release' => $p[5], 'lock_open' => $p[6] === '1', 'lock_held' => $p[7]];
        }
        if (! $this->visible || $this->boot < 1 || $this->hz < 1) {
            $this->processSafe = false;
            $this->reason('UNKNOWN', 'PROCESS_VISIBILITY_INSUFFICIENT');
        }
        $this->report['recovery_tools'] = $this->tools ? 'AVAILABLE' : 'UNVERIFIED';
        if (! $this->tools) { $this->reason('UNKNOWN', 'RECOVERY_TOOLS_UNVERIFIED'); }
    }

    private function ours(int $pid): bool
    {
        $seen = [];
        while ($pid > 0 && isset($this->processes[$pid]) && ! isset($seen[$pid])) {
            if (in_array($this->purpose, ['guard', 'recover_guard'], true)) {
                if ($pid === $this->owner || ($pid === ($this->processes[$this->owner]['ppid'] ?? -1) && $this->processes[$pid]['release'] !== '-')) { return true; }
                if ($this->purpose === 'guard' && $this->processes[$pid]['release'] === $this->exclude) { return true; }
            }
            $seen[$pid] = true;
            $pid = $this->processes[$pid]['ppid'];
        }
        return false;
    }

    private function process(int $pid, string $kind, ?string $ticks = null): string
    {
        $p = $this->processes[$pid] ?? null;
        if ($p === null || in_array($p['state'], ['Z', 'X'], true)) { return $this->visible ? 'STOPPED' : 'UNKNOWN'; }
        if ($ticks !== null && $ticks !== '' && $ticks !== $p['start_ticks']) { return 'PID_REUSED'; }
        $this->report['processes'][$pid] = ['pid' => $pid, 'ppid' => $p['ppid'], 'kind' => $kind, 'state' => $p['state'], 'start_ticks' => $p['start_ticks'], 'started_at' => $this->hz > 0 ? gmdate('c', $this->boot + (int) ((int) $p['start_ticks'] / $this->hz)) : null];
        $known = $p['release'] !== '-' || ($ticks !== null && $ticks === $p['start_ticks']) || $p['lock_held'] !== '0';
        $this->processSafe = false;
        $this->reason($known ? 'NO-GO' : 'UNKNOWN', $known ? 'PREVIOUS_DEPLOYMENT_PROCESS_ACTIVE' : 'RECORDED_PID_IDENTITY_UNPROVEN');
        return $known ? 'ACTIVE' : 'UNKNOWN';
    }

    private function lock(): void
    {
        $path = $this->base.'/.delivery/deploy.lock';
        if (is_link($path)) { $this->reason('NO-GO', 'LOCK_IS_SYMLINK'); return; }
        if (in_array($this->purpose, ['guard', 'recover_guard'], true)) { $this->report['lock'] = 'HELD_BY_CURRENT_WORKER'; $this->lockSafe = true; return; }
        if (! file_exists($path)) {
            $this->report['lock'] = 'ABSENT';
            $this->lockSafe = true;
            return;
        }
        // The existing file is opened read-only. A transient shared/nonblocking
        // advisory lock tests the SAME kernel flock mechanism; no create/truncate.
        $handle = @fopen($path, 'rb');
        if ($handle === false) { $this->report['lock'] = 'UNKNOWN'; $this->reason('UNKNOWN', 'LOCK_CANNOT_BE_OBSERVED'); return; }
        $blocked = 0;
        if (@flock($handle, LOCK_SH | LOCK_NB, $blocked)) {
            flock($handle, LOCK_UN);
            $this->lockSafe = true;
            $this->report['lock'] = 'FREE_AT_OBSERVATION';
        } else {
            $this->report['lock'] = $blocked ? 'BUSY' : 'UNKNOWN';
            $this->reason($blocked ? 'NO-GO' : 'UNKNOWN', $blocked ? 'DEPLOYMENT_LOCK_BUSY' : 'LOCK_OPERATION_UNVERIFIED');
        }
        fclose($handle);
    }

    private function backup(array $s): string
    {
        if (empty($s['backup'])) { return 'NOT_CREATED'; }
        $root = $this->base.'/.delivery/backups';
        $path = $s['backup'];
        if (! is_string($path) || is_link($path) || realpath($path) !== $path || ! str_starts_with($path, $root.'/') || dirname($path) !== $root) { return 'INVALID'; }
        if (! is_file($path.'/COMPLETE')) { return 'INCOMPLETE'; }
        if (filesize($path.'/COMPLETE') > 100 || trim((string) @file_get_contents($path.'/COMPLETE')) !== $s['sha']) { return 'INVALID'; }
        try {
            $manifest = $this->file($path, 'CHECKSUMS.sha256');
            if (filesize($manifest) > 16777216) { return 'UNVERIFIED'; }
            $lines = file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (! $lines || count($lines) > 50000) { return 'UNVERIFIED'; }
            foreach ($lines as $line) {
                if (! preg_match('/\A([a-f0-9]{64})  \.\/(.+)\z/', $line, $m) || ! hash_equals($m[1], hash_file('sha256', $this->file($path, $m[2])))) { return 'INVALID'; }
            }
            foreach (['protected.sha256', 'target.json'] as $name) { $this->file($path, $name); }
            if (($this->json($path.'/target.json')['sha'] ?? '') !== $s['sha']) { return 'INVALID'; }
            foreach (['app', 'bootstrap', 'config', 'database/migrations', 'database/seeders', 'database/factories', 'resources', 'routes', 'vendor'] as $name) {
                if (! is_dir($path.'/laravel/'.$name) || is_link($path.'/laravel/'.$name)) { return 'INCOMPLETE'; }
            }
            foreach (['laravel/artisan', 'laravel/composer.json', 'laravel/composer.lock', 'public_html/build/manifest.json'] as $name) { $this->file($path, $name); }
            return 'VERIFIED';
        } catch (Throwable) { return 'INVALID'; }
    }

    private function history(string $stage): array
    {
        $history = [];
        $path = $stage.'/worker.log';
        if (is_link($path)) { throw new RuntimeException(); }
        $handle = @fopen($path, 'rb');
        if ($handle === false) { $this->reason('UNKNOWN', 'PRIVATE_HISTORY_UNREADABLE'); }
        if ($handle !== false) {
            fseek($handle, max(0, (int) filesize($path) - 262144));
            $log = stream_get_contents($handle); fclose($handle);
            preg_match_all('/Delivery phase: ([a-z_]+)/', $log, $matches);
            foreach ($matches[1] as $phase) { if (in_array($phase, self::PHASES, true)) { $history[] = $phase; } }
            if (str_contains($log, 'Delivery failed after activation started')) { $history[] = 'activating'; }
        }
        return array_values(array_unique($history));
    }

    private function legacyDrainRollback(string $stage, array $s, string $backup, array $history): bool
    {
        // One historical producer recorded its successful pre-migration rollback
        // under writer_drain. Preserve that journal; recognize only its exact,
        // independently checked control revision and absence of mutation evidence.
        if (basename($stage) !== '7c71850308fa744ae809f02bca96027727d4e974-49276725948-1'
            || $s['result'] !== 'rolled_back' || $s['phase'] !== 'writer_drain'
            || ($s['exit_code'] ?? null) !== 1 || $backup !== 'VERIFIED') { return false; }
        try {
            foreach (['deploy.sh' => 'e72104ad9da3d89ccaaaae889f3c9961504ff6f921a0d61022526d9be8ae164f',
                      'rollback.sh' => '9fdc5b2eedcfc9b7b8055ffe6e4a2b566d15df81cbdc6396edea7f4e9f4c370a'] as $file => $digest) {
                if (! hash_equals($digest, hash_file('sha256', $this->file($stage, 'control/'.$file)))) { return false; }
            }
            $meta = $this->json($stage.'/metadata.json');
            if (($meta['sha'] ?? '') !== $s['sha'] || ($meta['database_plan']['id'] ?? '') !== 'housing-20261214') { return false; }
            foreach (['DATABASE_CHANGED', 'database-validation.json', 'DATABASE_VALIDATION_FAILED', 'schema-backup-path', 'displaced'] as $name) {
                if (file_exists($stage.'/'.$name) || is_link($stage.'/'.$name)) { return false; }
            }
            if (file_exists($s['backup'].'/database') || is_link($s['backup'].'/database')) { return false; }
            if ($history !== ['acquiring_lock', 'lock_acquired', 'previous_release_check', 'worker_preflight',
                'preflight_verified', 'backing_up', 'backup_verified', 'maintenance', 'writer_drain']) { return false; }
            // This producer writes rolled_back only after backup/live comparisons
            // and stateless health succeed. DATABASE_PUBLISHED here opens the old
            // application during rollback; no database capture or migration began.
            return true;
        } catch (Throwable) { return false; }
    }

    private function releases(): void
    {
        $root = $this->base.'/.delivery/staging';
        if (! is_dir($root)) { return; }
        if (! is_readable($root) || ! is_executable($root)) { throw new RuntimeException(); }
        $directories = glob($root.'/*', GLOB_ONLYDIR);
        if ($directories === false || count($directories) > 200) { throw new RuntimeException(); }
        foreach ($directories as $stage) {
            $id = basename($stage);
            if (! self::releaseId($id) || is_link($stage)) { $this->reason('UNKNOWN', 'UNRECOGNIZED_STAGING_DIRECTORY'); continue; }
            if ($this->purpose === 'guard' && $id === $this->exclude) { continue; }
            $isTarget = in_array($this->purpose, ['recover', 'recover_guard'], true) && $id === $this->target;
            if (! is_file($stage.'/status.json')) {
                if (file_exists($stage.'/supervisor.pid') || file_exists($stage.'/worker.log') || is_dir($stage.'/displaced')) { $this->reason('UNKNOWN', 'LAUNCHED_RELEASE_WITHOUT_JOURNAL'); }
                $this->report['releases'][] = ['id' => $id, 'state' => 'NO_JOURNAL', 'transfer' => $this->transferState($stage)];
                continue;
            }
            try {
                $s = $this->json($stage.'/status.json');
                if (($s['sha'] ?? '') !== substr($id, 0, 40) || ($s['release_id'] ?? '') !== substr($id, 41) || ! in_array($s['result'] ?? '', ['running', 'failed', 'succeeded', 'rolled_back', 'rollback_failed'], true) || ! in_array($s['phase'] ?? '', self::PHASES, true) || ! is_int($s['worker_pid'] ?? null) || $s['worker_pid'] < 1) { throw new RuntimeException(); }
                if (isset($s['worker_start_ticks']) && ((! is_string($s['worker_start_ticks']) && ! is_int($s['worker_start_ticks'])) || ! ctype_digit((string) $s['worker_start_ticks']))) { throw new RuntimeException(); }
                $worker = $this->process($s['worker_pid'], 'worker', isset($s['worker_start_ticks']) ? (string) $s['worker_start_ticks'] : null);
                $pidfile = $stage.'/supervisor.pid';
                $supervisor = ! is_link($pidfile) && is_file($pidfile) && filesize($pidfile) <= 32 ? trim((string) @file_get_contents($pidfile)) : '';
                $supervisorState = 'UNKNOWN';
                if (! ctype_digit($supervisor) || (int) $supervisor < 1) { $this->reason('UNKNOWN', 'SUPERVISOR_RECORD_UNVERIFIED'); }
                elseif (! $this->ours((int) $supervisor)) { $supervisorState = $this->process((int) $supervisor, 'supervisor'); }
                else { $supervisorState = 'CURRENT_RECOVERY_SUPERVISOR'; }
                // Inspect surviving descendants, even if their own command no
                // longer contains a deployment script path.
                foreach ($this->processes as $pid => $p) {
                    $parent = $p['ppid']; $seen = [];
                    while ($parent > 0 && isset($this->processes[$parent]) && ! isset($seen[$parent])) {
                        if ($parent === $s['worker_pid'] && $worker === 'ACTIVE') { $this->process($pid, 'descendant', $p['start_ticks']); break; }
                        $seen[$parent] = true; $parent = $this->processes[$parent]['ppid'];
                    }
                }
                $history = $this->history($stage);
                $backup = $this->backup($s);
                $updated = is_string($s['updated_at'] ?? null) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-][0-9]{2}:[0-9]{2})\z/', $s['updated_at']) ? $s['updated_at'] : null;
                $this->report['releases'][] = ['id' => $id, 'result' => $s['result'], 'phase' => $s['phase'], 'worker_pid' => $s['worker_pid'], 'worker' => $worker, 'supervisor_pid' => ctype_digit($supervisor) ? (int) $supervisor : null, 'supervisor' => $supervisorState, 'journal_updated_at' => $updated, 'exit_code' => is_int($s['exit_code'] ?? null) ? $s['exit_code'] : null, 'history' => $history, 'backup' => $backup];
                if ($this->report['lock'] === 'ABSENT') { $this->lockSafe = false; $this->reason('UNKNOWN', 'LOCK_FILE_MISSING_WITH_DEPLOYMENT_HISTORY'); }
                if ($isTarget) {
                    $this->targetFound = true; $this->targetBackup = $backup === 'VERIFIED';
                    if (file_exists($stage.'/DATABASE_PUBLISHED')) { $this->targetBackup = false; }
                    if (in_array($s['result'], ['succeeded', 'rolled_back'], true) || in_array($s['phase'], self::EARLY, true)) { $this->targetBackup = false; }
                }
                if ($s['result'] === 'running') { if (! $isTarget) { $this->reason('UNKNOWN', 'PREVIOUS_JOURNAL_UNRESOLVED'); } }
                elseif ($s['result'] === 'rollback_failed' || ($s['result'] === 'failed' && ! in_array($s['phase'], self::EARLY, true))) { if (! $isTarget) { $this->reason('NO-GO', 'PREVIOUS_RELEASE_REQUIRES_RECOVERY'); } }
                elseif ($s['result'] === 'succeeded' && $s['phase'] !== 'complete') { $this->reason('UNKNOWN', 'INCONSISTENT_SUCCESS_JOURNAL'); }
                elseif ($s['result'] === 'rolled_back' && ($s['phase'] !== 'recovered' || $backup !== 'VERIFIED')) {
                    if ($this->legacyDrainRollback($stage, $s, $backup, $history)) {
                        $this->report['releases'][array_key_last($this->report['releases'])]['legacy_rollback_evidence'] = 'VERIFIED_PRE_MIGRATION';
                    } else { $this->reason('UNKNOWN', 'ROLLBACK_EVIDENCE_UNVERIFIED'); }
                }
                if (! in_array($s['result'], ['succeeded', 'rolled_back'], true) && (is_dir($stage.'/displaced') || in_array('activating', $history, true))) {
                    if (! $isTarget) { $this->reason('NO-GO', 'POSSIBLE_PARTIAL_ACTIVATION'); }
                }
            } catch (Throwable) { $this->reason('UNKNOWN', 'PRIVATE_JOURNAL_UNVERIFIED'); }
        }
    }

    private function transferState(string $stage): array
    {
        // An unlaunched stage may contain an interrupted upload. Its completeness
        // is information, never authorization to execute or reuse that release.
        try {
            $meta = $this->json($stage.'/metadata.json');
            $manifest = $this->file($stage, 'FILES.sha256');
            if (filesize($manifest) > 16777216 || ! hash_equals($meta['files_digest'] ?? '', hash_file('sha256', $manifest))) { throw new RuntimeException(); }
            $lines = file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (! $lines || count($lines) > 50000) { throw new RuntimeException(); }
            $present = $verified = $bytes = 0;
            foreach ($lines as $line) {
                if (! preg_match('/\A([a-f0-9]{64})  (laravel|public-build|public-static)\/(.+)\z/', $line, $m)) { throw new RuntimeException(); }
                try {
                    $path = $this->file($stage, $m[2].'/'.$m[3]);
                    $present++; $bytes += filesize($path);
                    if (hash_equals($m[1], hash_file('sha256', $path))) { $verified++; }
                } catch (Throwable) { /* Missing/unfinished files are expected here. */ }
            }
            return ['state' => $verified === count($lines) ? 'COMPLETE_UNLAUNCHED' : 'INCOMPLETE', 'expected_files' => count($lines), 'expected_payload_bytes' => is_int($meta['bytes'] ?? null) ? $meta['bytes'] : null, 'present_files' => $present, 'verified_files' => $verified, 'missing_or_invalid_files' => count($lines) - $verified, 'present_payload_bytes' => $bytes];
        } catch (Throwable) {
            return ['state' => 'UNVERIFIED', 'reason' => 'TRANSFER_METADATA_INCOMPLETE_OR_UNREADABLE'];
        }
    }

    private function application(): void
    {
        $app = $this->base.'/laravel'; $web = $this->base.'/public_html';
        $maintenance = file_exists($app.'/storage/framework/down') || file_exists($app.'/storage/framework/maintenance.php');
        $this->report['maintenance'] = $maintenance;
        if ($maintenance) { $this->reason('NO-GO', 'PRODUCTION_MAINTENANCE_ACTIVE'); }
        try {
            foreach (['app', 'bootstrap', 'config', 'database/migrations', 'database/seeders', 'database/factories', 'resources', 'routes', 'vendor', 'storage'] as $name) {
                if (! is_dir($app.'/'.$name) || is_link($app.'/'.$name) || realpath($app.'/'.$name) !== $app.'/'.$name) { throw new RuntimeException(); }
            }
            foreach (['artisan', 'vendor/autoload.php', 'bootstrap/app.php', 'composer.lock', '.env'] as $name) { $this->file($app, $name); }
            foreach (['index.php', '.htaccess'] as $name) { $this->file($web, $name); }
            if (! is_link($web.'/storage/gedung') || realpath($web.'/storage/gedung') !== $app.'/storage/app/public/gedung') { throw new RuntimeException(); }
            $manifest = $this->json($web.'/build/manifest.json');
            foreach (['resources/js/app.js', 'resources/css/app.css'] as $key) { if (empty($manifest[$key]['isEntry'])) { throw new RuntimeException(); } }
            foreach ($manifest as $entry) {
                foreach ([$entry['file'], ...($entry['css'] ?? []), ...($entry['assets'] ?? [])] as $asset) {
                    if (! is_string($asset) || filesize($this->file($web.'/build', $asset)) < 1) { throw new RuntimeException(); }
                }
            }
            $this->report['application_files'] = 'PRESENT'; $this->report['vite_manifest'] = 'VALID';
        } catch (Throwable) { $this->reason('NO-GO', 'APPLICATION_OR_BUILD_INCOMPLETE'); }
        $path = $this->base.'/.delivery/current.json';
        $this->report['current'] = null;
        if (file_exists($path)) {
            try {
                $current = $this->json($path);
                if (! preg_match('/\A[a-f0-9]{40}\z/', $current['sha'] ?? '') || ! preg_match('/\A[0-9]+-[0-9]+\z/', $current['release_id'] ?? '')) { throw new RuntimeException(); }
                $this->report['current'] = ['sha' => $current['sha'], 'release_id' => $current['release_id']];
                $stage = $this->base.'/.delivery/staging/'.$current['sha'].'-'.$current['release_id'];
                $meta = $this->json($stage.'/metadata.json');
                if (($meta['sha'] ?? '') !== $current['sha']) { throw new RuntimeException(); }
                $manifest = $this->file($stage, 'FILES.sha256');
                if (filesize($manifest) > 16777216) { throw new RuntimeException(); }
                if (! hash_equals($meta['files_digest'] ?? '', hash_file('sha256', $manifest))) { throw new RuntimeException(); }
                $lines = file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                if (! $lines || count($lines) > 50000) { throw new RuntimeException(); }
                foreach ($lines as $line) {
                    if (! preg_match('/\A([a-f0-9]{64})  (laravel|public-build|public-static)\/(.+)\z/', $line, $m)) { throw new RuntimeException(); }
                    $prefix = ['laravel' => 'laravel/', 'public-build' => 'public_html/build/', 'public-static' => 'public_html/'][$m[2]];
                    if (! hash_equals($m[1], hash_file('sha256', $this->file($this->base, $prefix.$m[3])))) { throw new RuntimeException(); }
                }
                $this->report['current_integrity'] = 'VERIFIED';
            } catch (Throwable) { $this->reason('NO-GO', 'CURRENT_RELEASE_INTEGRITY_UNVERIFIED'); }
        } else {
            foreach ($this->report['releases'] as $r) { if (($r['result'] ?? '') === 'succeeded') { $this->reason('UNKNOWN', 'SUCCESS_WITHOUT_CURRENT_RELEASE_RECORD'); } }
        }
        $this->report['up_http'] = ctype_digit($this->http) ? (int) $this->http : 0;
        if ($this->report['up_http'] !== 200) { $this->reason($this->report['up_http'] === 0 ? 'UNKNOWN' : 'NO-GO', 'STATELESS_UP_NOT_HEALTHY'); }
    }

    public function run(string $snapshot): array
    {
        if (realpath($this->base) !== $this->base || ! is_dir($this->base.'/laravel') || ($this->exclude !== '' && ! self::releaseId($this->exclude)) || ($this->target !== '' && ! self::releaseId($this->target)) || ! in_array($this->purpose, ['observe', 'guard', 'recover', 'recover_guard'], true)) { throw new RuntimeException(); }
        foreach (['laravel', 'public_html'] as $root) { if (is_link($this->base.'/'.$root) || realpath($this->base.'/'.$root) !== $this->base.'/'.$root) { throw new RuntimeException(); } }
        if (! is_readable($this->base) || ! is_executable($this->base)) { throw new RuntimeException(); }
        foreach (['.delivery', '.delivery/staging', '.delivery/backups'] as $name) {
            $path = $this->base.'/'.$name;
            if (is_link($path) || (file_exists($path) && (! is_dir($path) || ! is_readable($path) || ! is_executable($path)))) { throw new RuntimeException(); }
        }
        $this->snapshot($snapshot); $this->lock();
        foreach ($this->processes as $pid => $p) {
            if ($p['lock_held'] === 'deleted') { $this->reason('NO-GO', 'DELETED_LOCK_INODE_STILL_OPEN'); $this->processSafe = false; }
            if ($this->ours($pid)) { continue; }
            if ($p['release'] !== '-' || $p['lock_held'] !== '0') { $this->process($pid, $p['lock_held'] !== '0' ? 'lock-holder' : 'deployment-process', $p['start_ticks']); }
        }
        $this->report['lock_holder_pids'] = array_values(array_map('intval', array_keys(array_filter($this->processes, fn ($p) => $p['lock_held'] !== '0' && ! $this->ours($p['pid'])))));
        if (($this->report['lock'] ?? '') === 'BUSY' && ! $this->report['lock_holder_pids']) { $this->reason('UNKNOWN', 'LOCK_HOLDER_NOT_IDENTIFIED'); }
        $this->releases(); $this->application();
        if (in_array($this->purpose, ['recover', 'recover_guard'], true)) {
            $this->report['recovery_readiness'] = $this->targetFound && $this->targetBackup && $this->processSafe && $this->lockSafe && $this->visible ? 'GO' : 'UNKNOWN';
            if (! $this->targetBackup) { $this->report['recovery_readiness'] = 'NO-GO'; }
            // Only the target's repairable application symptoms can be bypassed
            // for recovery. Other unknown evidence cannot authorize any writes.
            $repairable = ['PRODUCTION_MAINTENANCE_ACTIVE', 'STATELESS_UP_NOT_HEALTHY', 'CURRENT_RELEASE_INTEGRITY_UNVERIFIED', 'APPLICATION_OR_BUILD_INCOMPLETE', 'SUCCESS_WITHOUT_CURRENT_RELEASE_RECORD'];
            if (array_diff($this->report['reasons'], $repairable)) { $this->report['recovery_readiness'] = 'UNKNOWN'; }
            if (! $this->targetBackup) { $this->report['recovery_readiness'] = 'NO-GO'; $this->report['reasons'][] = 'RECOVERY_BACKUP_OR_TARGET_NOT_ELIGIBLE'; }
        }
        $this->report['reasons'] = array_values(array_unique($this->report['reasons']));
        if ($this->report['verdict'] === 'GO') { $this->report['reasons'][] = 'NO_UNRESOLVED_RELEASE_OR_ACTIVE_DEPLOYMENT_OBSERVED'; }
        $this->report['processes'] = array_values($this->report['processes']);
        $this->report['next_action'] = $this->report['verdict'] === 'GO' ? 'Review this snapshot; actual activation must recheck under its exclusive lock.' : 'Do not deploy or delete locks; inspect the reported release or request authorized recovery.';
        if (in_array($this->purpose, ['recover', 'recover_guard'], true)) {
            $this->report['next_action'] = $this->report['recovery_readiness'] === 'GO' ? 'Recovery preparation passed; explicit recovery authorization and the locked recheck are still required.' : 'Do not recover; resolve the unsafe or incomplete evidence without deleting locks.';
        }
        $this->report['checked_at'] = gmdate('c');
        return $this->report;
    }
}

try {
    // -r evaluates the trusted source; argv[1] is its base64 source, not a path.
    [, , $base, $exclude, $owner, $purpose, $target, $http] = $argv;
    $report = (new DeliveryDiagnostics($base, $exclude, (int) $owner, $purpose, $target, $http))->run(stream_get_contents(STDIN));
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    $decision = in_array($purpose, ['recover', 'recover_guard'], true) ? $report['recovery_readiness'] : $report['verdict'];
    exit($decision === 'GO' ? 0 : ($decision === 'NO-GO' ? 2 : 3));
} catch (Throwable) {
    echo '{"verdict":"UNKNOWN","reasons":["DIAGNOSTIC_EVIDENCE_UNREADABLE"],"recovery_readiness":"UNKNOWN","next_action":"Do not deploy; request operator inspection."}'.PHP_EOL;
    exit(3);
}
