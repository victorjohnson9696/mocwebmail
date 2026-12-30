<?php
use App\Services\View;
use App\Services\Auth;
use App\Services\Config;
use App\Models\Mailbox;
use App\Models\Setting;
use App\Models\Message;

$e = static fn($v) => View::e($v);
$currentUser = $currentUser ?? Auth::user();
$appName = Setting::get('company_name', Config::get('app', 'name', 'Company Webmail'));
$logoText = Setting::get('logo_text', 'CW');
$primaryColor = Setting::get('primary_color', '#4f7cff');

if (!isset($mailboxes)) {
    $mailboxes = $currentUser ? Mailbox::forUser((int)$currentUser['id'], $currentUser['role'] ?? null) : [];
}
if (!isset($activeMailboxId)) {
    $activeMailboxId = (int)($_SESSION['active_mailbox_id'] ?? 0);
    $found = false;
    foreach ($mailboxes as $mb) { if ((int)$mb['id'] === $activeMailboxId) { $found = true; break; } }
    if (!$found && !empty($mailboxes)) $activeMailboxId = (int)$mailboxes[0]['id'];
}
if (!isset($counts) && $activeMailboxId) {
    $counts = Message::counts($activeMailboxId);
}
$counts = $counts ?? ['inbox'=>0,'sent'=>0,'drafts'=>0,'starred'=>0,'archive'=>0,'spam'=>0,'trash'=>0,'unread'=>0];
$activeMailbox = null;
foreach ($mailboxes as $mb) { if ((int)$mb['id'] === (int)$activeMailboxId) { $activeMailbox = $mb; break; } }
$canComposeAny = false;
if ($currentUser) {
    foreach ($mailboxes as $mb) {
        if (Mailbox::userCanAccess((int)$currentUser['id'], (int)$mb['id'], 'can_send', $currentUser['role'] ?? null)) { $canComposeAny = true; break; }
    }
}
$activeNav = $activeNav ?? '';
$flash = $flash ?? null;
if ($flash === null && !empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }
$isAdmin = $currentUser && in_array($currentUser['role'] ?? '', ['Super Admin', 'Administrator'], true);
$routeBase = 'index.php?route=';
$mailboxQuery = $activeMailboxId ? ('&mailbox=' . $activeMailboxId) : '';
$navItems = [
    ['key'=>'dashboard','label'=>'Dashboard','icon'=>'speedometer2','route'=>'dashboard','count'=>null],
    ['key'=>'inbox','label'=>'Inbox','icon'=>'inbox','route'=>'inbox','count'=>$counts['inbox'] ?? 0,'badge'=>$counts['unread'] ?? 0],
    ['key'=>'sent','label'=>'Sent','icon'=>'send','route'=>'sent','count'=>$counts['sent'] ?? 0],
    ['key'=>'drafts','label'=>'Drafts','icon'=>'file-earmark-text','route'=>'drafts','count'=>$counts['drafts'] ?? 0],
    ['key'=>'starred','label'=>'Starred','icon'=>'star','route'=>'starred','count'=>$counts['starred'] ?? 0],
    ['key'=>'archive','label'=>'Archive','icon'=>'archive','route'=>'archive','count'=>$counts['archive'] ?? 0],
    ['key'=>'spam','label'=>'Spam','icon'=>'exclamation-octagon','route'=>'spam','count'=>$counts['spam'] ?? 0],
    ['key'=>'trash','label'=>'Trash','icon'=>'trash','route'=>'trash','count'=>$counts['trash'] ?? 0],
];
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= $e($csrf) ?>">
<title><?= $e($title ?? 'Mail') ?> · <?= $e($appName) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/app.css" rel="stylesheet">
<style>:root{--cw-primary: <?= $e($primaryColor) ?>;}</style>
</head>
<body class="cw-body">
<div class="cw-app">
  <!-- Sidebar -->
  <aside class="cw-sidebar" id="cwSidebar">
    <div class="cw-brand">
      <div class="cw-logo"><?= $e($logoText) ?></div>
      <div class="cw-brand-text">
        <div class="fw-semibold text-truncate"><?= $e($appName) ?></div>
        <div class="small text-secondary text-truncate">Webmail</div>
      </div>
      <button class="btn btn-sm btn-link text-secondary d-lg-none ms-auto" id="cwSidebarClose" type="button" aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
    </div>

    <?php if ($canComposeAny): ?>
    <a href="<?= $routeBase ?>compose<?= $mailboxQuery ?>" class="btn cw-compose-btn w-100 mb-3"><i class="bi bi-pencil-square me-2"></i>Compose</a>
    <?php endif; ?>

    <?php if (!empty($mailboxes)): ?>
    <div class="cw-mailbox-select mb-2">
      <label class="form-label small text-secondary mb-1">Mailbox</label>
      <select class="form-select form-select-sm cw-select" id="cwMailboxSwitch" aria-label="Switch mailbox">
        <?php foreach ($mailboxes as $mb): ?>
          <option value="<?= (int)$mb['id'] ?>" <?= (int)$mb['id'] === (int)$activeMailboxId ? 'selected' : '' ?>><?= $e($mb['email_address']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>

    <nav class="cw-nav">
      <?php foreach ($navItems as $item): ?>
        <a href="<?= $routeBase . $item['route'] . $mailboxQuery ?>" class="cw-nav-link <?= $activeNav === $item['key'] ? 'active' : '' ?>">
          <i class="bi bi-<?= $e($item['icon']) ?>"></i>
          <span class="cw-nav-label"><?= $e($item['label']) ?></span>
          <?php if (!empty($item['badge'])): ?>
            <span class="badge rounded-pill text-bg-primary ms-auto"><?= (int)$item['badge'] ?></span>
          <?php elseif ($item['count'] !== null): ?>
            <span class="cw-nav-count ms-auto"><?= (int)$item['count'] ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>

      <?php if ($isAdmin): ?>
        <div class="cw-nav-section">Administration</div>
        <a href="<?= $routeBase ?>admin/users" class="cw-nav-link <?= $activeNav === 'admin-users' ? 'active' : '' ?>"><i class="bi bi-people"></i><span class="cw-nav-label">Users &amp; Roles</span></a>
        <a href="<?= $routeBase ?>admin/mailboxes" class="cw-nav-link <?= $activeNav === 'admin-mailboxes' ? 'active' : '' ?>"><i class="bi bi-envelope-at"></i><span class="cw-nav-label">Mailboxes</span></a>
        <a href="<?= $routeBase ?>admin/logs" class="cw-nav-link <?= $activeNav === 'admin-logs' ? 'active' : '' ?>"><i class="bi bi-clock-history"></i><span class="cw-nav-label">Activity Logs</span></a>
      <?php endif; ?>

      <div class="cw-nav-section">Account</div>
      <a href="<?= $routeBase ?>settings" class="cw-nav-link <?= $activeNav === 'settings' ? 'active' : '' ?>"><i class="bi bi-gear"></i><span class="cw-nav-label">Settings</span></a>
      <a href="<?= $routeBase ?>logout" class="cw-nav-link"><i class="bi bi-box-arrow-right"></i><span class="cw-nav-label">Sign out</span></a>
    </nav>

    <div class="cw-sidebar-footer">
      <div class="d-flex align-items-center gap-2">
        <div class="cw-avatar"><?= $e(strtoupper(mb_substr($currentUser['name'] ?? 'U', 0, 1))) ?></div>
        <div class="small overflow-hidden">
          <div class="text-truncate fw-medium"><?= $e($currentUser['name'] ?? '') ?></div>
          <div class="text-secondary text-truncate"><?= $e($currentUser['role'] ?? '') ?></div>
        </div>
      </div>
    </div>
  </aside>
  <div class="cw-sidebar-backdrop" id="cwSidebarBackdrop"></div>

  <!-- Main -->
  <div class="cw-main">
    <header class="cw-topbar">
      <button class="btn btn-outline-secondary btn-sm d-lg-none me-2" id="cwSidebarToggle" type="button" aria-label="Open menu"><i class="bi bi-list"></i></button>
      <form class="cw-search flex-grow-1" method="get" action="index.php" role="search">
        <input type="hidden" name="route" value="<?= $e(in_array($activeNav, ['inbox','sent','drafts','starred','archive','spam','trash'], true) ? $activeNav : 'inbox') ?>">
        <?php if ($activeMailboxId): ?><input type="hidden" name="mailbox" value="<?= (int)$activeMailboxId ?>"><?php endif; ?>
        <i class="bi bi-search cw-search-icon"></i>
        <input type="search" name="q" class="form-control cw-search-input" placeholder="Search mail…" value="<?= $e($_GET['q'] ?? '') ?>" aria-label="Search mail">
      </form>
      <div class="d-flex align-items-center gap-2 ms-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" id="cwRefreshBtn" title="Sync inbox from IMAP" data-mailbox="<?= (int)$activeMailboxId ?>">
          <i class="bi bi-arrow-repeat"></i><span class="d-none d-md-inline ms-1">Sync</span>
        </button>
        <div class="cw-avatar d-none d-sm-flex" title="<?= $e($currentUser['name'] ?? '') ?>"><?= $e(strtoupper(mb_substr($currentUser['name'] ?? 'U', 0, 1))) ?></div>
      </div>
    </header>

    <main class="cw-content">
      <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show" role="alert">
          <?= $e($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>

<!-- Toast container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="cwToastContainer"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
