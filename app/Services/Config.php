<?php
declare(strict_types=1);

namespace App\Services;

final class Config
{
    public static function get(string $file, ?string $key = null, mixed $default = null): mixed
    {
        $path = dirname(__DIR__, 2) . '/config/' . $file . '.php';
        if (!is_file($path)) return $default;
        $data = require $path;
        if ($key === null) return $data;
        $segments = explode('.', $key);
        foreach ($segments as $seg) {
            if (is_array($data) && array_key_exists($seg, $data)) {
                $data = $data[$seg];
            } else {
                return $default;
            }
        }
        return $data;
    }
}
