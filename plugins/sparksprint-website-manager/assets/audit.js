(() => {
  'use strict';
  const run = document.getElementById('ss-website-run'), stop = document.getElementById('ss-website-stop'), status = document.getElementById('ss-website-status');
  if (!run || !stop || !status) return;
  let stopped = false, running = false;
  stop.addEventListener('click', () => { stopped = true; stop.disabled = true; status.textContent = 'Pausing after the current batch…'; });
  run.addEventListener('click', async () => {
    if (running) return;
    running = true; stopped = false; run.disabled = true; stop.disabled = false;
    try {
      let checked = Number(run.dataset.checked), total = Number(run.dataset.total);
      for (let count = 0; checked < total && !stopped && count < 501; count++) {
        const body = new URLSearchParams({ action: 'ss_website_run_batch', nonce: run.dataset.nonce });
        const response = await fetch(run.dataset.endpoint, { method: 'POST', credentials: 'same-origin', body, cache: 'no-store' });
        if (!response.ok) throw new Error('Batch request failed; reload to resume.');
        const result = await response.json();
        if (!result.success || !result.data || !Number.isInteger(result.data.checked) || result.data.checked <= checked || result.data.total !== total) throw new Error('Audit progress changed; reload to resume.');
        checked = result.data.checked; run.dataset.checked = String(checked);
        status.textContent = 'Checked ' + checked + ' of ' + total + ' selected pages.';
        if (checked < total && !stopped) await new Promise(resolve => setTimeout(resolve, 500));
      }
      if (checked >= total) status.textContent = 'Audit complete. Reload this page to view all findings.';
      else status.textContent = 'Paused. Saved progress: ' + checked + ' of ' + total + '.';
    } catch (e) { status.textContent = 'Audit paused. Reload to review the saved results and resume.'; }
    finally { running = false; run.disabled = false; stop.disabled = true; }
  });
})();
