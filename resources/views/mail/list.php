<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
$folderTitles = [
    'inbox'=>'Inbox','sent'=>'Sent','drafts'=>'Drafts','starred'=>'Starred',
    'archive'=>'Archive','spam'=>'Spam','trash'=>'Trash',
];
$folder = $folder ?? 'inbox';
$filters = $filters ?? ['q'=>'','date_from'=>'','date_to'=>'','unread'=>false];
$mailboxQs = $activeMailboxId ? '&mailbox=' . (int)$activeMailboxId : '';
$canOrganize = !empty($canOrganize);
$canCompose = $activeMailboxId && $activeMailbox && $canOrganize;
?>
<div class="cw-page-head flex-wrap gap-2">
  <div>
    <h1 class="h4 fw-semibold mb-1"><?= $e($title ?? ucfirst($folder)) ?>
      <?php if ($activeMailbox): ?><span class="text-secondary fw-normal fs-6 ms-1 d-none d-md-inline">· <?= $e($activeMailbox['email_address']) ?></span><?php endif; ?>
    </h1>
    <p class="text-secondary small mb-0"><?= count($messages) ?> conversation<?= count($messages) === 1 ? '' : 's' ?><?= !empty($filters['q']) ? ' matching “' . $e($filters['q']) . '”' : '' ?>.</p>
  </div>
  <div class="d-flex gap-2">
    <?php if ($canCompose): ?>
      <a href="index.php?route=compose&mailbox=<?= (int)$activeMailboxId ?>" class="btn cw-btn-primary btn-sm"><i class="bi bi-pencil-square me-1"></i>Compose</a>
    <?php endif; ?>
    <?php if (!empty($activeMailbox)): ?>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="cwInboxRefresh" data-mailbox="<?= (int)$activeMailboxId ?>"><i class="bi bi-arrow-repeat me-1"></i>Refresh</button>
    <?php endif; ?>
  </div>
</div>

<?php if (!$activeMailbox): ?>
  <div class="cw-card cw-empty py-5">
    <i class="bi bi-envelope-x"></i>
    <h2 class="h6 mt-3">No mailbox assigned</h2>
    <p class="text-secondary small mb-0">Ask an administrator to assign a company mailbox to your account.</p>
  </div>
<?php else: ?>

<div class="cw-card mb-3">
  <form method="get" class="row g-2 align-items-end p-3">
    <input type="hidden" name="route" value="<?= $e($folder) ?>">
    <input type="hidden" name="mailbox" value="<?= (int)$activeMailboxId ?>">
    <div class="col-12 col-md-4">
      <label class="form-label small text-secondary mb-1">Keyword, sender, recipient or subject</label>
      <input type="search" name="q" class="form-control form-control-sm cw-input" value="<?= $e($filters['q'] ?? '') ?>" placeholder="Search within <?= $e(strtolower($title ?? $folder)) ?>…">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small text-secondary mb-1">From date</label>
      <input type="date" name="date_from" class="form-control form-control-sm cw-input" value="<?= $e($filters['date_from'] ?? '') ?>">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small text-secondary mb-1">To date</label>
      <input type="date" name="date_to" class="form-control form-control-sm cw-input" value="<?= $e($filters['date_to'] ?? '') ?>">
    </div>
    <div class="col-6 col-md-2">
      <div class="form-check mt-3 mt-md-4">
        <input class="form-check-input" type="checkbox" name="unread" value="1" id="fUnread" <?= !empty($filters['unread']) ? 'checked' : '' ?>>
        <label class="form-check-label small" for="fUnread">Unread only</label>
      </div>
    </div>
    <div class="col-6 col-md-2 d-flex gap-2">
      <button class="btn btn-sm cw-btn-primary flex-grow-1" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
      <?php if (!empty($filters['q']) || !empty($filters['date_from']) || !empty($filters['date_to']) || !empty($filters['unread'])): ?>
        <a class="btn btn-sm btn-outline-secondary" href="index.php?route=<?= $e($folder) ?>&mailbox=<?= (int)$activeMailboxId ?>" title="Clear filters"><i class="bi bi-x-lg"></i></a>
      <?php endif; ?>
    </div>
  </form>
</div>

