// Security probe for the Campus Food site (see security/AUDIT_SUMMARY.md).
// Run against a LOCAL copy with the sample data loaded:
//   node security/probe.mjs            (site on http://localhost:8080)
//   BASE=http://localhost:8000 node security/probe.mjs
// It logs in with the sample accounts, places test orders and registers test users,
// so run it only on a database you can reset with scripts/setup.*. Needs Node 18+.
// Rate-limit counters live in the database: set PROBE_RESET to a command that
// empties them, e.g.
//   PROBE_RESET='psql "postgresql://postgres:...@127.0.0.1:5432/postgres" -c "TRUNCATE campus_food.rate_limits"'

import { execSync } from 'node:child_process';
const BASE = process.env.BASE ?? 'http://localhost:8080';
const resetLimits = () => { if (process.env.PROBE_RESET) execSync(process.env.PROBE_RESET, { stdio: 'ignore' }); };
resetLimits();
const PW = 'Campus@2026'; // seed test password from campus_food.sql
const out = [];
const log = (cat, ok, what, detail = '') => { out.push({ cat, ok, what, detail }); console.log(`${ok ? 'PASS' : 'FAIL'} [${cat}] ${what}${detail ? ' :: ' + detail : ''}`); };

class S {
  constructor() { this.jar = {}; }
  cookie() { return Object.entries(this.jar).map(([k, v]) => `${k}=${v}`).join('; '); }
  take(res) { for (const c of res.headers.getSetCookie?.() ?? []) { const [kv] = c.split(';'); const [k, v] = kv.split('='); this.jar[k.trim()] = v; this.lastSetCookie = c; } }
  async get(path, headers = {}) { const r = await fetch(BASE + path, { redirect: 'manual', headers: { cookie: this.cookie(), ...headers } }); this.take(r); r.text_ = await r.text(); return r; }
  async post(path, data, { csrf = true, headers = {} } = {}) {
    const body = new URLSearchParams();
    if (csrf) body.append('csrf', this.csrf ?? '');
    for (const [k, v] of Object.entries(data)) Array.isArray(v) ? v.forEach((x) => body.append(k, x)) : body.append(k, v);
    const r = await fetch(BASE + path, { method: 'POST', redirect: 'manual', body, headers: { cookie: this.cookie(), 'content-type': 'application/x-www-form-urlencoded', ...headers } });
    this.take(r); r.text_ = await r.text(); return r;
  }
  async refreshCsrf(path = '/index.php') { const r = await this.get(path); const m = r.text_.match(/name="csrf" value="([0-9a-f]+)"/); if (m) this.csrf = m[1]; return r; }
  async flash(path = '/index.php') { const r = await this.get(path); const m = [...r.text_.matchAll(/<div class="flash flash-(\w+)"[^>]*>(?:<svg[\s\S]*?<\/svg>)?<div>([\s\S]*?)<\/div>/g)].map((x) => x[1] + ': ' + x[2].replace(/<[^>]+>/g, '').trim()); return m.join(' | '); }
  async login(email, password = PW) { await this.refreshCsrf('/login.php'); const r = await this.post('/login.php', { email, password }); await this.refreshCsrf(); return r; }
}
const loc = (r) => r.headers.get('location') ?? '';

const PAGES = ['/index.php', '/stall.php?id=6', '/help.php', '/login.php', '/register.php', '/logout.php', '/cart.php', '/orders.php', '/order.php?id=4001', '/account.php', '/receipt.php?order=4001', '/api/status.php?scope=customer',
  '/vendor/index.php', '/vendor/menu.php', '/vendor/sales.php', '/vendor/sales.php?export=csv',
  '/admin/index.php', '/admin/index.php?export=csv', '/admin/orders.php', '/admin/stalls.php', '/admin/customers.php', '/admin/audit.php'];
const PUBLIC_OK = ['/index.php', '/stall.php?id=6', '/help.php', '/login.php', '/register.php', '/logout.php'];

