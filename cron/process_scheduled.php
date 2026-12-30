<?php
/**
 * CLI cron: dispatch scheduled emails whose time has come.
 * Usage: php /path/to/company-webmail/cron/process_scheduled.php
 * Recommended cron: every minute:  * * * * * php /path/to/company-webmail/cron/process_scheduled.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit;
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Models\EmailLog;
use App\Models\Mailbox;
use App\Models\Message;
use App\Services\Database;
use App\Services\Mailer;

$pdo = Database::pdo();
$stmt = $pdo->prepare("SELECT * FROM email_messages WHERE is_draft = 1 AND scheduled_at IS NOT NULL AND scheduled_at <= UTC_TIMESTAMP() AND is_deleted = 0 ORDER BY scheduled_at ASC LIMIT 50");
$stmt->execute();
$due = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($due as $msg) {
    $mailbox = Mailbox::find((int)$msg['mailbox_id']);
    if (!$mailbox || !(int)$mailbox['is_active'] || empty($mailbox['smtp_host'])) {
        echo '[' . date('c') . '] Skipping message ' . $msg['id'] . ": mailbox not configured\n";
        continue;
    }
    // Atomically claim the scheduled message so that overlapping cron runs cannot send it twice.
    $claim = $pdo->prepare('UPDATE email_messages SET scheduled_at = NULL WHERE id = ? AND is_draft = 1 AND scheduled_at IS NOT NULL');
    $claim->execute([(int)$msg['id']]);
    if ($claim->rowCount() !== 1) {
        continue; // another worker already claimed it
    }
    $toList = Mailer::normalizeAddresses($msg['to_addresses'] ?? '');
    $ccList = Mailer::normalizeAddresses($msg['cc_addresses'] ?? '');
    $bccList = Mailer::normalizeAddresses($msg['bcc_addresses'] ?? '');
    if (empty($toList) && empty($ccList) && empty($bccList)) {
        Message::update((int)$msg['id'], ['scheduled_at' => null]);
        continue;
    }
    $attachments = [];
    foreach (Message::attachments((int)$msg['id']) as $att) {
        $attachments[] = ['path' => $att['file_path'], 'name' => $att['original_name']];
    }
    $result = Mailer::send(Mailbox::withDecryptedPasswords($mailbox), [
        'from_name' => $mailbox['display_name'] ?: $mailbox['name'],
        'to' => $toList,
        'cc' => $ccList,
        'bcc' => $bccList,
        'subject' => $msg['subject'] ?: '(no subject)',
        'html' => $msg['body_html'] ?? '',
        'text' => $msg['body_text'] ?? '',
        'attachments' => $attachments,
    ]);
    if ($result['ok']) {
        $sentFolder = Mailbox::folderId((int)$msg['mailbox_id'], 'sent');
        Message::update((int)$msg['id'], [
            'is_draft' => 0,
            'folder_id' => $sentFolder,
            'sent_at' => date('Y-m-d H:i:s'),
            'scheduled_at' => null,
            'message_id_header' => $result['message_id'] ?? null,
            'direction' => 'outgoing',
        ]);
        EmailLog::add($msg['user_id'] ? (int)$msg['user_id'] : null, (int)$msg['mailbox_id'], (int)$msg['id'], 'scheduled_email_sent', 'success', 'To: ' . $msg['to_addresses']);
        echo '[' . date('c') . '] Sent scheduled message ' . $msg['id'] . "\n";
    } else {
        // Leave the message as a draft with no schedule so it is not retried every minute.
        // The owner can review it in Drafts and resend once the SMTP problem is fixed.
        EmailLog::add($msg['user_id'] ? (int)$msg['user_id'] : null, (int)$msg['mailbox_id'], (int)$msg['id'], 'scheduled_email_failed', 'failure', (string)($result['error'] ?? ''));
        echo '[' . date('c') . '] FAILED scheduled message ' . $msg['id'] . ' (left in Drafts): ' . ($result['error'] ?? '') . "\n";
    }
}
echo 'Done. Processed: ' . count($due) . "\n";
