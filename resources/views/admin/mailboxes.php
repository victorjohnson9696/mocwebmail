<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
?>
<div class="cw-page-head">
  <div>
    <h1 class="h4 fw-semibold mb-1">Company mailboxes</h1>
    <p class="text-secondary small mb-0">Configure SMTP sending and IMAP receiving per company address.</p>
  </div>
  <a href="index.php?route=admin/mailboxes/create" class="btn cw-btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add mailbox</a>
</div>

<div class="cw-card">
  <div class="table-responsive">
    <table class="table table-dark table-hover align-middle mb-0 cw-table">
      <thead><tr><th>Mailbox</th><th>SMTP</th><th>IMAP</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($mailboxes as $mb): ?>
        <tr>
          <td>
            <div class="fw-medium"><?= $e($mb['name']) ?></div>
            <div class="small text-secondary"><?= $e($mb['email_address']) ?></div>
          </td>
          <td class="small">
            <?php if (!empty($mb['smtp_host'])): ?>
              <span class="text-light"><?= $e($mb['smtp_host']) ?>:<?= (int)$mb['smtp_port'] ?></span>
              <span class="text-secondary">(<?= $e(strtoupper($mb['smtp_encryption'])) ?>)</span>
            <?php else: ?><span class="text-warning">Not configured</span><?php endif; ?>
          </td>
          <td class="small">
            <?php if (!empty($mb['imap_host'])): ?>
              <span class="text-light"><?= $e($mb['imap_host']) ?>:<?= (int)$mb['imap_port'] ?></span>
              <span class="text-secondary">(<?= $e(strtoupper($mb['imap_encryption'])) ?>)</span>
            <?php else: ?><span class="text-warning">Not configured</span><?php endif; ?>
          </td>
          <td><span class="badge <?= (int)$mb['is_active'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int)$mb['is_active'] ? 'Active' : 'Inactive' ?></span></td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-sm btn-outline-secondary cw-test-btn" data-test="smtp" data-id="<?= (int)$mb['id'] ?>" title="Test SMTP connection"><i class="bi bi-send-check"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary cw-test-btn" data-test="imap" data-id="<?= (int)$mb['id'] ?>" title="Test IMAP connection"><i class="bi bi-cloud-download"></i></button>
            <a href="index.php?route=admin/mailboxes/edit&id=<?= (int)$mb['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
            <form method="post" action="index.php?route=admin/mailboxes/delete" class="d-inline" onsubmit="return confirm('Delete mailbox <?= $e($mb['email_address']) ?> and all its stored emails?');">
              <?= Csrf::field() ?>
              <input type="hidden" name="id" value="<?= (int)$mb['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($mailboxes)): ?>
        <tr><td colspan="5" class="text-center text-secondary py-4">No mailboxes configured yet.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<div class="small text-secondary mt-2"><i class="bi bi-info-circle me-1"></i>SMTP/IMAP passwords are encrypted at rest and never displayed.</div>
