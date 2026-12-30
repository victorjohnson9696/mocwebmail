<?php
use App\Services\View;
use App\Services\Csrf;
use App\Controllers\MailController;
use App\Services\Config;
$e = static fn($v) => View::e($v);
$msg = $message;
$mailboxQs = $activeMailboxId ? '&mailbox=' . (int)$activeMailboxId : '';
$backRoute = $activeNav ?: 'inbox';
$fromName = $msg['from_name'] ?: $msg['from_email'] ?: '(unknown sender)';
$fromEmail = $msg['from_email'] ?: '';
$ts = $msg['received_at'] ?: ($msg['sent_at'] ?: $msg['created_at']);
$isOutgoing = $msg['direction'] === 'outgoing';
$canSend = !empty($canSend);
$safeHtml = MailController::sanitizeEmailHtml((string)($msg['body_html'] ?? ''));
if ($safeHtml === '') {
    $safeHtml = nl2br(htmlspecialchars((string)($msg['body_text'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}
$toRecipients = array_filter($recipients, fn($r) => $r['type'] === 'to');
$ccRecipients = array_filter($recipients, fn($r) => $r['type'] === 'cc');
?>
<div class="cw-card cw-reader">
  <div class="cw-reader-toolbar">
    <a href="index.php?route=<?= $e($backRoute) ?><?= $mailboxQs ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to <?= $e(ucfirst($backRoute)) ?></a>
    <?php if ($canSend && !$msg['is_draft']): ?>
      <a href="index.php?route=compose&reply_to=<?= (int)$msg['id'] ?>&mailbox=<?= (int)$msg['mailbox_id'] ?>" class="btn btn-sm cw-btn-primary"><i class="bi bi-reply me-1"></i>Reply</a>
    <?php endif; ?>
    <?php if ($canSend): ?>
    <a href="index.php?route=compose&forward=<?= (int)$msg['id'] ?>&mailbox=<?= (int)$msg['mailbox_id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-forward me-1"></i>Forward</a>
    <?php endif; ?>
    <?php if ($canSend && $msg['is_draft']): ?>
      <a href="index.php?route=compose&draft_id=<?= (int)$msg['id'] ?>&mailbox=<?= (int)$msg['mailbox_id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit draft</a>
    <?php endif; ?>

    <form method="post" action="index.php?route=message/read" class="d-inline">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
      <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-envelope me-1"></i><?= (int)$msg['is_read'] === 1 ? 'Mark Unread' : 'Mark Read' ?></button>
    </form>

    <form method="post" action="index.php?route=message/star" class="d-inline">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
      <button type="submit" class="btn btn-sm btn-outline-secondary" title="Toggle star"><i class="bi <?= $msg['is_starred'] ? 'bi-star-fill text-warning' : 'bi-star' ?>"></i></button>
    </form>

    <?php if ($canSend): ?>
    <form method="post" action="index.php?route=message/archive" class="d-inline">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
      <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-archive me-1"></i><?= (int)$msg['is_archived'] === 1 ? 'Unarchive' : 'Archive' ?></button>
    </form>

    <form method="post" action="index.php?route=message/spam" class="d-inline">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
      <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-exclamation-octagon me-1"></i><?= (int)$msg['is_spam'] === 1 ? 'Not spam' : 'Spam' ?></button>
    </form>

    <form method="post" action="index.php?route=message/move" class="d-inline-flex align-items-center gap-1 ms-auto">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
      <select name="target" class="form-select form-select-sm cw-input cw-move-select" aria-label="Move to folder" required>
        <option value="">Move to…</option>
        <option value="inbox">Inbox</option>
        <option value="archive">Archive</option>
        <option value="spam">Spam</option>
        <option value="trash">Trash</option>
      </select>
      <button type="submit" class="btn btn-sm btn-outline-secondary" title="Move message"><i class="bi bi-folder2-open me-1"></i>Move</button>
    </form>

    <form method="post" action="index.php?route=message/delete" class="d-inline">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
      <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('<?= (int)$msg['is_deleted'] === 1 ? 'Permanently delete this message?' : 'Move this message to Trash?' ?>');">
        <i class="bi bi-trash me-1"></i><?= (int)$msg['is_deleted'] === 1 ? 'Delete forever' : 'Trash' ?>
      </button>
    </form>
    <?php else: ?>
    <span class="badge text-bg-secondary ms-auto"><i class="bi bi-eye me-1"></i>Read-only</span>
    <?php endif; ?>
  </div>

  <div class="cw-reader-head">
    <div class="d-flex align-items-start gap-3">
      <div class="cw-avatar cw-avatar-lg"><?= $e(strtoupper(mb_substr($fromName !== '' ? $fromName : '?', 0, 1))) ?></div>
      <div class="flex-grow-1 min-w-0">
        <h1 class="cw-reader-subject"><?= $e($msg['subject'] ?: '(no subject)') ?></h1>
        <div class="d-flex flex-wrap gap-2 align-items-baseline">
          <span class="fw-semibold"><?= $e($fromName) ?></span>
          <?php if ($fromEmail !== ''): ?><span class="text-secondary small">&lt;<?= $e($fromEmail) ?>&gt;</span><?php endif; ?>
          <span class="text-secondary small ms-auto text-nowrap"><i class="bi bi-clock me-1"></i><?= $e(date('M j, Y · H:i', strtotime($ts))) ?> UTC</span>
        </div>
        <div class="small text-secondary mt-1">
          <span>to</span>
          <?php if (!empty($toRecipients)): ?>
            <?php foreach ($toRecipients as $i => $r): ?><?= $i > 0 ? ', ' : '' ?><?= $e($r['name'] ? ($r['name'] . ' <' . $r['email'] . '>') : $r['email']) ?><?php endforeach; ?>
          <?php else: ?>
            <?= $e($msg['to_addresses'] ?: '—') ?>
          <?php endif; ?>
          <?php if (!empty($ccRecipients)): ?>
            <span class="ms-2">· cc <?php foreach ($ccRecipients as $i => $r): ?><?= $i > 0 ? ', ' : '' ?><?= $e($r['name'] ? ($r['name'] . ' <' . $r['email'] . '>') : $r['email']) ?><?php endforeach; ?></span>
          <?php endif; ?>
          <?php if (!empty($msg['mailbox_email'])): ?>
            <span class="ms-2">· via <?= $e($msg['mailbox_email']) ?></span>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="cw-reader-body">
    <div class="cw-email-html">
      <?= $safeHtml ?>
    </div>
  </div>

  <?php if (!empty($attachments)): ?>
  <div class="cw-reader-attachments">
    <div class="small text-secondary mb-2"><i class="bi bi-paperclip me-1"></i><?= count($attachments) ?> attachment<?= count($attachments) === 1 ? '' : 's' ?></div>
    <div class="d-flex flex-wrap gap-2">
      <?php foreach ($attachments as $att):
        $size = (int)$att['size_bytes'];
        $sizeStr = $size > 1048576 ? round($size / 1048576, 1) . ' MB' : round($size / 1024, 1) . ' KB';
        $isImage = str_starts_with((string)$att['mime_type'], 'image/');
      ?>
        <a href="index.php?route=attachment&id=<?= (int)$att['id'] ?>" class="cw-attachment-chip" target="_blank" rel="noopener">
          <i class="bi <?= $isImage ? 'bi-file-earmark-image' : 'bi-file-earmark-arrow-down' ?>"></i>
          <span class="text-truncate"><?= $e($att['original_name']) ?></span>
          <span class="text-secondary small"><?= $e($sizeStr) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
