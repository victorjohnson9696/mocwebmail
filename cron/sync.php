<?php
/**
 * CLI cron: IMAP sync for all active mailboxes.
 * Usage: php /path/to/company-webmail/cron/sync.php
 * Recommended cron: every 2 minutes:  * /2 * * * * php /path/to/company-webmail/cron/sync.php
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
use App\Services\Database;
use App\Services\ImapService;

$mailboxes = Mailbox::all();
$totalNew = 0;
foreach ($mailboxes as $mailbox) {
    if (!(int)$mailbox['is_active']) continue;
    if (empty($mailbox['imap_host'])) continue;
    $result = ImapService::syncMailbox($mailbox, 50);
    if ($result['ok']) {
        $totalNew += $result['new'];
        echo '[' . date('c') . '] ' . $mailbox['email_address'] . ': fetched ' . $result['new'] . " new\n";
        if ($result['new'] > 0) {
            EmailLog::add(null, (int)$mailbox['id'], null, 'imap_sync_cron', 'success', 'Fetched ' . $result['new'] . ' new messages');
        }
    } else {
        echo '[' . date('c') . '] ' . $mailbox['email_address'] . ': ERROR ' . $result['error'] . "\n";
        EmailLog::add(null, (int)$mailbox['id'], null, 'imap_sync_cron', 'failure', (string)$result['error']);
    }
}
echo 'Done. New messages: ' . $totalNew . "\n";
