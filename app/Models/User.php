<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\Database;
use PDO;

final class User
{
    public static function findByEmail(string $email): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function all(): array
    {
        $stmt = Database::pdo()->query('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.created_at DESC');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare('INSERT INTO users (role_id, name, email, password_hash, status) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([
            $data['role_id'],
            $data['name'],
            $data['email'],
            $data['password_hash'],
            $data['status'] ?? 'active',
        ]);
        return (int)Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET role_id=?, name=?, email=?, status=? WHERE id=?');
        $stmt->execute([$data['role_id'], $data['name'], $data['email'], $data['status'], $id]);
    }

    public static function updatePassword(int $id, string $hash): void
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET password_hash=? WHERE id=?');
        $stmt->execute([$hash, $id]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM users WHERE id=?');
        $stmt->execute([$id]);
    }

    public static function touchLogin(int $id): void
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET last_login_at = NOW() WHERE id=?');
        $stmt->execute([$id]);
    }

    public static function count(): int
    {
        return (int)Database::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }
}
