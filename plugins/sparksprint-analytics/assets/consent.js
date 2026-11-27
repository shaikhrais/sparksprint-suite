(() => {
  'use strict';
  const root = document.getElementById('ssga-controls');
  if (!root || window.__sparksprintAnalyticsControl) return;
  window.__sparksprintAnalyticsControl = true;
  const id = root.dataset.id;
  if (!/^G-[A-Z0-9]{6,20}$/.test(id || '')) return;
  const key = 'sparksprint-analytics:notice-v1:' + id;
  const denialKey = 'sparksprint-analytics:session-denied';
  const ttl = 180 * 24 * 60 * 60 * 1000;
  const panel = document.getElementById('ssga-panel');
  const status = document.getElementById('ssga-status');
  const settings = document.getElementById('ssga-settings');
  const accept = document.getElementById('ssga-accept');
  const decline = document.getElementById('ssga-decline');
  if (![panel, status, settings, accept, decline].every(Boolean)) return;

  let paths = [];
  try {
    const json = JSON.parse(root.dataset.paths);
    paths = Array.isArray(json) ? json : [];
  } catch (_) { /* fail closed */ }
  let ownTag = null;
  let stopped = false;
  let expiryTimer = null;
  const denied = {
    analytics_storage: 'denied',
    ad_storage: 'denied',
    ad_user_data: 'denied',
    ad_personalization: 'denied',
  };

  function read() {
    try {
      if (window.sessionStorage.getItem(denialKey) === 'yes') return { choice: 'declined', expires: Date.now() + ttl };
    } catch (_) { /* session storage may be unavailable */ }
    try {
      const saved = JSON.parse(window.localStorage.getItem(key));
      if (!saved || !['allowed', 'declined'].includes(saved.choice)
        || !Number.isFinite(saved.expires) || saved.expires <= Date.now()
        || saved.expires > Date.now() + ttl) return null;
      return saved;
    } catch (_) { return null; }
  }

  function save(choice) {
    if (choice === 'allowed') {
      try { window.sessionStorage.removeItem(denialKey); } catch (_) { /* may not be available */ }
    }
    try {
      window.localStorage.setItem(key, JSON.stringify({ choice, expires: Date.now() + ttl }));
      const result = read();
      return result && result.choice === choice;
    } catch (_) { return false; }
  }

  function existingTag() {
    if (ownTag) return false;
    if (typeof window.gtag !== 'undefined' || typeof window.google_tag_manager !== 'undefined'
      || typeof window.ga !== 'undefined' || typeof window.dataLayer !== 'undefined') return true;
    return Array.from(document.querySelectorAll('script[src]')).some((script) => {
      try {
        const url = new URL(script.src, window.location.origin);
        return /(^|\.)(googletagmanager\.com|google-analytics\.com)$/i.test(url.hostname);
      } catch (_) { return false; }
    });
  }

  function eligible() {
    const location = window.location;
    return root.dataset.eligible === '1'
      && location.protocol === 'https:'
      && !location.search && !location.hash
      && paths.includes(location.pathname);
  }

  function setPanel(open) {
    panel.hidden = !open;
    settings.setAttribute('aria-expanded', String(open));
    if (open) {
      const saved = read();
      status.textContent = !ownTag && existingTag()
        ? 'A separate analytics integration was detected. This control cannot manage it.'
        : stopped ? 'Analytics has stopped on this page.' : ownTag && saved && saved.choice === 'allowed'
        ? 'Analytics allowed.' : saved && saved.choice === 'allowed'
          ? 'Analytics allowed for eligible public pages.'
          : saved && saved.choice === 'declined'
            ? 'Analytics declined.' : 'Analytics is off until you allow it.';
    }
  }

  function clearOwnCookies() {
    try {
      for (const pair of document.cookie.split(';')) {
        const name = pair.split('=')[0].trim();
        // Do not erase unrelated cookies from other integrations.
        if (!/^ssga(?:_[A-Za-z0-9_]+)?$/.test(name)) continue;
        document.cookie = name + '=; Path=/; Max-Age=0; SameSite=Lax; Secure';
        document.cookie = name + '=; Path=/; Domain=' + window.location.hostname
          + '; Max-Age=0; SameSite=Lax; Secure';
      }
    } catch (_) { /* browser settings may prevent cookie writes */ }
  }

  function stop(reload = true) {
    if (expiryTimer !== null) window.clearTimeout(expiryTimer);
    expiryTimer = null;
    // A loaded third-party script cannot be unloaded with certainty. Disable hits,
    // clear our own cookies, then leave this document immediately by reloading.
    if (ownTag) {
      stopped = true;
      window['ga-disable-' + id] = true;
      clearOwnCookies();
      ownTag.remove();
      if (reload) window.location.reload();
      return;
    }
    clearOwnCookies();
  }

  function scheduleExpiry() {
    if (expiryTimer !== null) window.clearTimeout(expiryTimer);
    const saved = read();
    if (!saved || saved.choice !== 'allowed') { stop(); return; }
    expiryTimer = window.setTimeout(() => {
      if (!read() || read().choice !== 'allowed') {
        stop();
        setPanel(true);
      } else {
        scheduleExpiry();
      }
    }, Math.min(60_000, Math.max(1, saved.expires - Date.now())));
  }

  function start() {
    if (stopped) return false;
    if (ownTag) return true;
    const saved = read();
    if (!saved || saved.choice !== 'allowed' || !eligible()) return false;
    if (existingTag()) {
      status.textContent = 'A separate analytics integration was detected. This control will not start a duplicate tag.';
      return false;
    }

    // All Google commands and network tag loading occur only after saved affirmative consent.
    window['ga-disable-' + id] = false;
    window.dataLayer = [];
    window.gtag = function () { window.dataLayer.push(arguments); };
    const gtag = window.gtag;
    // Basic consent mode: the tag is not requested while denied.
    gtag('consent', 'default', { ...denied });
    gtag('consent', 'update', { ...denied, analytics_storage: 'granted' });
    gtag('set', 'ads_data_redaction', true);
    gtag('set', 'url_passthrough', false);
    gtag('js', new Date());
    const safePage = window.location.origin + window.location.pathname;
    gtag('config', id, {
      send_page_view: false,
      allow_google_signals: false,
      allow_ad_personalization_signals: false,
      cookie_prefix: 'ssga',
      cookie_domain: window.location.hostname,
      cookie_path: '/',
      cookie_expires: 180 * 24 * 60 * 60,
      cookie_update: false,
      cookie_flags: 'SameSite=Lax;Secure',
      page_location: safePage,
      page_title: 'Public page',
      page_referrer: '',
      ignore_referrer: true,
    });
    gtag('event', 'page_view', {
      send_to: id,
      page_location: safePage,
      page_title: 'Public page',
      page_referrer: '',
    });
    ownTag = document.createElement('script');
    ownTag.async = true;
    ownTag.referrerPolicy = 'no-referrer';
    ownTag.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
    document.head.appendChild(ownTag);
    scheduleExpiry();
    return true;
  }

  settings.addEventListener('click', () => {
    setPanel(panel.hidden);
    if (!panel.hidden) accept.focus();
  });
  accept.addEventListener('click', () => {
    if (existingTag()) {
      status.textContent = 'A separate analytics integration was detected. A duplicate tag will not be loaded.';
      return;
    }
    if (!save('allowed')) {
      status.textContent = 'Your browser could not save this choice. Analytics stays off.';
      return;
    }
    if (stopped) {
      // A prior script may still exist in memory; restart only on a fresh document.
      window.location.reload();
      return;
    }
    const started = start();
    setPanel(false);
    if (eligible() && !started) {
      setPanel(true);
      status.textContent = 'Analytics was not started. No duplicate tag will be loaded.';
    }
    settings.focus();
  });
  decline.addEventListener('click', () => {
    // Try both overwrite and removal so a failed write cannot quietly preserve opt-in.
    const saved = save('declined');
    if (!saved) {
      try { window.localStorage.removeItem(key); } catch (_) { /* see message below */ }
      try { window.sessionStorage.setItem(denialKey, 'yes'); } catch (_) { /* see message below */ }
    }
    const after = read();
    const safeReload = !after || after.choice !== 'allowed';
    // If we cannot persist withdrawal and old consent remains, don't reload into it.
    stop(safeReload);
    if (!saved) {
      setPanel(true);
      status.textContent = 'Analytics is disabled for this page. Your browser may not retain your choice.';
    } else {
      setPanel(false);
      settings.focus();
    }
  });
  window.addEventListener('storage', (event) => {
    if (event.key !== key && event.key !== null) return;
    const saved = read();
    if (!saved || saved.choice !== 'allowed') stop();
    setPanel(!saved);
  });
  window.addEventListener('pageshow', (event) => {
    if (event.persisted && (!read() || read().choice !== 'allowed' || !eligible())) stop();
  });
  // Delay automatic startup until other static/normal scripts have had the chance
  // to initialize; still requires administrator review of dynamic tag sources.
  function init() {
    root.hidden = false;
    const saved = read();
    const started = saved && saved.choice === 'allowed' && start();
    if (!saved || saved.choice !== 'allowed') clearOwnCookies();
    setPanel(!saved || Boolean(saved.choice === 'allowed' && eligible() && !started));
  }
  if (document.readyState === 'complete') init();
  else window.addEventListener('load', init, { once: true });
})();
