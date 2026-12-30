<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
$allOk = !in_array(false, $checks, true);
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install · Company Webmail</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/app.css" rel="stylesheet">
</head>
<body class="cw-auth-body">
<div class="cw-install-wrap py-4">
  <div class="cw-install-card">
    <div class="d-flex align-items-center gap-3 mb-3">
      <div class="cw-auth-logo"><i class="bi bi-envelope-paper"></i></div>
      <div>
        <h1 class="h4 fw-semibold mb-0">Company Webmail installer</h1>
        <div class="text-secondary small">Creates the database schema, Super Admin account, and optional first mailbox.</div>
      </div>
    </div>

    <?php if (!empty($flash)): ?>
      <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> py-2 small"><?= $e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($alreadyInstalled): ?>
      <div class="alert alert-info small">
        <strong>Already installed.</strong> <code>config/database.local.php</code> exists. Delete that file if you intentionally want to reinstall (existing data will be kept unless the schema changes).
      </div>
      <a href="index.php?route=login" class="btn cw-btn-primary">Go to sign in</a>
    <?php else: ?>
      <div class="cw-card p-3 mb-3">
        <h2 class="h6 mb-2">Server requirements</h2>
        <?php foreach ($checks as $label => $ok): ?>
          <div class="d-flex justify-content-between align-items-center small py-1">
            <span><?= $e($label) ?></span>
            <span class="badge <?= $ok ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $ok ? 'OK' : 'Missing' ?></span>
          </div>
        <?php endforeach; ?>
        <?php if (!$allOk): ?>
          <div class="small text-warning mt-2"><i class="bi bi-exclamation-triangle me-1"></i>Fix missing requirements before installing. The IMAP extension is required to receive mail; without it the installer can still run for sending/administration.</div>
        <?php endif; ?>
      </div>

      <form method="post" action="index.php?route=install" autocomplete="off">
        <?= Csrf::field() ?>
        <div class="cw-card p-3 mb-3">
          <h2 class="h6 mb-3">1. Database (MySQL / MariaDB)</h2>
          <div class="row g-3">
            <div class="col-md-8"><label class="form-label small text-secondary">DB host</label><input class="form-control cw-input" name="db_host" value="127.0.0.1" required></div>
            <div class="col-md-4"><label class="form-label small text-secondary">DB port</label><input class="form-control cw-input" name="db_port" type="number" value="3306" required></div>
            <div class="col-md-4"><label class="form-label small text-secondary">DB name</label><input class="form-control cw-input" name="db_name" value="company_webmail" required pattern="[A-Za-z0-9_]+"></div>
            <div class="col-md-4"><label class="form-label small text-secondary">DB user</label><input class="form-control cw-input" name="db_user" value="root" required></div>
            <div class="col-md-4"><label class="form-label small text-secondary">DB password</label><input class="form-control cw-input" name="db_pass" type="password" value=""></div>
          </div>
          <div class="form-text">The database is created if it doesn't exist. The credentials are written to <code>config/database.local.php</code>.</div>
        </div>

        <div class="cw-card p-3 mb-3">
          <h2 class="h6 mb-3">2. Company &amp; Super Admin</h2>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label small text-secondary">Company name</label><input class="form-control cw-input" name="company_name" value="My Company"></div>
            <div class="col-md-6"><label class="form-label small text-secondary">Admin name</label><input class="form-control cw-input" name="admin_name" value="Super Admin" required></div>
            <div class="col-md-6"><label class="form-label small text-secondary">Admin email (login)</label><input class="form-control cw-input" name="admin_email" type="email" placeholder="admin@mycompany.com" required></div>
            <div class="col-md-6"><label class="form-label small text-secondary">Admin password (8+ chars)</label><input class="form-control cw-input" name="admin_password" type="password" minlength="8" required></div>
          </div>
        </div>

        <div class="cw-card p-3 mb-3">
          <h2 class="h6 mb-1">3. First company mailbox <span class="text-secondary fw-normal small">(optional — can also be added later)</span></h2>
          <p class="small text-secondary">Enter a real company email address. For Gmail Workspace / Microsoft 365 / cPanel, use the provider's SMTP and IMAP hosts and an app password where required.</p>
          <div class="row g-3">
            <div class="col-md-8"><label class="form-label small text-secondary">Mailbox email address</label><input class="form-control cw-input" name="mailbox_email" type="email" placeholder="info@mycompany.com"></div>
            <div class="col-md-4"><label class="form-label small text-secondary">Mailbox name</label><input class="form-control cw-input" name="mailbox_name" placeholder="Info"></div>
            <div class="col-12"><hr class="my-1"></div>
            <div class="col-md-4"><label class="form-label small text-secondary">SMTP host</label><input class="form-control cw-input" name="smtp_host" placeholder="smtp.mycompany.com"></div>
            <div class="col-md-2"><label class="form-label small text-secondary">SMTP port</label><input class="form-control cw-input" name="smtp_port" type="number" value="587"></div>
            <div class="col-md-3"><label class="form-label small text-secondary">SMTP encryption</label><select class="form-select cw-input" name="smtp_encryption"><option value="tls">STARTTLS</option><option value="ssl">SSL/TLS</option><option value="none">None</option></select></div>
            <div class="col-md-3"><label class="form-label small text-secondary">SMTP username</label><input class="form-control cw-input" name="smtp_username" placeholder="info@mycompany.com"></div>
            <div class="col-md-4"><label class="form-label small text-secondary">SMTP password</label><input class="form-control cw-input" name="smtp_password" type="password" autocomplete="new-password"></div>
            <div class="col-md-4"><label class="form-label small text-secondary">IMAP host</label><input class="form-control cw-input" name="imap_host" placeholder="imap.mycompany.com"></div>
            <div class="col-md-2"><label class="form-label small text-secondary">IMAP port</label><input class="form-control cw-input" name="imap_port" type="number" value="993"></div>
            <div class="col-md-2"><label class="form-label small text-secondary">IMAP encryption</label><select class="form-select cw-input" name="imap_encryption"><option value="ssl">SSL/TLS</option><option value="tls">STARTTLS</option><option value="none">None</option></select></div>
            <div class="col-md-4"><label class="form-label small text-secondary">IMAP username</label><input class="form-control cw-input" name="imap_username" placeholder="info@mycompany.com"></div>
            <div class="col-md-4"><label class="form-label small text-secondary">IMAP password</label><input class="form-control cw-input" name="imap_password" type="password" autocomplete="new-password"></div>
          </div>
        </div>

        <button type="submit" class="btn cw-btn-primary w-100 py-2"><i class="bi bi-download me-1"></i>Install Company Webmail</button>
      </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
