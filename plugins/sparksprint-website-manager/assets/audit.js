(() => {
  'use strict';
  function initAudit(){
  const run = document.getElementById('ss-website-run'), stop = document.getElementById('ss-website-stop'), status = document.getElementById('ss-website-status');
  const dashboard = document.getElementById('ss-website-performance');
  if(!dashboard || dashboard.dataset.ssAuditReady)return;
  dashboard.dataset.ssAuditReady='1';
  const sitemapForm = dashboard && dashboard.querySelector('[data-sswa-sitemap-form]');
  // Automatic work starts only after an explicit full-audit form submission.
  // The redirect's one-shot intent is removed before the first request.
  const locationUrl = new URL(window.location.href);
  const runFull = !!sitemapForm && dashboard.dataset.sswaAutoRun === '1';
  if (runFull) { locationUrl.searchParams.delete('ss_run'); history.replaceState(null,'',locationUrl.href); }
  if (!run || !stop || !status) {
    if (runFull && status) { status.textContent = 'Checking sitemap and robots.txt…'; sitemapForm.requestSubmit(); }
    return;
  }

  const applySummary = summary => {
    if (!dashboard || !summary) return;
    dashboard.querySelectorAll('[data-sswa]').forEach(el => {
      const key = el.dataset.sswa, value = summary[key];
      if (value === undefined) return;
      if (key === 'score') el.textContent = value === null ? 'Not measured' : value + '/100';
      else if (key === 'median_ms' || key === 'slowest_ms') el.textContent = value === null ? 'Not measured' : Number(value).toLocaleString() + ' ms';
      else el.textContent = value === null ? 'Not measured' : String(value);
    });
    const arc = dashboard.querySelector('[data-sswa-gauge="score"]');
    if (arc) arc.setAttribute('stroke-dasharray', (Number.isInteger(summary.score) ? Math.max(0, Math.min(100, summary.score)) : 0) + ' 100');
    const progress = dashboard.querySelector('[data-sswa-progress]');
    if (progress) { progress.max = Math.max(1,summary.selected); progress.value = Math.min(summary.checked,progress.max); }
  };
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
        applySummary(result.data.summary);
        status.textContent = 'Checked ' + checked + ' of ' + total + ' selected pages.';
        if (checked < total && !stopped) await new Promise(resolve => setTimeout(resolve, 500));
      }
      if (checked >= total && runFull && !stopped) {
        status.textContent = 'Pages checked. Checking sitemap and robots.txt…';
        sitemapForm.requestSubmit();
      } else if (checked >= total) status.textContent = 'Audit complete. Reload this page to view all findings and download the report.';
      else status.textContent = 'Paused. Saved progress: ' + checked + ' of ' + total + '.';
    } catch (e) { status.textContent = 'Audit paused. Reload to review the saved results and resume.'; }
    finally { running = false; run.disabled = false; stop.disabled = true; }
  });
  if (runFull) run.click();
  }
  document.addEventListener('ss-portal-content-ready',initAudit);
  initAudit();
})();
