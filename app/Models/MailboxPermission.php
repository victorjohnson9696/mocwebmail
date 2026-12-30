<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\Database;
use PDO;

final class MailboxPermission
{
    public static function assign(int $userId, int $mailboxId, bool $read = true, bool $send = true, bool $manage = false): void
    {
        $stmt = Database::pdo()->prepare('INSERT INTO mailbox_permissions (user_id, mailbox_id, can_read, can_send, can_manage) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE can_read=VALUES(can_read), can_send=VALUES(can_send), can_manage=VALUES(can_manage)');
        $stmt->execute([$userId, $mailboxId, $read?1:0, $send?1:0, $manage?1:0]);
    }

    public static function revokeAllForUser(int $userId): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM mailbox_permissions WHERE user_id=?');
        $stmt->execute([$userId]);
    }

    public static function mailboxIdsForUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT mailbox_id FROM mailbox_permissions WHERE user_id=? AND can_read=1');
        $stmt->execute([$userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function forUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT mp.*, m.name as mailbox_name, m.email_address FROM mailbox_permissions mp JOIN mailboxes m ON m.id=mp.mailbox_id WHERE mp.user_id=? ORDER BY m.name');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
