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
    const dial = confirm.elements.dial_number;
    const submit = confirm.querySelector('button[type=submit]');
    const validateDial = () => {
      const valid = Boolean(preview && dial.value===preview.number);
      dial.setCustomValidity(valid || !dial.value ? '' : 'Number must match the approved CRM record.');
      submit.disabled=!valid;
    };
    confirm.querySelectorAll('[data-dial-key]').forEach(key=>key.addEventListener('click',()=>{
      const value=key.dataset.dialKey;
      if(value==='⌫')dial.value=dial.value.slice(0,-1);
      else if(dial.value.length<16&&(value!=='+'||dial.value===''))dial.value+=value;
      validateDial();dial.focus();
    }));
    confirm.querySelector('[data-dial-clear]').addEventListener('click',()=>{dial.value='';validateDial();dial.focus();});
    dial.addEventListener('input',validateDial);
    let preview = null;
    let sequence = 0;
    let timer;
    let handoffExpiry = 0;
    const clear = () => {
      ++sequence; preview = null; handoffExpiry = 0; clearTimeout(timer);
      confirm.reset(); submit.disabled=true; confirm.hidden = true; handoff.hidden = true;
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

    document.querySelectorAll('[data-ss-voip-assignment]').forEach(button=>{
      button.addEventListener('click',()=>{
        const assignment=button.dataset.ssVoipAssignment;
        if(!/^[1-9][0-9]{0,17}$/.test(assignment))return;
        clear(); status.textContent=originalStatus;
        const select=prep.elements.assignment;
        if(!Array.from(select.options).some(option=>option.value===assignment)){
          const option=document.createElement('option');option.value=assignment;option.textContent='Assignment #'+assignment;select.add(option);
        }
        select.value=assignment;
        if(!dialog.open){if(typeof dialog.showModal==='function')dialog.showModal();else dialog.setAttribute('open','');}
        const prepare=prep.querySelector('button[type=submit]');
        if(!prepare.disabled)prep.requestSubmit();else select.focus();
      });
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
        preview = { assignment, expires: String(data.expires), token: data.token, number:data.number };
        dial.value=data.number;validateDial();
        root.querySelector('[data-business]').textContent = data.business;
        root.querySelector('[data-number]').textContent = data.number;
        confirm.hidden = false; confirm.elements.permission.focus();
        status.textContent = 'Review the exact approved record before authorizing one handoff.';
      } catch (error) { if (thisRequest === sequence) status.textContent = error.message; }
    });
    confirm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (!preview || dial.value!==preview.number || !confirm.elements.permission.checked || !confirm.elements.confirm.checked) return;
      const thisRequest = ++sequence;
      status.textContent = 'Rechecking assignment and opt-outs…';
      submit.disabled = true;
      try {
        const data = await request('ss_voip_confirm', { assignment:preview.assignment, expires:preview.expires, token:preview.token, permission: '1', confirm: '1' });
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
      } finally { validateDial(); }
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
