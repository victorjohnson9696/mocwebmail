<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Mailbox;
use App\Models\Message;
use App\Models\EmailLog;
use App\Services\Auth;
use App\Services\Csrf;
use App\Services\Config;
use App\Services\Logger;
use App\Services\Mailer;
use App\Services\RateLimiter;
use App\Services\View;
use App\Services\ImapService;

final class MailController
{
    public function inbox(): void { $this->folder('inbox', 'Inbox'); }
    public function sent(): void { $this->folder('sent', 'Sent'); }
    public function drafts(): void { $this->folder('drafts', 'Drafts'); }
    public function starred(): void { $this->folder('starred', 'Starred'); }
    public function archive(): void { $this->folder('archive', 'Archive'); }
    public function spam(): void { $this->folder('spam', 'Spam'); }
    public function trash(): void { $this->folder('trash', 'Trash'); }

    private function folder(string $slug, string $title): void
    {
        Auth::requireLogin();
        $ctx = $this->mailContext();
        if (!$ctx) return;
        $opts = [
            'q' => trim((string)($_GET['q'] ?? '')),
            'date_from' => trim((string)($_GET['date_from'] ?? '')),
            'date_to' => trim((string)($_GET['date_to'] ?? '')),
            'unread' => isset($_GET['unread']) && $_GET['unread'] === '1',
        ];
        $messages = ($ctx['activeMailboxId'] && $ctx['activeMailbox'])
            ? Message::listForMailbox((int)$ctx['activeMailboxId'], $slug, $opts)
            : [];
        $canOrganize = $ctx['activeMailbox']
            ? Mailbox::userCanAccess((int)Auth::id(), (int)$ctx['activeMailbox']['id'], 'can_send', Auth::user()['role'])
            : false;
        View::render('mail/list', [
            'title' => $title,
            'folder' => $slug,
            'messages' => $messages,
            'mailboxes' => $ctx['mailboxes'],
            'activeMailboxId' => $ctx['activeMailboxId'],
            'activeMailbox' => $ctx['activeMailbox'],
            'counts' => $ctx['counts'],
            'filters' => $opts,
            'canOrganize' => $canOrganize,
            'activeNav' => $slug,
            'flash' => $this->pullFlash(),
        ]);
    }

    public function show(): void
    {
        Auth::requireLogin();
        $id = (int)($_GET['id'] ?? 0);
        $message = Message::find($id);
        if (!$message) { $this->notFound(); return; }
        $user = Auth::user();
        if (!Mailbox::userCanAccess((int)$user['id'], (int)$message['mailbox_id'], 'can_read', $user['role'])) {
            http_response_code(403); echo 'Forbidden'; return;
        }
        // mark read if incoming
        if ((int)$message['is_read'] === 0 && $message['direction'] === 'incoming') {
            Message::markRead($id, true);
            $message['is_read'] = 1;
        }
        $attachments = Message::attachments($id);
        $recipients = Message::recipients($id);
        $ctx = $this->mailContext((int)$message['mailbox_id']);
        if (!$ctx) return;

        View::render('mail/show', [
            'title' => $message['subject'] ?: '(no subject)',
            'message' => $message,
            'attachments' => $attachments,
            'recipients' => $recipients,
            'mailboxes' => $ctx['mailboxes'],
            'activeMailboxId' => $ctx['activeMailboxId'],
            'activeMailbox' => $ctx['activeMailbox'],
            'counts' => $ctx['counts'],
            'canSend' => Mailbox::userCanAccess((int)$user['id'], (int)$message['mailbox_id'], 'can_send', $user['role']),
            'activeNav' => $this->folderForMessage($message),
            'flash' => $this->pullFlash(),
        ]);
    }

    public function compose(): void
    {
        Auth::requireLogin();
        $ctx = $this->mailContext();
        if (!$ctx) return;

        $user = Auth::user();
        // Only mailboxes the user may actually send from are offered in the composer.
        $sendable = array_values(array_filter($ctx['mailboxes'], static function (array $m) use ($user): bool {
            return Mailbox::userCanAccess((int)$user['id'], (int)$m['id'], 'can_send', $user['role']);
        }));
        $sendableIds = array_map(static fn(array $m): int => (int)$m['id'], $sendable);

        $draftId = (int)($_GET['draft_id'] ?? 0);
        $replyTo = (int)($_GET['reply_to'] ?? 0);
        $forward = (int)($_GET['forward'] ?? 0);

        $draft = null; $replyMsg = null; $forwardMsg = null;
        if ($draftId > 0) {
            $draft = Message::find($draftId);
            if ($draft && !in_array((int)$draft['mailbox_id'], $sendableIds, true)) $draft = null;
        }
        if ($replyTo > 0) {
            $replyMsg = Message::find($replyTo);
            if ($replyMsg && !Mailbox::userCanAccess((int)$user['id'], (int)$replyMsg['mailbox_id'], 'can_read', $user['role'])) $replyMsg = null;
        }
        if ($forward > 0) {
            $forwardMsg = Message::find($forward);
            if ($forwardMsg && !Mailbox::userCanAccess((int)$user['id'], (int)$forwardMsg['mailbox_id'], 'can_read', $user['role'])) $forwardMsg = null;
        }

        $active = null;
        $preferredId = $draft ? (int)$draft['mailbox_id'] : (int)($ctx['activeMailboxId'] ?? 0);
        foreach ($sendable as $m) {
            if ((int)$m['id'] === $preferredId) { $active = $m; break; }
        }
        if (!$active && !empty($sendable)) $active = $sendable[0];

        $prefill = $this->buildPrefill($draft, $replyMsg, $forwardMsg, $active);

        View::render('mail/compose', [
            'title' => 'Compose',
            'mailboxes' => $sendable,
            'activeMailboxId' => $active ? (int)$active['id'] : null,
            'activeMailbox' => $active,
            'counts' => $ctx['counts'],
            'prefill' => $prefill,
            'activeNav' => 'compose',
            'flash' => $this->pullFlash(),
        ]);
    }

