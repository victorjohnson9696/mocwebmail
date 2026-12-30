<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
$isEdit = $mode === 'edit';
$uid = (int)$user['id'];
?>
<div class="cw-page-head">
  <div>
    <h1 class="h4 fw-semibold mb-1"><?= $isEdit ? 'Edit user' : 'Create user' ?></h1>
    <p class="text-secondary small mb-0"><?= $isEdit ? $e($user['email']) : 'Add a staff member to the webmail platform.' ?></p>
  </div>
  <a href="index.php?route=admin/users" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to users</a>
</div>

<form method="post" action="index.php?route=<?= $isEdit ? 'admin/users/edit' : 'admin/users/create' ?>">
  <?= Csrf::field() ?>
  <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= $uid ?>"><?php endif; ?>
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="cw-card p-3">
        <h2 class="h6 mb-3">Profile</h2>
        <div class="mb-3">
          <label class="form-label small text-secondary" for="name">Full name</label>
          <input type="text" class="form-control cw-input" id="name" name="name" value="<?= $e($user['name']) ?>" required>
        </div>
        <div class="mb-3">
          <label class="form-label small text-secondary" for="email">Email (login)</label>
          <input type="email" class="form-control cw-input" id="email" name="email" value="<?= $e($user['email']) ?>" required>
        </div>
        <div class="row g-3">
          <div class="col-md-6 mb-3">
            <label class="form-label small text-secondary" for="role_id">Role</label>
            <select class="form-select cw-input" id="role_id" name="role_id" required>
              <option value="">Select role…</option>
              <?php foreach ($roles as $r): ?>
                <option value="<?= (int)$r['id'] ?>" <?= (int)$r['id'] === (int)$user['role_id'] ? 'selected' : '' ?>><?= $e($r['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label small text-secondary" for="status">Status</label>
            <select class="form-select cw-input" id="status" name="status">
              <option value="active" <?= $user['status'] === 'active' ? 'selected' : '' ?>>Active</option>
              <option value="suspended" <?= $user['status'] === 'suspended' ? 'selected' : '' ?>>Suspended</option>
            </select>
          </div>
        </div>
        <div class="mb-1">
          <label class="form-label small text-secondary" for="password"><?= $isEdit ? 'New password (leave blank to keep current)' : 'Password' ?></label>
          <input type="password" class="form-control cw-input" id="password" name="password" minlength="8" <?= $isEdit ? '' : 'required' ?> placeholder="At least 8 characters">
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="cw-card p-3">
        <h2 class="h6 mb-1">Mailbox access</h2>
        <p class="small text-secondary">Choose which company mailboxes this user can read and send from. Super Admins and Administrators can access all mailboxes regardless.</p>
        <?php if (empty($mailboxes)): ?>
          <div class="alert alert-secondary small mb-0">No mailboxes configured yet. Add one under Mailboxes first.</div>
        <?php else: ?>
        <div class="table-responsive">
          <table class="table table-dark align-middle mb-0 cw-table">
            <thead><tr><th>Mailbox</th><th class="text-center">Read</th><th class="text-center">Send</th></tr></thead>
            <tbody>
              <?php foreach ($mailboxes as $mb): $mid = (int)$mb['id']; $perm = $userPermissions[$mid] ?? null; ?>
              <tr>
                <td>
                  <div class="fw-medium small"><?= $e($mb['name']) ?></div>
                  <div class="text-secondary small"><?= $e($mb['email_address']) ?></div>
                </td>
                <td class="text-center"><input class="form-check-input" type="checkbox" name="mailbox_read[]" value="<?= $mid ?>" <?= $perm && (int)$perm['can_read'] === 1 ? 'checked' : '' ?>></td>
                <td class="text-center"><input class="form-check-input" type="checkbox" name="mailbox_send[]" value="<?= $mid ?>" <?= $perm && (int)$perm['can_send'] === 1 ? 'checked' : '' ?>></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="d-flex gap-2 mt-3">
    <button type="submit" class="btn cw-btn-primary"><i class="bi bi-check2 me-1"></i><?= $isEdit ? 'Save changes' : 'Create user' ?></button>
    <a href="index.php?route=admin/users" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>
