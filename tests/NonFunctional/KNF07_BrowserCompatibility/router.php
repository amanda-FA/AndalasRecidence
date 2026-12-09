<?php
// Only the dedicated localhost testing server may use this router.
require dirname(__DIR__).'/bootstrap.php';
use Tests\NonFunctional\Support\Environment;

$app = Environment::application();
$identity = Environment::guard();
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($uri === '/__knf/health') {
    header('Content-Type: application/json');
    echo json_encode(['environment' => $app->environment(), 'database' => $identity]); return;
}
$file = realpath(Environment::root().'/public/'.rawurldecode($uri));
$public = realpath(Environment::root().'/public');
if ($file && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file) && pathinfo($file, PATHINFO_EXTENSION) !== 'php') return false;
$app->make(\Illuminate\Foundation\Vite::class)->useHotFile(dirname(__DIR__).'/.local/unused-vite.hot');
$app->handleRequest(\Illuminate\Http\Request::capture());
