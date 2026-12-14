<?php

// Writer drain proof: never infers completion merely from an elapsed timeout.
function delivery_processes(string $control = ""): array
{
    $process = proc_open(['ps', '-ww', '-u', (string) posix_geteuid(), '-o', 'pid=,comm=,args='],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Process visibility unavailable.');
    fclose($pipes[0]); $text = stream_get_contents($pipes[1]); fclose($pipes[1]);
    stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException('Process listing failed.');
    $out = [];
    foreach (explode("\n", $text) as $line) {
        if (!preg_match('/^\s*(\d+)\s+(\S+)\s+(.*)$/', $line, $m)
            || !str_contains(strtolower($m[2]), 'php') || (int)$m[1] === getmypid()) continue;
        if ($control !== '' && str_contains($m[3], $control.'/status.php')) continue;
        $status = @file_get_contents('/proc/'.$m[1].'/status');
        $stat = @file_get_contents('/proc/'.$m[1].'/stat');
        if ($status === false || $stat === false) {
            if (!is_dir('/proc/'.$m[1])) continue;
            throw new RuntimeException('PHP process identity unknown.');
        }
        $end = strrpos($stat, ') '); $fields = preg_split('/\s+/', substr($stat, $end + 2));
        if (!preg_match('/^Threads:\s+(\d+)/m', $status, $threads) || (int)$threads[1] !== 1) {
            throw new RuntimeException('Concurrent PHP threads cannot be drained by PID proof.');
        }
        if (!str_contains(strtolower($m[2]), 'lsphp')) {
            throw new RuntimeException('Unexpected PHP CLI/background process; drain is not proven.');
        }
        $out[$m[1]] = ['ticks' => $fields[19] ?? '', 'state' => $fields[0] ?? ''];
    }
    return $out;
}

function delivery_drained(array $initial, array $current, array $acknowledged): bool
{
    foreach ($initial as $pid => $process) {
        if (!isset($current[$pid]) || $current[$pid]['ticks'] !== $process['ticks']
            || in_array($current[$pid]['state'], ['Z', 'X'], true)) continue;
        // The same single-thread PHP worker served our new maintenance request.
        // Consequently its preceding request has ended; mere idle titles are insufficient.
        if (!in_array((int)$pid, $acknowledged, true)) return false;
    }
    return true;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        [, $mode, $stage, $app] = $argv;
        if (is_link($stage) || !is_dir($stage) || !is_file($app.'/storage/framework/down')) {
            throw new RuntimeException('Maintenance/path verification failed.');
        }
        if ($mode === 'capture') {
            $nonce = bin2hex(random_bytes(32));
            $file = $app.'/storage/framework/maintenance.php';
            if (!is_file($file) || is_link($file)) throw new RuntimeException('Rendered maintenance missing.');
            $original = file_get_contents($file);
            $prefix = '<?php if (hash_equals('.var_export($nonce, true).', $_SERVER["HTTP_X_DELIVERY_DRAIN"] ?? "")) { header("X-Delivery-Worker: ".getmypid()); header("X-Delivery-Proof: ".'.var_export($nonce, true).'); header("Cache-Control: no-store, private"); usleep(200000); } ?>';
            usleep(1100000);
            file_put_contents($file.'.delivery-next', $prefix.$original);
            rename($file.'.delivery-next', $file);
            copy($file, $stage.'/maintenance.php');
            file_put_contents($stage.'/writer-nonce', $nonce);
            file_put_contents($stage.'/writer-initial.json', json_encode(delivery_processes($stage.'/control'), JSON_THROW_ON_ERROR));
            file_put_contents($stage.'/writer-acks.json', '[]');
        } elseif ($mode === 'check') {
            $initial = json_decode(file_get_contents($stage.'/writer-initial.json'), true, 512, JSON_THROW_ON_ERROR);
            $acks = json_decode(file_get_contents($stage.'/writer-acks.json'), true, 512, JSON_THROW_ON_ERROR);
            exit(delivery_drained($initial, delivery_processes($stage.'/control'), $acks) ? 0 : 2);
        } else throw new RuntimeException('Unknown writer action.');
    } catch (Throwable) {
        fwrite(STDERR, "Writer visibility/proof is incomplete; no database changes allowed.\n"); exit(3);
    }
}
