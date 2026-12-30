<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
?>
<div class="cw-page-head">
  <div>
    <h1 class="h4 fw-semibold mb-1">Users &amp; Roles</h1>
    <p class="text-secondary small mb-0">Create staff accounts, assign mailboxes and permissions.</p>
  </div>
  <a href="index.php?route=admin/users/create" class="btn cw-btn-primary btn-sm"><i class="bi bi-person-plus me-1"></i>New user</a>
</div>

<div class="cw-card">
  <div class="table-responsive">
    <table class="table table-dark table-hover align-middle mb-0 cw-table">
      <thead>
        <tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Mailboxes</th><th>Last login</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): $uid = (int)$u['id']; ?>
        <tr>
          <td>
            <div class="d-flex align-items-center gap-2">
              <div class="cw-avatar-sm"><?= $e(strtoupper(mb_substr($u['name'], 0, 1))) ?></div>
              <span class="fw-medium"><?= $e($u['name']) ?></span>
            </div>
          </td>
          <td class="text-secondary"><?= $e($u['email']) ?></td>
          <td><span class="badge cw-role-badge <?= $u['role_name'] === 'Super Admin' ? 'cw-role-super' : ($u['role_name'] === 'Administrator' ? 'cw-role-admin' : 'cw-role-staff') ?>"><?= $e($u['role_name']) ?></span></td>
          <td><span class="badge <?= $u['status'] === 'active' ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $e(ucfirst($u['status'])) ?></span></td>
          <td>
            <?php if (!empty($permissions[$uid])): ?>
              <span class="small text-secondary"><?= count($permissions[$uid]) ?> mailbox(es)</span>
            <?php elseif (in_array($u['role_name'], ['Super Admin','Administrator'], true)): ?>
              <span class="small text-secondary">All mailboxes</span>
            <?php else: ?>
              <span class="small text-warning">None</span>
            <?php endif; ?>
          </td>
          <td class="small text-secondary"><?= $u['last_login_at'] ? $e(date('M j, Y H:i', strtotime($u['last_login_at']))) : '—' ?></td>
          <td class="text-end">
            <a href="index.php?route=admin/users/edit&id=<?= $uid ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
            <form method="post" action="index.php?route=admin/users/delete" class="d-inline" onsubmit="return confirm('Delete user <?= $e($u['email']) ?>? This cannot be undone.');">
              <?= Csrf::field() ?>
              <input type="hidden" name="id" value="<?= $uid ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" <?= $uid === (int)$currentUser['id'] ? 'disabled' : '' ?>><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