    public function send(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        $mailboxId = (int)($_POST['mailbox_id'] ?? 0);
        $mailbox = Mailbox::find($mailboxId);
        if (!$mailbox || !Mailbox::userCanAccess((int)$user['id'], $mailboxId, 'can_send', $user['role'])) {
            $this->flash('error', 'You do not have permission to send from this mailbox.');
            header('Location: index.php?route=compose'); return;
        }
        if (!(int)$mailbox['is_active']) {
            $this->flash('error', 'This mailbox is inactive.');
            header('Location: index.php?route=compose&mailbox=' . $mailboxId); return;
        }

        // Rate limit
        $rlKey = 'send:user:' . $user['id'];
        $maxMin = (int)Config::get('mail', 'rate_limit.max_per_minute', 20);
        $maxHour = (int)Config::get('mail', 'rate_limit.max_per_hour', 200);
        if (!RateLimiter::hit($rlKey . ':min', $maxMin, 60) || !RateLimiter::hit($rlKey . ':hour', $maxHour, 3600)) {
            $this->flash('error', 'Sending rate limit exceeded. Please wait and try again.');
            header('Location: index.php?route=compose&mailbox=' . $mailboxId); return;
        }

        $to = trim((string)($_POST['to'] ?? ''));
        $cc = trim((string)($_POST['cc'] ?? ''));
        $bcc = trim((string)($_POST['bcc'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $bodyHtml = (string)($_POST['body_html'] ?? '');
        $draftId = (int)($_POST['draft_id'] ?? 0);
        $scheduledAt = trim((string)($_POST['scheduled_at'] ?? ''));

        if ($to === '' && $cc === '' && $bcc === '') {
            $this->flash('error', 'Please provide at least one recipient.');
            header('Location: index.php?route=compose&mailbox=' . $mailboxId); return;
        }

        // Basic recipient validation
        $toList = Mailer::normalizeAddresses($to);
        $ccList = Mailer::normalizeAddresses($cc);
        $bccList = Mailer::normalizeAddresses($bcc);
        if (empty($toList) && empty($ccList) && empty($bccList)) {
            $this->flash('error', 'No valid recipient email addresses found.');
            header('Location: index.php?route=compose&mailbox=' . $mailboxId); return;
        }

        $bodyHtml = $this->sanitizeOutgoingHtml($bodyHtml);
        $bodyText = trim(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $bodyHtml)));
        $snippet = mb_substr(trim(preg_replace('/\s+/', ' ', $bodyText)), 0, 280);

        $scheduledAtDb = null;
        $isScheduled = false;
        if ($scheduledAt !== '') {
            $ts = strtotime($scheduledAt);
            if ($ts !== false && $ts > time() + 30) {
                $scheduledAtDb = date('Y-m-d H:i:s', $ts);
                $isScheduled = true;
            }
        }

        $folderId = Mailbox::folderId($mailboxId, $isScheduled ? 'drafts' : 'sent');
        $messageId = Message::create([
            'mailbox_id' => $mailboxId,
            'folder_id' => $folderId,
            'user_id' => (int)$user['id'],
            'direction' => 'outgoing',
            'message_uid' => 'local-' . bin2hex(random_bytes(8)),
            'message_id_header' => null,
            'thread_id' => null,
            'in_reply_to' => trim((string)($_POST['in_reply_to'] ?? '')) ?: null,
            'references_header' => null,
            'from_name' => $mailbox['display_name'] ?: $mailbox['name'],
            'from_email' => $mailbox['email_address'],
            'to_addresses' => $to,
            'cc_addresses' => $cc,
            'bcc_addresses' => $bcc,
            'subject' => $subject !== '' ? $subject : '(no subject)',
            'body_html' => $bodyHtml,
            'body_text' => $bodyText,
            'snippet' => $snippet,
            'is_read' => 1,
            'is_starred' => 0,
            'is_draft' => $isScheduled ? 1 : 0,
            'is_archived' => 0,
            'is_spam' => 0,
            'is_deleted' => 0,
            'scheduled_at' => $scheduledAtDb,
            'sent_at' => $isScheduled ? null : date('Y-m-d H:i:s'),
            'received_at' => null,
        ]);

        foreach ($toList as $r) Message::addRecipient($messageId, 'to', $r['email'], $r['name']);
        foreach ($ccList as $r) Message::addRecipient($messageId, 'cc', $r['email'], $r['name']);
        foreach ($bccList as $r) Message::addRecipient($messageId, 'bcc', $r['email'], $r['name']);

        $attachments = $this->handleUploads($mailboxId, $messageId);
        foreach ($attachments as $att) {
            Message::addAttachment($messageId, $att);
        }

        // If this came from a draft, remove the old draft (after saving new record)
        if ($draftId > 0) {
            $old = Message::find($draftId);
            if ($old && (int)$old['mailbox_id'] === $mailboxId && (int)$old['is_draft'] === 1) {
                Message::deletePermanent($draftId);
            }
        }

        if ($isScheduled) {
            EmailLog::add((int)$user['id'], $mailboxId, $messageId, 'email_scheduled', 'success', 'Scheduled for ' . $scheduledAtDb);
            $this->flash('success', 'Email scheduled for ' . $scheduledAtDb . ' UTC. Run the scheduler script to dispatch due messages.');
            header('Location: index.php?route=drafts&mailbox=' . $mailboxId);
            return;
        }

        $mailboxDecrypted = Mailbox::withDecryptedPasswords($mailbox);
        $sendResult = Mailer::send($mailboxDecrypted, [
            'from_name' => $mailbox['display_name'] ?: $mailbox['name'],
            'to' => $toList,
            'cc' => $ccList,
            'bcc' => $bccList,
            'subject' => $subject !== '' ? $subject : '(no subject)',
            'html' => $bodyHtml,
            'text' => $bodyText,
            'attachments' => $attachments,
        ]);

        if ($sendResult['ok']) {
            Message::update($messageId, ['message_id_header' => $sendResult['message_id'] ?? null]);
            EmailLog::add((int)$user['id'], $mailboxId, $messageId, 'email_sent', 'success', 'To: ' . $to);
            $this->flash('success', 'Email sent successfully.');
            header('Location: index.php?route=sent&mailbox=' . $mailboxId);
        } else {
            // Keep the failed message in Drafts so the user can fix and resend it.
            Message::update($messageId, [
                'is_draft' => 1,
                'folder_id' => Mailbox::folderId($mailboxId, 'drafts'),
                'sent_at' => null,
            ]);
            EmailLog::add((int)$user['id'], $mailboxId, $messageId, 'email_send_failed', 'failure', $sendResult['error'] ?? 'Unknown error');
            $this->flash('error', 'Send failed: ' . ($sendResult['error'] ?? 'Unknown error') . '. The message was saved as a draft.');
            header('Location: index.php?route=compose&mailbox=' . $mailboxId . '&draft_id=' . $messageId);
        }
    }

    public function saveDraft(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        $mailboxId = (int)($_POST['mailbox_id'] ?? 0);
        $mailbox = Mailbox::find($mailboxId);
        if (!$mailbox || !Mailbox::userCanAccess((int)$user['id'], $mailboxId, 'can_send', $user['role'])) {
            $this->flash('error', 'You do not have permission to save drafts for this mailbox.');
            header('Location: index.php?route=drafts'); return;
        }

        $draftId = (int)($_POST['draft_id'] ?? 0);
        $to = trim((string)($_POST['to'] ?? ''));
        $cc = trim((string)($_POST['cc'] ?? ''));
        $bcc = trim((string)($_POST['bcc'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $bodyHtml = $this->sanitizeOutgoingHtml((string)($_POST['body_html'] ?? ''));
        $bodyText = trim(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $bodyHtml)));
        $snippet = mb_substr(trim(preg_replace('/\s+/', ' ', $bodyText)), 0, 280);

        $data = [
            'mailbox_id' => $mailboxId,
            'folder_id' => Mailbox::folderId($mailboxId, 'drafts'),
            'user_id' => (int)$user['id'],
            'direction' => 'outgoing',
            'message_uid' => 'draft-' . bin2hex(random_bytes(8)),
            'from_name' => $mailbox['display_name'] ?: $mailbox['name'],
            'from_email' => $mailbox['email_address'],
            'to_addresses' => $to,
            'cc_addresses' => $cc,
            'bcc_addresses' => $bcc,
            'subject' => $subject !== '' ? $subject : '(no subject)',
            'body_html' => $bodyHtml,
            'body_text' => $bodyText,
            'snippet' => $snippet,
            'is_read' => 1,
            'is_draft' => 1,
            'is_deleted' => 0,
            'sent_at' => null,
            'received_at' => null,
        ];

        if ($draftId > 0) {
            $existing = Message::find($draftId);
            if ($existing && (int)$existing['mailbox_id'] === $mailboxId && (int)$existing['is_draft'] === 1) {
                Message::update($draftId, [
                    'to_addresses' => $to, 'cc_addresses' => $cc, 'bcc_addresses' => $bcc,
                    'subject' => $data['subject'], 'body_html' => $bodyHtml, 'body_text' => $bodyText, 'snippet' => $snippet,
                ]);
                $messageId = $draftId;
            } else {
                $messageId = Message::create($data);
            }
        } else {
            $messageId = Message::create($data);
        }

        // Handle any uploaded attachments on draft save too
        $attachments = $this->handleUploads($mailboxId, $messageId);
        foreach ($attachments as $att) Message::addAttachment($messageId, $att);

        EmailLog::add((int)$user['id'], $mailboxId, $messageId, 'draft_saved', 'success', 'Draft saved');
        $this->flash('success', 'Draft saved.');
        header('Location: index.php?route=drafts&mailbox=' . $mailboxId);
    }

    public function attachment(): void
    {
        Auth::requireLogin();
        $id = (int)($_GET['id'] ?? 0);
        $att = Message::attachment($id);
        if (!$att) { http_response_code(404); echo 'Attachment not found.'; return; }
        $msg = Message::find((int)$att['message_id']);
        if (!$msg) { http_response_code(404); echo 'Message not found.'; return; }
        $user = Auth::user();
        if (!Mailbox::userCanAccess((int)$user['id'], (int)$msg['mailbox_id'], 'can_read', $user['role'])) {
            http_response_code(403); echo 'Forbidden'; return;
        }
        $path = $att['file_path'];
        if (!is_file($path)) { http_response_code(404); echo 'File missing.'; return; }

        $mime = $att['mime_type'] ?: 'application/octet-stream';
        $name = $att['original_name'] ?: basename($path);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        $disposition = (str_starts_with($mime, 'image/') || $mime === 'application/pdf') ? 'inline' : 'attachment';
        header('Content-Disposition: ' . $disposition . '; filename="' . str_replace('"', '', $name) . '"');
        readfile($path);
        exit;
    }

    public function toggleStar(): void
    {
        $this->singleMessageAction(function (array $msg) {
            Message::toggleStar((int)$msg['id']);
            return ['success', 'Star updated.'];
        });
    }

    public function toggleRead(): void
    {
        $this->singleMessageAction(function (array $msg) {
            $new = (int)$msg['is_read'] === 1 ? 0 : 1;
            Message::markRead((int)$msg['id'], $new === 1);
            if ($new === 0) {
                return ['success', 'Marked as unread.', 'index.php?route=inbox&mailbox=' . (int)$msg['mailbox_id']];
            }
            return ['success', 'Marked as read.'];
        });
    }

    public function delete(): void
    {
        $this->singleMessageAction(function (array $msg) {
            if ((int)$msg['is_deleted'] === 1) {
                // already in trash -> permanent delete
                Message::deletePermanent((int)$msg['id']);
                return ['success', 'Message permanently deleted.'];
            }
            Message::update((int)$msg['id'], ['is_deleted' => 1, 'deleted_at' => date('Y-m-d H:i:s')]);
            return ['success', 'Message moved to trash.'];
        }, 'can_send');
    }

    public function archiveAction(): void
    {
        $this->singleMessageAction(function (array $msg) {
            $new = (int)$msg['is_archived'] === 1 ? 0 : 1;
            Message::update((int)$msg['id'], ['is_archived' => $new, 'is_spam' => 0]);
            return ['success', $new ? 'Message archived.' : 'Message moved back to inbox.'];
        }, 'can_send');
    }

    public function spamAction(): void
    {
        $this->singleMessageAction(function (array $msg) {
            $new = (int)$msg['is_spam'] === 1 ? 0 : 1;
            Message::update((int)$msg['id'], ['is_spam' => $new, 'is_archived' => 0]);
            return ['success', $new ? 'Marked as spam.' : 'Removed from spam.'];
        }, 'can_send');
    }

    public function move(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        $id = (int)($_POST['id'] ?? 0);
        $target = trim((string)($_POST['target'] ?? ''));
        $msg = Message::find($id);
        if (!$msg) { $this->flash('error', 'Message not found.'); $this->redirectBack(); return; }
        $user = Auth::user();
        if (!Mailbox::userCanAccess((int)$user['id'], (int)$msg['mailbox_id'], 'can_send', $user['role'])) {
            http_response_code(403); echo 'Forbidden'; return;
        }
        if (!$this->moveMessage($msg, $target)) {
            $this->flash('error', 'Unknown target folder.');
            $this->redirectBack();
            return;
        }
        $this->flash('success', 'Message moved.');
        $this->redirectBack();
    }

    /** Move a message to one of the system folders. Returns false for an unknown target. */
    private function moveMessage(array $msg, string $target): bool
    {
        $allowed = ['inbox', 'archive', 'spam', 'trash'];
        if (!in_array($target, $allowed, true)) return false;
        $updates = ['is_archived' => 0, 'is_spam' => 0, 'is_deleted' => 0, 'deleted_at' => null];
        if ($target === 'archive') $updates['is_archived'] = 1;
        elseif ($target === 'spam') $updates['is_spam'] = 1;
        elseif ($target === 'trash') {
            $updates['is_deleted'] = 1;
            $updates['deleted_at'] = (int)$msg['is_deleted'] === 1 && !empty($msg['deleted_at'])
                ? $msg['deleted_at']
                : date('Y-m-d H:i:s');
        }
        $folderId = Mailbox::folderId((int)$msg['mailbox_id'], $target);
        if ($folderId) $updates['folder_id'] = $folderId;
        Message::update((int)$msg['id'], $updates);
        return true;
    }

    public function bulk(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        $ids = $_POST['ids'] ?? [];
        if (is_string($ids)) $ids = [$ids];
        $action = (string)($_POST['bulk_action'] ?? '');
        $moveTarget = (string)($_POST['bulk_target'] ?? '');
        $count = 0;
        $user = Auth::user();
        foreach ((array)$ids as $rawId) {
            $id = (int)$rawId;
            if ($id <= 0) continue;
            $msg = Message::find($id);
            if (!$msg) continue;
            if (!Mailbox::userCanAccess((int)$user['id'], (int)$msg['mailbox_id'], 'can_send', $user['role'])) continue;
            switch ($action) {
                case 'delete':
                    if ((int)$msg['is_deleted'] === 1) Message::deletePermanent($id);
                    else Message::update($id, ['is_deleted' => 1]);
                    $count++; break;
                case 'mark_read':
                    Message::markRead($id, true); $count++; break;
                case 'mark_unread':
                    Message::markRead($id, false); $count++; break;
                case 'archive':
                    Message::update($id, ['is_archived' => 1, 'is_spam' => 0]); $count++; break;
                case 'spam':
                    Message::update($id, ['is_spam' => 1, 'is_archived' => 0]); $count++; break;
                case 'move':
                    if ($this->moveMessage($msg, $moveTarget)) $count++;
                    break;
            }
        }
        if ($action === 'move' && $count === 0) {
            $this->flash('error', 'Choose a destination folder and at least one message.');
            $this->redirectBack();
            return;
        }
        $this->flash('success', $count . ' message(s) updated.');
        $this->redirectBack();
    }

    public function sync(): void
    {
        Auth::requireLogin();
        $ctx = $this->mailContext();
        if (!$ctx || !$ctx['activeMailbox']) {
            $this->json(['ok' => false, 'error' => 'No mailbox selected.']);
            return;
        }
        $mailbox = $ctx['activeMailbox'];
        $user = Auth::user();
        if (!Mailbox::userCanAccess((int)$user['id'], (int)$mailbox['id'], 'can_read', $user['role'])) {
            $this->json(['ok' => false, 'error' => 'Access denied.']);
            return;
        }
        $result = ImapService::syncMailbox($mailbox, 30);
        if ($result['ok']) {
            EmailLog::add((int)$user['id'], (int)$mailbox['id'], null, 'imap_sync', 'success', 'Fetched ' . $result['new'] . ' new messages');
        } else {
            EmailLog::add((int)$user['id'], (int)$mailbox['id'], null, 'imap_sync', 'failure', $result['error'] ?? 'Sync failed');
        }
        $result['counts'] = Message::counts((int)$mailbox['id']);
        $this->json($result);
    }

    /* ---------------- helpers ---------------- */

    private function mailContext(?int $forceMailboxId = null): ?array
    {
        $user = Auth::user();
        $mailboxes = Mailbox::forUser((int)$user['id'], $user['role']);
        $activeMailboxId = $forceMailboxId ?: $this->resolveMailboxId($mailboxes);
        if ($activeMailboxId) {
            $_SESSION['active_mailbox_id'] = $activeMailboxId;
        }
        $activeMailbox = null;
        foreach ($mailboxes as $m) {
            if ((int)$m['id'] === (int)$activeMailboxId) { $activeMailbox = $m; break; }
        }
        // If forced mailbox not in list (admin may still access), try direct fetch
        if (!$activeMailbox && $activeMailboxId) {
            $mb = Mailbox::find($activeMailboxId);
            if ($mb && Mailbox::userCanAccess((int)$user['id'], $activeMailboxId, 'can_read', $user['role'])) {
                $activeMailbox = $mb;
            }
        }
        $counts = $activeMailboxId ? Message::counts($activeMailboxId) : ['inbox'=>0,'sent'=>0,'drafts'=>0,'starred'=>0,'archive'=>0,'spam'=>0,'trash'=>0,'unread'=>0];
        return [
            'mailboxes' => $mailboxes,
            'activeMailboxId' => $activeMailboxId,
            'activeMailbox' => $activeMailbox,
            'counts' => $counts,
        ];
    }

    private function resolveMailboxId(array $mailboxes): ?int
    {
        $requested = isset($_GET['mailbox']) ? (int)$_GET['mailbox'] : (int)($_POST['mailbox_id'] ?? 0);
        if ($requested > 0) {
            foreach ($mailboxes as $m) {
                if ((int)$m['id'] === $requested) return $requested;
            }
            // allow if admin
            $u = Auth::user();
            if ($u && in_array($u['role'], ['Super Admin','Administrator'], true)) return $requested;
        }
        $session = (int)($_SESSION['active_mailbox_id'] ?? 0);
        if ($session > 0) {
            foreach ($mailboxes as $m) if ((int)$m['id'] === $session) return $session;
            $u = Auth::user();
            if ($u && in_array($u['role'], ['Super Admin','Administrator'], true) && $session) return $session;
        }
        if (!empty($mailboxes)) return (int)$mailboxes[0]['id'];
        return null;
    }

    private function buildPrefill(?array $draft, ?array $replyMsg, ?array $forwardMsg, ?array $mailbox): array
    {
        $prefill = [
            'draft_id' => 0,
            'to' => '', 'cc' => '', 'bcc' => '',
            'subject' => '', 'body_html' => '',
            'in_reply_to' => '',
        ];
        $sig = trim((string)($mailbox['signature_html'] ?? ''));
        if ($sig !== '') {
            $sig = self::sanitizeEmailHtml($sig);
        }
        if ($draft) {
            $prefill['draft_id'] = (int)$draft['id'];
            $prefill['to'] = $draft['to_addresses'] ?? '';
            $prefill['cc'] = $draft['cc_addresses'] ?? '';
            $prefill['bcc'] = $draft['bcc_addresses'] ?? '';
            $prefill['subject'] = $draft['subject'] ?? '';
            $prefill['body_html'] = $draft['body_html'] ?? '';
            $prefill['in_reply_to'] = $draft['in_reply_to'] ?? '';
            return $prefill;
        }
        if ($replyMsg) {
            $replyToEmail = $replyMsg['from_email'] ?: $replyMsg['to_addresses'];
            $prefill['to'] = $replyToEmail;
            $subj = (string)($replyMsg['subject'] ?? '');
            $prefill['subject'] = str_starts_with(strtolower($subj), 're:') ? $subj : 'Re: ' . $subj;
            $prefill['in_reply_to'] = $replyMsg['message_id_header'] ?? '';
            $date = $replyMsg['received_at'] ?: $replyMsg['sent_at'] ?: $replyMsg['created_at'];
            $quoteHeader = '<br><br><div style="color:#888;">On ' . htmlspecialchars((string)$date) . ', ' . htmlspecialchars((string)($replyMsg['from_name'] ?: $replyMsg['from_email'])) . ' wrote:</div>';
            $quote = '<blockquote style="border-left:3px solid #555;padding-left:12px;margin-left:8px;color:#bbb;">' . $this->sanitizeEmailHtml((string)($replyMsg['body_html'] ?? nl2br(htmlspecialchars((string)$replyMsg['body_text'])))) . '</blockquote>';
            $prefill['body_html'] = '<p><br></p>' . ($sig ? '<div class="signature">' . $sig . '</div>' : '') . $quoteHeader . $quote;
            return $prefill;
        }
        if ($forwardMsg) {
            $subj = (string)($forwardMsg['subject'] ?? '');
            $prefill['subject'] = str_starts_with(strtolower($subj), 'fwd:') ? $subj : 'Fwd: ' . $subj;
            $date = $forwardMsg['received_at'] ?: $forwardMsg['sent_at'] ?: $forwardMsg['created_at'];
            $header = '<br><br><div style="color:#888;">---------- Forwarded message ----------<br>'
                . 'From: ' . htmlspecialchars((string)($forwardMsg['from_name'] ?: $forwardMsg['from_email'])) . ' &lt;' . htmlspecialchars((string)$forwardMsg['from_email']) . '&gt;<br>'
                . 'Date: ' . htmlspecialchars((string)$date) . '<br>'
                . 'Subject: ' . htmlspecialchars($subj) . '<br>'
                . 'To: ' . htmlspecialchars((string)$forwardMsg['to_addresses']) . '</div><br>';
            $prefill['body_html'] = '<p><br></p>' . ($sig ? '<div class="signature">' . $sig . '</div>' : '') . $header
                . '<div>' . $this->sanitizeEmailHtml((string)($forwardMsg['body_html'] ?? nl2br(htmlspecialchars((string)$forwardMsg['body_text'])))) . '</div>';
            return $prefill;
        }
        // New message
        if ($sig) {
            $prefill['body_html'] = '<p><br></p><div class="signature">' . $sig . '</div>';
        }
        return $prefill;
    }

    private function handleUploads(int $mailboxId, int $messageId): array
    {
        $files = $_FILES['attachments'] ?? null;
        if (!$files || !is_array($files['name'])) return [];
        $max = (int)Config::get('app', 'upload_max_bytes', 10485760);
        $allowed = Config::get('app', 'upload_allowed_extensions', []);
        $storageBase = Config::get('app', 'upload_path');
        $dir = $storageBase . '/mailbox_' . $mailboxId . '/msg_' . $messageId;
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        $result = [];
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            $name = (string)$files['name'][$i];
            $tmp = (string)$files['tmp_name'][$i];
            $err = (int)$files['error'][$i];
            $size = (int)$files['size'][$i];
            if ($err === UPLOAD_ERR_NO_FILE || $name === '') continue;
            if ($err !== UPLOAD_ERR_OK) { Logger::warning('Upload error', ['name'=>$name,'err'=>$err]); continue; }
            if ($size <= 0 || $size > $max) { Logger::warning('Upload size rejected', ['name'=>$name,'size'=>$size]); continue; }

            $safeName = $this->sanitizeFilename($name);
            $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
            if ($allowed && !in_array($ext, $allowed, true)) {
                Logger::warning('Upload extension rejected', ['name'=>$name,'ext'=>$ext]);
                continue;
            }
            $stored = bin2hex(random_bytes(16)) . ($ext ? '.' . $ext : '');
            $dest = $dir . '/' . $stored;
            if (!move_uploaded_file($tmp, $dest)) {
                Logger::warning('Upload move failed', ['name'=>$name]);
                continue;
            }
            $mime = mime_content_type($dest) ?: 'application/octet-stream';
            $result[] = [
                'original_name' => $safeName,
                'stored_name' => $stored,
                'file_path' => $dest,
                'mime_type' => $mime,
                'size_bytes' => $size,
                'is_inline' => 0,
                'content_id' => null,
            ];
        }
        return $result;
    }

    private function sanitizeFilename(string $name): string
    {
        $name = basename($name);
        $name = preg_replace('/[^\w\-. ]+/', '_', $name);
        $name = trim($name, ' ._');
        return $name !== '' ? mb_substr($name, 0, 180) : 'attachment';
    }

    private function sanitizeOutgoingHtml(string $html): string
    {
        return self::sanitizeEmailHtml($html);
    }

    /**
     * Sanitize untrusted HTML with a DOM allowlist. Used for incoming email bodies,
     * signatures and outgoing HTML before it is stored or sent. Scripts, frames,
     * forms, event-handler attributes and unsafe URL schemes are removed.
     */
    public static function sanitizeEmailHtml(string $html): string
    {
        if (trim($html) === '') return '';
        if (!class_exists(\DOMDocument::class)) {
            return self::sanitizeEmailHtmlRegex($html);
        }
        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $wrapped = '<?xml encoding="UTF-8"><!DOCTYPE html><html><body>' . $html . '</body></html>';
        $loaded = $doc->loadHTML($wrapped, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$loaded) {
            return self::sanitizeEmailHtmlRegex($html);
        }
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return self::sanitizeEmailHtmlRegex($html);
        }
        self::sanitizeDomNode($body);
        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return trim($out);
    }

