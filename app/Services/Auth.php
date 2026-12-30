<?php
declare(strict_types=1);

namespace App\Services;

final class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $name = Config::get('app', 'session_name', 'cw_session');
            session_name($name);
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function user(): ?array
    {
        self::start();
        if (!isset($_SESSION['user']['id'])) {
            return null;
        }
        // Re-validate the session against the database once per request so that
        // suspended/deleted users are logged out immediately and role changes apply at once.
        static $refreshed = false;
        if (!$refreshed) {
            $refreshed = true;
            $fresh = \App\Models\User::find((int)$_SESSION['user']['id']);
            if (!$fresh || ($fresh['status'] ?? '') !== 'active') {
                self::logout();
                return null;
            }
            $_SESSION['user'] = [
                'id' => (int)$fresh['id'],
                'name' => $fresh['name'],
                'email' => $fresh['email'],
                'role' => $fresh['role_name'] ?? 'Staff/User',
                'role_id' => (int)($fresh['role_id'] ?? 0),
            ];
        }
        return $_SESSION['user'] ?? null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int)$u['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function login(array $user): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role_name'] ?? $user['role'] ?? 'Staff/User',
            'role_id' => (int)($user['role_id'] ?? 0),
        ];
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: index.php?route=login');
            exit;
        }
    }

    public static function hasRole(array $roles): bool
    {
        $u = self::user();
        if (!$u) return false;
        return in_array($u['role'], $roles, true);
    }

    public static function requireRole(array $roles): void
    {
        self::requireLogin();
        if (!self::hasRole($roles)) {
            http_response_code(403);
            echo 'Forbidden';
            exit;
        }
    }
}