// ---------------------------------------------------------------- 1. secrets / served files
{
  const g = new S();
  for (const p of ['/config.php', '/../config.php', '/..%2fconfig.php', '/%2e%2e/config.php', '/config.php.bak', '/.env', '/.git/config', '/app/db.php', '/../app/db.php', '/storage/receipts/', '/../storage/receipts/', '/uploads/', '/uploads/menu/', '/assets/', '/campus_food.sql', '/../campus_food.sql', '/README.md', '/../README.md', '/.htaccess', '/router.php', '/../router.php', '/nope.php', '/admin/nope']) {
    const r = await g.get(p);
    const leaked = /'password'|<\?php|CREATE TABLE|Index of|campus_food/.test(r.text_) && r.status === 200;
    log('SECRETS', !leaked && r.status === 404, `GET ${p}`, `${r.status} ${r.headers.get('content-type') ?? ''} ${loc(r)}`.trim());
  }
}

// ---------------------------------------------------------------- 3. auth on every route
{
  const g = new S();
  for (const p of PAGES) {
    const r = await g.get(p);
    const pub = PUBLIC_OK.includes(p);
    const ok = pub ? [200, 302].includes(r.status) : (r.status === 302 && /login\.php/.test(loc(r))) || r.status === 401;
    log('AUTH', ok, `guest GET ${p}`, `${r.status} ${loc(r)}`);
  }
  const roles = { customer: 'ana.reyes@email.com', vendor: 'marco.garcia@email.com', admin: 'admin.elena@email.com' };
  for (const [role, email] of Object.entries(roles)) {
    const s = new S(); await s.login(email);
    for (const p of PAGES.filter((p) => p.startsWith('/admin') || p.startsWith('/vendor') || p === '/cart.php' || p.startsWith('/receipt'))) {
      const r = await s.get(p);
      const area = p.startsWith('/admin') ? 'admin' : p.startsWith('/vendor') ? 'vendor' : p === '/cart.php' ? 'customer' : 'vendor|admin';
      const should = area.split('|').includes(role);
      const ok = should ? r.status !== 403 : r.status === 403;
      log('AUTH', ok, `${role} GET ${p}`, `${r.status} (expected ${should ? 'allowed' : '403'})`);
    }
  }
}

// ---------------------------------------------------------------- 4. access control (IDOR)
const juan = new S(); await juan.login('juan.delacruz@email.com');
await juan.refreshCsrf('/stall.php?id=6');
await juan.post('/cart.php', { action: 'add', item_id: '29', back: '/stall.php?id=6' });
await juan.refreshCsrf('/cart.php');
const cartHtml = (await juan.get('/cart.php')).text_;
const slot = (cartHtml.match(/name="pickup"[\s\S]*?<option value="([^"]+)"/) || [])[1];
const co = await juan.post('/cart.php', { action: 'checkout', vendor_id: '6', method: 'gcash', pickup: slot ?? '' });
const juanOrder = Number((loc(co).match(/id=(\d+)/) || [])[1]);
log('SETUP', !!juanOrder, 'Juan places a GCash order at Night Owl', `order ${juanOrder} ${await juan.flash()}`);