<form method="post" action="index.php?route=message/bulk" id="cwBulkForm">
  <?= Csrf::field() ?>
  <input type="hidden" name="bulk_action" id="cwBulkAction" value="">
  <div class="cw-card cw-list-card">
    <div class="cw-list-toolbar">
      <?php if ($canOrganize): ?>
      <label class="cw-check"><input type="checkbox" id="cwSelectAll" aria-label="Select all"></label>
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <button type="button" class="btn btn-sm btn-outline-secondary cw-bulk-btn" data-action="mark_read"><i class="bi bi-envelope-open me-1"></i>Read</button>
        <button type="button" class="btn btn-sm btn-outline-secondary cw-bulk-btn" data-action="mark_unread"><i class="bi bi-envelope me-1"></i>Unread</button>
        <?php if ($folder !== 'archive'): ?><button type="button" class="btn btn-sm btn-outline-secondary cw-bulk-btn" data-action="archive"><i class="bi bi-archive me-1"></i>Archive</button><?php endif; ?>
        <?php if ($folder !== 'spam'): ?><button type="button" class="btn btn-sm btn-outline-secondary cw-bulk-btn" data-action="spam"><i class="bi bi-exclamation-octagon me-1"></i>Spam</button><?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-danger cw-bulk-btn" data-action="delete" data-confirm="Move selected messages to Trash?"><i class="bi bi-trash me-1"></i>Delete</button>
        <span class="vr d-none d-md-inline-block opacity-25"></span>
        <select id="cwBulkTarget" name="bulk_target" class="form-select form-select-sm cw-input cw-bulk-target" aria-label="Destination folder for selected messages">
          <option value="">Move to…</option>
          <option value="inbox">Inbox</option>
          <option value="archive">Archive</option>
          <option value="spam">Spam</option>
          <option value="trash">Trash</option>
        </select>
        <button type="button" class="btn btn-sm btn-outline-secondary cw-bulk-btn" data-action="move"><i class="bi bi-folder2-open me-1"></i>Move</button>
      </div>
      <span class="ms-auto small text-secondary" id="cwSelectedCount">0 selected</span>
      <?php else: ?>
      <span class="small text-secondary"><i class="bi bi-eye me-1"></i>Read-only access to this mailbox</span>
      <?php endif; ?>
    </div>

    <?php if (empty($messages)): ?>
      <div class="cw-empty py-5">
        <i class="bi bi-inbox"></i>
        <div class="mt-2 text-secondary">No emails found<?= !empty($filters['q']) ? ' for this search' : ' in ' . $e(strtolower($title ?? $folder)) ?>.</div>
      </div>
    <?php else: ?>
      <div class="cw-list">
        <?php foreach ($messages as $m):
          $isUnread = (int)$m['is_read'] === 0;
          $who = $m['direction'] === 'outgoing'
              ? ('To: ' . ($m['to_addresses'] ?: '(no recipient)'))
              : ($m['from_name'] ?: $m['from_email'] ?: '(unknown sender)');
          $ts = $m['received_at'] ?: ($m['sent_at'] ?: $m['created_at']);
          $attCount = (int)($m['attachment_count'] ?? 0);
          $msgUrl = 'index.php?route=message&id=' . (int)$m['id'];
        ?>
        <div class="cw-list-item <?= $isUnread ? 'unread' : '' ?> <?= $m['is_draft'] ? 'draft' : '' ?>">
          <?php if ($canOrganize): ?>
          <div class="cw-check">
            <input type="checkbox" name="ids[]" value="<?= (int)$m['id'] ?>" class="cw-row-check" aria-label="Select message">
          </div>
          <?php endif; ?>
          <button type="button" class="cw-star-btn <?= $m['is_starred'] ? 'starred' : '' ?>" data-star-id="<?= (int)$m['id'] ?>" title="<?= $m['is_starred'] ? 'Unstar' : 'Star' ?>" aria-label="Star message">
            <i class="bi <?= $m['is_starred'] ? 'bi-star-fill' : 'bi-star' ?>"></i>
          </button>
          <a href="<?= $msgUrl ?>" class="cw-list-main">
            <span class="cw-list-sender"><?= $e($who) ?></span>
            <span class="cw-list-subject">
              <?= $e($m['subject'] ?: '(no subject)') ?>
              <?php if ($m['is_draft']): ?><span class="badge text-bg-warning ms-1">Draft</span><?php endif; ?>
            </span>
            <span class="cw-list-snippet d-none d-lg-inline"><?= $e($m['snippet'] ?: '—') ?></span>
          </a>
          <div class="cw-list-meta">
            <?php if ($attCount > 0): ?><i class="bi bi-paperclip text-secondary" title="<?= $attCount ?> attachment(s)"></i><?php endif; ?>
            <span class="cw-list-date"><?= $e(date('M j', strtotime($ts))) ?><span class="d-none d-xl-inline">, <?= $e(date('H:i', strtotime($ts))) ?></span></span>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</form>
<?php endif; ?>
