<?php

// Local import helper: plaintext passwords are accepted on stdin and never logged.
$request = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$existing = array_column($request['existing'], null, 'email');
$rows = [];
foreach ($request['users'] as $row) {
    $password = $row['password_awal'];
    $previous = $existing[$row['email']]['password_hash'] ?? null;
    $row['password_hash'] = $previous && password_verify($password, $previous)
        ? $previous
        : password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    unset($row['password_awal']);
    $rows[] = $row;
}
echo json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