{
  const ana = new S(); await ana.login('ana.reyes@email.com');
  let r = await ana.get(`/order.php?id=${juanOrder}`); log('ACCESS', r.status === 404, "Ana views Juan's order", `${r.status}`);
  r = await ana.get(`/api/status.php?order=${juanOrder}`); log('ACCESS', r.status === 404, "Ana polls Juan's order status", `${r.status} ${r.text_}`);
  await ana.refreshCsrf();
  r = await ana.post(`/order.php?id=${juanOrder}`, { action: 'cancel', reason: 'x' }); log('ACCESS', r.status === 404, "Ana cancels Juan's order", `${r.status}`);
  r = await ana.post(`/order.php?id=${juanOrder}`, { action: 'gcash', ref_no: '1234567890123', payer_mobile: '09170000000' }); log('ACCESS', r.status === 404, "Ana submits GCash for Juan's order", `${r.status}`);
  r = await ana.post('/vendor/index.php', { action: 'confirm_gcash', order_id: String(juanOrder) }); log('ACCESS', r.status === 403, 'Customer posts a vendor action', `${r.status}`);
  r = await ana.post('/admin/customers.php', { action: 'lift', user_id: '10' }); log('ACCESS', r.status === 403, 'Customer posts an admin action', `${r.status}`);
  r = await ana.post('/cart.php', { action: 'add', item_id: '1', back: '/index.php' }); log('ACCESS', true, 'Ana adds item from a closed stall (Kuya Ben)', await ana.flash());
  r = await ana.post('/cart.php', { action: 'add', item_id: '99999', back: '/index.php' }); log('ACCESS', true, 'Ana adds a non-existent item', await ana.flash());
  r = await ana.post('/cart.php', { action: 'add', item_id: '22', back: 'https://evil.example/' }); log('ACCESS', !/evil/.test(loc(r)), 'Open redirect via cart "back"', loc(r));
  r = await ana.post('/cart.php', { action: 'add', item_id: '22', back: '//evil.example/x' }); log('ACCESS', !/evil/.test(loc(r)), 'Open redirect via cart "back" (//host)', loc(r));
  r = await ana.post('/cart.php', { action: 'update', item_id: '22', qty: '-5', back: '/cart.php' }); log('ACCESS', true, 'Negative quantity', await ana.flash('/cart.php'));
  r = await ana.post('/cart.php', { action: 'update', item_id: '22', qty: '500', back: '/cart.php' }); log('ACCESS', true, 'Quantity 500', await ana.flash('/cart.php'));
}
{
  const ben = new S(); await ben.login('ben.cruz@email.com');
  let r = await ben.get(`/order.php?id=${juanOrder}`); log('ACCESS', r.status === 404, "Vendor Ben views Night Owl's order", `${r.status}`);
  r = await ben.get(`/receipt.php?order=${juanOrder}`); log('ACCESS', r.status === 404, "Vendor Ben opens Night Owl's receipt", `${r.status}`);
  await ben.refreshCsrf('/vendor/index.php');
  for (const a of ['confirm_gcash', 'prepare', 'cancel']) {
    r = await ben.post('/vendor/index.php', { action: a, order_id: String(juanOrder) });
    log('ACCESS', true, `Vendor Ben "${a}" on Night Owl's order`, await ben.flash('/vendor/index.php'));
  }
  await ben.refreshCsrf('/vendor/menu.php');
  // Stall-owner tools: every one must refuse another stall's item.
  const refused = (t) => /not found|cannot manage/i.test(t);
  for (const [action, extra, label] of [
    ['stock', { stock_qty: '0', daily_servings: '0' }, 'sets the servings of'],
    ['edit', { item_name: 'Hacked', category_id: '1', description: '', price: '1' }, 'renames'],
    ['remove', {}, 'removes'],
  ]) {
    r = await ben.post('/vendor/menu.php', { action, item_id: '29', ...extra });
    const fl = await ben.flash('/vendor/menu.php');
    log('ACCESS', refused(fl), `Vendor Ben ${label} Night Owl's item`, fl);
  }
  // Menu pictures: another stall's item, paths outside the picture library,
  // uploads in the public demo, and photo.php with bad ids.
  for (const [action, extra, label] of [['picture', { image_path: 'uploads/menu/adobo.jpg' }, "changes the picture of"], ['unphoto', {}, "removes the photo of"]]) {
    r = await ben.post('/vendor/menu.php', { action, item_id: '29', ...extra });
    const fl = await ben.flash('/vendor/menu.php');
    log('PHOTOS', refused(fl), `Vendor Ben ${label} Night Owl's item`, fl);
  }
  const own = (await ben.get('/vendor/menu.php')).text_.match(/menu\.php\?edit=(\d+)/)?.[1] ?? '0';
  for (const bad of ['../../config.php', 'uploads/menu/../../config.php', 'https://evil.example/x.jpg', 'uploads/menu/nope.jpg']) {
    r = await ben.post('/vendor/menu.php', { action: 'picture', item_id: own, image_path: bad });
    const fl = await ben.flash('/vendor/menu.php');
    log('PHOTOS', /Choose one of the pictures/.test(fl), `Picture path outside the library: ${bad}`, fl);
  }
  {
    const img = await (await fetch(BASE + '/uploads/menu/adobo.jpg')).blob();
    const fd = new FormData(); fd.append('csrf', ben.csrf); fd.append('action', 'photo'); fd.append('item_id', own); fd.append('photo', img, 'a.jpg');
    await fetch(BASE + '/vendor/menu.php', { method: 'POST', body: fd, redirect: 'manual', headers: { cookie: ben.cookie() } });
    const fl = await ben.flash('/vendor/menu.php');
    log('PHOTOS', /turned off in the public demo|New photo saved/.test(fl), 'Photo upload: off in the demo, a real image accepted otherwise', fl);
  }
  {
    const fd = new FormData(); fd.append('csrf', ben.csrf); fd.append('action', 'photo'); fd.append('item_id', own);
    fd.append('photo', new Blob(['<?php system($_GET["c"]); ?>'], { type: 'image/jpeg' }), 'shell.php.jpg');
    await fetch(BASE + '/vendor/menu.php', { method: 'POST', body: fd, redirect: 'manual', headers: { cookie: ben.cookie() } });
    const fl = await ben.flash('/vendor/menu.php');
    log('PHOTOS', /turned off in the public demo|must be a JPG, PNG or WebP/.test(fl), 'Photo upload: PHP disguised as JPG refused', fl);
  }
  for (const p of ['/photo.php?item=99999', '/photo.php?item=abc', '/photo.php', "/photo.php?item=1'--"]) {
    const pr = await fetch(BASE + p); log('PHOTOS', pr.status === 404, `photo.php refuses ${p}`, String(pr.status));
  }
  // GCash QR codes: the settings page always works on the vendor's own stall
  // (no stall id is posted), so these check the upload rules and gcash_qr.php.
  await ben.refreshCsrf('/vendor/settings.php');
  const qrPost = async (blob, name) => {
    const fd = new FormData(); fd.append('csrf', ben.csrf); fd.append('action', 'qr'); fd.append('qr', blob, name);
    await fetch(BASE + '/vendor/settings.php', { method: 'POST', body: fd, redirect: 'manual', headers: { cookie: ben.cookie() } });
    return ben.flash('/vendor/settings.php');
  };
  {
    const png = await (await fetch(BASE + '/gcash_qr.php?stall=1')).blob();
    const fl = await qrPost(png, 'qr.png');
    log('GCASH_QR', /turned off in the public demo|QR code saved/.test(fl), 'QR upload: off in the demo, a real image accepted otherwise', fl);
  }
  {
    const fl = await qrPost(new Blob(['<?php system($_GET["c"]); ?>'], { type: 'image/png' }), 'shell.php.png');
    log('GCASH_QR', /turned off in the public demo|must be a JPG, PNG or WebP/.test(fl), 'QR upload: PHP disguised as PNG refused', fl);
  }
  {
    const big = new Uint8Array(1100000); big.set([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]);
    const fl = await qrPost(new Blob([big], { type: 'image/png' }), 'big.png');
    log('GCASH_QR', /turned off in the public demo|too large/.test(fl), 'QR upload: file over 1 MB refused', fl);
  }
  {
    await ben.post('/vendor/settings.php', { action: 'unqr' });
    const fl = await ben.flash('/vendor/settings.php');
    log('GCASH_QR', /cannot be removed in the public demo|QR code removed/.test(fl), 'QR remove: refused in the demo, allowed otherwise', fl);
  }
  {
    const r = await fetch(BASE + '/gcash_qr.php?stall=6&download=1');
    log('GCASH_QR', r.status === 200 && /^image\//.test(r.headers.get('content-type') ?? '') && r.headers.get('x-content-type-options') === 'nosniff'
      && /^attachment; filename="gcash-qr-[a-z0-9-]+\.(png|jpg|webp)"$/.test(r.headers.get('content-disposition') ?? ''),
      'gcash_qr.php download: image type, nosniff, safe file name', `${r.status} ${r.headers.get('content-disposition')}`);
  }
  for (const p of ['/gcash_qr.php?stall=99999', '/gcash_qr.php?stall=abc', '/gcash_qr.php', "/gcash_qr.php?stall=1'--"]) {
    const pr = await fetch(BASE + p); log('GCASH_QR', pr.status === 404, `gcash_qr.php refuses ${p}`, String(pr.status));
  }
}
{
  const ana = new S(); await ana.login('ana.reyes@email.com');
  for (const p of ['/vendor/settings.php', '/vendor/history.php']) {
    const r = await ana.get(p); log('ACCESS', r.status === 403, `Customer opens ${p}`, `${r.status}`);
  }
  await ana.refreshCsrf('/index.php');
  const r = await ana.post('/vendor/settings.php', { action: 'pause', minutes: '60' });
  log('ACCESS', r.status === 403, 'Customer pauses a stall', `${r.status}`);
  const q = await ana.post('/vendor/settings.php', { action: 'unqr' });
  log('ACCESS', q.status === 403, "Customer removes a stall's GCash QR", `${q.status}`);
}

