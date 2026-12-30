<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
$prefill = $prefill ?? ['draft_id'=>0,'to'=>'','cc'=>'','bcc'=>'','subject'=>'','body_html'=>'','in_reply_to'=>''];
$mailboxQs = $activeMailboxId ? '&mailbox=' . (int)$activeMailboxId : '';
$sig = $activeMailbox['signature_html'] ?? '';
?>
<div class="cw-page-head">
  <div>
    <h1 class="h4 fw-semibold mb-1"><?= !empty($prefill['draft_id']) ? 'Edit draft' : 'Compose' ?></h1>
    <p class="text-secondary small mb-0">Send from <?= $activeMailbox ? $e($activeMailbox['email_address']) : 'no mailbox selected' ?></p>
  </div>
  <a href="index.php?route=drafts<?= $mailboxQs ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-lg me-1"></i>Cancel</a>
</div>

<?php if (!$activeMailbox): ?>
  <div class="cw-card cw-empty py-5">
    <i class="bi bi-envelope-x"></i>
    <h2 class="h6 mt-3">No mailbox available</h2>
    <p class="text-secondary small mb-0">You need access to a company mailbox before you can compose email.</p>
  </div>
<?php else: ?>

<form method="post" action="index.php?route=compose/send" id="cwComposeForm" enctype="multipart/form-data" novalidate>
  <?= Csrf::field() ?>
  <input type="hidden" name="draft_id" value="<?= (int)$prefill['draft_id'] ?>">
  <input type="hidden" name="in_reply_to" value="<?= $e($prefill['in_reply_to'] ?? '') ?>">
  <input type="hidden" name="body_html" id="cwBodyHtml" value="">

  <div class="row g-3">
    <div class="col-lg-9">
      <div class="cw-card">
        <div class="cw-compose-row">
          <label class="cw-compose-label" for="cwFrom">From</label>
          <select class="form-select form-select-sm cw-input cw-compose-input" name="mailbox_id" id="cwFrom">
            <?php foreach ($mailboxes as $mb): ?>
              <option value="<?= (int)$mb['id'] ?>" <?= (int)$mb['id'] === (int)$activeMailboxId ? 'selected' : '' ?>><?= $e($mb['display_name'] ? $mb['display_name'] . ' <' . $mb['email_address'] . '>' : $mb['email_address']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="cw-compose-row">
          <label class="cw-compose-label" for="cwTo">To</label>
          <input type="text" class="form-control form-control-sm cw-input cw-compose-input" id="cwTo" name="to" value="<?= $e($prefill['to'] ?? '') ?>" placeholder="recipient@example.com, Name <name@example.com>">
          <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none" id="cwToggleCc" title="Show Cc/Bcc">Cc/Bcc</button>
        </div>
        <div class="cw-compose-row d-none" id="cwCcRow">
          <label class="cw-compose-label" for="cwCc">Cc</label>
          <input type="text" class="form-control form-control-sm cw-input cw-compose-input" id="cwCc" name="cc" value="<?= $e($prefill['cc'] ?? '') ?>">
        </div>
        <div class="cw-compose-row d-none" id="cwBccRow">
          <label class="cw-compose-label" for="cwBcc">Bcc</label>
          <input type="text" class="form-control form-control-sm cw-input cw-compose-input" id="cwBcc" name="bcc" value="<?= $e($prefill['bcc'] ?? '') ?>">
        </div>
        <div class="cw-compose-row">
          <label class="cw-compose-label" for="cwSubject">Subject</label>
          <input type="text" class="form-control form-control-sm cw-input cw-compose-input" id="cwSubject" name="subject" value="<?= $e($prefill['subject'] ?? '') ?>" placeholder="Subject">
        </div>

        <div class="cw-editor-toolbar" role="toolbar" aria-label="Formatting">
          <button type="button" class="cw-editor-btn" data-cmd="bold" title="Bold"><i class="bi bi-type-bold"></i></button>
          <button type="button" class="cw-editor-btn" data-cmd="italic" title="Italic"><i class="bi bi-type-italic"></i></button>
          <button type="button" class="cw-editor-btn" data-cmd="underline" title="Underline"><i class="bi bi-type-underline"></i></button>
          <span class="cw-editor-sep"></span>
          <button type="button" class="cw-editor-btn" data-cmd="insertUnorderedList" title="Bulleted list"><i class="bi bi-list-ul"></i></button>
          <button type="button" class="cw-editor-btn" data-cmd="insertOrderedList" title="Numbered list"><i class="bi bi-list-ol"></i></button>
          <button type="button" class="cw-editor-btn" data-cmd="formatBlock" data-arg="blockquote" title="Quote"><i class="bi bi-quote"></i></button>
          <button type="button" class="cw-editor-btn" data-cmd="formatBlock" data-arg="pre" title="Code block"><i class="bi bi-code-square"></i></button>
          <span class="cw-editor-sep"></span>
          <button type="button" class="cw-editor-btn" data-cmd="createLink" title="Insert link"><i class="bi bi-link-45deg"></i></button>
          <button type="button" class="cw-editor-btn" data-cmd="removeFormat" title="Clear formatting"><i class="bi bi-eraser"></i></button>
        </div>
        <div id="cwEditor" class="cw-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Message body"><?= $prefill['body_html'] ?></div>

        <div class="cw-compose-footer">
          <div id="cwFileList" class="small text-secondary"></div>
          <div class="d-flex flex-wrap gap-2 align-items-center">
            <label class="btn btn-sm btn-outline-secondary mb-0" for="cwAttachments"><i class="bi bi-paperclip me-1"></i>Attach</label>
            <input type="file" id="cwAttachments" name="attachments[]" multiple class="d-none">
            <span class="small text-secondary" id="cwFileNames"></span>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-3">
      <div class="cw-card p-3">
        <div class="mb-3">
          <label class="form-label small text-secondary" for="cwSchedule"><i class="bi bi-calendar-event me-1"></i>Schedule send (UTC, optional)</label>
          <input type="datetime-local" class="form-control form-control-sm cw-input" id="cwSchedule" name="scheduled_at">
          <div class="form-text">Leave empty to send immediately.</div>
        </div>
        <div class="d-grid gap-2">
          <button type="submit" class="btn cw-btn-primary" id="cwSendBtn"><i class="bi bi-send me-1"></i>Send</button>
          <button type="button" class="btn btn-outline-secondary" id="cwSaveDraftBtn"><i class="bi bi-file-earmark-text me-1"></i>Save as draft</button>
        </div>
        <hr>
        <div class="small text-secondary">
          <div><i class="bi bi-shield-check me-1"></i>Sent via SMTP using your configured mailbox credentials.</div>
        </div>
      </div>
    </div>
  </div>
</form>
<?php endif; ?>
