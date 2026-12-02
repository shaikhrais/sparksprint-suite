(() => {
  'use strict';
  const root = document.getElementById('ss-sitekit-consent');
  if (!root || typeof window.wp_has_consent !== 'function' || typeof window.wp_set_consent !== 'function') return;
  const panel = document.getElementById('ss-sitekit-panel');
  const prefs = document.getElementById('ss-sitekit-preferences');
  const status = document.getElementById('ss-sitekit-status');
  const accept = document.getElementById('ss-sitekit-save');
  const decline = document.getElementById('ss-sitekit-reject');
  if (!panel || !prefs || !status || !accept || !decline) return;
  const key = window.ssStageGtmConfig?.mode === 'production' && location.hostname === 'sparksprint.ca' && window.ssStageGtmConfig.id === 'GTM-P8FGFV2B' ? 'ss-gtm-consent-choice-v2' : 'ss-sitekit-consent-choice-v1';
  const maxAge = 180 * 86400000;
  const categories = ['statistics', 'statistics-anonymous', 'marketing', 'preferences'];
  function read() {
    try {
      const x = JSON.parse(localStorage.getItem(key));
      return x && typeof x.statistics === 'boolean' && typeof x.marketing === 'boolean' &&
        x.until > Date.now() && x.until <= Date.now() + maxAge ? x : null;
    } catch (_) { return null; }
  }
  // Host-specific server configuration is required; neither container may cross environments.
  const stage = window.ssStageGtmConfig;
  const staged = !!(stage && /^GTM-[A-Z0-9]{4,20}$/.test(stage.id) && location.protocol === 'https:' &&
    ((stage.mode === 'production' && stage.id === 'GTM-P8FGFV2B' && location.hostname === 'sparksprint.ca') ||
     (stage.mode !== 'production' && stage.id !== 'GTM-P8FGFV2B' && location.hostname === 'ssstage.sparksprint.ca')));
  let loaded = false, last = null;
  function stageSync(s, m) {
    if (!staged) return;
    if (loaded && last && ((last.s && !s) || (last.m && !m))) {
      // Stop the current document immediately; do not keep optional third-party runtimes alive.
      window.location.reload();
      return;
    }
    last = {s, m};
    if ((!s && !m) || location.search || location.hash) return;
    window.dataLayer = window.dataLayer || [];
    if (!Array.isArray(window.dataLayer)) return;
    const push = function(){ window.dataLayer.push(arguments); };
    const states = { analytics_storage: s ? 'granted' : 'denied', ad_storage: m ? 'granted' : 'denied',
      ad_user_data: 'denied', ad_personalization: 'denied' };
    if (!loaded) {
      push('consent', 'default', {analytics_storage:'denied', ad_storage:'denied', ad_user_data:'denied', ad_personalization:'denied'});
      push('consent', 'update', states);
      window.dataLayer.push({'gtm.start': Date.now(), event: 'gtm.js'});
      const script = document.createElement('script');
      script.async = true;
      script.referrerPolicy = 'no-referrer';
      script.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(stage.id);
      loaded = true;
      document.head.appendChild(script);
    } else push('consent', 'update', states);
  }
  if (staged) window.ssStageGtmReady = () => {
    const choice = read();
    if (!choice) return false;
    const s = choice.statistics && window.wp_has_consent('statistics') === true;
    const m = choice.marketing && window.wp_has_consent('marketing') === true;
    stageSync(s, m);
    return loaded;
  };
  function show(open) {
    panel.hidden = !open;
    prefs.setAttribute('aria-expanded', String(open));
  }
  function apply(s, m) {
    try {
      const values = [s, s, m, false];
      categories.forEach((category, i) => window.wp_set_consent(category, values[i] ? 'allow' : 'deny'));
      const ok = categories.every((category, i) => Boolean(window.wp_has_consent(category)) === values[i]);
      if (ok) stageSync(s, m);
      else if (staged && loaded) window.location.reload();
      return ok;
    } catch (_) { return false; }
  }
  function clearSaved() {
    try { localStorage.removeItem(key); } catch (_) {}
  }
  function fail(message) {
    clearSaved();
    apply(false, false);
    status.textContent = message;
    show(true);
  }
  function store(s, m) {
    try {
      localStorage.setItem(key, JSON.stringify({ statistics: s, marketing: m, until: Date.now() + maxAge }));
      const saved = read();
      if (!saved || saved.statistics !== s || saved.marketing !== m) throw Error();
    } catch (_) {
      fail('Your choices could not be saved. Optional tracking remains off.');
      return;
    }
    if (!apply(s, m)) {
      fail('Your optional choices could not be applied. Please try again.');
      return;
    }
    status.textContent = 'Your privacy preferences have been saved.';
    show(false);
    prefs.focus();
  }
  function restore() {
    const x = read();
    if (!x) {
      apply(false, false);
      show(true);
      return;
    }
    // Respect existing granular choices; never expand previous consent automatically.
    if (!apply(x.statistics, x.marketing)) {
      fail('Saved choices could not be restored. Please choose again.');
      return;
    }
    show(false);
  }
  if (staged) {
    document.getElementById('ss-stage-analytics-only')?.addEventListener('click', () => store(true, false));
    document.getElementById('ss-stage-marketing-only')?.addEventListener('click', () => store(false, true));
  }
  accept.addEventListener('click', () => store(true, true));
  decline.addEventListener('click', () => store(false, false));
  prefs.addEventListener('click', () => show(panel.hidden));
  window.addEventListener('storage', e => {
    if (e.key === key || e.key === null) restore();
  });
  root.hidden = false;
  restore();
})();
