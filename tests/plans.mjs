// Plans, UPI payment approval, activate / deactivate, expiry list, offer prices.
import { execFileSync } from 'node:child_process'; import fs from 'node:fs';
const B = 'http://127.0.0.1:3300', DATA = process.argv[2], SITE = process.argv[3];
let pass = 0, failN = 0;
const ck = (name, ok, extra = '') => { ok ? pass++ : failN++; console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok ? '' : '  ' + extra}`); };
const db = (sql) => execFileSync('sqlite3', [DATA + '/app.sqlite', sql]).toString().trim();
class C { constructor() { this.cookie = ''; this.csrf = ''; }
  async raw(p, init = {}) { init.headers = { ...(init.headers || {}), Cookie: this.cookie }; init.redirect = 'manual'; const r = await fetch(B + '/' + p, init);
    for (const c of r.headers.getSetCookie()) { const kv = c.split(';')[0]; const k = kv.split('=')[0]; this.cookie = this.cookie.split('; ').filter((x) => x && !x.startsWith(k + '=')).concat(kv).join('; '); } return r; }
  async me() { const j = await (await this.raw('api.php?r=me')).json(); this.csrf = j.csrf; return j; }
  async get(r, q = {}) { return (await this.raw(`api.php?r=${r}&` + new URLSearchParams(q))).json(); }
  async post(r, d = {}) { const fd = d instanceof FormData; return (await this.raw('api.php?r=' + r, { method: 'POST', headers: { 'X-CSRF': this.csrf, ...(fd ? {} : { 'Content-Type': 'application/json' }) }, body: fd ? d : JSON.stringify(d) })).json(); }
}
const admin = new C(), anon = new C(); await admin.me(); await anon.me();
const code = fs.readFileSync(SITE + '/SETUP_CODE.php', 'utf8').match(/code: (\w+)/)?.[1];
let j = await admin.post('setup_admin', { code: 'WRONG', name: 'A', email: 'a@x.com', password: 'secret123' }); ck('wrong setup code rejected', !j.ok);
j = await admin.post('setup_admin', { code, name: 'Admin', email: 'admin@studio.com', password: 'adminpass1' }); ck('admin setup', j.ok, JSON.stringify(j));
// admin login recovery, and a password typed next to "Save details"
{ const o = new C(); let m = await o.me(); ck('setup closed after admin exists', !m.setup_needed && !m.setup_file);
  j = await o.post('setup_admin', { code, name: 'X', email: 'x@x.com', password: 'hackhack1' }); ck('old setup code is useless', !j.ok);
  fs.writeFileSync(SITE + '/RESET_ADMIN.txt', ''); m = await o.me(); ck('reset file opens reset', m.setup_needed && m.setup_reset && m.setup_file === 'SETUP_CODE.php');
  const c2 = fs.readFileSync(SITE + '/SETUP_CODE.php', 'utf8').match(/code: (\w+)/)?.[1]; ck('fresh code', c2 && c2 !== code);
  j = await o.post('setup_admin', { code, name: 'X', email: 'x@x.com', password: 'hackhack1' }); ck('old code rejected in reset', !j.ok);
  j = await o.post('setup_admin', { code: c2, name: 'Admin', email: 'new@studio.com', password: 'newpass99' }); ck('reset works', j.ok, JSON.stringify(j));
  ck('still one admin, same id', db("select count(*)||'-'||min(id) from users where role='admin'") === '1-1');
  ck('reset files removed', !fs.existsSync(SITE + '/RESET_ADMIN.txt') && !fs.existsSync(SITE + '/SETUP_CODE.php')); ck('reset closed', !(await o.me()).setup_needed);
  j = await o.post('admin_user_action', { id: 1, action: 'edit', name: 'Admin', email: 'admin@studio.com', password: '123' }); ck('short password refused', !j.ok);
  j = await o.post('admin_user_action', { id: 1, action: 'edit', name: 'Admin', email: 'admin@studio.com', password: 'adminpass2' }); ck('details + password saved', j.ok);
  const l = new C(); await l.me(); ck('old password refused', !(await l.post('login', { email: 'admin@studio.com', password: 'newpass99' })).ok);
  ck('new password works', (await l.post('login', { email: 'Admin@Studio.com ', password: 'adminpass2' })).ok); await l.me();
  await l.post('admin_user_action', { id: 1, action: 'edit', name: 'Admin', email: 'admin@studio.com', password: '' }); const l2 = new C(); await l2.me(); ck('empty keeps password', (await l2.post('login', { email: 'admin@studio.com', password: 'adminpass2' })).ok); }
await admin.me();
await admin.post('admin_settings_save', { trial_days: '0', site_name: 'Sharma Gallery', upi_id: 'x@okhdfc', upi_name: 'Sharma Studio' });
j = await admin.get('plans'); ck('monthly + yearly plans, CRM only last', j.plans.length === 3 && j.plans[2].kind === 'crm' && j.plans[2].price_paise === 99900 && j.plans[2].days === 365 && j.plans[0].kind === 'all' && j.plans[0].price_paise === 79900 && j.plans[1].price_paise === 799900, JSON.stringify(j.plans));
j = await anon.me(); ck('default pay mode manual', j.site.pay_mode === 'manual' && j.site.manual_ready);
const pu = new C(); await pu.me();
await pu.post('register', { name: 'Plan Toggle', email: 'toggle@x.com', phone: '9000000004', password: 'pass1234' }); await pu.me();
const pid = (await admin.get('admin_users')).users.find((x) => x.email === 'toggle@x.com').id;
j = await pu.me(); ck('new user has no plan (trial 0)', j.user.plan_active === false);
const mplan = (await admin.get('admin_plans')).plans.find((p) => p.days === 30);
j = await pu.post('pay_create', { plan_id: mplan.id }); ck('Razorpay blocked in manual mode', !j.ok);
let fd = new FormData(); fd.append('plan_id', mplan.id); fd.append('utr', '12');
j = await pu.post('pay_manual_submit', fd); ck('short UTR rejected', !j.ok);
fd = new FormData(); fd.append('plan_id', mplan.id); fd.append('utr', '4123 5678 9012');
j = await pu.post('pay_manual_submit', fd); ck('select plan + OK', j.ok, JSON.stringify(j));
fd = new FormData(); fd.append('plan_id', mplan.id); fd.append('utr', '412356789012');
j = await pu.post('pay_manual_submit', fd); ck('same UTR cannot be sent twice', !j.ok);
j = await pu.me(); ck('not active before approval', !j.user.plan_active);
j = await admin.get('admin_stats'); ck('admin sees 1 waiting payment', j.stats.pending_payments === 1);
const pp = (await admin.get('admin_payments')).payments[0];
j = await pu.post('admin_payment_review', { id: pp.id, decision: 'approve' }); ck('user cannot approve', !j.ok);
j = await admin.post('admin_payment_review', { id: pp.id, decision: 'approve' }); ck('admin approves', j.ok);
j = await admin.post('admin_payment_review', { id: pp.id, decision: 'approve' }); ck('cannot approve twice', !j.ok);
j = await pu.me(); ck('active after approval', j.user.plan_active);
fd = new FormData(); fd.append('plan_id', mplan.id); await pu.post('pay_manual_submit', fd);
const p2 = (await admin.get('admin_payments')).payments[0]; const exp = (await pu.me()).user.plan_expires_at;
j = await admin.post('admin_payment_review', { id: p2.id, decision: 'reject', reason: 'Not received' }); ck('admin rejects', j.ok);
j = await pu.me(); ck('reject does not change plan', j.user.plan_expires_at === exp);
j = await pu.get('my_payments'); ck('user sees reject reason', j.payments.some((p) => p.status === 'rejected' && p.reject_reason === 'Not received'));
// activate / deactivate
j = await admin.post('admin_user_action', { id: pid, action: 'end_plan' }); ck('admin deactivates', j.ok);
j = await pu.me(); ck('user plan off', j.user.plan_active === false);
j = await pu.post('admin_user_action', { id: pid, action: 'activate_plan', plan_id: mplan.id }); ck('user cannot self-activate', !j.ok);
j = await admin.post('admin_user_action', { id: pid, action: 'activate_plan', plan_id: mplan.id, amount: '' }); ck('admin activates', j.ok, JSON.stringify(j));
j = await pu.me(); ck('30 days from now', j.user.plan_active && Math.abs(j.user.plan_expires_at - (Date.now() / 1000 + 30 * 86400)) < 120);
const now = Math.floor(Date.now() / 1000);
db(`INSERT INTO galleries (user_id, title, album_key, album_uri, share_token, created_at) VALUES (${pid}, 'Toggle gallery', 'ak', '/api/v2/album/ak', 'tok123tok123', ${now})`);
const gid = db(`SELECT id FROM galleries WHERE share_token='tok123tok123'`);
db(`INSERT INTO media (gallery_id, image_uri, file_name, size, is_video, state, created_at) VALUES (${gid}, '/api/v2/image/x-0', 'a.jpg', 100, 0, 'ready', ${now})`);
const mid = db(`SELECT id FROM media WHERE gallery_id=${gid}`);
j = await anon.get('share', { t: 'tok123tok123' }); ck('client link works while active', j.ok && j.media.length === 1);
await admin.post('admin_user_action', { id: pid, action: 'end_plan' });
j = await anon.get('share', { t: 'tok123tok123' }); ck('client link paused when plan off', !j.ok && j.code === 'PAUSED');
j = await anon.post('share_toggle', { t: 'tok123tok123', mid }); ck('client cannot select when paused', !j.ok);
let rr = await anon.raw(`api.php?r=thumb&id=${mid}&t=tok123tok123`); ck('client photo blocked when paused', rr.status === 404);
j = await pu.get('gallery', { id: gid }); ck('owner still sees files (nothing deleted)', j.ok && j.media.length === 1);
j = await pu.post('gallery_create', { title: 'x' }); ck('new gallery blocked when off', j.code === 'PLAN');
const pays0 = (await admin.get('admin_payments')).payments.length;
j = await admin.post('admin_user_action', { id: pid, action: 'activate_plan', plan_id: mplan.id, amount: '399' }); ck('activate with amount', j.ok);
ck('amount saved as payment', (await admin.get('admin_payments')).payments.length === pays0 + 1);
j = await anon.get('share', { t: 'tok123tok123' }); ck('client link works again', j.ok);
db(`UPDATE users SET plan_expires_at = ${now + 3 * 86400} WHERE id = ${pid}`);
j = await admin.get('admin_stats'); ck('overview lists plan ending in 5 days', j.expiring.some((x) => x.id == pid && x.phone === '9000000004'));
db(`UPDATE users SET plan_expires_at = ${now + 9 * 86400} WHERE id = ${pid}`);
j = await admin.get('admin_stats'); ck('not listed when 9 days left', !j.expiring.length);
const yr = (await admin.get('admin_plans')).plans.find((p) => p.days === 365);
await admin.post('admin_plan_save', { id: yr.id, name: yr.name, mrp: '9588', price: '3999', offer_label: 'Launch offer', days: 365, storage: 'Unlimited', description: '', active: 1, sort: 2 });
let pv = (await pu.get('plans')).plans.find((p) => p.id === yr.id); ck('offer price shown', pv.mrp_paise === 958800 && pv.price_paise === 399900 && pv.offer_label === 'Launch offer');
await admin.post('admin_plan_save', { id: yr.id, name: yr.name, mrp: '100', price: '7999', offer_label: '', days: 365, storage: 'Unlimited', description: '', active: 1, sort: 2 });
pv = (await pu.get('plans')).plans.find((p) => p.id === yr.id); ck('no offer when original is lower', pv.mrp_paise === 0 && pv.price_paise === 799900);
await admin.post('admin_user_action', { id: pid, action: 'block' });
j = await anon.get('share', { t: 'tok123tok123' }); ck('blocked user links paused', !j.ok);
rr = await fetch(B + '/lib/core.php'); const t2 = await rr.text(); ck('lib php shows nothing', !t2.includes('<?php') && !t2.includes('function'));

// ---- CRM only plan: leads, shoots and bills, but no storage
{ const D = 86400, T = () => Math.floor(Date.now() / 1000), near = (a, b) => Math.abs(a - b) < 120, crm = (await admin.get('admin_plans')).plans.find((p) => p.kind === 'crm');
  let k = 0; const reg = async (n) => { const c = new C(); await c.me(); await c.post('register', { name: n, email: n + '@x.com', phone: '91000000' + String(10 + ++k), password: 'pass1234' }); await c.me(); c.id = db(`SELECT id FROM users WHERE email='${n}@x.com'`); return c; };
  const give = (c, p, more = {}) => admin.post('admin_user_action', { id: c.id, action: 'activate_plan', plan_id: p.id, ...more }), me = async (c) => (await c.me()).user;
  const gal = (c, t) => { db(`INSERT INTO galleries (user_id, title, album_key, album_uri, share_token, created_at) VALUES (${c.id}, 'G', 'ak${t}', '/api/v2/album/ak${t}', '${t}', ${T()})`); return db(`SELECT id FROM galleries WHERE share_token='${t}'`); };
  // bought by UPI, approved by the admin
  const a = await reg('crmone'); fd = new FormData(); fd.append('plan_id', crm.id); await a.post('pay_manual_submit', fd); const pay = (await admin.get('admin_payments')).payments.find((p) => p.status === 'pending');
  ck('CRM plan costs ₹999', pay.amount_paise == 99900); await admin.post('admin_payment_review', { id: pay.id, decision: 'approve' });
  let u = await me(a); ck('CRM on for one year, storage off', u.plan_active && !u.storage && near(u.plan_expires_at, T() + 365 * D), JSON.stringify(u));
  j = await a.post('client_save', { name: 'Neha', phone: '9000011111' }); ck('CRM: can add a lead', j.ok, JSON.stringify(j)); ck('CRM: team, money, bills open', (await a.get('team')).ok && (await a.get('money')).ok && (await a.get('biz')).ok && (await a.get('work')).ok);
  const biz = await a.get('biz'); const lk = new URL(biz.biz?.lead_url || biz.lead_url).searchParams.get('key'); const lr = await fetch(`${B}/api.php?r=lead_in&key=${lk}&name=Auto&phone=9000022222&source=Google`); ck('CRM: leads come in by themselves', (await lr.text()) === 'RECEIVED');
  const no = async (n, r) => { const x = await r; ck('CRM only: no ' + n, !x.ok && x.code === 'STORAGE', JSON.stringify(x)); };
  await no('new gallery', a.post('gallery_create', { title: 'x' })); const ga = gal(a, 'crmtok000001'); await no('film', a.post('film_add', { gallery: ga, kind: 'Reel', title: 't', size: 1000, secs: 5 })); await no('bunny.net', a.post('bunny_save', { lib: '1', key: 'a'.repeat(30) }));
  fd = new FormData(); fd.append('gallery_id', ga); fd.append('name', 'a.jpg'); fd.append('chunk', new Blob(['x']), 'a.jpg'); fd.append('index', '0'); fd.append('total', '1'); await no('upload', a.post('upload_chunk', fd));
  await no('website', a.post('site_launch', { on: 1 })); await no('domain', a.post('site_domain', { domain: 'abcfilms.com' }));
  j = await anon.get('share', { t: 'crmtok000001' }); ck('CRM only: client link does not open', j.code === 'PAUSED');
  // adds storage later: CRM days are kept
  await give(a, mplan); u = await me(a); ck('storage added: 30 days, CRM days kept', u.storage && near(u.storage_until, T() + 30 * D) && near(u.plan_expires_at, T() + 395 * D), JSON.stringify(u)); ck('storage plan has the full CRM with it', u.plan_active && (await a.post('client_save', { name: 'With storage' })).ok && (await a.get('money')).ok); ck('client link opens again', (await anon.get('share', { t: 'crmtok000001' })).ok);
  db(`UPDATE users SET storage_until=${T() - 5} WHERE id=${a.id}`); u = await me(a); ck('storage month over: CRM goes on', u.plan_active && !u.storage && u.has_files);
  // has a full plan, buys the CRM: storage neither longer nor shorter
  const b = await reg('crmtwo'); await give(b, mplan); await give(b, crm); u = await me(b); ck('full plan then CRM: storage keeps its own last day', u.storage && near(u.storage_until, T() + 30 * D) && near(u.plan_expires_at, T() + 395 * D), JSON.stringify(u));
  await give(b, crm); ck('CRM bought again does not add storage', near((await me(b)).storage_until, T() + 30 * D)); await give(b, crm, { start: 'today' }); u = await me(b); ck('admin: CRM from today stops storage', !u.storage && near(u.plan_expires_at, T() + 365 * D));
  await admin.post('admin_user_action', { id: b.id, action: 'extend', days: 10 }); u = await me(b); ck('extra days for a CRM user stay CRM', !u.storage && near(u.plan_expires_at, T() + 375 * D)); await admin.post('admin_user_action', { id: b.id, action: 'extend', days: 10, kind: 'all' }); u = await me(b); ck('admin can give storage days too', u.storage && near(u.storage_until, T() + 10 * D));
  await admin.post('admin_user_action', { id: b.id, action: 'end_plan' }); u = await me(b); ck('deactivate stops both', !u.storage && !u.plan_active); ck('after it: PLAN message', (await b.post('gallery_create', { title: 'x' })).code === 'PLAN');
  await give(b, mplan); u = await me(b); ck('full plan again: both end together', u.storage && u.storage_until === u.plan_expires_at && db(`SELECT storage_until FROM users WHERE id=${b.id}`) === '0');
  // end date by hand
  const c = await reg('crmthree'); await give(c, crm); const d1 = new Date((T() + 40 * D) * 1000).toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' }); j = await admin.post('admin_user_action', { id: c.id, action: 'set_end', date: d1 }); u = await me(c); ck('end date of a CRM user gives no storage', j.ok && u.plan_active && !u.storage);
  // the admin's plan form
  j = await admin.post('admin_plan_save', { id: crm.id, kind: 'crm', name: 'CRM only', mrp: '1999', price: '999', offer_label: '', days: 365, storage: 'Unlimited', description: '', active: 1, sort: 3 }); const sp = (await pu.get('plans')).plans.find((p) => p.id === crm.id); ck('CRM plan can be edited, never says storage', j.ok && sp.kind === 'crm' && sp.storage === 'No storage' && sp.mrp_paise === 199900);
  j = await admin.get('admin_users'); ck('admin list knows the storage date', 'storage_until' in j.users[0]); const cs = db(`SELECT COUNT(*) FROM plans WHERE kind='crm'`); ck('CRM plan was added once', cs === '1'); }
console.log(`\n${pass} passed, ${failN} failed`);