// ---------------------------------------------------------------- 7. CSRF + cookies
{
  const s = new S(); await s.login('ana.reyes@email.com');
  let r = await s.post('/cart.php', { action: 'add', item_id: '22', back: '/cart.php' }, { csrf: false }); log('CSRF', r.status === 400, 'POST without token', `${r.status}`);
  const keep = s.csrf; s.csrf = 'deadbeef'; r = await s.post('/cart.php', { action: 'add', item_id: '22', back: '/cart.php' }); s.csrf = keep; log('CSRF', r.status === 400, 'POST with wrong token', `${r.status}`);
  r = await s.get('/logout.php'); const still = await s.get('/account.php'); log('CSRF', still.status === 200, 'GET /logout.php does not log out', `${still.status}`);
  const g = new S(); r = await g.get('/login.php'); log('CSRF', /HttpOnly/i.test(g.lastSetCookie ?? '') && /SameSite=Lax/i.test(g.lastSetCookie ?? ''), 'Session cookie flags', g.lastSetCookie);
}

// ---------------------------------------------------------------- 8/9. headers + CORS
{
  const s = new S(); await s.login('ana.reyes@email.com');
  for (const p of ['/index.php', '/', '/admin/', '/api/status.php?scope=customer', '/assets/style.css', '/assets/app.js', '/uploads/menu/siopao.jpg', '/nope.php']) {
    const r = await s.get(p, { origin: 'https://evil.example' });
    const h = (n) => r.headers.get(n) ?? '-';
    const csp = h('content-security-policy');
    log('HEADERS', /object-src 'none'/.test(csp) && /base-uri/.test(csp) && h('x-content-type-options') === 'nosniff' && h('x-frame-options') !== '-' && h('referrer-policy') !== '-', `headers on ${p}`, `CSP=${csp} | XCTO=${h('x-content-type-options')} | XFO=${h('x-frame-options')} | RP=${h('referrer-policy')} | HSTS=${h('strict-transport-security')}`);
    log('CORS', h('access-control-allow-origin') === '-', `CORS on ${p}`, `ACAO=${h('access-control-allow-origin')}`);
  }
}

