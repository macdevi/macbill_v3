(() => {
  if (window.__idleLock) return;
  window.__idleLock = true;

  const IDLE_MS = 30 * 60 * 1000;
  const PING_MS = 60 * 1000;
  const CHECK_MS = 15 * 1000;
  const KEY = 'idle_last_activity';

  let local = Date.now();
  let lastPing = 0;
  let lastMark = 0;
  let locking = false;

  const store = (t) => {
    local = t;
    try { localStorage.setItem(KEY, String(t)); } catch (e) {}
  };
  const read = () => {
    try { return Math.max(local, parseInt(localStorage.getItem(KEY) || '0', 10) || 0); } catch (e) { return local; }
  };
  const xsrf = () => {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
  };
  const post = (url) => fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    keepalive: true,
    headers: { 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
  });
  const goLock = () => { location.replace('/terkunci'); };

  const idleLock = () => {
    if (locking) return;
    locking = true;
    post('/terkunci/kunci').catch(() => {}).finally(goLock);
  };

  const ping = () => {
    lastPing = Date.now();
    post('/terkunci/ping')
      .then((r) => { if (r.status === 423 || r.status === 401) goLock(); })
      .catch(() => {});
  };

  const mark = () => {
    const t = Date.now();
    if (t - lastMark < 1000) return;
    lastMark = t;
    store(t);
    if (t - lastPing > PING_MS) ping();
  };

  const check = () => { if (Date.now() - read() > IDLE_MS) idleLock(); };

  store(Date.now());
  ['pointerdown', 'keydown', 'touchstart', 'wheel', 'scroll', 'mousemove'].forEach((ev) => {
    addEventListener(ev, mark, { passive: true, capture: true });
  });
  setInterval(check, CHECK_MS);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
  addEventListener('pageshow', check);
})();
