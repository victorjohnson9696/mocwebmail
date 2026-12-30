<?php
use App\Services\View;
$e = static fn($v) => View::e($v);
$cards = [
    ['label'=>'Received emails','value'=>$stats['received'] ?? 0,'icon'=>'inbox','class'=>'cw-stat-blue'],
    ['label'=>'Sent emails','value'=>$stats['sent'] ?? 0,'icon'=>'send','class'=>'cw-stat-green'],
    ['label'=>'Unread','value'=>$stats['unread'] ?? 0,'icon'=>'envelope-exclamation','class'=>'cw-stat-amber'],
    ['label'=>'Drafts','value'=>$stats['drafts'] ?? 0,'icon'=>'file-earmark-text','class'=>'cw-stat-purple'],
    ['label'=>'Configured mailboxes','value'=>$stats['mailboxes'] ?? 0,'icon'=>'envelope-at','class'=>'cw-stat-cyan'],
];
$maxVal = 1;
foreach ($cards as $c) { $maxVal = max($maxVal, (int)$c['value']); }
?>
<div class="cw-page-head">
  <div>
    <h1 class="h4 fw-semibold mb-1">Dashboard</h1>
    <p class="text-secondary small mb-0">Overview of mailbox activity<?= !empty($activeMailbox['email_address']) ? ' for ' . $e($activeMailbox['email_address']) : '' ?>.</p>
  </div>
  <a href="index.php?route=compose<?= $activeMailboxId ? '&mailbox=' . (int)$activeMailboxId : '' ?>" class="btn cw-btn-primary"><i class="bi bi-pencil-square me-1"></i>Compose</a>
</div>

<div class="row g-3 mb-4">
  <?php foreach ($cards as $c): ?>
    <div class="col-6 col-md-4 col-xl">
      <div class="cw-card cw-stat-card h-100">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <span class="cw-stat-label"><?= $e($c['label']) ?></span>
          <span class="cw-stat-icon <?= $e($c['class']) ?>"><i class="bi bi-<?= $e($c['icon']) ?>"></i></span>
        </div>
        <div class="cw-stat-value"><?= (int)$c['value'] ?></div>
        <div class="cw-meter mt-2"><span style="width: <?= round(((int)$c['value'] / $maxVal) * 100) ?>%"></span></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="cw-card h-100">
      <div class="cw-card-head">
        <h2 class="h6 mb-0"><i class="bi bi-clock-history me-2 text-secondary"></i>Recent email activity</h2>
        <a href="index.php?route=inbox<?= $activeMailboxId ? '&mailbox=' . (int)$activeMailboxId : '' ?>" class="small text-decoration-none">Open inbox</a>
      </div>
      <?php if (empty($recent)): ?>
        <div class="cw-empty py-5">
          <i class="bi bi-inbox"></i>
          <div class="mt-2 text-secondary">No messages yet. New mail will appear after a sync.</div>
        </div>
      <?php else: ?>
      <div class="list-group list-group-flush">
        <?php foreach ($recent as $m): ?>
          <a href="index.php?route=message&id=<?= (int)$m['id'] ?>" class="list-group-item list-group-item-action cw-recent-item">
            <div class="d-flex align-items-center gap-3">
              <div class="cw-avatar-sm <?= $m['direction'] === 'outgoing' ? 'cw-avatar-out' : '' ?>"><?= $e(strtoupper(mb_substr(($m['direction'] === 'outgoing' ? $m['mailbox_email'] : ($m['from_name'] ?: $m['from_email'] ?: '?')) ?? '?', 0, 1))) ?></div>
              <div class="flex-grow-1 overflow-hidden">
                <div class="d-flex justify-content-between gap-2">
                  <span class="fw-medium text-truncate <?= (int)$m['is_read'] === 0 ? 'text-white' : 'text-secondary' ?>"><?= $e($m['direction'] === 'outgoing' ? ('To: ' . ($m['from_name'] ?: $m['from_email'])) : ($m['from_name'] ?: $m['from_email'] ?: '(unknown)')) ?></span>
                  <span class="text-secondary small text-nowrap"><?= $e(date('M j, H:i', strtotime($m['received_at'] ?: ($m['sent_at'] ?: $m['created_at'])))) ?></span>
                </div>
                <div class="small text-truncate <?= (int)$m['is_read'] === 0 ? 'text-light' : 'text-secondary' ?>"><?= $e($m['subject'] ?: '(no subject)') ?></div>
              </div>
              <?php if ($m['direction'] === 'outgoing'): ?><span class="badge text-bg-secondary">Sent</span><?php endif; ?>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="cw-card h-100">
      <div class="cw-card-head"><h2 class="h6 mb-0"><i class="bi bi-bar-chart-line me-2 text-secondary"></i>Mailbox breakdown</h2></div>
      <div class="p-3">
        <?php
        $breakdown = [
            ['Inbox', $counts['inbox'] ?? 0, 'bg-primary'],
            ['Sent', $counts['sent'] ?? 0, 'bg-success'],
            ['Drafts', $counts['drafts'] ?? 0, 'bg-warning'],
            ['Starred', $counts['starred'] ?? 0, 'bg-info'],
            ['Archive', $counts['archive'] ?? 0, 'bg-secondary'],
            ['Spam', $counts['spam'] ?? 0, 'bg-danger'],
            ['Trash', $counts['trash'] ?? 0, 'bg-dark'],
        ];
        $total = max(1, array_sum(array_column($breakdown, 1)));
        foreach ($breakdown as [$label, $val, $cls]): ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between small mb-1">
              <span class="text-secondary"><?= $e($label) ?></span>
              <span class="fw-medium"><?= (int)$val ?></span>
            </div>
            <div class="progress cw-progress" role="progressbar" aria-label="<?= $e($label) ?>" aria-valuenow="<?= (int)$val ?>" aria-valuemin="0" aria-valuemax="<?= $total ?>">
              <div class="progress-bar <?= $cls ?>" style="width: <?= round(((int)$val / $total) * 100) ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
        <div class="d-grid gap-2 mt-4">
          <a class="btn btn-outline-secondary btn-sm" href="index.php?route=inbox<?= $activeMailboxId ? '&mailbox=' . (int)$activeMailboxId : '' ?>"><i class="bi bi-inbox me-1"></i>Go to Inbox</a>
          <a class="btn btn-outline-secondary btn-sm" href="index.php?route=drafts<?= $activeMailboxId ? '&mailbox=' . (int)$activeMailboxId : '' ?>"><i class="bi bi-file-earmark-text me-1"></i>Open Drafts</a>
        </div>
      </div>
    </div>
  </div>
</div>