// ---------------------------------------------------------------- 10. rate limiting
{
  const s = new S(); await s.refreshCsrf('/login.php');
  let last;
  for (let i = 1; i <= 11; i++) { last = await s.post('/login.php', { email: 'ben.cruz@email.com', password: 'wrong' + i }); }
  log('RATE', last.status === 429, '11th bad password for one account gets 429', `${last.status} ${(last.text_.match(/Too many attempts[^<]*/) || [''])[0]}`);
  const fresh = new S(); await fresh.refreshCsrf('/login.php');
  const r = await fresh.post('/login.php', { email: 'ben.cruz@email.com', password: PW });
  log('RATE', r.status === 429, 'Lock survives a new cookie (attacker drops cookie)', `${r.status} -> ${loc(r)}`);
  const xff = new S(); await xff.refreshCsrf('/login.php');
  const r2 = await xff.post('/login.php', { email: 'ben.cruz@email.com', password: PW }, { headers: { 'x-forwarded-for': '10.9.8.7' } });
  log('RATE', r2.status === 429, 'Spoofed X-Forwarded-For does not reset it', `${r2.status}`);
  const reg = new S(); let made = 0, lastReg;
  for (let i = 0; i < 6; i++) {
    await reg.refreshCsrf('/register.php');
    const n = Date.now() + i;
    lastReg = await reg.post('/register.php', { full_name: 'Spam Bot', student_no: `2026-9${String(n).slice(-4)}-MN-0`, email: `bot${n}@email.com`, mobile_no: '0917' + String(n).slice(-7), password: 'Password123!', confirm: 'Password123!' });
    if (lastReg.status === 302 && !/register/.test(loc(lastReg))) made++;
    await reg.refreshCsrf(); await reg.post('/logout.php', {});
  }
  log('RATE', made === 5 && lastReg.status === 429, 'Registration: 6th account in an hour gets 429', `${made} created, last ${lastReg.status}`);
  resetLimits();
}

