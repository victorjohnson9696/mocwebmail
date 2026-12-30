<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\Auth;
use App\Services\Config;
use App\Services\Logger;

Auth::start();

$route = $_GET['route'] ?? '';
$route = trim($route, '/');
if ($route === '') {
    $route = Auth::check() ? 'dashboard' : 'login';
}

// Until the app is installed (installer wrote config/database.local.php or DB_* env vars are provided),
// send every request to the web installer instead of failing on a missing database connection.
$installed = is_file(dirname(__DIR__) . '/config/database.local.php') || getenv('DB_DATABASE') !== false;
if (!$installed && $route !== 'install') {
    header('Location: index.php?route=install');
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$routes = require dirname(__DIR__) . '/routes/web.php';

$handler = $routes[$method][$route] ?? null;

if (!$handler) {
    // basic fallback for unknown routes
    http_response_code(404);
    $appName = htmlspecialchars(Config::get('app', 'name', 'Company Webmail'));
    echo "<!doctype html><html><head><meta charset='utf-8'><title>404 - {$appName}</title>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head>
    <body class='bg-dark text-light d-flex align-items-center justify-content-center' style='min-height:100vh'>
    <div class='text-center'><h1 class='display-5'>404</h1><p class='text-secondary'>Page not found.</p>
    <a class='btn btn-primary' href='index.php'>Go home</a></div></body></html>";
    exit;
}

try {
    [$class, $action] = $handler;
    $controller = new $class();
    $controller->$action();
} catch (Throwable $e) {
    Logger::error('Unhandled exception', ['error' => $e->getMessage(), 'route' => $route, 'trace' => $e->getTraceAsString()]);
    http_response_code(500);
    $debug = (bool)Config::get('app', 'debug', false);
    $msg = $debug ? htmlspecialchars($e->getMessage()) : 'An unexpected error occurred.';
    echo "<!doctype html><html><head><meta charset='utf-8'><title>Error</title>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head>
    <body class='bg-dark text-light p-5'><div class='container'><h3>Application Error</h3>
    <p class='text-secondary'>{$msg}</p><a href='index.php' class='btn btn-outline-light'>Back</a></div></body></html>";
}
