<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\Database;
use PDO;

final class Message
{
    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT m.*, mb.email_address AS mailbox_email, mb.display_name AS mailbox_display_name FROM email_messages m JOIN mailboxes mb ON mb.id = m.mailbox_id WHERE m.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function findByUid(int $mailboxId, string $uid): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM email_messages WHERE mailbox_id=? AND message_uid=? LIMIT 1');
        $stmt->execute([$mailboxId, $uid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('INSERT INTO email_messages (mailbox_id, folder_id, user_id, direction, message_uid, message_id_header, thread_id, in_reply_to, references_header, from_name, from_email, to_addresses, cc_addresses, bcc_addresses, subject, body_html, body_text, snippet, is_read, is_starred, is_draft, is_archived, is_spam, is_deleted, scheduled_at, sent_at, received_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $data['mailbox_id'],
            $data['folder_id'] ?? null,
            $data['user_id'] ?? null,
            $data['direction'] ?? 'incoming',
            $data['message_uid'] ?? null,
            $data['message_id_header'] ?? null,
            $data['thread_id'] ?? null,
            $data['in_reply_to'] ?? null,
            $data['references_header'] ?? null,
            $data['from_name'] ?? null,
            $data['from_email'] ?? null,
            $data['to_addresses'] ?? null,
            $data['cc_addresses'] ?? null,
            $data['bcc_addresses'] ?? null,
            $data['subject'] ?? '(no subject)',
            $data['body_html'] ?? null,
            $data['body_text'] ?? null,
            $data['snippet'] ?? null,
            (int)($data['is_read'] ?? 0),
            (int)($data['is_starred'] ?? 0),
            (int)($data['is_draft'] ?? 0),
            (int)($data['is_archived'] ?? 0),
            (int)($data['is_spam'] ?? 0),
            (int)($data['is_deleted'] ?? 0),
            $data['scheduled_at'] ?? null,
            $data['sent_at'] ?? null,
            $data['received_at'] ?? null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function update(int $id, array $fields): void
    {
        if (!$fields) return;
        $sets = [];
        $params = [];
        foreach ($fields as $k => $v) {
            $sets[] = "`$k` = ?";
            $params[] = $v;
        }
        $params[] = $id;
        $sql = 'UPDATE email_messages SET ' . implode(', ', $sets) . ' WHERE id = ?';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
    }

    public static function addRecipient(int $messageId, string $type, string $email, string $name = ''): void
    {
        $stmt = Database::pdo()->prepare('INSERT INTO email_recipients (message_id, type, name, email) VALUES (?,?,?,?)');
        $stmt->execute([$messageId, $type, $name, $email]);
    }

    public static function recipients(int $messageId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM email_recipients WHERE message_id=? ORDER BY id');
        $stmt->execute([$messageId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function addAttachment(int $messageId, array $att): void
    {
        $stmt = Database::pdo()->prepare('INSERT INTO email_attachments (message_id, original_name, stored_name, file_path, mime_type, size_bytes, is_inline, content_id) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $messageId,
            $att['original_name'],
            $att['stored_name'],
            $att['file_path'],
            $att['mime_type'] ?? null,
            (int)($att['size_bytes'] ?? 0),
            (int)($att['is_inline'] ?? 0),
            $att['content_id'] ?? null,
        ]);
    }

    public static function attachments(int $messageId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM email_attachments WHERE message_id=? ORDER BY id');
        $stmt->execute([$messageId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function attachment(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM email_attachments WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function listForMailbox(int $mailboxId, string $folderSlug, array $opts = []): array
    {
        $pdo = Database::pdo();
        $where = ['m.mailbox_id = ?'];
        $params = [$mailboxId];

        switch ($folderSlug) {
            case 'inbox':
                $where[] = "m.direction = 'incoming'";
                $where[] = "m.is_deleted = 0";
                $where[] = "m.is_archived = 0";
                $where[] = "m.is_spam = 0";
                $where[] = "m.is_draft = 0";
                break;
            case 'sent':
                $where[] = "m.direction = 'outgoing'";
                $where[] = "m.is_deleted = 0";
                $where[] = "m.is_draft = 0";
                break;
            case 'drafts':
                $where[] = "m.is_draft = 1";
                $where[] = "m.is_deleted = 0";
                break;
            case 'starred':
                $where[] = "m.is_starred = 1";
                $where[] = "m.is_deleted = 0";
                break;
            case 'archive':
                $where[] = "m.is_archived = 1";
                $where[] = "m.is_deleted = 0";
                break;
            case 'spam':
                $where[] = "m.is_spam = 1";
                $where[] = "m.is_deleted = 0";
                break;
            case 'trash':
                $where[] = "m.is_deleted = 1";
                break;
            default:
                $where[] = "m.is_deleted = 0";
        }

        if (!empty($opts['q'])) {
            $q = '%' . $opts['q'] . '%';
            $where[] = "(m.subject LIKE ? OR m.from_email LIKE ? OR m.from_name LIKE ? OR m.to_addresses LIKE ? OR m.body_text LIKE ? OR m.snippet LIKE ?)";
            array_push($params, $q, $q, $q, $q, $q, $q);
        }
        if (!empty($opts['unread'])) {
            $where[] = "m.is_read = 0";
        }
        if (!empty($opts['date_from'])) {
            $where[] = "DATE(COALESCE(m.received_at, m.sent_at, m.created_at)) >= ?";
            $params[] = $opts['date_from'];
        }
        if (!empty($opts['date_to'])) {
            $where[] = "DATE(COALESCE(m.received_at, m.sent_at, m.created_at)) <= ?";
            $params[] = $opts['date_to'];
        }

        $sql = "SELECT m.id, m.mailbox_id, m.direction, m.from_name, m.from_email, m.to_addresses, m.subject, m.snippet, m.is_read, m.is_starred, m.is_draft, m.is_archived, m.is_spam, m.is_deleted, m.sent_at, m.received_at, m.created_at,
                (SELECT COUNT(*) FROM email_attachments a WHERE a.message_id = m.id) AS attachment_count
                FROM email_messages m WHERE " . implode(' AND ', $where) . " ORDER BY COALESCE(m.received_at, m.sent_at, m.created_at) DESC LIMIT 200";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function countForFolder(int $mailboxId, string $folderSlug): int
    {
        $where = ['mailbox_id = ?'];
        $params = [$mailboxId];
        switch ($folderSlug) {
            case 'inbox':
                $where[] = "direction='incoming' AND is_deleted=0 AND is_archived=0 AND is_spam=0 AND is_draft=0";
                break;
            case 'sent':
                $where[] = "direction='outgoing' AND is_deleted=0 AND is_draft=0";
                break;
            case 'drafts':
                $where[] = "is_draft=1 AND is_deleted=0";
                break;
            case 'starred':
                $where[] = "is_starred=1 AND is_deleted=0";
                break;
            case 'archive':
                $where[] = "is_archived=1 AND is_deleted=0";
                break;
            case 'spam':
                $where[] = "is_spam=1 AND is_deleted=0";
                break;
            case 'trash':
                $where[] = "is_deleted=1";
                break;
            default:
                $where[] = "is_deleted=0";
        }
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM email_messages WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function unreadCount(int $mailboxId): int
    {
        $stmt = Database::pdo()->prepare("SELECT COUNT(*) FROM email_messages WHERE mailbox_id=? AND direction='incoming' AND is_read=0 AND is_deleted=0 AND is_spam=0 AND is_archived=0 AND is_draft=0");
        $stmt->execute([$mailboxId]);
        return (int)$stmt->fetchColumn();
    }

    public static function counts(int $mailboxId): array
    {
        return [
            'inbox' => self::countForFolder($mailboxId, 'inbox'),
            'sent' => self::countForFolder($mailboxId, 'sent'),
            'drafts' => self::countForFolder($mailboxId, 'drafts'),
            'starred' => self::countForFolder($mailboxId, 'starred'),
            'archive' => self::countForFolder($mailboxId, 'archive'),
            'spam' => self::countForFolder($mailboxId, 'spam'),
            'trash' => self::countForFolder($mailboxId, 'trash'),
            'unread' => self::unreadCount($mailboxId),
        ];
    }

    public static function deletePermanent(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM email_messages WHERE id=?');
        $stmt->execute([$id]);
    }

    public static function markRead(int $id, bool $read): void
    {
        $stmt = Database::pdo()->prepare('UPDATE email_messages SET is_read=? WHERE id=?');
        $stmt->execute([$read ? 1 : 0, $id]);
    }

    public static function toggleStar(int $id): void
    {
        $stmt = Database::pdo()->prepare('UPDATE email_messages SET is_starred = 1 - is_starred WHERE id=?');
        $stmt->execute([$id]);
    }

    public static function dashboardStats(?int $mailboxId = null): array
    {
        $pdo = Database::pdo();
        if ($mailboxId) {
            $stats = [];
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM email_messages WHERE mailbox_id=? AND direction='incoming' AND is_deleted=0");
            $stmt->execute([$mailboxId]); $stats['received'] = (int)$stmt->fetchColumn();
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM email_messages WHERE mailbox_id=? AND direction='outgoing' AND is_draft=0 AND is_deleted=0");
            $stmt->execute([$mailboxId]); $stats['sent'] = (int)$stmt->fetchColumn();
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM email_messages WHERE mailbox_id=? AND direction='incoming' AND is_read=0 AND is_deleted=0 AND is_spam=0");
            $stmt->execute([$mailboxId]); $stats['unread'] = (int)$stmt->fetchColumn();
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM email_messages WHERE mailbox_id=? AND is_draft=1 AND is_deleted=0");
            $stmt->execute([$mailboxId]); $stats['drafts'] = (int)$stmt->fetchColumn();
            return $stats;
        }
        $stats = [];
        $stats['received'] = (int)$pdo->query("SELECT COUNT(*) FROM email_messages WHERE direction='incoming' AND is_deleted=0")->fetchColumn();
        $stats['sent'] = (int)$pdo->query("SELECT COUNT(*) FROM email_messages WHERE direction='outgoing' AND is_draft=0 AND is_deleted=0")->fetchColumn();
        $stats['unread'] = (int)$pdo->query("SELECT COUNT(*) FROM email_messages WHERE direction='incoming' AND is_read=0 AND is_deleted=0 AND is_spam=0")->fetchColumn();
        $stats['drafts'] = (int)$pdo->query("SELECT COUNT(*) FROM email_messages WHERE is_draft=1 AND is_deleted=0")->fetchColumn();
        return $stats;
    }

    public static function recent(int $limit = 8, ?int $mailboxId = null): array
    {
        $pdo = Database::pdo();
        $sql = "SELECT m.id, m.subject, m.from_name, m.from_email, m.direction, m.is_read, m.received_at, m.sent_at, m.created_at, mb.email_address as mailbox_email
                FROM email_messages m JOIN mailboxes mb ON mb.id=m.mailbox_id WHERE m.is_deleted=0 AND m.is_draft=0";
        $params = [];
        if ($mailboxId) { $sql .= " AND m.mailbox_id=?"; $params[] = $mailboxId; }
        $sql .= " ORDER BY COALESCE(m.received_at, m.sent_at, m.created_at) DESC LIMIT " . (int)$limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
