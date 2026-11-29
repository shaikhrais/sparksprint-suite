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
  const key = 'ss-sitekit-consent-choice-v1';
  const maxAge = 180 * 86400000;
  const categories = ['statistics', 'statistics-anonymous', 'marketing', 'preferences'];
  function read() {
    try {
      const x = JSON.parse(localStorage.getItem(key));
      return x && typeof x.statistics === 'boolean' && typeof x.marketing === 'boolean' &&
        x.until > Date.now() && x.until <= Date.now() + maxAge ? x : null;
    } catch (_) { return null; }
  }
  function show(open) {
    panel.hidden = !open;
    prefs.setAttribute('aria-expanded', String(open));
  }
  function apply(s, m) {
    try {
      const values = [s, s, m, false];
      categories.forEach((category, i) => window.wp_set_consent(category, values[i] ? 'allow' : 'deny'));
      return categories.every((category, i) => Boolean(window.wp_has_consent(category)) === values[i]);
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
  accept.addEventListener('click', () => store(true, true));
  decline.addEventListener('click', () => store(false, false));
  prefs.addEventListener('click', () => show(panel.hidden));
  window.addEventListener('storage', e => {
    if (e.key === key || e.key === null) restore();
  });
  root.hidden = false;
  restore();
})();
