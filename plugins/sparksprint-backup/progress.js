(() => {
  'use strict';
  const form = document.getElementById('ss-backup-form');
  if (!form) return;
  const bar = document.getElementById('ss-backup-percent');
  const label = document.getElementById('ss-backup-label');
  const detail = document.getElementById('ss-backup-detail');
  const panel = document.getElementById('ss-backup-progress');
  const status = document.getElementById('ss-backup-status');
  const mode = document.getElementById('ss-public-assets-only');
  const retain = document.getElementById('ss-retain-transfer');
  const modeStatus = document.getElementById('ss-backup-mode-status');
  const counts = {tables: document.getElementById('ss-count-tables'), files: document.getElementById('ss-count-files'), rows: document.getElementById('ss-count-rows'), bytes: document.getElementById('ss-count-bytes')};
  const display = (node, value) => { if (node) node.textContent = value; };
  const state = (name, text) => { if (panel) panel.dataset.state = name; display(status, text); };
  const fmt = n => Number.isFinite(n) && n >= 0 ? n.toLocaleString() : '—';
  const cardCount = (done, total) => total == null ? fmt(done) : fmt(done) + ' / ' + fmt(total);
  const cards = (s, publicOnly) => {
    display(counts.tables, publicOnly ? 'Not included' : cardCount(s.tables_done, s.tables_total));
    display(counts.files, cardCount(s.files_done, s.files_total));
    display(counts.rows, publicOnly ? 'Not included' : fmt(s.rows));
    display(counts.bytes, Number.isFinite(s.bytes) && s.bytes >= 0 ? (s.bytes/1048576).toFixed(1) + ' MiB' : '—');
  };
  const nonce = document.getElementById('ss-backup-status-nonce').value;
  const job = document.getElementById('ss-backup-job');
  const button = form.querySelector('[type=submit]');
  const setupForm = document.getElementById('ss-public-setup-form');
  const setupButton = setupForm ? setupForm.querySelector('[type=submit]') : null;
  const setBusy = busy => { button.disabled = busy; if (setupButton) setupButton.disabled = busy; };
  if (setupForm) setupForm.addEventListener('submit', event => { if (active) event.preventDefault(); });
  let active = false;
  let jobPublic = false;
  const syncMode = () => {
    if (mode && mode.disabled) mode.checked = false;
    const publicOnly = !!(mode && !mode.disabled && mode.checked);
    const password = form.elements.archive_password;
    password.disabled = publicOnly;
    password.required = !publicOnly;
    if (retain) { retain.disabled = publicOnly; if (publicOnly) retain.checked = false; }
    if (publicOnly) password.value = '';
    button.textContent = publicOnly ? 'Download unencrypted public assets only' : 'Create encrypted backup and download';
  };
  if (mode) {
    mode.addEventListener('change', syncMode);
    syncMode();
  }
  const count = (done, total) => total == null ? String(done || 0) : (done || 0) + ' / ' + total;
  form.addEventListener('submit', event => {
    if (active || !window.crypto || !window.crypto.getRandomValues) { event.preventDefault(); return; }
    job.value = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2,'0')).join('');
    active = true;
    jobPublic = !!(mode && !mode.disabled && mode.checked);
    display(modeStatus, jobPublic ? 'Public assets only · unencrypted · not a restore copy' : 'Full backup · encryption required');
    setBusy(true);
    label.textContent = 'Preparing backup';
    state('active', 'In progress');
    cards({}, jobPublic);
    detail.textContent = 'Waiting for measurements from this job.';
    bar.removeAttribute('value');
    let retries = 0;
    const opened = Date.now();
    const poll = async () => {
      try {
        const body = new URLSearchParams({action:'sparksprint_backup_progress', nonce, job:job.value});
        const response = await fetch(window.ajaxurl, {method:'POST', credentials:'same-origin', body});
        if (!response.ok) throw new Error('Status unavailable');
        const result = await response.json();
        if (!result.success) throw new Error('Status unavailable');
        const s = result.data;
        if (s.stage === 'Waiting for backup request' && Date.now() - opened > 30000) {
          label.textContent = 'Backup did not start or status unavailable. Check the hosting log before retrying.';
          state('uncertain', 'Unconfirmed');
          active = false; setBusy(false); form.elements.archive_password.value = ''; return;
        }
        label.textContent = s.stage + (s.reason ? ' — ' + s.reason : '') + (Number.isInteger(s.percent) ? ' · ' + s.percent + '% of current stage' : '');
        if (Number.isInteger(s.percent)) bar.value = s.percent; else bar.removeAttribute('value');
        const reportedPublic = typeof s.public_only === 'boolean' ? s.public_only : jobPublic;
        cards(s, reportedPublic);
        display(modeStatus, reportedPublic ? 'Public assets only · unencrypted · not a restore copy' : 'Full backup · encryption required');
        if (/^Failed/.test(s.stage)) state('error', 'Failed');
        else if (/^Archive created/.test(s.stage)) state('success', 'Archive created');
        else state('active', 'In progress');
        detail.textContent = reportedPublic ? 'Database and rows: not included | Public images: ' + count(s.files_done,s.files_total) + ' | Input: ' + ((s.bytes || 0)/1048576).toFixed(1)+' MiB' : 'Tables: ' + count(s.tables_done,s.tables_total) + ' | Files: ' + count(s.files_done,s.files_total) + ' | Rows: ' + (s.rows || 0) + ' | Input: ' + ((s.bytes || 0)/1048576).toFixed(1)+' MiB';
        if (typeof s.transfer_status === 'string' && s.transfer_status) detail.textContent += ' | ' + s.transfer_status;
        if (/^(Failed|Archive created)/.test(s.stage)) { active = false; setBusy(false); form.elements.archive_password.value = ''; return; }
        retries = 0;
      } catch (_) {
        label.textContent = 'Status unavailable; backup may still be running';
        state('uncertain', 'Unconfirmed');
        if (++retries >= 5) { active = false; setBusy(false); return; }
      }
      if (active) setTimeout(poll, 1500);
    };
    setTimeout(poll, 750);
  });
})();
