<?php
// Minimal autoloader used when Composer has not been run.
// Running `composer install` will overwrite this file with Composer's generated autoloader.

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__) . '/app/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) === 0) {
        $relative = str_replace('\\', '/', substr($class, $len));
        $file = $baseDir . $relative . '.php';
        if (is_file($file)) {
            require $file;
        }
        return;
    }
    $pmPrefix = 'PHPMailer\\PHPMailer\\';
    $pmLen = strlen($pmPrefix);
    if (strncmp($pmPrefix, $class, $pmLen) === 0) {
        $relative = str_replace('\\', '/', substr($class, $pmLen));
        $file = __DIR__ . '/phpmailer/phpmailer/src/' . $relative . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
