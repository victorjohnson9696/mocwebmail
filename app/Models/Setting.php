<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\Database;
use PDO;

final class Setting
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM email_settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return $default;
        $val = $row['setting_value'];
        $decoded = json_decode((string)$val, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $val;
    }

    public static function set(string $key, mixed $value): void
    {
        $stored = is_array($value) ? json_encode($value) : (string)$value;
        $stmt = Database::pdo()->prepare('INSERT INTO email_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $stmt->execute([$key, $stored]);
    }
}
