<?php
use App\Services\View;
$e = static fn($v) => View::e($v);
?>
<div class="cw-page-head">
  <div>
    <h1 class="h4 fw-semibold mb-1">Activity logs</h1>
    <p class="text-secondary small mb-0">Audit trail of sign-ins, sends, syncs, and administrative changes.</p>
  </div>
  <a href="index.php?route=dashboard" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Dashboard</a>
</div>

<div class="cw-card">
  <div class="table-responsive">
    <table class="table table-dark table-hover align-middle mb-0 cw-table">
      <thead><tr><th>Time (UTC)</th><th>User</th><th>Mailbox</th><th>Action</th><th>Status</th><th>Details</th><th>IP</th></tr></thead>
      <tbody>
        <?php foreach ($logs as $log): ?>
        <tr>
          <td class="small text-secondary text-nowrap"><?= $e(date('M j, Y H:i:s', strtotime($log['created_at']))) ?></td>
          <td class="small"><?= $e($log['user_name'] ?: '—') ?></td>
          <td class="small text-secondary"><?= $e($log['mailbox_email'] ?: '—') ?></td>
          <td class="small"><code class="cw-code"><?= $e($log['action']) ?></code></td>
          <td><span class="badge <?= $log['status'] === 'success' ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $e($log['status']) ?></span></td>
          <td class="small text-secondary cw-log-details"><?= $e($log['details'] ?: '') ?></td>
          <td class="small text-secondary"><?= $e($log['ip_address'] ?: '—') ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($logs)): ?>
        <tr><td colspan="7" class="text-center text-secondary py-4">No activity logged yet.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
