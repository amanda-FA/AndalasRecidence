<?php

try {
    [$script, $root, $manifest, $layout, $encoded] = $argv;
    $metadata = json_decode(base64_decode($encoded, true), true, 512, JSON_THROW_ON_ERROR);
    if (! hash_equals($metadata['files_digest'], hash_file('sha256', $manifest))) {
        throw new RuntimeException('Checksum manifest digest mismatch.');
    }
    $lines = file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (! $lines) {
        throw new RuntimeException('Empty checksum manifest.');
    }
    foreach ($lines as $line) {
        if (! preg_match('/\A([0-9a-f]{64})  (.+)\z/', $line, $match)) {
            throw new RuntimeException('Invalid release checksum manifest.');
        }
        $name = $match[2];
        if (str_contains($name, '..') || str_contains($name, '\\') || str_starts_with($name, '/')) {
            throw new RuntimeException('Unsafe checksum path.');
        }
        if ($layout === 'live') {
            if (str_starts_with($name, 'laravel/')) {
                $name = 'laravel/'.substr($name, 8);
            } elseif (str_starts_with($name, 'public-build/')) {
                $name = 'public_html/build/'.substr($name, 13);
            } elseif (str_starts_with($name, 'public-static/')) {
                $name = 'public_html/'.substr($name, 14);
            } else {
                throw new RuntimeException('Unknown managed checksum namespace.');
            }
        }
        $path = $root.'/'.$name;
        if (! is_file($path) || is_link($path) || ! hash_equals($match[1], hash_file('sha256', $path))) {
            throw new RuntimeException('Release checksum verification failed.');
        }
    }
    $build = $layout === 'live' ? $root.'/public_html/build' : $root.'/public-build';
    $data = json_decode(file_get_contents($build.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach (['resources/css/app.css', 'resources/js/app.js'] as $key) {
        if (empty($data[$key]['isEntry'])) {
            throw new RuntimeException('Missing Vite entrypoint.');
        }
    }
    foreach ($data as $entry) {
        foreach ([$entry['file'], ...($entry['css'] ?? []), ...($entry['assets'] ?? [])] as $asset) {
            if (! is_string($asset) || str_starts_with($asset, '/') || str_contains($asset, '..')
                || str_contains($asset, '\\') || ! is_file($build.'/'.$asset)
                || is_link($build.'/'.$asset) || filesize($build.'/'.$asset) === 0) {
                throw new RuntimeException('Invalid Vite asset.');
            }
        }
    }
    echo "Managed file checksums and Vite manifest verified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Managed file or Vite verification failed.\n");
    exit(1);
}
