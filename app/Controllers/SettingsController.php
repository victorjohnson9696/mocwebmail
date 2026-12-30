<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\EmailLog;
use App\Models\Mailbox;
use App\Models\Setting;
use App\Services\Auth;
use App\Services\Csrf;
use App\Services\View;

final class SettingsController
{
    public function index(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $mailboxes = Mailbox::forUser((int)$user['id'], $user['role']);
        $canManageBranding = in_array($user['role'], ['Super Admin', 'Administrator'], true);
        $branding = [
            'company_name' => Setting::get('company_name', 'Company Webmail'),
            'logo_text' => Setting::get('logo_text', 'CW'),
            'primary_color' => Setting::get('primary_color', '#4f7cff'),
        ];
        View::render('settings/index', [
            'title' => 'Settings',
            'user' => $user,
            'mailboxes' => $mailboxes,
            'branding' => $branding,
            'canManageBranding' => $canManageBranding,
            'flash' => $this->pullFlash(),
            'activeNav' => 'settings',
        ]);
    }

    public function update(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        $action = (string)($_POST['action'] ?? 'profile');

        if ($action === 'password') {
            $current = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            $fresh = \App\Models\User::find((int)$user['id']);
            if (!$fresh || !password_verify($current, $fresh['password_hash'])) {
                $this->flash('error', 'Current password is incorrect.');
            } elseif (strlen($new) < 8 || $new !== $confirm) {
                $this->flash('error', 'New password must be at least 8 characters and match confirmation.');
            } else {
                \App\Models\User::updatePassword((int)$user['id'], password_hash($new, PASSWORD_DEFAULT));
                EmailLog::add((int)$user['id'], null, null, 'password_changed', 'success', 'Changed own password');
                $this->flash('success', 'Password updated.');
            }
            header('Location: index.php?route=settings'); return;
        }

        if ($action === 'branding' && in_array($user['role'], ['Super Admin', 'Administrator'], true)) {
            $company = trim((string)($_POST['company_name'] ?? 'Company Webmail'));
            $logoText = trim((string)($_POST['logo_text'] ?? 'CW'));
            $color = trim((string)($_POST['primary_color'] ?? '#4f7cff'));
            if (!preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) $color = '#4f7cff';
            Setting::set('company_name', $company !== '' ? $company : 'Company Webmail');
            Setting::set('logo_text', $logoText !== '' ? mb_substr($logoText, 0, 4) : 'CW');
            Setting::set('primary_color', $color);
            EmailLog::add((int)$user['id'], null, null, 'branding_updated', 'success', 'Updated branding');
            $this->flash('success', 'Branding saved.');
            header('Location: index.php?route=settings'); return;
        }

        $this->flash('error', 'Unknown action.');
        header('Location: index.php?route=settings');
    }

    public function updateSignature(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        $mailboxId = (int)($_POST['mailbox_id'] ?? 0);
        $signature = (string)($_POST['signature_html'] ?? '');
        $user = Auth::user();
        $mailbox = Mailbox::find($mailboxId);
        if (!$mailbox || !Mailbox::userCanAccess((int)$user['id'], $mailboxId, 'can_send', $user['role'])) {
            $this->flash('error', 'You cannot edit the signature for this mailbox.');
            header('Location: index.php?route=settings'); return;
        }
        $signature = MailController::sanitizeEmailHtml($signature);
        \App\Services\Database::pdo()->prepare('UPDATE mailboxes SET signature_html = ? WHERE id = ?')->execute([$signature, $mailboxId]);
        EmailLog::add((int)$user['id'], $mailboxId, null, 'signature_updated', 'success', 'Updated mailbox signature');
        $this->flash('success', 'Signature updated for ' . $mailbox['email_address'] . '.');
        header('Location: index.php?route=settings');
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
