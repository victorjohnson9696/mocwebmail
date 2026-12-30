<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
$isEdit = $mode === 'edit';
?>
<div class="cw-page-head">
  <div>
    <h1 class="h4 fw-semibold mb-1"><?= $isEdit ? 'Edit mailbox' : 'Add mailbox' ?></h1>
    <p class="text-secondary small mb-0"><?= $isEdit ? $e($mailbox['email_address']) : 'Configure a company email address for sending and receiving.' ?></p>
  </div>
  <a href="index.php?route=admin/mailboxes" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to mailboxes</a>
</div>

<form method="post" action="index.php?route=<?= $isEdit ? 'admin/mailboxes/edit' : 'admin/mailboxes/create' ?>">
  <?= Csrf::field() ?>
  <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int)$mailbox['id'] ?>"><?php endif; ?>
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="cw-card p-3 mb-3">
        <h2 class="h6 mb-3">Identity</h2>
        <div class="mb-3">
          <label class="form-label small text-secondary" for="name">Mailbox name</label>
          <input type="text" class="form-control cw-input" id="name" name="name" value="<?= $e($mailbox['name']) ?>" placeholder="e.g. Support" required>
        </div>
        <div class="mb-3">
          <label class="form-label small text-secondary" for="email_address">Company email address</label>
          <input type="email" class="form-control cw-input" id="email_address" name="email_address" value="<?= $e($mailbox['email_address']) ?>" placeholder="support@mycompany.com" required>
        </div>
        <div class="mb-3">
          <label class="form-label small text-secondary" for="display_name">Display name</label>
          <input type="text" class="form-control cw-input" id="display_name" name="display_name" value="<?= $e($mailbox['display_name'] ?? '') ?>" placeholder="Company Support">
        </div>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= (int)$mailbox['is_active'] ? 'checked' : '' ?>>
          <label class="form-check-label small" for="is_active">Mailbox is active</label>
        </div>
      </div>
      <div class="cw-card p-3">
        <h2 class="h6 mb-1">Email signature</h2>
        <p class="small text-secondary">Appended to replies/forwards and available as the default signature in the composer. Basic HTML allowed.</p>
        <textarea class="form-control cw-input" name="signature_html" rows="4" placeholder="&lt;p&gt;Best regards,&lt;br&gt;Support Team&lt;/p&gt;"><?= $e($mailbox['signature_html'] ?? '') ?></textarea>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="cw-card p-3 mb-3">
        <h2 class="h6 mb-1">SMTP (outgoing)</h2>
        <p class="small text-secondary">Used by PHPMailer to send real email from <strong><?= $e($mailbox['email_address'] ?: 'this address') ?></strong>.</p>
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label small text-secondary" for="smtp_host">SMTP host</label>
            <input type="text" class="form-control cw-input" id="smtp_host" name="smtp_host" value="<?= $e($mailbox['smtp_host'] ?? '') ?>" placeholder="smtp.mycompany.com">
          </div>
          <div class="col-md-4">
            <label class="form-label small text-secondary" for="smtp_port">Port</label>
            <input type="number" class="form-control cw-input" id="smtp_port" name="smtp_port" value="<?= (int)$mailbox['smtp_port'] ?>" min="1" max="65535">
          </div>
          <div class="col-md-4">
            <label class="form-label small text-secondary" for="smtp_encryption">Encryption</label>
            <select class="form-select cw-input" id="smtp_encryption" name="smtp_encryption">
              <option value="tls" <?= $mailbox['smtp_encryption'] === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
              <option value="ssl" <?= $mailbox['smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL/TLS (465)</option>
              <option value="none" <?= $mailbox['smtp_encryption'] === 'none' ? 'selected' : '' ?>>None (25)</option>
            </select>
          </div>
          <div class="col-md-8">
            <label class="form-label small text-secondary" for="smtp_username">SMTP username</label>
            <input type="text" class="form-control cw-input" id="smtp_username" name="smtp_username" value="<?= $e($mailbox['smtp_username'] ?? '') ?>" autocomplete="off" placeholder="usually the full email address">
          </div>
          <div class="col-12">
            <label class="form-label small text-secondary" for="smtp_password">SMTP password <?= $isEdit ? '(leave blank to keep current)' : '' ?></label>
            <input type="password" class="form-control cw-input" id="smtp_password" name="smtp_password" autocomplete="new-password" placeholder="<?= $isEdit ? '••••••••' : 'App password or mailbox password' ?>">
          </div>
        </div>
      </div>

      <div class="cw-card p-3">
        <h2 class="h6 mb-1">IMAP (incoming)</h2>
        <p class="small text-secondary">Used by the sync service to fetch new messages into this mailbox's Inbox.</p>
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label small text-secondary" for="imap_host">IMAP host</label>
            <input type="text" class="form-control cw-input" id="imap_host" name="imap_host" value="<?= $e($mailbox['imap_host'] ?? '') ?>" placeholder="imap.mycompany.com">
          </div>
          <div class="col-md-4">
            <label class="form-label small text-secondary" for="imap_port">Port</label>
            <input type="number" class="form-control cw-input" id="imap_port" name="imap_port" value="<?= (int)$mailbox['imap_port'] ?>" min="1" max="65535">
          </div>
          <div class="col-md-4">
            <label class="form-label small text-secondary" for="imap_encryption">Encryption</label>
            <select class="form-select cw-input" id="imap_encryption" name="imap_encryption">
              <option value="ssl" <?= $mailbox['imap_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL/TLS (993)</option>
              <option value="tls" <?= $mailbox['imap_encryption'] === 'tls' ? 'selected' : '' ?>>STARTTLS (143)</option>
              <option value="none" <?= $mailbox['imap_encryption'] === 'none' ? 'selected' : '' ?>>None (143)</option>
            </select>
          </div>
          <div class="col-md-8">
            <label class="form-label small text-secondary" for="imap_username">IMAP username</label>
            <input type="text" class="form-control cw-input" id="imap_username" name="imap_username" value="<?= $e($mailbox['imap_username'] ?? '') ?>" autocomplete="off" placeholder="usually the full email address">
          </div>
          <div class="col-md-8">
            <label class="form-label small text-secondary" for="imap_password">IMAP password <?= $isEdit ? '(leave blank to keep current)' : '' ?></label>
            <input type="password" class="form-control cw-input" id="imap_password" name="imap_password" autocomplete="new-password" placeholder="<?= $isEdit ? '••••••••' : 'Mailbox password / app password' ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small text-secondary" for="imap_mailbox">Folder</label>
            <input type="text" class="form-control cw-input" id="imap_mailbox" name="imap_mailbox" value="<?= $e($mailbox['imap_mailbox'] ?? 'INBOX') ?>">
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="d-flex gap-2 mt-3">
    <button type="submit" class="btn cw-btn-primary"><i class="bi bi-check2 me-1"></i><?= $isEdit ? 'Save mailbox' : 'Create mailbox' ?></button>
    <a href="index.php?route=admin/mailboxes" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>