    private static function sanitizeDomNode(\DOMNode $node): void
    {
        static $dropTags = [
            'script'=>1,'style'=>1,'iframe'=>1,'object'=>1,'embed'=>1,'applet'=>1,'form'=>1,'input'=>1,
            'button'=>1,'textarea'=>1,'select'=>1,'option'=>1,'meta'=>1,'link'=>1,'base'=>1,'svg'=>1,
            'math'=>1,'template'=>1,'noscript'=>1,'video'=>1,'audio'=>1,'source'=>1,'track'=>1,'canvas'=>1,
            'frame'=>1,'frameset'=>1,'marquee'=>1,'title'=>1,'head'=>1,
        ];
        static $allowedTags = [
            'a'=>1,'b'=>1,'blockquote'=>1,'br'=>1,'caption'=>1,'center'=>1,'code'=>1,'col'=>1,'colgroup'=>1,
            'dd'=>1,'del'=>1,'div'=>1,'dl'=>1,'dt'=>1,'em'=>1,'figcaption'=>1,'figure'=>1,'font'=>1,
            'h1'=>1,'h2'=>1,'h3'=>1,'h4'=>1,'h5'=>1,'h6'=>1,'hr'=>1,'i'=>1,'img'=>1,'ins'=>1,'li'=>1,
            'mark'=>1,'ol'=>1,'p'=>1,'pre'=>1,'q'=>1,'s'=>1,'small'=>1,'span'=>1,'strike'=>1,'strong'=>1,
            'sub'=>1,'sup'=>1,'table'=>1,'tbody'=>1,'td'=>1,'tfoot'=>1,'th'=>1,'thead'=>1,'tr'=>1,'u'=>1,'ul'=>1,
        ];
        $children = iterator_to_array($node->childNodes);
        foreach ($children as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }
            if ($child instanceof \DOMText) {
                continue;
            }
            if (!$child instanceof \DOMElement) {
                $node->removeChild($child);
                continue;
            }
            $tag = strtolower($child->tagName);
            if (isset($dropTags[$tag])) {
                $node->removeChild($child);
                continue;
            }
            if (!isset($allowedTags[$tag])) {
                // Unwrap unknown elements, keeping their sanitized content.
                self::sanitizeDomNode($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            self::sanitizeDomAttributes($child, $tag);
            self::sanitizeDomNode($child);
        }
    }

    private static function sanitizeDomAttributes(\DOMElement $el, string $tag): void
    {
        static $global = ['title'=>1,'dir'=>1,'lang'=>1,'style'=>1,'class'=>1,'align'=>1];
        static $allowed = [
            'a' => ['href'=>1,'target'=>1,'rel'=>1,'name'=>1],
            'img' => ['src'=>1,'alt'=>1,'width'=>1,'height'=>1,'border'=>1],
            'td' => ['colspan'=>1,'rowspan'=>1,'valign'=>1,'width'=>1,'height'=>1,'bgcolor'=>1],
            'th' => ['colspan'=>1,'rowspan'=>1,'valign'=>1,'width'=>1,'height'=>1,'bgcolor'=>1,'scope'=>1],
            'table' => ['border'=>1,'cellpadding'=>1,'cellspacing'=>1,'width'=>1,'bgcolor'=>1],
            'tr' => ['valign'=>1,'bgcolor'=>1,'height'=>1],
            'ol' => ['start'=>1,'type'=>1],
            'ul' => ['type'=>1],
            'li' => ['value'=>1],
            'font' => ['color'=>1,'face'=>1,'size'=>1],
        ];
        $names = [];
        foreach ($el->attributes as $attr) {
            $names[] = $attr->nodeName;
        }
        foreach ($names as $name) {
            $lower = strtolower($name);
            $keep = isset($global[$lower]) || isset($allowed[$tag][$lower]);
            if (!$keep || str_starts_with($lower, 'on')) {
                $el->removeAttribute($name);
                continue;
            }
            $value = $el->getAttribute($name);
            if ($lower === 'href' || $lower === 'src') {
                if (!self::isSafeUrl($value, $lower === 'src')) {
                    $el->removeAttribute($name);
                    continue;
                }
            }
            if ($lower === 'style' && preg_match('/(expression\s*\(|@import|behavior\s*:|-moz-binding|javascript\s*:|vbscript\s*:)/i', $value)) {
                $el->removeAttribute($name);
                continue;
            }
            if ($lower === 'target' && !in_array(strtolower(trim($value)), ['_blank', '_self'], true)) {
                $el->removeAttribute($name);
            }
        }
        if ($tag === 'a' && $el->hasAttribute('href')) {
            $href = $el->getAttribute('href');
            if (preg_match('#^(https?:)?//#i', $href)) {
                $el->setAttribute('target', '_blank');
                $el->setAttribute('rel', 'noopener noreferrer');
            } elseif ($el->getAttribute('target') === '_blank') {
                $el->setAttribute('rel', 'noopener noreferrer');
            }
        }
    }

    private static function isSafeUrl(string $url, bool $isSrc): bool
    {
        $u = preg_replace('/[\x00-\x20\x7F]+/', '', $url) ?? '';
        if ($u === '') return false;
        if (str_starts_with($u, '#')) return !$isSrc;
        if (preg_match('#^(https?://|mailto:|tel:)#i', $u)) return true;
        if (!$isSrc && str_starts_with($u, '//')) return true;
        if ($isSrc) {
            return (bool)preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]+$#i', $u);
        }
        return false;
    }

