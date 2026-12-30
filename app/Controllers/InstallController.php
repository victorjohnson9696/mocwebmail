<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\Csrf;
use App\Services\View;
use PDO;
use PDOException;

final class InstallController
{
    public function index(): void
    {
        $checks = [
            'PHP >= 8.2' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'PDO MySQL extension' => extension_loaded('pdo_mysql'),
            'OpenSSL extension' => extension_loaded('openssl'),
            'IMAP extension (required for receiving mail)' => extension_loaded('imap'),
            'mbstring extension' => extension_loaded('mbstring'),
        ];
        $alreadyInstalled = is_file(dirname(__DIR__, 2) . '/config/database.local.php');

        $flash = $_SESSION['install_flash'] ?? null;
        unset($_SESSION['install_flash']);

        View::render('install/index', [
            'title' => 'Install',
            'checks' => $checks,
            'alreadyInstalled' => $alreadyInstalled,
            'flash' => $flash,
        ], null);
    }

    public function install(): void
    {
        Csrf::requireValid();
        $already = is_file(dirname(__DIR__, 2) . '/config/database.local.php');
        if ($already) {
            $this->flash('error', 'Already installed. Delete config/database.local.php to reinstall.');
            header('Location: index.php?route=install'); return;
        }

        $dbHost = trim((string)($_POST['db_host'] ?? '127.0.0.1'));
        $dbPort = (int)($_POST['db_port'] ?? 3306);
        $dbName = trim((string)($_POST['db_name'] ?? 'company_webmail'));
        $dbUser = trim((string)($_POST['db_user'] ?? 'root'));
        $dbPass = (string)($_POST['db_pass'] ?? '');

        $adminName = trim((string)($_POST['admin_name'] ?? 'Super Admin'));
        $adminEmail = strtolower(trim((string)($_POST['admin_email'] ?? '')));
        $adminPass = (string)($_POST['admin_password'] ?? '');

        $companyName = trim((string)($_POST['company_name'] ?? 'Company Webmail'));
        $mailboxEmail = strtolower(trim((string)($_POST['mailbox_email'] ?? '')));
        $mailboxName = trim((string)($_POST['mailbox_name'] ?? 'Primary'));
        $smtpHost = trim((string)($_POST['smtp_host'] ?? ''));
        $smtpPort = (int)($_POST['smtp_port'] ?? 587);
        $smtpEnc = in_array($_POST['smtp_encryption'] ?? '', ['tls','ssl','none'], true) ? $_POST['smtp_encryption'] : 'tls';
        $smtpUser = trim((string)($_POST['smtp_username'] ?? ''));
        $smtpPass = (string)($_POST['smtp_password'] ?? '');
        $imapHost = trim((string)($_POST['imap_host'] ?? ''));
        $imapPort = (int)($_POST['imap_port'] ?? 993);
        $imapEnc = in_array($_POST['imap_encryption'] ?? '', ['ssl','tls','none'], true) ? $_POST['imap_encryption'] : 'ssl';
        $imapUser = trim((string)($_POST['imap_username'] ?? ''));
        $imapPass = (string)($_POST['imap_password'] ?? '');

        if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
            $this->fail('Database name may only contain letters, digits, and underscores.'); return;
        }
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPass) < 8) {
            $this->fail('Valid admin email and an 8+ character password are required.'); return;
        }
        if ($mailboxEmail !== '' && !filter_var($mailboxEmail, FILTER_VALIDATE_EMAIL)) {
            $this->fail('Mailbox email is not valid.'); return;
        }

        try {
            $root = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $root->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            $this->fail('Database connection failed: ' . $e->getMessage()); return;
        }

        // Run schema: strip comment lines and execute statements one by one
        $schemaPath = dirname(__DIR__, 2) . '/database/schema.sql';
        $sql = (string)file_get_contents($schemaPath);
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        try {
            foreach ($statements as $stmt) {
                $stmt = trim($stmt);
                if ($stmt === '') continue;
                $pdo->exec($stmt);
            }
        } catch (PDOException $e) {
            $this->fail('Schema installation failed: ' . $e->getMessage()); return;
        }

        // Seed super admin role
        $roleId = (int)$pdo->query("SELECT id FROM roles WHERE name='Super Admin' LIMIT 1")->fetchColumn();
        if (!$roleId) {
            $pdo->exec("INSERT INTO roles (name) VALUES ('Super Admin'), ('Administrator'), ('Staff/User')");
            $roleId = (int)$pdo->query("SELECT id FROM roles WHERE name='Super Admin' LIMIT 1")->fetchColumn();
        }

        // Create or update admin user
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$adminEmail]);
        $existingId = (int)$stmt->fetchColumn();
        if ($existingId) {
            $upd = $pdo->prepare('UPDATE users SET name=?, password_hash=?, role_id=?, status=? WHERE id=?');
            $upd->execute([$adminName, password_hash($adminPass, PASSWORD_DEFAULT), $roleId, 'active', $existingId]);
            $adminId = $existingId;
        } else {
            $ins = $pdo->prepare('INSERT INTO users (role_id, name, email, password_hash, status) VALUES (?,?,?,?,?)');
            $ins->execute([$roleId, $adminName, $adminEmail, password_hash($adminPass, PASSWORD_DEFAULT), 'active']);
            $adminId = (int)$pdo->lastInsertId();
        }

        // Company settings
        $setStmt = $pdo->prepare('INSERT INTO email_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        $setStmt->execute(['company_name', $companyName !== '' ? $companyName : 'Company Webmail']);
        $setStmt->execute(['logo_text', strtoupper(mb_substr($companyName !== '' ? $companyName : 'CW', 0, 2))]);
        $setStmt->execute(['primary_color', '#4f7cff']);

        // Optional first mailbox
        if ($mailboxEmail !== '') {
            // make sure schema/autoload available for Crypto
            $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
            if (is_file($autoload)) require_once $autoload;
            $rawKey = getenv('APP_KEY') ?: '';
            if ($rawKey === '') {
                $keyFile = dirname(__DIR__, 2) . '/storage/.appkey';
                if (!is_file($keyFile)) {
                    @mkdir(dirname($keyFile), 0775, true);
                    file_put_contents($keyFile, bin2hex(random_bytes(32)));
                }
                $rawKey = trim((string)file_get_contents($keyFile));
            }
            $key = hash('sha256', $rawKey, true);
            $encrypt = function (string $plain) use ($key): string {
                if ($plain === '') return '';
                $iv = random_bytes(16);
                $cipher = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
                $mac = hash_hmac('sha256', $iv . $cipher, $key, true);
                return base64_encode($iv . $mac . $cipher);
            };

            $stmt = $pdo->prepare('SELECT id FROM mailboxes WHERE email_address = ? LIMIT 1');
            $stmt->execute([$mailboxEmail]);
            $existingMb = (int)$stmt->fetchColumn();
            if ($existingMb) {
                $upd = $pdo->prepare('UPDATE mailboxes SET name=?, display_name=?, smtp_host=?, smtp_port=?, smtp_encryption=?, smtp_username=?, smtp_password_encrypted=?, imap_host=?, imap_port=?, imap_encryption=?, imap_username=?, imap_password_encrypted=?, imap_mailbox=?, is_active=1 WHERE id=?');
                $upd->execute([$mailboxName ?: 'Primary', $mailboxName ?: 'Primary', $smtpHost ?: null, $smtpPort, $smtpEnc, $smtpUser ?: null, $encrypt($smtpPass), $imapHost ?: null, $imapPort, $imapEnc, $imapUser ?: null, $encrypt($imapPass), 'INBOX', $existingMb]);
                $mailboxId = $existingMb;
            } else {
                $ins = $pdo->prepare('INSERT INTO mailboxes (name, email_address, display_name, smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password_encrypted, imap_host, imap_port, imap_encryption, imap_username, imap_password_encrypted, imap_mailbox, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)');
                $ins->execute([$mailboxName ?: 'Primary', $mailboxEmail, $mailboxName ?: 'Primary', $smtpHost ?: null, $smtpPort, $smtpEnc, $smtpUser ?: null, $encrypt($smtpPass), $imapHost ?: null, $imapPort, $imapEnc, $imapUser ?: null, $encrypt($imapPass), 'INBOX']);
                $mailboxId = (int)$pdo->lastInsertId();
            }
            // system folders
            $folders = [['Inbox','inbox'],['Sent','sent'],['Drafts','drafts'],['Starred','starred'],['Archive','archive'],['Spam','spam'],['Trash','trash']];
            $fStmt = $pdo->prepare('INSERT IGNORE INTO email_folders (mailbox_id, name, slug, is_system) VALUES (?,?,?,1)');
            foreach ($folders as $f) $fStmt->execute([$mailboxId, $f[0], $f[1]]);
            // grant admin permission
            $pStmt = $pdo->prepare('INSERT INTO mailbox_permissions (user_id, mailbox_id, can_read, can_send, can_manage) VALUES (?,?,1,1,1) ON DUPLICATE KEY UPDATE can_read=1, can_send=1, can_manage=1');
            $pStmt->execute([$adminId, $mailboxId]);
        }

        // Write database.local.php
        $configPath = dirname(__DIR__, 2) . '/config/database.local.php';
        $configOut = "<?php\nreturn " . var_export([
            'host' => $dbHost,
            'port' => (string)$dbPort,
            'database' => $dbName,
            'username' => $dbUser,
            'password' => $dbPass,
        ], true) . ";\n";
        if (@file_put_contents($configPath, $configOut) === false) {
            $this->fail('Could not write config/database.local.php. Check folder permissions.'); return;
        }
        @chmod($configPath, 0640);

        // Ensure storage & logs protected
        $base = dirname(__DIR__, 2);
        foreach (['/storage', '/storage/logs', '/storage/uploads', '/config', '/app', '/database', '/resources', '/routes'] as $dir) {
            $ht = $base . $dir . '/.htaccess';
            if (!is_file($ht)) {
                @file_put_contents($ht, "Require all denied\nDeny from all\n");
            }
        }

        session_regenerate_id(true);
        $_SESSION['install_done'] = true;
        header('Location: index.php?route=login');
    }

    private function fail(string $message): void
    {
        $this->flash('error', $message);
        header('Location: index.php?route=install');
    }

    private function flash(string $type, string $message): void
    {
        $_SESSION['install_flash'] = ['type' => $type, 'message' => $message];
    }
}
