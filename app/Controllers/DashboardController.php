<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\Auth;
use App\Services\View;
use App\Models\Mailbox;
use App\Models\Message;

final class DashboardController
{
    public function index(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $mailboxes = Mailbox::forUser((int)$user['id'], $user['role']);
        $activeMailboxId = $this->resolveMailboxId($mailboxes);

        $stats = Message::dashboardStats($activeMailboxId);
        $stats['mailboxes'] = count($mailboxes);
        $recent = Message::recent(8, $activeMailboxId);
        $counts = $activeMailboxId ? Message::counts($activeMailboxId) : ['inbox'=>0,'sent'=>0,'drafts'=>0,'starred'=>0,'archive'=>0,'spam'=>0,'trash'=>0,'unread'=>0];

        View::render('dashboard/index', [
            'title' => 'Dashboard',
            'mailboxes' => $mailboxes,
            'activeMailboxId' => $activeMailboxId,
            'stats' => $stats,
            'recent' => $recent,
            'counts' => $counts,
            'activeNav' => 'dashboard',
        ]);
    }

    private function resolveMailboxId(array $mailboxes): ?int
    {
        $requested = isset($_GET['mailbox']) ? (int)$_GET['mailbox'] : 0;
        if ($requested > 0) {
            foreach ($mailboxes as $m) {
                if ((int)$m['id'] === $requested) {
                    $_SESSION['active_mailbox_id'] = $requested;
                    return $requested;
                }
            }
        }
        $session = (int)($_SESSION['active_mailbox_id'] ?? 0);
        if ($session > 0) {
            foreach ($mailboxes as $m) {
                if ((int)$m['id'] === $session) return $session;
            }
        }
        if (!empty($mailboxes)) {
            $id = (int)$mailboxes[0]['id'];
            $_SESSION['active_mailbox_id'] = $id;
            return $id;
        }
        return null;
    }
}
