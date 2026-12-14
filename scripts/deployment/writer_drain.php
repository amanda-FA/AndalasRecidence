<?php

// Writer drain proof: never infers completion merely from an elapsed timeout.
function delivery_lsapi_manager(array $data): bool
{
    return ($data['sid'] ?? 0) === ($data['pid'] ?? -1)
        && ($data['threads'] ?? 0) === 1 && ($data['args'] ?? '') === 'lsphp'
        && preg_match('~^/opt/alt/php8[23]/usr/bin/lsphp$~', $data['exe'] ?? '') === 1
        && ($data['cwd'] ?? '') === dirname($data['exe'])
        && ctype_digit((string)($data['children'] ?? '')) && (int)$data['children'] > 1;
}

// A runner in shared hosting may see the account's LSAPI manager but not
// the web server that started it. In that case require a nonce-proven child
// plus the live kernel relationship to that same native PHP binary.
function delivery_lsapi_parent_proven(int $pid, array $process, array $current, array $parentProofs): bool
{
    $children = $parentProofs[$pid] ?? [];
    if (! ($process['manager'] ?? false) || ! is_array($children) || $children === []) return false;
    if ($process['ppid'] === 1) return true;
    if ($process['ppid'] < 2 || ! $process['upstream_hidden']) return false;
    foreach ($children as $childPid => $proven) {
        $child = $current[$childPid] ?? null;
        if ($proven === true && $child !== null && $childPid !== $pid && $child['ppid'] === $pid
            && $child['exe'] === $process['exe'] && ctype_digit($child['ticks'])
            && ctype_digit($process['ticks']) && (int) $child['ticks'] >= (int) $process['ticks']
            && ! in_array($child['state'], ['Z', 'X'], true)) return true;
    }
    return false;
}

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
        $environment = @file_get_contents('/proc/'.$m[1].'/environ'); $children = '';
        if ($environment !== false) foreach (explode("\0", $environment) as $item) {
            if (preg_match('/^(?:PHP_)?LSAPI_CHILDREN=([0-9]+)$/', $item, $value)) $children = $value[1];
        }
        $ppid = (int) ($fields[1] ?? 0);
        $exe = @readlink('/proc/'.$m[1].'/exe') ?: '';
        $manager = delivery_lsapi_manager(['pid'=>(int)$m[1],
            'sid'=>(int)($fields[3] ?? 0), 'threads'=>(int)$threads[1], 'args'=>trim($m[3]),
            'exe'=>$exe, 'cwd'=>@readlink('/proc/'.$m[1].'/cwd') ?: '',
            'children'=>$children]);
        $out[$m[1]] = ['ticks' => $fields[19] ?? '', 'state' => $fields[0] ?? '', 'manager' => $manager,
            'ppid' => $ppid, 'exe' => $exe, 'upstream_hidden' => $ppid > 1 && ! is_dir('/proc/'.$ppid)];
    }
    return $out;
}

function delivery_drained(array $initial, array $current, array $acknowledged, array $parentProofs = []): bool
{
    foreach ($initial as $pid => $process) {
        if (!isset($current[$pid]) || $current[$pid]['ticks'] !== $process['ticks']
            || in_array($current[$pid]['state'], ['Z', 'X'], true)) continue;
        // Only a native ProcessGroup manager, proven as parent by our nonce-gated
        // pre-bootstrap litespeed request, is exempt. Every old child is still checked.
        if (delivery_lsapi_parent_proven($pid, $current[$pid], $current, $parentProofs)) continue;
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
            $prefix = '<?php if (hash_equals('.var_export($nonce, true).', $_SERVER["HTTP_X_DELIVERY_DRAIN"] ?? "")) { header("X-Delivery-Worker: ".getmypid()); header("X-Delivery-Parent: ".(function_exists("posix_getppid") ? posix_getppid() : 0)); header("X-Delivery-SAPI: ".PHP_SAPI); header("X-Delivery-Proof: ".'.var_export($nonce, true).'); header("Cache-Control: no-store, private"); usleep(200000); } ?>';
            usleep(1100000);
            file_put_contents($file.'.delivery-next', $prefix.$original);
            rename($file.'.delivery-next', $file);
            copy($file, $stage.'/maintenance.php');
            file_put_contents($stage.'/writer-nonce', $nonce);
            file_put_contents($stage.'/writer-initial.json', json_encode(delivery_processes($stage.'/control'), JSON_THROW_ON_ERROR));
            file_put_contents($stage.'/writer-acks.json', '[]');
            file_put_contents($stage.'/writer-parents.json', '{}');
        } elseif ($mode === 'check') {
            $initial = json_decode(file_get_contents($stage.'/writer-initial.json'), true, 512, JSON_THROW_ON_ERROR);
            $acks = json_decode(file_get_contents($stage.'/writer-acks.json'), true, 512, JSON_THROW_ON_ERROR);
            $parents = json_decode(file_get_contents($stage.'/writer-parents.json'), true, 512, JSON_THROW_ON_ERROR);
            exit(delivery_drained($initial, delivery_processes($stage.'/control'), $acks, $parents) ? 0 : 2);
        } else throw new RuntimeException('Unknown writer action.');
    } catch (Throwable) {
        fwrite(STDERR, "Writer visibility/proof is incomplete; no database changes allowed.\n"); exit(3);
    }
}
