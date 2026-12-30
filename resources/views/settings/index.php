<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
$uid = (int)$user['id'];
?>
<div class="cw-page-head">
  <div>
    <h1 class="h4 fw-semibold mb-1">Settings</h1>
    <p class="text-secondary small mb-0">Manage your account, mailbox signatures<?= $canManageBranding ? ', and company branding' : '' ?>.</p>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="cw-card p-3 mb-3">
      <h2 class="h6 mb-3"><i class="bi bi-person me-2 text-secondary"></i>Profile</h2>
      <div class="mb-2"><span class="text-secondary small">Name</span><div class="fw-medium"><?= $e($user['name']) ?></div></div>
      <div class="mb-2"><span class="text-secondary small">Email</span><div class="fw-medium"><?= $e($user['email']) ?></div></div>
      <div class="mb-0"><span class="text-secondary small">Role</span><div class="fw-medium"><?= $e($user['role']) ?></div></div>
    </div>

    <div class="cw-card p-3">
      <h2 class="h6 mb-3"><i class="bi bi-shield-lock me-2 text-secondary"></i>Change password</h2>
      <form method="post" action="index.php?route=settings">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="password">
        <div class="mb-3">
          <label class="form-label small text-secondary" for="current_password">Current password</label>
          <input type="password" class="form-control cw-input" id="current_password" name="current_password" required autocomplete="current-password">
        </div>
        <div class="mb-3">
          <label class="form-label small text-secondary" for="new_password">New password</label>
          <input type="password" class="form-control cw-input" id="new_password" name="new_password" minlength="8" required autocomplete="new-password">
        </div>
        <div class="mb-3">
          <label class="form-label small text-secondary" for="confirm_password">Confirm new password</label>
          <input type="password" class="form-control cw-input" id="confirm_password" name="confirm_password" minlength="8" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn cw-btn-primary btn-sm">Update password</button>
      </form>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="cw-card p-3 mb-3">
      <h2 class="h6 mb-1"><i class="bi bi-vector-pen me-2 text-secondary"></i>Mailbox signatures</h2>
      <p class="small text-secondary">The signature is appended to replies/forwards and pre-filled in the composer for that mailbox.</p>
      <?php if (empty($mailboxes)): ?>
        <div class="alert alert-secondary small mb-0">No mailboxes assigned to you.</div>
      <?php endif; ?>
      <?php foreach ($mailboxes as $mb): ?>
        <form method="post" action="index.php?route=settings/signature" class="mb-3 pb-3 border-bottom border-secondary-subtle">
          <?= Csrf::field() ?>
          <input type="hidden" name="mailbox_id" value="<?= (int)$mb['id'] ?>">
          <label class="form-label small fw-medium" for="sig_<?= (int)$mb['id'] ?>"><?= $e($mb['email_address']) ?></label>
          <textarea class="form-control cw-input mb-2" id="sig_<?= (int)$mb['id'] ?>" name="signature_html" rows="3" placeholder="&lt;p&gt;Best regards,&lt;br&gt;Your name&lt;/p&gt;"><?= $e($mb['signature_html'] ?? '') ?></textarea>
          <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-check2 me-1"></i>Save signature</button>
        </form>
      <?php endforeach; ?>
    </div>

    <?php if ($canManageBranding): ?>
    <div class="cw-card p-3">
      <h2 class="h6 mb-3"><i class="bi bi-palette me-2 text-secondary"></i>Company branding</h2>
      <form method="post" action="index.php?route=settings">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="branding">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small text-secondary" for="company_name">Company name</label>
            <input type="text" class="form-control cw-input" id="company_name" name="company_name" value="<?= $e($branding['company_name']) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small text-secondary" for="logo_text">Logo initials</label>
            <input type="text" class="form-control cw-input" id="logo_text" name="logo_text" maxlength="4" value="<?= $e($branding['logo_text']) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small text-secondary" for="primary_color">Accent color</label>
            <input type="color" class="form-control form-control-color cw-input w-100" id="primary_color" name="primary_color" value="<?= $e($branding['primary_color']) ?>" title="Accent color">
          </div>
        </div>
        <button type="submit" class="btn cw-btn-primary btn-sm mt-3">Save branding</button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</div>