    private static function sanitizeEmailHtmlRegex(string $html): string
    {
        // Fallback for hosts without ext-dom.
        $html = preg_replace('#<(script|iframe|object|embed|form|meta|link|base|svg|style)\b[^>]*>.*?</\1>#is', '', $html) ?? '';
        $html = preg_replace('#<(script|iframe|object|embed|form|meta|link|base|svg|style)\b[^>]*/?>#is', '', $html) ?? '';
        $html = preg_replace('/\son\w+\s*=\s*"[^"]*"/i', '', $html) ?? '';
        $html = preg_replace("/\son\w+\s*=\s*'[^']*'/i", '', $html) ?? '';
        $html = preg_replace('/\son\w+\s*=\s*[^\s>]+/i', '', $html) ?? '';
        $html = preg_replace('/(href|src)\s*=\s*"\s*(javascript|vbscript|data):[^"]*"/i', '$1="#"', $html) ?? '';
        $html = preg_replace("/(href|src)\s*=\s*'\s*(javascript|vbscript|data):[^']*'/i", "$1='#'", $html) ?? '';
        return $html;
    }

    private function folderForMessage(array $msg): string
    {
        if ((int)$msg['is_deleted'] === 1) return 'trash';
        if ((int)$msg['is_draft'] === 1) return 'drafts';
        if ((int)$msg['is_spam'] === 1) return 'spam';
        if ((int)$msg['is_archived'] === 1) return 'archive';
        if ($msg['direction'] === 'outgoing') return 'sent';
        return 'inbox';
    }