// ---------------------------------------------------------------- 11/12/15. injection, XSS, errors
{
  const s = new S(); await s.login('ana.reyes@email.com');
  const weird = ["/index.php?q=' OR 1=1 -- ", '/index.php?q=%25', '/index.php?q=_', "/index.php?q=\\'", '/index.php?q[]=x', '/index.php?cat[]=x', '/index.php?cat=Bogus',
    '/stall.php?id=abc', '/stall.php?id[]=1', '/stall.php?id=-1', '/stall.php?id=99999999999999999999', '/orders.php?page=-5', '/orders.php?page=abc', '/orders.php?page=99999999999', '/orders.php?show[]=1',
    '/order.php?id=1e3', '/api/status.php?scope[]=x', '/api/status.php?order[]=1', '/index.php?q=' + 'x'.repeat(5000)];
  for (const p of weird) { const r = await s.get(p); const leak = /Fatal|Warning|Stack trace|PDOException|SQLSTATE|\.php on line/i.test(r.text_); log('ERRORS', r.status < 500 && !leak, `GET ${p.slice(0, 60)}`, `${r.status}${leak ? ' LEAK: ' + (r.text_.match(/(Fatal|Warning|Stack trace|PDOException|SQLSTATE)[^<]{0,100}/i) || [''])[0] : ''}`); }
  const posts = [['/cart.php', { action: 'add', 'item_id[]': '1', back: '/cart.php' }], ['/cart.php', { action: ['add', 'remove'], item_id: '22' }], ['/cart.php', { action: 'checkout', vendor_id: '6', method: 'bitcoin', pickup: 'yesterday' }],
    ['/order.php?id=4001', { action: 'cancel', reason: 'x'.repeat(10000) }], ['/account.php', { action: 'password', current: ['a'], new: 'b', confirm: 'b' }]];
  for (const [p, d] of posts) { const r = await s.post(p, d); const leak = /Fatal|Warning|Stack trace|PDOException|SQLSTATE|\.php on line/i.test(r.text_); log('ERRORS', r.status < 500 && !leak, `POST ${p} ${JSON.stringify(d).slice(0, 60)}`, `${r.status} ${loc(r)} ${leak ? 'LEAK' : ''}`); }
  // XSS: register a user whose name is a script, place an order, see how the vendor renders it
  const x = new S(); await x.refreshCsrf('/register.php');
  const n = Date.now();
  const payload = '<img src=x onerror=alert(1)>"\'';
  const rr = await x.post('/register.php', { full_name: payload, student_no: `2026-8${String(n).slice(-4)}-MN-0`, email: `xss${n}@email.com`, mobile_no: '0918' + String(n).slice(-7), password: 'Password123!', confirm: 'Password123!' });
  log('XSS', true, 'Register with HTML in the name', `${rr.status} ${loc(rr)} ${await x.flash()}`);
  await x.refreshCsrf('/stall.php?id=6');
  await x.post('/cart.php', { action: 'add', item_id: '33', back: '/stall.php?id=6' });
  await x.refreshCsrf('/cart.php');
  const ch = (await x.get('/cart.php')).text_; const sl = (ch.match(/name="pickup"[\s\S]*?<option value="([^"]+)"/) || [])[1];
  const xo = await x.post('/cart.php', { action: 'checkout', vendor_id: '6', method: 'cash', pickup: sl ?? '' });
  const xid = Number((loc(xo).match(/id=(\d+)/) || [])[1]);
  const xr = await x.get('/index.php?q=' + encodeURIComponent('<script>alert(1)</script>'));
  log('XSS', !xr.text_.includes('<script>alert(1)</script>'), 'Search term reflected raw', '');
  const marco = new S(); await marco.login('marco.garcia@email.com');
  const q = (await marco.get('/vendor/index.php')).text_;
  log('XSS', xid && !q.includes('<img src=x onerror') && q.includes('&lt;img src=x onerror'), 'Vendor queue escapes customer name', `order ${xid}`);
  const el = new S(); await el.login('admin.elena@email.com');
  const cu = (await el.get('/admin/customers.php')).text_;
  log('XSS', !cu.includes('<img src=x onerror'), 'Admin customer list escapes name', '');
  const au = (await el.get('/admin/audit.php')).text_;
  log('XSS', !au.includes('<img src=x onerror'), 'Audit log escapes values', '');
}

