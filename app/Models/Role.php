<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\Database;

final class Role
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM roles ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function findByName(string $name): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM roles WHERE name = ? LIMIT 1');
        $stmt->execute([$name]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
