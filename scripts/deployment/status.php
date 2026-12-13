<?php

// Read only. Missing/inaccessible/reused PIDs mean uncertainty, never permission
// to deploy again or recover a release which may still be running.
try {
    [$script, $path, $sha, $release] = $argv;
    $read = static function () use ($path, $sha, $release): array {
        $s = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (($s['sha'] ?? null) !== $sha || ($s['release_id'] ?? null) !== $release
            || ! in_array($s['result'] ?? null, ['running', 'succeeded', 'failed', 'rolled_back', 'rollback_failed'], true)
            || ! preg_match('/\A[a-z_]+\z/', $s['phase'] ?? '')
            || ! is_int($s['worker_pid'] ?? null) || $s['worker_pid'] < 1
            || ($s['result'] === 'succeeded' && $s['phase'] !== 'complete')) {
            throw new RuntimeException('Invalid private journal identity/state.');
        }
        return $s;
    };
    $s = $read();
    if ($s['result'] === 'running') {
        $stat = @file_get_contents('/proc/'.$s['worker_pid'].'/stat');
        $end = $stat === false ? false : strrpos($stat, ') ');
        $fields = $end === false ? [] : preg_split('/\s+/', substr($stat, $end + 2));
        $alive = isset($s['worker_start_ticks'], $fields[19])
            && (string) $s['worker_start_ticks'] === $fields[19]
            && ! in_array($fields[0], ['Z', 'X'], true);
        if (! $alive) {
            // Worker may have published its terminal result since our first read.
            $s = $read();
            if ($s['result'] === 'running') {
                $s['result'] = 'unknown';
            }
        }
    }
    echo $s['result'].' '.$s['phase'].PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "Private journal cannot be verified; worker state is unknown. Inspect it privately before recovery.\n");
    exit(1);
}