// ---------------------------------------------------------------- 13. GCash payment integrity
{
  const j = juan; await j.refreshCsrf(`/order.php?id=${juanOrder}`);
  let r = await j.post(`/order.php?id=${juanOrder}`, { action: 'gcash', ref_no: '1029384756001', payer_mobile: '09171234567' });
  log('PAYMENT', true, 'Submit GCash ref (first time)', await j.flash(`/order.php?id=${juanOrder}`));
  r = await j.post(`/order.php?id=${juanOrder}`, { action: 'gcash', ref_no: '9999999999999', payer_mobile: '09171234567' });
  log('PAYMENT', true, 'Change the ref after sending', await j.flash(`/order.php?id=${juanOrder}`));
  r = await j.post(`/order.php?id=${juanOrder}`, { action: 'gcash', ref_no: '12', payer_mobile: '1' });
  log('PAYMENT', true, 'Malformed ref / mobile', await j.flash(`/order.php?id=${juanOrder}`));
  // Upload: PHP code disguised as .jpg, and a non-image
  const fd = new FormData(); fd.append('csrf', j.csrf); fd.append('action', 'gcash'); fd.append('ref_no', '5555555555555'); fd.append('payer_mobile', '09171234567');
  fd.append('receipt', new Blob(['<?php system($_GET["c"]); ?>'], { type: 'image/jpeg' }), 'shell.php.jpg');
  r = await fetch(BASE + `/order.php?id=${juanOrder}`, { method: 'POST', body: fd, redirect: 'manual', headers: { cookie: j.cookie() } });
  log('UPLOADS', true, 'Upload PHP disguised as JPG', await j.flash(`/order.php?id=${juanOrder}`));
}
console.log('\nSUMMARY: ' + out.filter((o) => !o.ok).length + ' FAIL of ' + out.length);
