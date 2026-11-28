(() => {
  'use strict';
  document.querySelectorAll('[data-ss-voip-call]').forEach((root) => {
    const dialog = root.querySelector('dialog');
    if (!dialog) return;
    const open = root.querySelector('.ss-voip-open');
    const close = root.querySelector('.ss-voip-close');
    const prep = root.querySelector('.ss-voip-prepare');
    const confirm = root.querySelector('.ss-voip-confirm');
    const status = root.querySelector('.ss-voip-message');
    const handoff = root.querySelector('.ss-voip-handoff');
    const link = root.querySelector('[data-handoff]');
    const originalStatus = status.textContent;
    let preview = null;
    let sequence = 0;
    let timer;
    let handoffExpiry = 0;
    const clear = () => {
      ++sequence; preview = null; handoffExpiry = 0; clearTimeout(timer);
      confirm.reset(); confirm.hidden = true; handoff.hidden = true;
      link.removeAttribute('href');
      root.querySelector('[data-business]').textContent = '';
      root.querySelector('[data-number]').textContent = '';
    };
    const request = async (action, payload) => {
      const form = new URLSearchParams({ action, nonce: root.dataset.nonce, ...payload });
      const response = await fetch(root.dataset.endpoint, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        body: form
      });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.data?.message || 'Request unavailable.');
      return result.data;
    };
    open.addEventListener('click', () => {
      clear(); status.textContent = originalStatus;
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else dialog.setAttribute('open', '');
      prep.querySelector('select').focus();
    });
    close.addEventListener('click', () => {
      clear();
      if (typeof dialog.close === 'function') dialog.close();
      else { dialog.removeAttribute('open'); open.focus(); }
    });
    dialog.addEventListener('close', () => { clear(); open.focus(); });
    prep.querySelector('select').addEventListener('change', clear);
    prep.addEventListener('submit', async (event) => {
      event.preventDefault(); clear();
      const assignment = prep.elements.assignment.value;
      const thisRequest = sequence;
      status.textContent = 'Checking current CRM permission…';
      try {
        const data = await request('ss_voip_prepare', { assignment });
        if (thisRequest !== sequence) return;
        preview = { assignment, expires: String(data.expires), token: data.token };
        root.querySelector('[data-business]').textContent = data.business;
        root.querySelector('[data-number]').textContent = data.number;
        confirm.hidden = false; confirm.elements.permission.focus();
        status.textContent = 'Review the exact approved record before authorizing one handoff.';
      } catch (error) { if (thisRequest === sequence) status.textContent = error.message; }
    });
    confirm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (!preview || !confirm.elements.permission.checked || !confirm.elements.confirm.checked) return;
      const thisRequest = ++sequence;
      status.textContent = 'Rechecking assignment and opt-outs…';
      confirm.querySelector('button').disabled = true;
      try {
        const data = await request('ss_voip_confirm', { ...preview, permission: '1', confirm: '1' });
        if (thisRequest !== sequence) return;
        if (!/^tel:\+[1-9][0-9]{7,14}$/.test(data.uri)) throw new Error('Invalid handoff.');
        confirm.hidden = true;
        preview = null;
        handoffExpiry = Number(data.expires) * 1000;
        if (!Number.isFinite(handoffExpiry) || handoffExpiry <= Date.now()) throw new Error('Handoff expired.');
        link.setAttribute('href', data.uri); handoff.hidden = false; link.focus();
        status.textContent = 'Manual device handoff available briefly. No call was placed.';
        timer = setTimeout(() => { clear(); status.textContent = 'Handoff expired. Review the assignment again.'; }, Math.max(0, Math.min(30, data.expires - Date.now() / 1000)) * 1000);
      } catch (error) {
        if (thisRequest === sequence) { clear(); status.textContent = error.message; }
      } finally { confirm.querySelector('button').disabled = false; }
    });
    link.addEventListener('click', (event) => {
      // Default activation is the only device handoff. No script clicks or automatic navigation.
      if (!handoffExpiry || handoffExpiry <= Date.now() || !link.hasAttribute('href')) {
        event.preventDefault(); clear(); status.textContent = 'Handoff expired. Review again.'; return;
      }
      setTimeout(clear, 0);
    });
  });
})();
