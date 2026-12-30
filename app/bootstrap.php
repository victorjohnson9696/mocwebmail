<?php
declare(strict_types=1);

use App\Services\Config;

// Load optional .env file (KEY=VALUE per line) into the environment for getenv() use.
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (str_starts_with($line, 'export ')) $line = substr($line, 7);
        $pos = strpos($line, '=');
        if ($pos === false) continue;
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        $val = trim($val, "\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
        }
    }
}

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
} else {
    // Minimal PSR-4 autoloader fallback (works when composer install hasn't been run yet for app classes)
    spl_autoload_register(function (string $class): void {
        $prefix = 'App\\';
        $baseDir = __DIR__ . '/';
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) return;
        $relative = str_replace('\\', '/', substr($class, $len));
        $file = $baseDir . $relative . '.php';
        if (is_file($file)) require $file;
    });
}

date_default_timezone_set(Config::get('app', 'timezone', 'UTC'));

$appDebug = (bool)Config::get('app', 'debug', false);
if ($appDebug) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
}

// Ensure storage dirs exist
foreach ([Config::get('app', 'storage_path'), Config::get('app', 'upload_path'), dirname(Config::get('app', 'log_path'))] as $dir) {
    if ($dir && !is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}
