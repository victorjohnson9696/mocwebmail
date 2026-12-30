<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Mailbox;
use App\Models\Message;
use App\Models\EmailLog;

final class ImapService
{
    /**
     * Sync inbox messages from IMAP for a mailbox.
     * Returns ['ok'=>bool,'new'=>int,'error'=>string]
     */
    public static function syncMailbox(array $mailbox, int $limit = 30): array
    {
        if (!function_exists('imap_open')) {
            return ['ok' => false, 'new' => 0, 'error' => 'PHP IMAP extension is not installed/enabled on this server.'];
        }
        $mb = Mailbox::withDecryptedPasswords($mailbox);
        $host = trim((string)($mb['imap_host'] ?? ''));
        $user = (string)($mb['imap_username'] ?? '');
        $pass = (string)($mb['imap_password'] ?? '');
        if ($host === '' || $user === '' || $pass === '') {
            return ['ok' => false, 'new' => 0, 'error' => 'IMAP is not configured for this mailbox.'];
        }
        $port = (int)($mb['imap_port'] ?? 993);
        $enc = strtolower((string)($mb['imap_encryption'] ?? 'ssl'));
        $flags = '/imap';
        if ($enc === 'ssl') $flags .= '/ssl';
        elseif ($enc === 'tls') $flags .= '/tls';
        else $flags .= '/notls';
        // Common hosting cert mismatch; allow novalidate-cert as configurable fallback.
        $flags .= '/novalidate-cert';
        $folder = $mb['imap_mailbox'] ?: 'INBOX';
        $mailboxStr = '{' . $host . ':' . $port . $flags . '}' . $folder;

        try {
            $inbox = @imap_open($mailboxStr, $user, $pass, 0, 1);
        } catch (\Throwable $e) {
            $inbox = false;
        }
        if (!$inbox) {
            $err = imap_last_error() ?: 'Could not connect to IMAP server.';
            return ['ok' => false, 'new' => 0, 'error' => $err];
        }

        $newCount = 0;
        try {
            $uids = @imap_search($inbox, 'ALL', SE_UID) ?: [];
            if (!is_array($uids)) $uids = [];
            // fetch most recent $limit
            rsort($uids);
            $uids = array_slice($uids, 0, $limit);

            $folderId = Mailbox::folderId((int)$mb['id'], 'inbox');
            foreach ($uids as $uid) {
                $uidStr = (string)$uid;
                $existing = Message::findByUid((int)$mb['id'], $uidStr);
                if ($existing) continue;

                $msgno = imap_msgno($inbox, (int)$uid);
                if (!$msgno) continue;
                $header = @imap_headerinfo($inbox, $msgno);
                $structure = @imap_fetchstructure($inbox, (int)$uid, FT_UID);
                $rawHeader = @imap_fetchheader($inbox, (int)$uid, FT_UID) ?: '';

                $fromName = '';
                $fromEmail = '';
                if ($header && isset($header->from[0])) {
                    $fromName = isset($header->from[0]->personal) ? self::decodeHeader($header->from[0]->personal) : '';
                    $mailboxPart = $header->from[0]->mailbox ?? '';
                    $hostPart = $header->from[0]->host ?? '';
                    $fromEmail = $mailboxPart . ($hostPart ? '@' . $hostPart : '');
                }
                $toStr = self::formatAddresses($header->to ?? []);
                $ccStr = self::formatAddresses($header->cc ?? []);
                $subject = isset($header->subject) ? self::decodeHeader($header->subject) : '(no subject)';
                $dateStr = $header->date ?? null;
                $receivedAt = $dateStr ? date('Y-m-d H:i:s', strtotime($dateStr)) : date('Y-m-d H:i:s');
                $messageIdHeader = isset($header->message_id) ? trim($header->message_id) : null;
                $inReplyTo = isset($header->in_reply_to) ? trim($header->in_reply_to) : null;
                $references = isset($header->references) ? trim($header->references) : null;

                $body = self::extractBody($inbox, (int)$uid, $structure);
                $bodyHtml = $body['html'];
                $bodyText = $body['text'];
                if ($bodyHtml === '' && $bodyText !== '') {
                    $bodyHtml = nl2br(htmlspecialchars($bodyText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                }
                $snippet = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($bodyHtml !== '' ? $bodyHtml : $bodyText))), 0, 280);

                $isRead = ($header && isset($header->Unseen) && $header->Unseen === 'U') ? 0 : 1;
                // imap_headerinfo Unseen can be unreliable; check flags
                $overview = @imap_fetch_overview($inbox, (string)$uid, FT_UID);
                if ($overview && isset($overview[0])) {
                    $isRead = !empty($overview[0]->seen) ? 1 : 0;
                }

                $messageDbId = Message::create([
                    'mailbox_id' => (int)$mb['id'],
                    'folder_id' => $folderId,
                    'user_id' => null,
                    'direction' => 'incoming',
                    'message_uid' => $uidStr,
                    'message_id_header' => $messageIdHeader,
                    'thread_id' => $inReplyTo ?: $messageIdHeader,
                    'in_reply_to' => $inReplyTo,
                    'references_header' => $references,
                    'from_name' => $fromName,
                    'from_email' => $fromEmail,
                    'to_addresses' => $toStr,
                    'cc_addresses' => $ccStr,
                    'bcc_addresses' => null,
                    'subject' => $subject ?: '(no subject)',
                    'body_html' => $bodyHtml,
                    'body_text' => $bodyText,
                    'snippet' => $snippet,
                    'is_read' => $isRead,
                    'is_starred' => 0,
                    'is_draft' => 0,
                    'is_archived' => 0,
                    'is_spam' => 0,
                    'is_deleted' => 0,
                    'scheduled_at' => null,
                    'sent_at' => null,
                    'received_at' => $receivedAt,
                ]);

                // recipients rows
                foreach (self::parseAddressList($header->to ?? []) as $r) {
                    Message::addRecipient($messageDbId, 'to', $r['email'], $r['name']);
                }
                foreach (self::parseAddressList($header->cc ?? []) as $r) {
                    Message::addRecipient($messageDbId, 'cc', $r['email'], $r['name']);
                }

                // attachments
                $attachments = self::extractAttachments($inbox, (int)$uid, $structure, (int)$mb['id'], $messageDbId);
                foreach ($attachments as $att) {
                    Message::addAttachment($messageDbId, $att);
                }

                $newCount++;
            }
        } finally {
            @imap_close($inbox);
        }

