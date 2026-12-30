<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\Database;
use App\Services\Crypto;
use PDO;

final class Mailbox
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM mailboxes ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM mailboxes WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function findByEmail(string $email): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM mailboxes WHERE email_address = ? LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function forUser(int $userId, ?string $role = null): array
    {
        if (in_array($role, ['Super Admin', 'Administrator'], true)) {
            return self::all();
        }
        $stmt = Database::pdo()->prepare('SELECT m.* FROM mailboxes m JOIN mailbox_permissions mp ON mp.mailbox_id = m.id WHERE mp.user_id = ? AND mp.can_read = 1 ORDER BY m.name');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function userCanAccess(int $userId, int $mailboxId, string $permission = 'can_read', ?string $role = null): bool
    {
        if (in_array($role, ['Super Admin', 'Administrator'], true)) return true;
        $allowed = ['can_read','can_send','can_manage'];
        if (!in_array($permission, $allowed, true)) $permission = 'can_read';
        $stmt = Database::pdo()->prepare("SELECT $permission FROM mailbox_permissions WHERE user_id = ? AND mailbox_id = ? LIMIT 1");
        $stmt->execute([$userId, $mailboxId]);
        $val = $stmt->fetchColumn();
        return (bool)$val;
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare('INSERT INTO mailboxes (name, email_address, display_name, smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password_encrypted, imap_host, imap_port, imap_encryption, imap_username, imap_password_encrypted, imap_mailbox, is_active, signature_html) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $data['name'],
            $data['email_address'],
            $data['display_name'] ?? $data['name'],
            $data['smtp_host'] ?? null,
            (int)($data['smtp_port'] ?? 587),
            $data['smtp_encryption'] ?? 'tls',
            $data['smtp_username'] ?? null,
            Crypto::encrypt((string)($data['smtp_password'] ?? '')),
            $data['imap_host'] ?? null,
            (int)($data['imap_port'] ?? 993),
            $data['imap_encryption'] ?? 'ssl',
            $data['imap_username'] ?? null,
            Crypto::encrypt((string)($data['imap_password'] ?? '')),
            $data['imap_mailbox'] ?? 'INBOX',
            (int)($data['is_active'] ?? 1),
            $data['signature_html'] ?? null,
        ]);
        $id = (int)Database::pdo()->lastInsertId();
        self::ensureSystemFolders($id);
        return $id;
    }

    public static function update(int $id, array $data): void
    {
        $existing = self::find($id);
        if (!$existing) return;
        $smtpPass = $data['smtp_password'] ?? '';
        $imapPass = $data['imap_password'] ?? '';
        $smtpEnc = $smtpPass !== '' ? Crypto::encrypt($smtpPass) : $existing['smtp_password_encrypted'];
        $imapEnc = $imapPass !== '' ? Crypto::encrypt($imapPass) : $existing['imap_password_encrypted'];

        $stmt = Database::pdo()->prepare('UPDATE mailboxes SET name=?, email_address=?, display_name=?, smtp_host=?, smtp_port=?, smtp_encryption=?, smtp_username=?, smtp_password_encrypted=?, imap_host=?, imap_port=?, imap_encryption=?, imap_username=?, imap_password_encrypted=?, imap_mailbox=?, is_active=?, signature_html=? WHERE id=?');
        $stmt->execute([
            $data['name'],
            $data['email_address'],
            $data['display_name'] ?? $data['name'],
            $data['smtp_host'] ?? null,
            (int)($data['smtp_port'] ?? 587),
            $data['smtp_encryption'] ?? 'tls',
            $data['smtp_username'] ?? null,
            $smtpEnc,
            $data['imap_host'] ?? null,
            (int)($data['imap_port'] ?? 993),
            $data['imap_encryption'] ?? 'ssl',
            $data['imap_username'] ?? null,
            $imapEnc,
            $data['imap_mailbox'] ?? 'INBOX',
            (int)($data['is_active'] ?? 1),
            $data['signature_html'] ?? null,
            $id,
        ]);
        self::ensureSystemFolders($id);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM mailboxes WHERE id=?');
        $stmt->execute([$id]);
    }

    public static function ensureSystemFolders(int $mailboxId): void
    {
        $defaults = [
            ['Inbox','inbox'], ['Sent','sent'], ['Drafts','drafts'], ['Starred','starred'],
            ['Archive','archive'], ['Spam','spam'], ['Trash','trash']
        ];
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('INSERT IGNORE INTO email_folders (mailbox_id, name, slug, is_system) VALUES (?,?,?,1)');
        foreach ($defaults as [$name, $slug]) {
            $stmt->execute([$mailboxId, $name, $slug]);
        }
    }

    public static function folderId(int $mailboxId, string $slug): ?int
    {
        $stmt = Database::pdo()->prepare('SELECT id FROM email_folders WHERE mailbox_id=? AND slug=? LIMIT 1');
        $stmt->execute([$mailboxId, $slug]);
        $id = $stmt->fetchColumn();
        return $id ? (int)$id : null;
    }

    public static function withDecryptedPasswords(array $mailbox): array
    {
        $mailbox['smtp_password'] = Crypto::decrypt((string)($mailbox['smtp_password_encrypted'] ?? ''));
        $mailbox['imap_password'] = Crypto::decrypt((string)($mailbox['imap_password_encrypted'] ?? ''));
        return $mailbox;
    }

    public static function count(): int
    {
        return (int)Database::pdo()->query('SELECT COUNT(*) FROM mailboxes')->fetchColumn();
    }
}
