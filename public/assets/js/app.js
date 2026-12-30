(function () {
  'use strict';

  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrf = csrfMeta ? csrfMeta.content : '';

  function toast(message, type) {
    const container = document.getElementById('cwToastContainer');
    if (!container) { alert(message); return; }
    const el = document.createElement('div');
    el.className = 'toast align-items-center text-bg-' + (type === 'error' ? 'danger' : 'success') + ' border-0';
    el.setAttribute('role', 'alert');
    el.innerHTML = '<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
    el.querySelector('.toast-body').textContent = message;
    container.appendChild(el);
    if (window.bootstrap && bootstrap.Toast) {
      const t = new bootstrap.Toast(el, { delay: 3500 });
      t.show();
      el.addEventListener('hidden.bs.toast', () => el.remove());
    } else {
      setTimeout(() => el.remove(), 3500);
    }
  }

  /* Sidebar (mobile) */
  const sidebar = document.getElementById('cwSidebar');
  const backdrop = document.getElementById('cwSidebarBackdrop');
  function closeSidebar() {
    if (sidebar) sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('show');
  }
  const toggleBtn = document.getElementById('cwSidebarToggle');
  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', () => {
      sidebar.classList.add('open');
      if (backdrop) backdrop.classList.add('show');
    });
  }
  const closeBtn = document.getElementById('cwSidebarClose');
  if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
  if (backdrop) backdrop.addEventListener('click', closeSidebar);

  /* Mailbox switcher */
  const switchSelect = document.getElementById('cwMailboxSwitch');
  if (switchSelect) {
    switchSelect.addEventListener('change', () => {
      const url = new URL(window.location.href);
      url.searchParams.set('mailbox', switchSelect.value);
      window.location.href = url.toString();
    });
  }

  /* Toast from query string */
  const params = new URLSearchParams(window.location.search);
  if (params.get('toast')) toast(params.get('toast'), params.get('toast_type') || 'success');

  /* ---------- Bulk selection ---------- */
  const selectAll = document.getElementById('cwSelectAll');
  const rowChecks = Array.from(document.querySelectorAll('.cw-row-check'));
  const bulkForm = document.getElementById('cwBulkForm');
  const bulkAction = document.getElementById('cwBulkAction');
  const selectedCount = document.getElementById('cwSelectedCount');

  function updateSelectedCount() {
    const n = rowChecks.filter((c) => c.checked).length;
    if (selectedCount) selectedCount.textContent = n + ' selected';
  }
  if (selectAll) {
    selectAll.addEventListener('change', () => {
      rowChecks.forEach((c) => { c.checked = selectAll.checked; });
      updateSelectedCount();
    });
  }
  rowChecks.forEach((c) => c.addEventListener('change', () => {
    if (selectAll) selectAll.checked = rowChecks.length > 0 && rowChecks.every((x) => x.checked);
    updateSelectedCount();
  }));

  document.querySelectorAll('.cw-bulk-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const ids = rowChecks.filter((c) => c.checked).map((c) => c.value);
      if (ids.length === 0) { toast('Select at least one message first.', 'error'); return; }
      const action = btn.getAttribute('data-action');
      const confirmMsg = btn.getAttribute('data-confirm');
      if (action === 'move') {
        const target = document.getElementById('cwBulkTarget');
        if (!target || !target.value) { toast('Choose a destination folder first.', 'error'); return; }
      }
      if (confirmMsg && !window.confirm(confirmMsg)) return;
      if (bulkAction) bulkAction.value = action;
      if (bulkForm) bulkForm.submit();
    });
  });

  /* ---------- AJAX star toggle ---------- */
  document.querySelectorAll('[data-star-id]').forEach((btn) => {
    btn.addEventListener('click', async (e) => {
      e.preventDefault();
      e.stopPropagation();
      const id = btn.getAttribute('data-star-id');
      try {
        const res = await fetch('index.php?route=message/star', {
          method: 'POST',
          headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ id: id, _csrf: csrf }),
        });
        if (!res.ok) throw new Error('Request failed');
        btn.classList.toggle('starred');
        const icon = btn.querySelector('i');
        if (icon) icon.className = btn.classList.contains('starred') ? 'bi bi-star-fill' : 'bi bi-star';
      } catch (err) {
        toast('Could not update star.', 'error');
      }
    });
  });

  /* ---------- IMAP sync (manual + polling) ---------- */
  async function syncMailbox(mailboxId, opts) {
    opts = opts || {};
    if (!mailboxId) return;
    try {
      const res = await fetch('index.php?route=sync&mailbox=' + encodeURIComponent(mailboxId), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
      const data = await res.json();
      if (!data.ok) {
        if (!opts.silent) toast(data.error || 'Sync failed.', 'error');
        return data;
      }
      if (data.new > 0) {
        if (!opts.silent) toast(data.new + ' new message(s) received.', 'success');
        if (opts.reloadOnNew !== false) {
          setTimeout(() => window.location.reload(), opts.silent ? 800 : 500);
        }
      } else if (!opts.silent) {
        toast('Inbox is up to date.', 'success');
      }
      return data;
    } catch (err) {
      if (!opts.silent) toast('Sync request failed.', 'error');
      return null;
    }
  }

  document.querySelectorAll('#cwInboxRefresh, #cwRefreshBtn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = btn.getAttribute('data-mailbox');
      const icon = btn.querySelector('i');
      if (icon) icon.classList.add('cw-spin');
      await syncMailbox(id);
      if (icon) icon.classList.remove('cw-spin');
    });
  });

  // Background polling every 60s when an active mailbox is present on mail pages
  const activeMailboxEl = document.getElementById('cwRefreshBtn');
  const activeMailboxId = activeMailboxEl ? activeMailboxEl.getAttribute('data-mailbox') : '';
  if (activeMailboxId && document.body.classList.contains('cw-body')) {
    setInterval(() => {
      if (document.visibilityState === 'visible') {
        syncMailbox(activeMailboxId, { silent: true, reloadOnNew: true });
      }
    }, 60000);
  }

  /* ---------- SMTP / IMAP test buttons ---------- */
  document.querySelectorAll('.cw-test-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const type = btn.getAttribute('data-test');
      const id = btn.getAttribute('data-id');
      const original = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
      try {
        const body = new URLSearchParams({ id: id, _csrf: csrf });
        const res = await fetch('index.php?route=admin/mailboxes/test-' + type, {
          method: 'POST',
          headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body,
        });
        const data = await res.json();
        if (data.ok) toast((type === 'smtp' ? 'SMTP' : 'IMAP') + ' connection successful.' + (data.message ? ' ' + data.message : ''), 'success');
        else toast((type === 'smtp' ? 'SMTP' : 'IMAP') + ' test failed: ' + (data.error || 'Unknown error'), 'error');
      } catch (err) {
        toast('Test request failed.', 'error');
      } finally {
        btn.disabled = false;
        btn.innerHTML = original;
      }
    });
  });

  /* ---------- Compose ---------- */
  const composeForm = document.getElementById('cwComposeForm');
  const editor = document.getElementById('cwEditor');
  const bodyField = document.getElementById('cwBodyHtml');

  function syncEditor() {
    if (editor && bodyField) bodyField.value = editor.innerHTML;
  }

  if (editor) {
    editor.addEventListener('input', syncEditor);
    document.querySelectorAll('.cw-editor-btn').forEach((btn) => {
      btn.addEventListener('mousedown', (e) => e.preventDefault());
      btn.addEventListener('click', () => {
        const cmd = btn.getAttribute('data-cmd');
        const arg = btn.getAttribute('data-arg') || null;
        editor.focus();
        if (cmd === 'createLink') {
          const url = window.prompt('Link URL (https://…)', 'https://');
          if (url) document.execCommand('createLink', false, url);
        } else if (cmd === 'formatBlock') {
          document.execCommand('formatBlock', false, arg || 'p');
        } else {
          document.execCommand(cmd, false, arg);
        }
        syncEditor();
      });
    });
  }

  const ccToggle = document.getElementById('cwToggleCc');
  if (ccToggle) {
    ccToggle.addEventListener('click', () => {
      document.getElementById('cwCcRow')?.classList.toggle('d-none');
      document.getElementById('cwBccRow')?.classList.toggle('d-none');
    });
  }

  const fileInput = document.getElementById('cwAttachments');
  const fileNames = document.getElementById('cwFileNames');
  if (fileInput) {
    const maxBytes = 10 * 1024 * 1024;
    let dt = null;
    if (typeof DataTransfer !== 'undefined') {
      dt = new DataTransfer();
      fileInput.addEventListener('change', () => {
        // enforce size cap and accumulate new valid files
        Array.from(fileInput.files || []).forEach((f) => {
          if (f.size > maxBytes) {
            toast('Skipped ' + f.name + ': exceeds 10MB limit.', 'error');
            return;
          }
          const exists = Array.from(dt.files).some((x) => x.name === f.name && x.size === f.size && x.lastModified === f.lastModified);
          if (!exists) dt.items.add(f);
        });
        fileInput.files = dt.files;
        if (fileNames) {
          const names = Array.from(fileInput.files || []).map((f) => f.name + ' (' + Math.max(1, Math.round(f.size / 1024)) + ' KB)');
          fileNames.textContent = names.join(', ');
        }
      });
    }
  }

  if (composeForm) {
    composeForm.addEventListener('submit', (e) => {
      syncEditor();
      const toInput = document.getElementById('cwTo');
      const cc = document.getElementById('cwCc');
      const bcc = document.getElementById('cwBcc');
      const hasRecipient = [toInput, cc, bcc].some((i) => i && i.value.trim() !== '');
      if (!hasRecipient) {
        e.preventDefault();
        toast('Add at least one recipient in To, Cc, or Bcc.', 'error');
        toInput?.focus();
        return;
      }
      const sendBtn = document.getElementById('cwSendBtn');
      if (sendBtn) {
        sendBtn.disabled = true;
        sendBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending…';
      }
    });

    const saveBtn = document.getElementById('cwSaveDraftBtn');
    if (saveBtn) {
      saveBtn.addEventListener('click', () => {
        syncEditor();
        composeForm.action = 'index.php?route=compose/save';
        composeForm.submit();
      });
    }
  }
})();