    private function singleMessageAction(callable $fn, string $permission = 'can_read'): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        $msg = Message::find($id);
        if (!$msg) { $this->flash('error', 'Message not found.'); $this->redirectBack(); return; }
        $user = Auth::user();
        if (!Mailbox::userCanAccess((int)$user['id'], (int)$msg['mailbox_id'], $permission, $user['role'])) {
            http_response_code(403); echo 'Forbidden'; return;
        }
        $result = $fn($msg);
        $type = $result[0] ?? 'success';
        $text = $result[1] ?? '';
        $this->flash($type, $text);
        if (!empty($result[2])) {
            header('Location: ' . $result[2]);
            exit;
        }
        $this->redirectBack();
    }

    private function redirectBack(): void
    {
        $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        // Only allow same-host redirects back to this application.
        if ($ref !== '' && $host !== '' && str_contains($ref, 'index.php')) {
            $parts = parse_url($ref);
            if (is_array($parts) && !empty($parts['host'])) {
                $refHost = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
                $scheme = strtolower((string)($parts['scheme'] ?? ''));
                if (strcasecmp($refHost, $host) === 0 && in_array($scheme, ['http', 'https'], true)) {
                    $path = $parts['path'] ?? '/index.php';
                    if (str_ends_with($path, 'index.php')) {
                        header('Location: ' . $path . (isset($parts['query']) ? '?' . $parts['query'] : ''));
                        return;
                    }
                }
            }
        }
        header('Location: index.php?route=inbox');
    }

    private function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    private function pullFlash(): ?array
    {
        $f = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $f;
    }

    private function notFound(): void
    {
        http_response_code(404);
        echo 'Message not found.';
    }

    private function json(array $data): void
    {
        header('Content-Type: application/json');
        echo json_encode($data);
    }
}
