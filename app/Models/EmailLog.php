<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\Database;
use PDO;

final class EmailLog
{
    public static function add(?int $userId, ?int $mailboxId, ?int $messageId, string $action, string $status, string $details = ''): void
    {
        $stmt = Database::pdo()->prepare('INSERT INTO email_logs (user_id, mailbox_id, message_id, action, status, details, ip_address, user_agent) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $userId,
            $mailboxId,
            $messageId,
            $action,
            $status,
            mb_substr($details, 0, 5000),
            $_SERVER['REMOTE_ADDR'] ?? null,
            mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    }

    public static function recent(int $limit = 50): array
    {
        $stmt = Database::pdo()->prepare('SELECT l.*, u.name AS user_name, m.email_address AS mailbox_email FROM email_logs l LEFT JOIN users u ON u.id=l.user_id LEFT JOIN mailboxes m ON m.id=l.mailbox_id ORDER BY l.created_at DESC LIMIT ?');
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