        return ['ok' => true, 'new' => $newCount, 'error' => ''];
    }

    public static function testConnection(array $mailbox): array
    {
        if (!function_exists('imap_open')) {
            return ['ok' => false, 'error' => 'PHP IMAP extension is not installed.'];
        }
        $mb = Mailbox::withDecryptedPasswords($mailbox);
        $host = trim((string)($mb['imap_host'] ?? ''));
        $user = (string)($mb['imap_username'] ?? '');
        $pass = (string)($mb['imap_password'] ?? '');
        if ($host === '' || $user === '' || $pass === '') return ['ok' => false, 'error' => 'IMAP host/username/password missing.'];
        $port = (int)($mb['imap_port'] ?? 993);
        $enc = strtolower((string)($mb['imap_encryption'] ?? 'ssl'));
        $flags = '/imap';
        if ($enc === 'ssl') $flags .= '/ssl';
        elseif ($enc === 'tls') $flags .= '/tls';
        else $flags .= '/notls';
        $flags .= '/novalidate-cert';
        $folder = $mb['imap_mailbox'] ?: 'INBOX';
        $mailboxStr = '{' . $host . ':' . $port . $flags . '}' . $folder;
        $conn = @imap_open($mailboxStr, $user, $pass, 0, 1);
        if (!$conn) {
            return ['ok' => false, 'error' => imap_last_error() ?: 'Connection failed.'];
        }
        $check = @imap_check($conn);
        @imap_close($conn);
        return ['ok' => true, 'error' => '', 'message' => 'Connected. Messages: ' . ($check->Nmsgs ?? 0)];
    }

    private static function decodeHeader(?string $value): string
    {
        if ($value === null || $value === '') return '';
        $parts = imap_mime_header_decode($value);
        $out = '';
        foreach ($parts as $part) {
            $charset = strtoupper($part->charset ?? 'UTF-8');
            $text = $part->text ?? '';
            if ($charset === 'DEFAULT' || $charset === 'UTF-8') {
                $out .= $text;
            } else {
                $converted = @iconv($charset, 'UTF-8//IGNORE', $text);
                $out .= $converted !== false ? $converted : $text;
            }
        }
        return $out;
    }

    private static function formatAddresses($addresses): string
    {
        $list = self::parseAddressList($addresses);
        $parts = [];
        foreach ($list as $a) {
            $parts[] = $a['name'] ? ($a['name'] . ' <' . $a['email'] . '>') : $a['email'];
        }
        return implode(', ', $parts);
    }

    private static function parseAddressList($addresses): array
    {
        $out = [];
        if (!is_array($addresses)) return $out;
        foreach ($addresses as $addr) {
            $mailbox = $addr->mailbox ?? '';
            $host = $addr->host ?? '';
            $email = $mailbox . ($host ? '@' . $host : '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
            $name = isset($addr->personal) ? self::decodeHeader($addr->personal) : '';
            $out[] = ['email' => $email, 'name' => $name];
        }
        return $out;
    }

    private static function extractBody($inbox, int $uid, $structure): array
    {
        $html = '';
        $text = '';
        if (!$structure) {
            $body = (string)@imap_fetchbody($inbox, $uid, '1', FT_UID);
            return ['html' => '', 'text' => self::decodeBody($body, 0)];
        }

        if (empty($structure->parts)) {
            $body = (string)@imap_fetchbody($inbox, $uid, '1', FT_UID);
            $decoded = self::decodeBody($body, (int)($structure->encoding ?? 0));
            if ((int)$structure->type === 0 && strtolower($structure->subtype ?? '') === 'HTML') {
                $html = $decoded;
            } else {
                $text = $decoded;
            }
            return ['html' => $html, 'text' => $text];
        }

        $parts = self::flattenParts($structure);
        foreach ($parts as $part) {
            $partNum = $part['part_number'];
            $type = $part['type'];
            $subtype = strtolower($part['subtype']);
            $isAttachment = $part['is_attachment'];
            if ($isAttachment) continue;
            if ($type === 0 && $subtype === 'html' && $html === '') {
                $raw = (string)@imap_fetchbody($inbox, $uid, $partNum, FT_UID);
                $html = self::decodeBody($raw, $part['encoding']);
                $html = self::convertCharset($html, $part['charset']);
            } elseif ($type === 0 && $subtype === 'plain' && $text === '') {
                $raw = (string)@imap_fetchbody($inbox, $uid, $partNum, FT_UID);
                $text = self::decodeBody($raw, $part['encoding']);
                $text = self::convertCharset($text, $part['charset']);
            }
        }

        // fallback
        if ($html === '' && $text === '') {
            $raw = (string)@imap_fetchbody($inbox, $uid, '1', FT_UID);
            $text = self::decodeBody($raw, 0);
        }
        return ['html' => $html, 'text' => $text];
    }

    private static function flattenParts($structure, string $prefix = ''): array
    {
        $out = [];
        if (!isset($structure->parts) || !is_array($structure->parts)) {
            return $out;
        }
        $index = 1;
        foreach ($structure->parts as $part) {
            $partNum = $prefix === '' ? (string)$index : ($prefix . '.' . $index);
            $type = (int)($part->type ?? 0);
            $subtype = (string)($part->subtype ?? '');
            $encoding = (int)($part->encoding ?? 0);
            $charset = 'UTF-8';
            $isAttachment = false;
            $filename = '';

            if (!empty($part->parameters)) {
                foreach ($part->parameters as $p) {
                    if (strtolower($p->attribute ?? '') === 'charset') $charset = $p->value;
                    if (strtolower($p->attribute ?? '') === 'name') { $filename = self::decodeHeader($p->value); $isAttachment = true; }
                }
            }
            if (!empty($part->dparameters)) {
                foreach ($part->dparameters as $p) {
                    if (strtolower($p->attribute ?? '') === 'filename') { $filename = self::decodeHeader($p->value); $isAttachment = true; }
                }
            }
            if (isset($part->disposition) && in_array(strtolower((string)$part->disposition), ['attachment','inline'], true)) {
                if (strtolower((string)$part->disposition) === 'attachment') $isAttachment = true;
                if ($filename !== '') $isAttachment = true;
            }
            // Inline images with name are attachments for storage
            if ($filename !== '') $isAttachment = true;

            $out[] = [
                'part_number' => $partNum,
                'type' => $type,
                'subtype' => $subtype,
                'encoding' => $encoding,
                'charset' => $charset,
                'is_attachment' => $isAttachment,
                'filename' => $filename,
                'bytes' => (int)($part->bytes ?? 0),
            ];

            if (!empty($part->parts)) {
                // For multipart/alternative etc. dive in. Some servers require parent numbering differently.
                // If type is multipart, children are usually prefix.index
                $out = array_merge($out, self::flattenParts($part, $partNum));
            }
            $index++;
        }
        return $out;
    }

    private static function extractAttachments($inbox, int $uid, $structure, int $mailboxId, int $messageId): array
    {
        $attachments = [];
        if (!$structure) return $attachments;
        $parts = self::flattenParts($structure);
        $storageBase = Config::get('app', 'upload_path');
        $dir = $storageBase . '/mailbox_' . $mailboxId . '/msg_' . $messageId;
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        foreach ($parts as $part) {
            if (!$part['is_attachment'] || $part['filename'] === '') continue;
            $raw = (string)@imap_fetchbody($inbox, $uid, $part['part_number'], FT_UID);
            $data = self::decodeBodyRaw($raw, $part['encoding']);
            if ($data === '') continue;

            $original = self::sanitizeFilename($part['filename']);
            $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            $stored = bin2hex(random_bytes(16)) . ($ext ? '.' . $ext : '');
            $path = $dir . '/' . $stored;
            file_put_contents($path, $data);

            $attachments[] = [
                'original_name' => $original,
                'stored_name' => $stored,
                'file_path' => $path,
                'mime_type' => self::mimeFromPart($part),
                'size_bytes' => strlen($data),
                'is_inline' => 0,
                'content_id' => null,
            ];
        }
        return $attachments;
    }

    private static function decodeBody(string $raw, int $encoding): string
    {
        return self::decodeBodyRaw($raw, $encoding);
    }

    private static function decodeBodyRaw(string $raw, int $encoding): string
    {
        switch ($encoding) {
            case 3: return base64_decode($raw, true) ?: '';
            case 4: return quoted_printable_decode($raw);
            case 1: // 8bit
            case 2: // binary
            case 0: // 7bit
            default:
                return $raw;
        }
    }

    private static function convertCharset(string $text, string $charset): string
    {
        $charset = $charset ?: 'UTF-8';
        if (strtoupper($charset) === 'UTF-8') return $text;
        $converted = @iconv($charset, 'UTF-8//IGNORE', $text);
        return $converted !== false ? $converted : $text;
    }

    private static function sanitizeFilename(string $name): string
    {
        $name = basename($name);
        $name = preg_replace('/[^\w\-. ]+/', '_', $name);
        $name = trim($name, ' ._');
        return $name !== '' ? mb_substr($name, 0, 180) : 'attachment';
    }

    private static function mimeFromPart(array $part): string
    {
        $types = [0 => 'text', 1 => 'multipart', 2 => 'message', 3 => 'application', 4 => 'audio', 5 => 'image', 6 => 'video', 7 => 'other'];
        $type = $types[$part['type']] ?? 'application';
        $sub = strtolower($part['subtype'] ?: 'octet-stream');
        return $type . '/' . $sub;
    }
}
