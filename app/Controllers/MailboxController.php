<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\EmailLog;
use App\Models\Mailbox;
use App\Services\Auth;
use App\Services\Config;
use App\Services\Csrf;
use App\Services\ImapService;
use App\Services\Mailer;
use App\Services\View;

final class MailboxController
{
    public function index(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        $mailboxes = Mailbox::all();
        View::render('admin/mailboxes', [
            'title' => 'Mailboxes',
            'mailboxes' => $mailboxes,
            'flash' => $this->pullFlash(),
            'activeNav' => 'admin-mailboxes',
        ]);
    }

    public function createForm(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        View::render('admin/mailbox_form', [
            'title' => 'Add mailbox',
            'mode' => 'create',
            'mailbox' => [
                'id'=>0,'name'=>'','email_address'=>'','display_name'=>'',
                'smtp_host'=>'','smtp_port'=>587,'smtp_encryption'=>'tls','smtp_username'=>'',
                'imap_host'=>'','imap_port'=>993,'imap_encryption'=>'ssl','imap_username'=>'',
                'imap_mailbox'=>'INBOX','is_active'=>1,'signature_html'=>'',
            ],
            'flash' => $this->pullFlash(),
            'activeNav' => 'admin-mailboxes',
        ]);
    }

    public function create(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        Csrf::requireValid();
        $data = $this->collectInput();
        if (($err = $this->validate($data)) !== null) {
            $this->flash('error', $err);
            header('Location: index.php?route=admin/mailboxes/create'); return;
        }
        if (Mailbox::findByEmail($data['email_address'])) {
            $this->flash('error', 'A mailbox with that email already exists.');
            header('Location: index.php?route=admin/mailboxes/create'); return;
        }
        $id = Mailbox::create($data);
        EmailLog::add((int)Auth::id(), $id, null, 'mailbox_created', 'success', $data['email_address']);
        $this->flash('success', 'Mailbox created.');
        header('Location: index.php?route=admin/mailboxes');
    }

    public function editForm(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        $id = (int)($_GET['id'] ?? 0);
        $mailbox = Mailbox::find($id);
        if (!$mailbox) { $this->flash('error', 'Mailbox not found.'); header('Location: index.php?route=admin/mailboxes'); return; }
        View::render('admin/mailbox_form', [
            'title' => 'Edit mailbox',
            'mode' => 'edit',
            'mailbox' => $mailbox,
            'flash' => $this->pullFlash(),
            'activeNav' => 'admin-mailboxes',
        ]);
    }

    public function update(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        Csrf::requireValid();
        $id = (int)($_POST['id'] ?? 0);
        $existing = Mailbox::find($id);
        if (!$existing) { $this->flash('error', 'Mailbox not found.'); header('Location: index.php?route=admin/mailboxes'); return; }
        $data = $this->collectInput();
        if (($err = $this->validate($data)) !== null) {
            $this->flash('error', $err);
            header('Location: index.php?route=admin/mailboxes/edit&id=' . $id); return;
        }
        $clash = Mailbox::findByEmail($data['email_address']);
        if ($clash && (int)$clash['id'] !== $id) {
            $this->flash('error', 'Another mailbox already uses that email.');
            header('Location: index.php?route=admin/mailboxes/edit&id=' . $id); return;
        }
        Mailbox::update($id, $data);
        EmailLog::add((int)Auth::id(), $id, null, 'mailbox_updated', 'success', $data['email_address']);
        $this->flash('success', 'Mailbox updated.');
        header('Location: index.php?route=admin/mailboxes');
    }

    public function delete(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        Csrf::requireValid();
        $id = (int)($_POST['id'] ?? 0);
        $mailbox = Mailbox::find($id);
        if (!$mailbox) { $this->flash('error', 'Mailbox not found.'); header('Location: index.php?route=admin/mailboxes'); return; }
        Mailbox::delete($id);
        EmailLog::add((int)Auth::id(), null, null, 'mailbox_deleted', 'success', $mailbox['email_address']);
        $this->flash('success', 'Mailbox deleted.');
        header('Location: index.php?route=admin/mailboxes');
    }

    public function testSmtp(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        Csrf::requireValid();
        header('Content-Type: application/json');
        $id = (int)($_POST['id'] ?? 0);
        $mailbox = Mailbox::find($id);
        if (!$mailbox) { echo json_encode(['ok'=>false,'error'=>'Mailbox not found']); return; }
        $mb = Mailbox::withDecryptedPasswords($mailbox);
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $mb['smtp_host'];
            $mail->Port = (int)$mb['smtp_port'];
            $mail->SMTPAuth = true;
            $mail->Username = $mb['smtp_username'];
            $mail->Password = $mb['smtp_password'];
            $enc = strtolower((string)$mb['smtp_encryption']);
            if ($enc === 'ssl') $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            elseif ($enc === 'tls') $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            else { $mail->SMTPSecure = ''; $mail->SMTPAutoTLS = false; }
            $mail->Timeout = 15;
            $mail->SMTPDebug = 0;
            $ok = $mail->smtpConnect();
            if ($ok) $mail->smtpClose();
            echo json_encode(['ok' => (bool)$ok, 'error' => $ok ? '' : ($mail->ErrorInfo ?: 'SMTP connect failed')]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function testImap(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        Csrf::requireValid();
        header('Content-Type: application/json');
        $id = (int)($_POST['id'] ?? 0);
        $mailbox = Mailbox::find($id);
        if (!$mailbox) { echo json_encode(['ok'=>false,'error'=>'Mailbox not found']); return; }
        $result = ImapService::testConnection($mailbox);
        echo json_encode($result);
    }

    private function collectInput(): array
    {
        return [
            'name' => trim((string)($_POST['name'] ?? '')),
            'email_address' => strtolower(trim((string)($_POST['email_address'] ?? ''))),
            'display_name' => trim((string)($_POST['display_name'] ?? '')),
            'smtp_host' => trim((string)($_POST['smtp_host'] ?? '')),
            'smtp_port' => (int)($_POST['smtp_port'] ?? 587),
            'smtp_encryption' => in_array($_POST['smtp_encryption'] ?? '', ['tls','ssl','none'], true) ? $_POST['smtp_encryption'] : 'tls',
            'smtp_username' => trim((string)($_POST['smtp_username'] ?? '')),
            'smtp_password' => (string)($_POST['smtp_password'] ?? ''),
            'imap_host' => trim((string)($_POST['imap_host'] ?? '')),
            'imap_port' => (int)($_POST['imap_port'] ?? 993),
            'imap_encryption' => in_array($_POST['imap_encryption'] ?? '', ['ssl','tls','none'], true) ? $_POST['imap_encryption'] : 'ssl',
            'imap_username' => trim((string)($_POST['imap_username'] ?? '')),
            'imap_password' => (string)($_POST['imap_password'] ?? ''),
            'imap_mailbox' => trim((string)($_POST['imap_mailbox'] ?? 'INBOX')) ?: 'INBOX',
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'signature_html' => MailController::sanitizeEmailHtml((string)($_POST['signature_html'] ?? '')),
        ];
    }

    private function validate(array $data): ?string
    {
        if ($data['name'] === '') return 'Mailbox name is required.';
        if (!filter_var($data['email_address'], FILTER_VALIDATE_EMAIL)) return 'A valid mailbox email address is required.';
        if ($data['smtp_host'] !== '' && ($data['smtp_port'] < 1 || $data['smtp_port'] > 65535)) return 'Invalid SMTP port.';
        if ($data['imap_host'] !== '' && ($data['imap_port'] < 1 || $data['imap_port'] > 65535)) return 'Invalid IMAP port.';
        return null;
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
}
