<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Models\EmailLog;
use App\Services\Auth;
use App\Services\Config;
use App\Services\Csrf;
use App\Services\Database;
use App\Services\Mailer;
use App\Services\View;

final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            header('Location: index.php?route=dashboard');
            return;
        }
        View::render('auth/login', ['title' => 'Sign in', 'error' => $_SESSION['flash_error'] ?? null], null);
        unset($_SESSION['flash_error']);
    }

    public function login(): void
    {
        Csrf::requireValid();
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            $_SESSION['flash_error'] = 'Email and password are required.';
            header('Location: index.php?route=login');
            return;
        }

        $user = User::findByEmail($email);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            EmailLog::add(null, null, null, 'login_failed', 'failure', 'Email: ' . $email);
            $_SESSION['flash_error'] = 'Invalid email or password.';
            header('Location: index.php?route=login');
            return;
        }
        if (($user['status'] ?? '') !== 'active') {
            $_SESSION['flash_error'] = 'Your account is suspended. Contact an administrator.';
            header('Location: index.php?route=login');
            return;
        }

        Auth::login($user);
        User::touchLogin((int)$user['id']);
        EmailLog::add((int)$user['id'], null, null, 'login', 'success', 'User logged in');

        header('Location: index.php?route=dashboard');
    }

    public function logout(): void
    {
        $uid = Auth::id();
        if ($uid) {
            EmailLog::add($uid, null, null, 'logout', 'success', 'User logged out');
        }
        Auth::logout();
        header('Location: index.php?route=login');
    }

    public function forgotForm(): void
    {
        View::render('auth/forgot', ['title' => 'Reset password', 'message' => $_SESSION['flash_msg'] ?? null, 'error' => $_SESSION['flash_error'] ?? null], null);
        unset($_SESSION['flash_msg'], $_SESSION['flash_error']);
    }

    public function forgot(): void
    {
        Csrf::requireValid();
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        // Always respond the same to avoid account enumeration. The reset link is
        // only ever delivered by email to the address on file, never rendered in the browser.
        $_SESSION['flash_msg'] = 'If an account exists for that address, password reset instructions have been sent. Please check your inbox (and spam folder).';
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $user = User::findByEmail($email);
            if ($user && ($user['status'] ?? '') === 'active') {
                $token = bin2hex(random_bytes(32));
                $hash = hash('sha256', $token);
                $expires = (new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
                $pdo = Database::pdo();
                // Invalidate any previous unused tokens for this user.
                $pdo->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL')->execute([(int)$user['id']]);
                $stmt = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?,?,?)');
                $stmt->execute([(int)$user['id'], $hash, $expires]);

                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
                $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
                $base = $scheme . '://' . $host . $dir . '/index.php';
                $link = $base . '?route=password/reset&token=' . $token . '&email=' . rawurlencode($email);

                $appName = (string)Config::get('app', 'name', 'Company Webmail');
                $safeName = htmlspecialchars((string)($user['name'] ?? ''), ENT_QUOTES, 'UTF-8');
                $html = '<p>Hello ' . $safeName . ',</p>'
                    . '<p>We received a request to reset the password for your ' . htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') . ' account.</p>'
                    . '<p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Reset your password</a></p>'
                    . '<p>This link expires in 1 hour and can only be used once. If you did not request a reset, you can ignore this email.</p>';
                $text = "Hello " . ($user['name'] ?? '') . ",\n\nReset your password using this link (valid for 1 hour):\n" . $link . "\n\nIf you did not request this, ignore this email.";
                $result = Mailer::sendSystem($email, (string)($user['name'] ?? ''), 'Reset your ' . $appName . ' password', $html, $text);
                if (!empty($result['ok'])) {
                    EmailLog::add((int)$user['id'], null, null, 'password_reset_requested', 'success', 'Reset link emailed');
                } else {
                    EmailLog::add((int)$user['id'], null, null, 'password_reset_requested', 'failure', 'Reset email could not be sent: ' . ($result['error'] ?? ''));
                }
            }
        }
        header('Location: index.php?route=password/forgot');
    }

    public function resetForm(): void
    {
        $token = (string)($_GET['token'] ?? '');
        $email = strtolower(trim((string)($_GET['email'] ?? '')));
        $valid = false;
        if ($token !== '' && $email !== '') {
            $user = User::findByEmail($email);
            if ($user) {
                $stmt = Database::pdo()->prepare('SELECT id FROM password_resets WHERE user_id=? AND token_hash=? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() LIMIT 1');
                $stmt->execute([(int)$user['id'], hash('sha256', $token)]);
                $valid = (bool)$stmt->fetch(\PDO::FETCH_ASSOC);
            }
        }
        if (!$valid) {
            $_SESSION['flash_error'] = 'This password reset link is invalid or has expired. Please request a new one.';
            header('Location: index.php?route=password/forgot');
            return;
        }
        View::render('auth/reset', ['title' => 'Set new password', 'token' => $token, 'email' => $email, 'error' => $_SESSION['flash_error'] ?? null], null);
        unset($_SESSION['flash_error']);
    }

    public function reset(): void
    {
        Csrf::requireValid();
        $email = trim((string)($_POST['email'] ?? ''));
        $token = (string)($_POST['token'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');

        if ($email === '' || $token === '' || $password === '') {
            $_SESSION['flash_error'] = 'All fields are required.';
            header('Location: index.php?route=password/reset&token=' . urlencode($token) . '&email=' . urlencode($email));
            return;
        }
        if ($password !== $confirm || strlen($password) < 8) {
            $_SESSION['flash_error'] = 'Passwords must match and be at least 8 characters.';
            header('Location: index.php?route=password/reset&token=' . urlencode($token) . '&email=' . urlencode($email));
            return;
        }
        $user = User::findByEmail($email);
        if (!$user) {
            $_SESSION['flash_error'] = 'Invalid or expired reset token.';
            header('Location: index.php?route=password/forgot');
            return;
        }
        $hash = hash('sha256', $token);
        $stmt = Database::pdo()->prepare('SELECT * FROM password_resets WHERE user_id=? AND token_hash=? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1');
        $stmt->execute([(int)$user['id'], $hash]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            $_SESSION['flash_error'] = 'Invalid or expired reset token.';
            header('Location: index.php?route=password/forgot');
            return;
        }
        User::updatePassword((int)$user['id'], password_hash($password, PASSWORD_DEFAULT));
        $upd = Database::pdo()->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id=?');
        $upd->execute([(int)$row['id']]);
        EmailLog::add((int)$user['id'], null, null, 'password_reset', 'success', 'Password reset completed');
        $_SESSION['flash_msg'] = 'Password updated. You can sign in now.';
        header('Location: index.php?route=login');
    }
}
