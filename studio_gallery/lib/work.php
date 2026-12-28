<?php
/** Running a wedding studio: leads, bookings, shoots, team, payments, bills, deliveries, films. Screens: assets/work.js. */
defined('SG') || exit;

const WORK_KINDS = ['Edited photos', 'Album', 'Highlight video', 'Full wedding film', 'Reels', 'Teaser', 'Drone video', 'Raw photos and videos', 'Pen drive', 'Photo frame'];
const WORK_START = ['Edited photos', 'Album', 'Highlight video', 'Full wedding film'];   // put on every new booking
const LEAD_SOURCES = ['Phone call', 'WhatsApp', 'Reference', 'Instagram', 'Facebook', 'Google', 'JustDial', 'WedMeGood', 'Website', 'Gallery link', 'Walk-in', 'Other'];
const GST_STATES = ['01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh'];
const LEAD_ID_BASE = 1000000000;   // the app shows a notice when this number grows; far above the old enquiry numbers

function work_schema(PDO $pdo): void {
    if ($pdo->query("SELECT 1 FROM settings WHERE k = 'work_v1'")->fetchColumn()) return;
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS clients (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, name TEXT NOT NULL, phone TEXT NOT NULL DEFAULT '', event TEXT NOT NULL DEFAULT '', event_date TEXT NOT NULL DEFAULT '',
        place TEXT NOT NULL DEFAULT '', source TEXT NOT NULL DEFAULT '', stage TEXT NOT NULL DEFAULT 'new', budget INTEGER NOT NULL DEFAULT 0, total INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', follow_at TEXT NOT NULL DEFAULT '',
        seen INTEGER NOT NULL DEFAULT 1, auto INTEGER NOT NULL DEFAULT 0, ext_key TEXT, enquiry_id INTEGER, gallery_id INTEGER NOT NULL DEFAULT 0, lost_why TEXT NOT NULL DEFAULT '', booked_at INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS clients_user ON clients (user_id, stage);
    CREATE UNIQUE INDEX IF NOT EXISTS clients_ext ON clients (user_id, ext_key) WHERE ext_key IS NOT NULL;
    CREATE TABLE IF NOT EXISTS client_log (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE, at INTEGER NOT NULL, text TEXT NOT NULL);
    CREATE INDEX IF NOT EXISTS client_log_c ON client_log (client_id);
    CREATE TABLE IF NOT EXISTS team (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, name TEXT NOT NULL, phone TEXT NOT NULL DEFAULT '', work TEXT NOT NULL DEFAULT '', login_id INTEGER NOT NULL DEFAULT 0, gone INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS team_user ON team (user_id);
    CREATE TABLE IF NOT EXISTS shoots (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE, name TEXT NOT NULL, day TEXT NOT NULL, time TEXT NOT NULL DEFAULT '', place TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '');
    CREATE INDEX IF NOT EXISTS shoots_day ON shoots (user_id, day);
    CREATE INDEX IF NOT EXISTS shoots_c ON shoots (client_id);
    CREATE TABLE IF NOT EXISTS shoot_team (shoot_id INTEGER NOT NULL REFERENCES shoots(id) ON DELETE CASCADE, member_id INTEGER NOT NULL REFERENCES team(id) ON DELETE CASCADE, state TEXT NOT NULL DEFAULT '', at INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (shoot_id, member_id));
    CREATE TABLE IF NOT EXISTS receipts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE, amount INTEGER NOT NULL, day TEXT NOT NULL, mode TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '');
    CREATE INDEX IF NOT EXISTS receipts_c ON receipts (client_id);
    CREATE INDEX IF NOT EXISTS receipts_u ON receipts (user_id, day);
    CREATE TABLE IF NOT EXISTS deliveries (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE, kind TEXT NOT NULL, due TEXT NOT NULL DEFAULT '', state TEXT NOT NULL DEFAULT 'todo', member_id INTEGER NOT NULL DEFAULT 0, done_day TEXT NOT NULL DEFAULT '');
    CREATE INDEX IF NOT EXISTS deliveries_c ON deliveries (client_id);
    CREATE TABLE IF NOT EXISTS bills (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, client_id INTEGER NOT NULL, fy TEXT NOT NULL, seq INTEGER NOT NULL, day TEXT NOT NULL, gst INTEGER NOT NULL DEFAULT 0, rate INTEGER NOT NULL DEFAULT 0, incl INTEGER NOT NULL DEFAULT 0,
        items TEXT NOT NULL, discount INTEGER NOT NULL DEFAULT 0, to_name TEXT NOT NULL, to_address TEXT NOT NULL DEFAULT '', to_gstin TEXT NOT NULL DEFAULT '', to_state TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', biz TEXT NOT NULL, total INTEGER NOT NULL, token TEXT NOT NULL UNIQUE, cancelled INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL);
    CREATE UNIQUE INDEX IF NOT EXISTS bills_no ON bills (user_id, fy, seq);
    CREATE TABLE IF NOT EXISTS biz (user_id INTEGER PRIMARY KEY, address TEXT NOT NULL DEFAULT '', gstin TEXT NOT NULL DEFAULT '', state TEXT NOT NULL DEFAULT '', upi TEXT NOT NULL DEFAULT '', bank TEXT NOT NULL DEFAULT '', sac TEXT NOT NULL DEFAULT '998383', terms TEXT NOT NULL DEFAULT '', bill_start INTEGER NOT NULL DEFAULT 1,
        lead_key TEXT NOT NULL UNIQUE, form_key TEXT NOT NULL UNIQUE, bunny_lib TEXT NOT NULL DEFAULT '', bunny_key TEXT NOT NULL DEFAULT '');
    CREATE TABLE IF NOT EXISTS films (id INTEGER PRIMARY KEY AUTOINCREMENT, gallery_id INTEGER NOT NULL REFERENCES galleries(id) ON DELETE CASCADE, kind TEXT NOT NULL, title TEXT NOT NULL, lib TEXT NOT NULL DEFAULT '', guid TEXT NOT NULL DEFAULT '', state TEXT NOT NULL DEFAULT 'uploading', secs INTEGER NOT NULL DEFAULT 0, tall INTEGER NOT NULL DEFAULT 0, checked INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS films_g ON films (gallery_id);");
    foreach (['ALTER TABLE media ADD COLUMN film_id INTEGER NOT NULL DEFAULT 0', "ALTER TABLE users ADD COLUMN studio_fb TEXT NOT NULL DEFAULT ''", "ALTER TABLE users ADD COLUMN studio_yt TEXT NOT NULL DEFAULT ''", "ALTER TABLE users ADD COLUMN follow_mode TEXT NOT NULL DEFAULT ''"] as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { if (!str_contains($e->getMessage(), 'duplicate column')) throw $e; }
    }
    // Enquiries that are already here become leads, once
    $pdo->beginTransaction();
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'work_v1'")->fetchColumn()) {
        $pdo->exec("INSERT INTO clients (user_id, name, phone, event, event_date, note, source, seen, auto, enquiry_id, created_at, updated_at)
            SELECT user_id, name, phone, COALESCE(event, ''), COALESCE(event_date, ''), COALESCE(message, ''), CASE WHEN gallery_title = 'My website' THEN 'Website' ELSE 'Gallery link' END, seen, 1, id, created_at, created_at FROM enquiries ORDER BY id");
        $pdo->exec("INSERT INTO settings (k, v) VALUES ('work_v1', '1')");
    }
    $pdo->commit();
}

// ----------------------------------------------------------------- helpers
/** The studio (never a team login). For changes the account must be active. */
function work_user(bool $write = false): array {
    $u = require_user();
    if ($write && !plan_active($u)) fail('Your account is not active. You can see everything, but changes need an active plan.', 402, 'PLAN');
    return $u;
}
function q_all(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function q_one(string $sql, array $p = []): ?array { $s = db()->prepare($sql); $s->execute($p); return $s->fetch() ?: null; }
function q_val(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
function q_run(string $sql, array $p = []): int { $s = db()->prepare($sql); $s->execute($p); return $s->rowCount(); }
function is_day(string $d): bool { return (bool)preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); }
function day_in(string $k, bool $need = false): string { $d = str_in($k, 10); if (is_day($d)) return $d; if ($need || $d !== '') fail('Please choose a correct date.'); return ''; }
function money_in(string $k): int {
    $v = preg_replace('/[\s,₹]/u', '', str_in($k, 20)); if ($v === '') return 0;
    if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $v)) fail('Please write the amount in rupees, numbers only.');
    return (int)round((float)$v);
}
function phone_in(string $raw): string { $p = preg_replace('/[^0-9+]/', '', $raw); $n = strlen(preg_replace('/\D/', '', $p)); return $n >= 8 && $n <= 15 ? $p : ''; }
function phone10(string $p): string { return substr(preg_replace('/\D/', '', $p), -10); }
function pick_in(string $k, array $of, string $else): string { $v = str_in($k, 60); return in_array($v, $of, true) ? $v : $else; }
function ints(array $r, array $keys): array { foreach ($keys as $k) $r[$k] = (int)$r[$k]; return $r; }
function rupees(int $n): string { $s = (string)abs($n); $l = substr($s, -3); $r = substr($s, 0, -3); return ($n < 0 ? '-' : '') . '₹' . ($r === '' ? '' : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $r) . ',') . $l; }
/** Also moves the client to the top of the lists: the latest is always first. */
function client_log(int $id, string $text): void { q_run('INSERT INTO client_log (client_id, at, text) VALUES (?, ?, ?)', [$id, time(), mb_substr($text, 0, 600)]); q_run('UPDATE clients SET updated_at = ? WHERE id = ?', [time(), $id]); }
/** Links a client gets: the studio's own domain once it is live, else ours. */
function studio_base(int $uid): string {
    $d = q_val("SELECT domain FROM sites WHERE user_id = ? AND domain != '' AND domain_status = 'live'", [$uid]);
    return $d ? 'https://' . $d : base_url();
}

const CLIENT_SQL = 'SELECT c.*, (SELECT COALESCE(SUM(amount), 0) FROM receipts r WHERE r.client_id = c.id) AS received, (SELECT MIN(day) FROM shoots s WHERE s.client_id = c.id) AS first_shoot, (SELECT MAX(day) FROM shoots s WHERE s.client_id = c.id) AS last_shoot FROM clients c WHERE c.user_id = ?';
function client_out(array $c): array {
    unset($c['ext_key'], $c['user_id'], $c['enquiry_id']);
    $c = ints($c, ['id', 'budget', 'total', 'seen', 'gallery_id', 'booked_at', 'created_at', 'updated_at', 'received', 'auto']);
    $c['due'] = $c['stage'] === 'booked' ? max(0, $c['total'] - $c['received']) : 0;
    return $c;
}
function own_client(array $u, int $id): array {
    $c = q_one(CLIENT_SQL . ' AND c.id = ?', [$u['id'], $id]); if (!$c) fail('This client was not found.', 404);
    return $c;
}
function own_row(string $table, array $u, int $id): array {
    $r = q_one("SELECT * FROM $table WHERE id = ? AND user_id = ?", [$id, $u['id']]); if (!$r) fail('Not found. Please open the page again.', 404);
    return $r;
}
/** Shoots with client name and team, between two days (or of one client). */
function shoot_rows(int $uid, string $from, string $to, int $client = 0): array {
    $rows = q_all("SELECT s.*, c.name AS client, c.stage FROM shoots s JOIN clients c ON c.id = s.client_id WHERE s.user_id = ? AND " . ($client ? 's.client_id = ?' : "s.day BETWEEN ? AND ? AND c.stage != 'lost'") . " ORDER BY s.day, s.time = '', s.time, s.id LIMIT 2000", $client ? [$uid, $client] : [$uid, $from, $to]);
    if (!$rows) return [];
    $team = [];
    foreach (q_all('SELECT st.*, t.name, t.work FROM shoot_team st JOIN team t ON t.id = st.member_id WHERE st.shoot_id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ') ORDER BY t.name') as $t)
        $team[$t['shoot_id']][] = ['id' => (int)$t['member_id'], 'name' => $t['name'], 'work' => $t['work'], 'state' => $t['state'], 'at' => (int)$t['at']];
    return array_map(fn($r) => ['id' => (int)$r['id'], 'client_id' => (int)$r['client_id'], 'client' => $r['client'], 'name' => $r['name'], 'day' => $r['day'], 'time' => $r['time'], 'place' => $r['place'], 'note' => $r['note'], 'team' => $team[$r['id']] ?? []], $rows);
}
function team_rows(int $uid): array {
    return array_map(fn($t) => ['id' => (int)$t['id'], 'name' => $t['name'], 'phone' => $t['phone'], 'work' => $t['work'], 'login' => (int)$t['login_id'] > 0, 'last' => (int)$t['last']],
        q_all('SELECT t.*, (SELECT last_login_at FROM users WHERE id = t.login_id) AS last FROM team t WHERE t.user_id = ? AND t.gone = 0 ORDER BY t.name COLLATE NOCASE', [$uid]));
}
function lists_out(int $uid): array { return ['team' => team_rows($uid), 'sources' => LEAD_SOURCES, 'kinds' => WORK_KINDS]; }

// ----------------------------------------------------------------- home
function route_work(): void {
    $u = work_user(); $uid = (int)$u['id']; $today = date('Y-m-d'); $m = date('Y-m');
    $late = fn(string $d) => $d !== '' && $d < $today;
    $follow = array_map('client_out', q_all(CLIENT_SQL . " AND c.stage IN ('new', 'talk', 'quote') AND ((c.follow_at != '' AND c.follow_at <= ?) OR c.stage = 'new') ORDER BY c.stage = 'new' DESC, CASE WHEN c.stage = 'new' THEN c.updated_at ELSE 0 END DESC, c.follow_at, c.id DESC LIMIT 60", [$uid, $today]));
    $due = array_map(fn($d) => ints($d, ['id', 'client_id']), q_all("SELECT d.id, d.client_id, d.kind, d.due, d.state, c.name AS client FROM deliveries d JOIN clients c ON c.id = d.client_id WHERE d.user_id = ? AND c.stage = 'booked' AND d.state != 'done' AND d.due != '' AND d.due <= ? ORDER BY d.due LIMIT 40", [$uid, date('Y-m-d', time() + 7 * 86400)]));
    // Money still to come from weddings that are over
    $pay = array_values(array_filter(array_map('client_out', q_all(CLIENT_SQL . " AND c.stage = 'booked' ORDER BY c.event_date", [$uid])), fn($c) => $c['due'] > 0));
    $src = q_all("SELECT CASE WHEN source = '' THEN 'Other' ELSE source END AS source, COUNT(*) AS n FROM clients WHERE user_id = ? AND created_at >= ? GROUP BY 1 ORDER BY n DESC LIMIT 6", [$uid, strtotime("$m-01")]);
    out(['today' => $today, 'month' => array_map(fn($s) => ['day' => $s['day'], 'client' => $s['client']], shoot_rows($uid, "$m-01", "$m-31")), 'shoots' => shoot_rows($uid, $today, date('Y-m-d', time() + 14 * 86400)),
        'follow' => $follow, 'due' => $due, 'pay' => array_slice(array_values(array_filter($pay, fn($c) => $late($c['last_shoot'] ?? $c['event_date']))), 0, 30), 'to_come' => array_sum(array_column($pay, 'due')),
        'received' => (int)q_val('SELECT COALESCE(SUM(amount), 0) FROM receipts WHERE user_id = ? AND substr(day, 1, 7) = ?', [$uid, $m]), 'sources_month' => array_map(fn($r) => ints($r, ['n']), $src),
        'any' => (bool)q_val('SELECT 1 FROM clients WHERE user_id = ? LIMIT 1', [$uid]), 'has_team' => (bool)q_val('SELECT 1 FROM team WHERE user_id = ? AND gone = 0 LIMIT 1', [$uid])] + lists_out($uid));
}

// ----------------------------------------------------------------- leads and bookings
/** A lead from a form, a link or another website. The same person again is added to the lead that is already open. */
function lead_new(int $uid, array $d, bool $auto = true): int {
    $ext = ($d['ext'] ?? '') !== '' ? mb_substr($d['ext'], 0, 120) : null;
    if ($ext !== null && ($id = q_val('SELECT id FROM clients WHERE user_id = ? AND ext_key = ?', [$uid, $ext]))) return (int)$id;
    $phone = phone_in((string)($d['phone'] ?? '')); $now = time();
    $day = is_day((string)($d['event_date'] ?? '')) ? $d['event_date'] : '';
    $note = mb_substr(trim((string)($d['note'] ?? '')), 0, 1500); $src = mb_substr((string)($d['source'] ?? ''), 0, 40);
    if (strlen(phone10($phone)) === 10 && ($old = q_one("SELECT * FROM clients WHERE user_id = ? AND substr(replace(phone, '+', ''), -10) = ? AND stage != 'lost' AND created_at > ? ORDER BY id DESC LIMIT 1", [$uid, phone10($phone), $now - 180 * 86400]))) {
        q_run("UPDATE clients SET seen = ?, updated_at = ?, event = CASE WHEN event = '' THEN ? ELSE event END, event_date = CASE WHEN event_date = '' THEN ? ELSE event_date END WHERE id = ?", [$auto ? 0 : (int)$old['seen'], $now, mb_substr((string)($d['event'] ?? ''), 0, 60), $day, $old['id']]);
        client_log((int)$old['id'], 'Asked again' . ($src !== '' ? " ($src)" : '') . ($note !== '' ? ": $note" : ''));
        return (int)$old['id'];
    }
    q_run('INSERT INTO clients (user_id, name, phone, event, event_date, place, source, budget, note, seen, auto, ext_key, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$uid, mb_substr(trim((string)($d['name'] ?? '')), 0, 80) ?: ($phone ?: 'New lead'), $phone, mb_substr((string)($d['event'] ?? ''), 0, 60), $day, mb_substr((string)($d['place'] ?? ''), 0, 160), $src, max(0, (int)($d['budget'] ?? 0)), $note, $auto ? 0 : 1, $auto ? 1 : 0, $ext, $now, $now]);
    return (int)db()->lastInsertId();
}

function route_leads(): void {
    $u = work_user();
    $rows = q_all(CLIENT_SQL . " AND (c.stage != 'booked' OR c.booked_at > ?) ORDER BY c.updated_at DESC, c.id DESC LIMIT 3000", [$u['id'], time() - 400 * 86400]);
    q_run('UPDATE clients SET seen = 1 WHERE user_id = ? AND seen = 0', [$u['id']]);
    q_run('UPDATE enquiries SET seen = 1 WHERE user_id = ? AND seen = 0', [$u['id']]);
    out(['clients' => array_map('client_out', $rows), 'today' => date('Y-m-d')] + lists_out((int)$u['id']));
}

function route_client(): void {
    $u = work_user(); $c = own_client($u, int_in('id')); $id = (int)$c['id'];
    q_run('UPDATE clients SET seen = 1 WHERE id = ?', [$id]);
    $g = (int)$c['gallery_id'] ? q_one("SELECT g.id, g.title, g.submitted_at, g.share_token, (SELECT COUNT(*) FROM media m WHERE m.gallery_id = g.id AND m.film_id = 0) AS files, (SELECT COUNT(*) FROM selections s WHERE s.gallery_id = g.id) AS sel, (SELECT COUNT(*) FROM films f WHERE f.gallery_id = g.id) AS films FROM galleries g WHERE g.id = ? AND g.user_id = ?", [$c['gallery_id'], $u['id']]) : null;
    if ($g) { $g = ints($g, ['id', 'submitted_at', 'files', 'sel', 'films']); $g['url'] = studio_base((int)$u['id']) . '/' . page_link('share') . '?t=' . rawurlencode($g['share_token']); unset($g['share_token']); }
    $b = q_one('SELECT * FROM bills WHERE client_id = ? AND user_id = ? AND cancelled = 0 ORDER BY id DESC LIMIT 1', [$id, $u['id']]);
    out(['client' => client_out($c), 'today' => date('Y-m-d'), 'shoots' => shoot_rows((int)$u['id'], '', '', $id),
        'receipts' => array_map(fn($r) => ints(['id' => $r['id'], 'amount' => $r['amount'], 'day' => $r['day'], 'mode' => $r['mode'], 'note' => $r['note']], ['id', 'amount']), q_all('SELECT * FROM receipts WHERE client_id = ? ORDER BY day, id', [$id])),
        'deliveries' => array_map(fn($d) => ints(['id' => $d['id'], 'kind' => $d['kind'], 'due' => $d['due'], 'state' => $d['state'], 'done_day' => $d['done_day'], 'member_id' => $d['member_id'], 'member' => $d['member']], ['id', 'member_id']), q_all('SELECT d.*, t.name AS member FROM deliveries d LEFT JOIN team t ON t.id = d.member_id WHERE d.client_id = ? ORDER BY d.id', [$id])),
        'log' => array_map(fn($l) => ['at' => (int)$l['at'], 'text' => $l['text']], q_all('SELECT at, text FROM client_log WHERE client_id = ? ORDER BY id DESC LIMIT 200', [$id])),
        'gallery' => $g, 'galleries' => array_map(fn($x) => ints($x, ['id']), q_all('SELECT id, title FROM galleries WHERE user_id = ? ORDER BY id DESC LIMIT 500', [$u['id']])),
        'bill' => $b ? ['no' => bill_no($b), 'day' => $b['day'], 'total' => (int)$b['total'], 'gst' => (int)$b['gst'] === 1, 'url' => bill_url($b)] : null] + lists_out((int)$u['id']));
}

/** New lead, new booking, or changed details. */
function route_client_save(): void {
    $u = work_user(true); $uid = (int)$u['id']; $id = int_in('id');
    $name = str_in('name', 80); if ($name === '') fail('Please write the client’s name.');
    $raw = str_in('phone', 25); $phone = phone_in($raw); if ($raw !== '' && $phone === '') fail('Please check the mobile number.');
    $day = day_in('event_date'); $book = int_in('book') === 1; $total = money_in('total'); $adv = money_in('advance'); $now = time();
    if ($book && $total <= 0) fail('Please write the total price of the booking.');
    if ($adv > 0 && !$book) fail('Payments are added after the booking.');
    $pdo = db(); $pdo->beginTransaction();
    if ($id) {
        $c = own_client($u, $id);
        if (q_val('SELECT 1 FROM bills WHERE client_id = ? AND cancelled = 0', [$id])) $total = (int)$c['total'];   // the bill decides
        elseif ($c['stage'] === 'booked' && $total <= 0) { $pdo->rollBack(); fail('Please write the total price of the booking.'); }
    } else {
        q_run('INSERT INTO clients (user_id, name, created_at, updated_at) VALUES (?, ?, ?, ?)', [$uid, $name, $now, $now]); $id = (int)$pdo->lastInsertId();
    }
    q_run('UPDATE clients SET name = ?, phone = ?, event = ?, event_date = ?, place = ?, source = ?, budget = ?, total = ?, note = ?, follow_at = ?, updated_at = ? WHERE id = ?',
        [$name, $phone, str_in('event', 60), $day, str_in('place', 160), str_in('source', 40), money_in('budget'), $total, str_in('note', 1500), day_in('follow_at'), $now, $id]);
    if ($book) book_client($u, own_client($u, $id), $adv, str_in('mode', 30));
    $pdo->commit();
    out(['id' => $id, 'message' => $book ? 'Booking saved.' : 'Saved.']);
}

function book_client(array $u, array $c, int $advance, string $mode): void {
    $id = (int)$c['id'];
    if ($c['stage'] !== 'booked') { q_run("UPDATE clients SET stage = 'booked', booked_at = ?, follow_at = '', lost_why = '' WHERE id = ?", [time(), $id]); client_log($id, 'Booked for ' . rupees((int)$c['total'])); }
    if ($c['event_date'] !== '' && !q_val('SELECT 1 FROM shoots WHERE client_id = ?', [$id])) q_run('INSERT INTO shoots (user_id, client_id, name, day, place) VALUES (?, ?, ?, ?, ?)', [$u['id'], $id, $c['event'] ?: 'Wedding', $c['event_date'], $c['place']]);
    if (!q_val('SELECT 1 FROM deliveries WHERE client_id = ?', [$id])) foreach (WORK_START as $k) q_run('INSERT INTO deliveries (user_id, client_id, kind) VALUES (?, ?, ?)', [$u['id'], $id, $k]);
    if ($advance > 0) { q_run('INSERT INTO receipts (user_id, client_id, amount, day, mode, note) VALUES (?, ?, ?, ?, ?, ?)', [$u['id'], $id, $advance, date('Y-m-d'), $mode, 'Advance']); client_log($id, 'Advance ' . rupees($advance) . ($mode !== '' ? " by $mode" : '')); }
}

function route_client_stage(): void {
    $u = work_user(true); $c = own_client($u, int_in('id')); $s = pick_in('stage', ['new', 'talk', 'quote', 'lost'], ''); if ($s === '') fail('Please choose a step.');
    q_run("UPDATE clients SET stage = ?, lost_why = ?, follow_at = CASE WHEN ? = 'lost' THEN '' ELSE follow_at END, updated_at = ? WHERE id = ?", [$s, $s === 'lost' ? str_in('why', 120) : '', $s, time(), $c['id']]);
    client_log((int)$c['id'], ['new' => 'Moved to New', 'talk' => 'Talking', 'quote' => 'Quote sent', 'lost' => ($c['stage'] === 'booked' ? 'Booking cancelled' : 'Not booking') . (str_in('why', 120) !== '' ? ': ' . str_in('why', 120) : '')][$s]);
    out(['message' => 'Saved.']);
}

/** After a call, a message or a quote: what happened and when to call again. */
function route_client_call(): void {
    $u = work_user(true); $c = own_client($u, int_in('id')); $id = (int)$c['id'];
    $r = pick_in('result', ['interested', 'quote', 'nopick', 'lost', 'note'], 'note'); $note = str_in('note', 500); $follow = day_in('follow_at');
    if ($r === 'note' && $note === '' && $follow === '') fail('Please write a note or choose a day.');
    $stage = $c['stage'];
    if ($stage !== 'booked') $stage = ['interested' => $stage === 'quote' ? 'quote' : 'talk', 'quote' => 'quote', 'lost' => 'lost'][$r] ?? $stage;
    $total = $r === 'quote' && $c['stage'] !== 'booked' && money_in('total') ? money_in('total') : (int)$c['total'];
    q_run('UPDATE clients SET stage = ?, total = ?, follow_at = ?, lost_why = ?, updated_at = ? WHERE id = ?', [$stage, $total, $stage === 'lost' ? '' : $follow, $stage === 'lost' ? $note : '', time(), $id]);
    client_log($id, trim(['interested' => 'Called: interested', 'quote' => 'Quote sent' . ($total ? ': ' . rupees($total) : ''), 'nopick' => 'Called: did not pick up', 'lost' => 'Not booking', 'note' => 'Note'][$r] . ($note !== '' ? ". $note" : '') . ($follow !== '' && $stage !== 'lost' ? '. Next call ' . date('d M', strtotime($follow)) : '')));
    out(['message' => 'Saved.']);
}

function route_client_delete(): void {
    $u = work_user(true); $c = own_client($u, int_in('id'));
    if (q_val('SELECT 1 FROM bills WHERE client_id = ? AND cancelled = 0', [$c['id']])) fail('This client has a bill. Cancel the bill first, then delete.');
    if ($c['enquiry_id']) q_run('DELETE FROM enquiries WHERE id = ? AND user_id = ?', [$c['enquiry_id'], $u['id']]);
    q_run('DELETE FROM clients WHERE id = ?', [$c['id']]);
    out(['message' => 'Deleted.']);
}

function route_client_gallery(): void {
    $u = work_user(true); $c = own_client($u, int_in('id')); $g = int_in('gallery'); if ($g) own_gallery($u, $g);
    q_run('UPDATE clients SET gallery_id = ? WHERE id = ?', [$g, $c['id']]); out(['message' => $g ? 'Gallery joined.' : 'Gallery removed from this booking.']);
}

/** Leads from an Excel/CSV file, read by the browser. */
function route_leads_import(): void {
    $u = work_user(true); $rows = input()['rows'] ?? null; if (!is_array($rows) || !$rows) fail('No names were found in this file.'); if (count($rows) > 2000) fail('Please import up to 2,000 leads at one time.');
    $n = 0; $same = 0; $pdo = db(); $pdo->beginTransaction();
    foreach ($rows as $r) {
        if (!is_array($r)) continue; $r = array_map(fn($v) => is_scalar($v) ? trim((string)$v) : '', $r); if (($r['name'] ?? '') === '' && ($r['phone'] ?? '') === '') continue;
        $p = phone10($r['phone'] ?? ''); if (strlen($p) === 10 && q_val("SELECT 1 FROM clients WHERE user_id = ? AND substr(replace(phone, '+', ''), -10) = ?", [$u['id'], $p])) { $same++; continue; }
        lead_new((int)$u['id'], ['name' => $r['name'] ?? '', 'phone' => $r['phone'] ?? '', 'event' => $r['event'] ?? '', 'event_date' => any_day($r['date'] ?? ''), 'place' => $r['place'] ?? '', 'source' => ($r['source'] ?? '') ?: 'Other', 'note' => $r['note'] ?? '', 'budget' => (int)preg_replace('/\D/', '', $r['budget'] ?? '')], false); $n++;
    }
    $pdo->commit(); out(['message' => "$n leads added." . ($same ? " $same were already here." : '')]);
}
/** 2027-02-14, 14/02/2027, 14-2-27, 14 Feb 2027 */
function any_day(string $s): string {
    $s = trim($s); if (preg_match('/^\d{4}-\d\d-\d\d/', $s)) return substr($s, 0, 10);
    if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})$#', $s, $m)) return sprintf('%04d-%02d-%02d', strlen($m[3]) === 2 ? 2000 + (int)$m[3] : (int)$m[3], $m[2], $m[1]);
    $t = preg_match('/[a-z]{3}/i', $s) ? strtotime($s) : false; return $t ? date('Y-m-d', $t) : '';
}

// ----------------------------------------------------------------- shoots and team
function route_shoots(): void {
    $u = work_user(); $m = str_in('month', 7); if (!preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m)) $m = date('Y-m');
    out(['month' => $m, 'today' => date('Y-m-d'), 'shoots' => shoot_rows((int)$u['id'], "$m-01", "$m-31"), 'bookings' => array_map(fn($c) => ints($c, ['id']), q_all("SELECT id, name FROM clients WHERE user_id = ? AND stage = 'booked' ORDER BY id DESC LIMIT 500", [$u['id']]))] + lists_out((int)$u['id']));
}

function route_shoot_save(): void {
    $u = work_user(true); $uid = (int)$u['id']; $id = int_in('id'); $old = $id ? own_row('shoots', $u, $id) : null; $c = own_client($u, $old ? (int)$old['client_id'] : int_in('client_id'));
    $name = str_in('name', 60) ?: 'Shoot'; $day = day_in('day', true); $time = str_in('time', 5); if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) fail('Please choose a correct time.');
    $ids = array_values(array_unique(array_map('intval', is_array(input()['team'] ?? null) ? input()['team'] : [])));
    $ok = $ids ? q_all('SELECT id, name FROM team WHERE user_id = ? AND id IN (' . implode(',', $ids) . ')', [$uid]) : [];
    if ($ok && !int_in('sure')) {   // the same person is somewhere else that day
        $busy = q_all('SELECT t.name, s.name AS shoot, c.name AS client FROM shoot_team st JOIN shoots s ON s.id = st.shoot_id JOIN clients c ON c.id = s.client_id JOIN team t ON t.id = st.member_id WHERE s.user_id = ? AND s.day = ? AND s.id != ? AND s.client_id != ? AND c.stage = \'booked\' AND st.member_id IN (' . implode(',', array_column($ok, 'id')) . ')', [$uid, $day, $id, $c['id']]);
        if ($busy) fail(implode(', ', array_map(fn($b) => "{$b['name']} is already at {$b['shoot']} of {$b['client']}", $busy)) . ' on this day.', 409, 'BUSY');
    }
    $pdo = db(); $pdo->beginTransaction(); $v = [$name, $day, $time, str_in('place', 200), str_in('note', 500)];
    if ($id) q_run('UPDATE shoots SET name = ?, day = ?, time = ?, place = ?, note = ? WHERE id = ?', [...$v, $id]);
    else { q_run('INSERT INTO shoots (name, day, time, place, note, user_id, client_id) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$v, $uid, $c['id']]); $id = (int)$pdo->lastInsertId(); }
    $keep = array_column($ok, 'id'); q_run('DELETE FROM shoot_team WHERE shoot_id = ?' . ($keep ? ' AND member_id NOT IN (' . implode(',', $keep) . ')' : ''), [$id]);
    foreach ($keep as $m) q_run('INSERT OR IGNORE INTO shoot_team (shoot_id, member_id) VALUES (?, ?)', [$id, $m]);
    if ($old && $old['day'] !== $day) q_run("UPDATE shoot_team SET state = '', at = 0 WHERE shoot_id = ?", [$id]);
    $pdo->commit(); out(['id' => $id, 'message' => 'Shoot saved.']);
}
function route_shoot_delete(): void { $u = work_user(true); q_run('DELETE FROM shoots WHERE id = ?', [own_row('shoots', $u, int_in('id'))['id']]); out(['message' => 'Shoot deleted.']); }

function route_team(): void { $u = work_user(); out(['today' => date('Y-m-d'), 'shoots' => shoot_rows((int)$u['id'], date('Y-m-d'), date('Y-m-d', time() + 30 * 86400))] + lists_out((int)$u['id'])); }

function route_team_save(): void {
    $u = work_user(true); $id = int_in('id'); $old = $id ? own_row('team', $u, $id) : null; $name = str_in('name', 60); if ($name === '') fail('Please write the name.');
    $phone = phone_in(str_in('phone', 25)); if (str_in('phone', 25) !== '' && $phone === '') fail('Please check the mobile number.');
    if ($old && (int)$old['login_id'] && strlen(phone10($phone)) !== 10) fail('This person logs in with the mobile number, so it is needed.');
    if (!$old && (int)q_val('SELECT COUNT(*) FROM team WHERE user_id = ? AND gone = 0', [$u['id']]) >= 100) fail('You can add up to 100 people.');
    if ($old) { q_run('UPDATE team SET name = ?, phone = ?, work = ? WHERE id = ?', [$name, $phone, str_in('work', 60), $id]); if ((int)$old['login_id']) q_run("UPDATE users SET name = ?, phone = ? WHERE id = ? AND role = 'team'", [$name, $phone, $old['login_id']]); }
    else { q_run('INSERT INTO team (user_id, name, phone, work, created_at) VALUES (?, ?, ?, ?, ?)', [$u['id'], $name, $phone, str_in('work', 60), time()]); $id = (int)db()->lastInsertId(); }
    out(['id' => $id, 'message' => 'Saved.']);
}
/** Makes a login, or a new password for it. The password is shown once and kept only scrambled. */
function route_team_login(): void {
    $u = work_user(true); $t = own_row('team', $u, int_in('id')); if ((int)$t['gone']) fail('This person was removed.');
    if (strlen(phone10($t['phone'])) !== 10) fail('First add the 10-digit mobile number. It is the login.');
    $abc = 'abcdefghjkmnpqrstuvwxyz23456789'; $pass = ''; for ($i = 0; $i < 8; $i++) $pass .= $abc[random_int(0, strlen($abc) - 1)];
    $hash = password_hash($pass, PASSWORD_DEFAULT);
    if ((int)$t['login_id']) q_run("UPDATE users SET pass_hash = ? WHERE id = ? AND role = 'team'", [$hash, $t['login_id']]);
    else { q_run("INSERT INTO users (email, name, phone, pass_hash, role, created_at) VALUES (?, ?, ?, ?, 'team', ?) ON CONFLICT (email) DO UPDATE SET pass_hash = excluded.pass_hash", ['team-' . $t['id'] . '@team.invalid', $t['name'], $t['phone'], $hash, time()]); q_run('UPDATE team SET login_id = (SELECT id FROM users WHERE email = ?) WHERE id = ?', ['team-' . $t['id'] . '@team.invalid', $t['id']]); }
    out(['login' => phone10($t['phone']), 'password' => $pass, 'phone' => $t['phone'], 'url' => base_url() . '/' . page_link('app')]);
}
function route_team_logoff(): void { $u = work_user(); $t = own_row('team', $u, int_in('id')); q_run("DELETE FROM users WHERE id = ? AND role = 'team'", [$t['login_id']]); q_run('UPDATE team SET login_id = 0 WHERE id = ?', [$t['id']]); out(['message' => 'Login closed.']); }
function route_team_delete(): void {
    $u = work_user(); $t = own_row('team', $u, int_in('id')); q_run("DELETE FROM users WHERE id = ? AND role = 'team'", [$t['login_id']]);
    q_run('UPDATE team SET gone = 1, login_id = 0, phone = \'\' WHERE id = ?', [$t['id']]); q_run('DELETE FROM shoot_team WHERE member_id = ? AND shoot_id IN (SELECT id FROM shoots WHERE day >= ?)', [$t['id'], date('Y-m-d')]); q_run("UPDATE deliveries SET member_id = 0 WHERE member_id = ? AND state != 'done'", [$t['id']]);
    out(['message' => 'Removed from the team.']);
}

// ----------------------------------------------------------------- what a team member sees: no money, no leads, no client number
function crew_user(): array {
    $u = current_user(); if (!$u) fail('Please log in.', 401, 'LOGIN'); if ($u['role'] !== 'team') fail('Only for team logins.', 403);
    $t = q_one('SELECT * FROM team WHERE login_id = ? AND gone = 0', [$u['id']]); if (!$t) fail('This login is closed. Please ask your studio.', 403);
    if (!owner_service_on((int)$t['user_id'])) fail('Your studio’s account is paused. Please ask your studio.', 403, 'PAUSED');
    return $t;
}
function route_crew(): void {
    $t = crew_user(); $o = q_one('SELECT name, studio_name, studio_phone, phone FROM users WHERE id = ?', [$t['user_id']]); $me = (int)$t['id'];
    $rows = shoot_rows((int)$t['user_id'], date('Y-m-d', time() - 86400), date('Y-m-d', time() + 60 * 86400));
    out(['me' => ['id' => $me, 'name' => $t['name'], 'work' => $t['work']], 'today' => date('Y-m-d'), 'studio' => ['name' => $o['studio_name'] ?: $o['name'], 'phone' => $o['studio_phone'] ?: $o['phone']],
        'shoots' => array_map(function ($s) use ($me) { $mine = in_array($me, array_column($s['team'], 'id'), true); unset($s['client_id']); if (!$mine) $s['note'] = ''; return ['mine' => $mine] + $s; }, $rows),
        'work' => array_map(fn($d) => ints($d, ['id']), q_all("SELECT d.id, d.kind, d.due, d.state, c.name AS client FROM deliveries d JOIN clients c ON c.id = d.client_id WHERE d.member_id = ? AND d.user_id = ? AND d.state != 'done' AND c.stage = 'booked' ORDER BY d.due = '', d.due", [$me, $t['user_id']]))]);
}
function route_crew_state(): void {
    $t = crew_user();
    if (int_in('work')) { if (!q_run("UPDATE deliveries SET state = ? WHERE id = ? AND member_id = ? AND user_id = ? AND state != 'done'", [pick_in('state', ['todo', 'work', 'ready'], 'work'), int_in('work'), $t['id'], $t['user_id']])) fail('Not found.', 404); out(['message' => 'Saved.']); }
    $s = pick_in('state', ['', 'reached', 'done'], '');
    if (!q_run('UPDATE shoot_team SET state = ?, at = ? WHERE shoot_id = ? AND member_id = ?', [$s, $s === '' ? 0 : time(), int_in('shoot'), $t['id']])) fail('You are not on this shoot.', 404);
    out(['message' => 'Saved. Your studio can see it.']);
}

// ----------------------------------------------------------------- payments, deliveries
function route_receipt_save(): void {
    $u = work_user(true); $c = own_client($u, int_in('client_id')); if ($c['stage'] !== 'booked') fail('Mark this lead as booked first.'); $a = money_in('amount'); if ($a <= 0) fail('Please write the amount.');
    $day = day_in('day') ?: date('Y-m-d'); if ($day > date('Y-m-d')) fail('This date is still to come. Please choose the day the money came.');
    if ((int)$c['received'] + $a > (int)$c['total'] && !int_in('sure')) fail('This is more than what is left (' . rupees(max(0, (int)$c['total'] - (int)$c['received'])) . ').', 409, 'MORE');
    q_run('INSERT INTO receipts (user_id, client_id, amount, day, mode, note) VALUES (?, ?, ?, ?, ?, ?)', [$u['id'], $c['id'], $a, $day, str_in('mode', 30), str_in('note', 200)]);
    client_log((int)$c['id'], 'Received ' . rupees($a) . (str_in('mode', 30) !== '' ? ' by ' . str_in('mode', 30) : '')); out(['message' => rupees($a) . ' added.', 'left' => max(0, (int)$c['total'] - (int)$c['received'] - $a)]);
}
function route_receipt_delete(): void { $u = work_user(true); $r = own_row('receipts', $u, int_in('id')); q_run('DELETE FROM receipts WHERE id = ?', [$r['id']]); client_log((int)$r['client_id'], 'Payment removed: ' . rupees((int)$r['amount'])); out(['message' => 'Payment removed.']); }

function route_delivery_save(): void {
    $u = work_user(true); $id = int_in('id'); $d = $id ? own_row('deliveries', $u, $id) : null; $c = own_client($u, $d ? (int)$d['client_id'] : int_in('client_id'));
    $kind = str_in('kind', 60) ?: ($d['kind'] ?? ''); if ($kind === '') fail('Please choose what will be delivered.'); $in = input();
    $state = pick_in('state', ['todo', 'work', 'ready', 'done'], $d['state'] ?? 'todo'); $due = array_key_exists('due', $in) ? day_in('due') : ($d['due'] ?? ''); $m = array_key_exists('member_id', $in) ? int_in('member_id') : (int)($d['member_id'] ?? 0); if ($m) own_row('team', $u, $m);
    $done = $state === 'done' ? (($d['done_day'] ?? '') ?: date('Y-m-d')) : '';
    if ($d) q_run('UPDATE deliveries SET kind = ?, due = ?, state = ?, member_id = ?, done_day = ? WHERE id = ?', [$kind, $due, $state, $m, $done, $id]);
    else q_run('INSERT INTO deliveries (user_id, client_id, kind, due, state, member_id, done_day) VALUES (?, ?, ?, ?, ?, ?, ?)', [$u['id'], $c['id'], $kind, $due, $state, $m, $done]);
    if ($state === 'done' && ($d['state'] ?? '') !== 'done') client_log((int)$c['id'], "$kind delivered"); out(['message' => $state === 'done' ? "$kind delivered." : 'Saved.']);
}
function route_delivery_delete(): void { $u = work_user(true); q_run('DELETE FROM deliveries WHERE id = ?', [own_row('deliveries', $u, int_in('id'))['id']]); out(['message' => 'Removed.']); }

function fy_of(string $day): int { return (int)substr($day, 0, 4) - ((int)substr($day, 5, 2) < 4 ? 1 : 0); }
function route_money(): void {
    $u = work_user(); $uid = (int)$u['id']; $y = int_in('year'); if ($y < 2015 || $y > 2100) $y = fy_of(date('Y-m-d')); $from = "$y-04-01"; $to = ($y + 1) . '-03-31';
    $months = []; for ($i = 0; $i < 12; $i++) $months[date('Y-m', mktime(12, 0, 0, 4 + $i, 1, $y))] = ['bookings' => 0, 'shoots' => 0, 'booked' => 0, 'received' => 0, 'due' => 0];
    foreach (q_all("SELECT substr(s.day, 1, 7) AS m, COUNT(*) AS n FROM shoots s JOIN clients c ON c.id = s.client_id WHERE s.user_id = ? AND s.day BETWEEN ? AND ? AND c.stage = 'booked' GROUP BY m", [$uid, $from, $to]) as $r) $months[$r['m']]['shoots'] = (int)$r['n'];
    foreach (q_all('SELECT substr(day, 1, 7) AS m, SUM(amount) AS n FROM receipts WHERE user_id = ? AND day BETWEEN ? AND ? GROUP BY m', [$uid, $from, $to]) as $r) $months[$r['m']]['received'] = (int)$r['n'];
    $list = []; $none = 0;
    foreach (array_map('client_out', q_all(CLIENT_SQL . " AND c.stage = 'booked' ORDER BY COALESCE((SELECT MIN(day) FROM shoots s WHERE s.client_id = c.id), c.event_date), c.id", [$uid])) as $c) {
        $d = $c['first_shoot'] ?: $c['event_date']; $c['when'] = $d; if ($c['due'] > 0) $list[] = $c; if ($d === '') { $none++; continue; }
        $k = substr($d, 0, 7); if (!isset($months[$k])) continue; $months[$k]['bookings']++; $months[$k]['booked'] += $c['total']; $months[$k]['due'] += $c['due'];
    }
    out(['year' => $y, 'this_month' => date('Y-m'), 'today' => date('Y-m-d'), 'months' => array_map(fn($k, $v) => ['m' => $k] + $v, array_keys($months), $months), 'due' => $list, 'no_date' => $none,
        'receipts' => array_map(fn($r) => ints($r, ['id', 'client_id', 'amount']), q_all('SELECT r.id, r.client_id, r.amount, r.day, r.mode, r.note, c.name AS client FROM receipts r JOIN clients c ON c.id = r.client_id WHERE r.user_id = ? AND r.day BETWEEN ? AND ? ORDER BY r.day DESC, r.id DESC LIMIT 60', [$uid, $from, $to])),
        'bills' => array_map(fn($b) => ['no' => bill_no($b), 'day' => $b['day'], 'client' => $b['to_name'], 'client_id' => (int)$b['client_id'], 'total' => (int)$b['total'], 'gst' => (int)$b['gst'] === 1, 'cancelled' => (int)$b['cancelled'] === 1, 'url' => bill_url($b)], q_all('SELECT * FROM bills WHERE user_id = ? AND day BETWEEN ? AND ? ORDER BY day DESC, id DESC LIMIT 500', [$uid, $from, $to]))] + lists_out($uid));
}
/** Excel files: leads, payments or bills. */
function route_work_csv(): void {
    $u = work_user(); $uid = (int)$u['id']; $what = pick_in('what', ['leads', 'payments', 'bills'], 'leads'); session_write_close();
    if ($what === 'leads') { $head = ['Name', 'Mobile', 'Function', 'Date', 'Place', 'Source', 'Step', 'Budget', 'Price', 'Received', 'Next call', 'Note', 'Added']; $rows = array_map(fn($c) => [$c['name'], $c['phone'], $c['event'], $c['event_date'], $c['place'], $c['source'], ['new' => 'New', 'talk' => 'Talking', 'quote' => 'Quote sent', 'booked' => 'Booked', 'lost' => 'Not booking'][$c['stage']], $c['budget'], $c['total'], $c['received'], $c['follow_at'], $c['note'], date('Y-m-d', (int)$c['created_at'])], q_all(CLIENT_SQL . ' ORDER BY c.id', [$uid])); }
    elseif ($what === 'payments') { $head = ['Date', 'Client', 'Amount', 'How', 'Note']; $rows = array_map('array_values', q_all('SELECT r.day, c.name, r.amount, r.mode, r.note FROM receipts r JOIN clients c ON c.id = r.client_id WHERE r.user_id = ? ORDER BY r.day, r.id', [$uid])); }
    else { $head = ['Bill no.', 'Date', 'Client', 'Client GSTIN', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total', 'Status']; $rows = array_map(function ($b) { $s = bill_sum($b); return [bill_no($b), $b['day'], $b['to_name'], $b['to_gstin'], $s['taxable'], $s['cgst'], $s['sgst'], $s['igst'], $s['total'], (int)$b['cancelled'] ? 'Cancelled' : '']; }, q_all('SELECT * FROM bills WHERE user_id = ? ORDER BY day, id', [$uid])); }
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $what . '-' . date('Y-m-d') . '.csv"'); header('Cache-Control: no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    foreach ([$head, ...$rows] as $r) fputcsv($o, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $r), ',', '"', '');   // a cell can never run as a formula
    exit;
}

// ----------------------------------------------------------------- bills
function biz_of(int $uid): array {
    $b = q_one('SELECT * FROM biz WHERE user_id = ?', [$uid]); if ($b) return $b;
    q_run('INSERT OR IGNORE INTO biz (user_id, lead_key, form_key) VALUES (?, ?, ?)', [$uid, random_token(18), random_token(9)]); return q_one('SELECT * FROM biz WHERE user_id = ?', [$uid]);
}
function bill_no(array $b): string { return $b['fy'] . '/' . str_pad((string)$b['seq'], 3, '0', STR_PAD_LEFT); }
function bill_url(array $b): string { return studio_base((int)$b['user_id']) . '/bill.php?t=' . rawurlencode($b['token']); }
/** GSTIN with its check letter. */
function gstin_ok(string $g): bool {
    if (!preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $g) || !isset(GST_STATES[substr($g, 0, 2)])) return false;
    $abc = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'; $s = 0; for ($i = 0; $i < 14; $i++) { $p = strpos($abc, $g[$i]) * ($i % 2 ? 2 : 1); $s += intdiv($p, 36) + $p % 36; }
    return $abc[(36 - $s % 36) % 36] === $g[14];
}
/** All amounts of a bill. The tax is split in CGST and SGST, or IGST when the client is in another state. */
function bill_sum(array $b): array {
    $sub = 0; foreach (json_decode((string)$b['items'], true) ?: [] as $i) $sub += (int)$i['amount']; $net = max(0, $sub - (int)$b['discount']); $z = ['cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0];
    if (!(int)$b['gst'] || !(int)$b['rate']) return ['sub' => $sub, 'taxable' => $net, 'round' => 0.0, 'total' => $net] + $z;
    $r = (int)$b['rate']; $taxable = (int)$b['incl'] ? round($net * 100 / (100 + $r), 2) : (float)$net; $home = (string)((json_decode((string)$b['biz'], true) ?: [])['state'] ?? '');
    if ((string)$b['to_state'] !== '' && $home !== '' && $b['to_state'] !== $home) $z['igst'] = round($taxable * $r / 100, 2); else $z['cgst'] = $z['sgst'] = round($taxable * $r / 200, 2);
    $exact = $taxable + $z['cgst'] + $z['sgst'] + $z['igst']; $total = (int)$b['incl'] ? $net : (int)round($exact);
    return ['sub' => $sub, 'taxable' => $taxable, 'round' => round($total - $exact, 2), 'total' => $total] + $z;
}
function route_bill(): void {
    $u = work_user(); $c = own_client($u, int_in('id')); $z = biz_of((int)$u['id']); $b = q_one('SELECT * FROM bills WHERE client_id = ? AND user_id = ? AND cancelled = 0 ORDER BY id DESC LIMIT 1', [$c['id'], $u['id']]);
    out(['client' => client_out($c), 'today' => date('Y-m-d'), 'states' => GST_STATES, 'biz' => biz_out($z), 'studio' => $u['studio_name'] ?: $u['name'],
        'bill' => $b ? ['id' => (int)$b['id'], 'no' => bill_no($b), 'day' => $b['day'], 'gst' => (int)$b['gst'], 'rate' => (int)$b['rate'], 'incl' => (int)$b['incl'], 'items' => json_decode($b['items'], true), 'discount' => (int)$b['discount'], 'to_name' => $b['to_name'], 'to_address' => $b['to_address'], 'to_gstin' => $b['to_gstin'], 'to_state' => $b['to_state'], 'note' => $b['note'], 'url' => bill_url($b)] : null,
        'suggest' => array_map(fn($s) => $s['name'], shoot_rows((int)$u['id'], '', '', (int)$c['id']))]);
}
function route_bill_save(): void {
    $u = work_user(true); $uid = (int)$u['id']; $c = own_client($u, int_in('id')); if ($c['stage'] !== 'booked') fail('Mark this lead as booked first.'); $z = biz_of($uid);
    $items = []; foreach (is_array(input()['items'] ?? null) ? array_slice(input()['items'], 0, 40) : [] as $i) { if (!is_array($i)) continue; $t = mb_substr(trim((string)(is_scalar($i['text'] ?? '') ? $i['text'] ?? '' : '')), 0, 160); $a = (int)round((float)preg_replace('/[^\d.]/', '', (string)(is_scalar($i['amount'] ?? '') ? $i['amount'] ?? '' : ''))); if ($t === '' && !$a) continue; if ($t === '') fail('Please write what the amount is for.'); if ($a > 999999999) fail('This amount is too big.'); $items[] = ['text' => $t, 'amount' => $a]; }
    if (!$items) fail('Add at least one line to the bill.'); $day = day_in('day') ?: date('Y-m-d'); $gst = int_in('gst') === 1; $gstin = strtoupper(preg_replace('/\s/', '', str_in('to_gstin', 20)));
    if ($gst && $z['gstin'] === '') fail('Add your GST number in Bill details first, or make a bill without GST.', 400, 'BIZ'); if ($gst && $gstin !== '' && !gstin_ok($gstin)) fail('The client’s GST number is not correct. Please check it.');
    $b = ['user_id' => $uid, 'gst' => $gst ? 1 : 0, 'rate' => $gst ? (in_array(int_in('rate'), [5, 12, 18, 28], true) ? int_in('rate') : 18) : 0, 'incl' => $gst && int_in('incl') ? 1 : 0, 'items' => json_encode($items, JSON_UNESCAPED_UNICODE), 'discount' => money_in('discount'), 'to_state' => $gst ? ($gstin !== '' ? substr($gstin, 0, 2) : (isset(GST_STATES[str_in('to_state', 2)]) ? str_in('to_state', 2) : $z['state'])) : '',
        'biz' => json_encode(['name' => $u['studio_name'] ?: $u['name'], 'phone' => $u['studio_phone'] ?: $u['phone'], 'email' => $u['email'], 'address' => $z['address'], 'gstin' => $gst ? $z['gstin'] : '', 'state' => $z['state'], 'sac' => $z['sac'], 'upi' => $z['upi'], 'bank' => $z['bank'], 'terms' => $z['terms']], JSON_UNESCAPED_UNICODE)];
    $total = bill_sum($b)['total']; if ($total <= 0) fail('The total of the bill is zero. Please check the amounts.'); $to = [str_in('to_name', 120) ?: $c['name'], str_in('to_address', 300), $gst ? $gstin : '', $b['to_state'], str_in('note', 500)];
    $pdo = db(); $pdo->exec('BEGIN IMMEDIATE');
    try {
        $old = q_one('SELECT * FROM bills WHERE client_id = ? AND user_id = ? AND cancelled = 0 ORDER BY id DESC LIMIT 1', [$c['id'], $uid]); $v = [$day, $b['gst'], $b['rate'], $b['incl'], $b['items'], $b['discount'], ...$to, $b['biz'], $total];
        if ($old) { if (fy_of($day) !== 2000 + (int)$old['fy']) { $pdo->exec('ROLLBACK'); fail('This bill number belongs to April 20' . substr($old['fy'], 0, 2) . ' to March 20' . substr($old['fy'], 3) . '. Please choose a date in that year.'); } q_run('UPDATE bills SET day = ?, gst = ?, rate = ?, incl = ?, items = ?, discount = ?, to_name = ?, to_address = ?, to_gstin = ?, to_state = ?, note = ?, biz = ?, total = ? WHERE id = ?', [...$v, $old['id']]); $id = (int)$old['id']; }
        else {
            $y = fy_of($day); $fy = sprintf('%02d-%02d', $y % 100, ($y + 1) % 100); $seq = max((int)$z['bill_start'], 1 + (int)q_val('SELECT MAX(seq) FROM bills WHERE user_id = ? AND fy = ?', [$uid, $fy]));   // a number is never used twice
            q_run('INSERT INTO bills (day, gst, rate, incl, items, discount, to_name, to_address, to_gstin, to_state, note, biz, total, user_id, client_id, fy, seq, token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$v, $uid, $c['id'], $fy, $seq, random_token(18), time()]); $id = (int)$pdo->lastInsertId();
        }
        q_run('UPDATE clients SET total = ?, updated_at = ? WHERE id = ?', [$total, time(), $c['id']]); $pdo->exec('COMMIT');
    } catch (Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (Throwable $x) {} throw $e; }
    $n = q_one('SELECT * FROM bills WHERE id = ?', [$id]); if (!$old) client_log((int)$c['id'], 'Bill ' . bill_no($n) . ' made for ' . rupees($total)); out(['message' => 'Bill saved.', 'no' => bill_no($n), 'url' => bill_url($n), 'total' => $total]);
}
function route_bill_cancel(): void { $u = work_user(true); $c = own_client($u, int_in('id')); $b = q_one('SELECT * FROM bills WHERE client_id = ? AND user_id = ? AND cancelled = 0 ORDER BY id DESC LIMIT 1', [$c['id'], $u['id']]); if (!$b) fail('There is no bill.', 404); q_run('UPDATE bills SET cancelled = 1 WHERE id = ?', [$b['id']]); client_log((int)$c['id'], 'Bill ' . bill_no($b) . ' cancelled'); out(['message' => 'Bill cancelled. Its number is not used again.']); }

// ----------------------------------------------------------------- studio settings: bill details, lead sources, bunny.net
function biz_out(array $z): array { return ['address' => $z['address'], 'gstin' => $z['gstin'], 'state' => $z['state'], 'upi' => $z['upi'], 'bank' => $z['bank'], 'sac' => $z['sac'], 'terms' => $z['terms'], 'bill_start' => (int)$z['bill_start']]; }
function route_biz(): void {
    $u = work_user(); $z = biz_of((int)$u['id']);
    out(['biz' => biz_out($z), 'states' => GST_STATES, 'form_url' => studio_base((int)$u['id']) . '/book.php?s=' . $z['form_key'], 'lead_url' => base_url() . '/api.php?r=lead_in&key=' . $z['lead_key'], 'lead_key' => $z['lead_key'], 'bunny' => ['on' => $z['bunny_key'] !== '', 'lib' => $z['bunny_lib']],
        'counts' => array_map(fn($r) => ints($r, ['n', 'booked']), q_all("SELECT CASE WHEN source = '' THEN 'Other' ELSE source END AS source, COUNT(*) AS n, SUM(stage = 'booked') AS booked FROM clients WHERE user_id = ? AND created_at > ? GROUP BY 1 ORDER BY n DESC", [$u['id'], time() - 365 * 86400]))]);
}
function route_biz_save(): void {
    $u = work_user(true); biz_of((int)$u['id']); $g = strtoupper(preg_replace('/\s/', '', str_in('gstin', 20))); if ($g !== '' && !gstin_ok($g)) fail('This GST number is not correct. Please check all 15 letters and numbers.');
    $upi = str_in('upi', 80); if ($upi !== '' && !preg_match('/^[\w.\-]{2,64}@[A-Za-z][A-Za-z0-9]{1,30}$/', $upi)) fail('Please check the UPI ID, for example yourstudio@okaxis.'); $sac = str_in('sac', 8); if ($sac !== '' && !preg_match('/^\d{4,8}$/', $sac)) fail('The SAC code has only numbers.');
    q_run('UPDATE biz SET address = ?, gstin = ?, state = ?, upi = ?, bank = ?, sac = ?, terms = ?, bill_start = ? WHERE user_id = ?', [str_in('address', 300), $g, $g !== '' ? substr($g, 0, 2) : (isset(GST_STATES[str_in('state', 2)]) ? str_in('state', 2) : ''), $upi, str_in('bank', 300), $sac ?: '998383', str_in('terms', 500), max(1, min(99999, int_in('bill_start') ?: 1)), $u['id']]);
    out(['message' => 'Bill details saved.']);
}
function route_lead_key(): void { $u = work_user(true); biz_of((int)$u['id']); q_run('UPDATE biz SET lead_key = ? WHERE user_id = ?', [random_token(18), $u['id']]); out(['message' => 'New address made. The old one does not work any more.']); }

/** Leads sent by JustDial, Google Ads or any other website. The key in the address says for which studio. */
function route_lead_in(): void {
    $in = input(); $get = fn(string ...$k) => (function () use ($k, $in) { foreach ($k as $x) { $v = $in[$x] ?? $_GET[$x] ?? ''; if (is_scalar($v) && trim((string)$v) !== '') return trim((string)$v); } return ''; })();
    $key = (string)(is_scalar($_GET['key'] ?? null) ? $_GET['key'] : ''); if ($key === '') $key = $get('google_key', 'key'); $z = strlen($key) >= 20 ? q_one('SELECT user_id FROM biz WHERE lead_key = ?', [$key]) : null;
    header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
    if (!$z || !owner_service_on((int)$z['user_id'])) { http_response_code(403); exit('WRONG KEY'); } $uid = (int)$z['user_id'];
    if ((int)q_val('SELECT COUNT(*) FROM clients WHERE user_id = ? AND auto = 1 AND created_at > ?', [$uid, time() - 86400]) >= 500) { http_response_code(429); exit('TOO MANY'); }
    if (is_array($in['user_column_data'] ?? null)) {   // Google Ads lead form
        $f = []; foreach ($in['user_column_data'] as $c) if (is_array($c)) $f[strtoupper((string)($c['column_id'] ?? ''))] = is_scalar($c['string_value'] ?? '') ? (string)$c['string_value'] : '';
        $rest = array_diff_key($f, array_flip(['FULL_NAME', 'FIRST_NAME', 'LAST_NAME', 'PHONE_NUMBER', 'CITY'])); $d = ['name' => $f['FULL_NAME'] ?? trim(($f['FIRST_NAME'] ?? '') . ' ' . ($f['LAST_NAME'] ?? '')), 'phone' => $f['PHONE_NUMBER'] ?? '', 'place' => $f['CITY'] ?? '', 'source' => 'Google Ads', 'ext' => $get('lead_id') !== '' ? 'g:' . $get('lead_id') : '', 'note' => implode(', ', array_filter($rest))];
    } else {
        $jd = $get('leadid') !== ''; $d = ['name' => trim($get('prefix') . ' ' . $get('name', 'full_name', 'fullname', 'customer_name')), 'phone' => $get('mobile', 'phone', 'phone_number', 'contact'), 'event' => $get('event', 'function'), 'event_date' => any_day($get('event_date', 'wedding_date')), 'place' => implode(', ', array_filter([$get('area'), $get('city', 'place', 'location')])),
            'source' => $jd ? 'JustDial' : mb_substr($get('source') ?: 'Other', 0, 40), 'ext' => $jd ? 'jd:' . $get('leadid') : ($get('lead_id') !== '' ? 'x:' . $get('lead_id') : ''), 'note' => implode(', ', array_filter([$get('category'), $get('message', 'note', 'requirement'), $get('email')]))];
    }
    if ($d['name'] === '' && phone_in($d['phone']) === '') { http_response_code(400); exit('NAME OR PHONE MISSING'); }
    lead_new($uid, $d); exit('RECEIVED');
}
/** The enquiry form a studio puts on Instagram, Google or a visiting card (book.php). */
function route_book_send(): void {
    $z = q_one('SELECT user_id FROM biz WHERE form_key = ?', [str_in('s', 30)]); if (!$z || !owner_service_on((int)$z['user_id'])) fail('This form is closed. Please call the studio.', 404);
    save_enquiry((int)$z['user_id'], book_source(str_in('from', 20)));
}
function book_source(string $f): string { return ['google' => 'Google', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'whatsapp' => 'WhatsApp', 'justdial' => 'JustDial'][strtolower($f)] ?? 'Website'; }

// ----------------------------------------------------------------- films: what the couple watches on the link
const FILM_KINDS = ['Full wedding film', 'Highlight', 'Teaser', 'Reel', 'WhatsApp status', 'Pre-wedding', 'Other video'];
const FILM_MAX_BYTES = 2900000000;   // cloud storage takes about 3 GB and 20 minutes for one video; longer films go to the studio's own bunny.net
const FILM_MAX_SECS = 1200;

function bunny(string $method, string $lib, string $key, string $path, $body = null): array {
    $base = setting('bunny_api_base') ?: 'https://video.bunnycdn.com'; $ch = curl_init("$base/library/" . rawurlencode($lib) . "/videos$path");
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => ['AccessKey: ' . $key, 'Accept: application/json', 'Content-Type: application/json']]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); return [$code, json_decode((string)$raw, true) ?: []];
}
function route_bunny_save(): void {
    $u = work_user(true); biz_of((int)$u['id']); if (int_in('off')) { q_run("UPDATE biz SET bunny_lib = '', bunny_key = '' WHERE user_id = ?", [$u['id']]); out(['message' => 'bunny.net disconnected. Films already sent still play.']); }
    require_storage($u); $lib = str_in('lib', 20); $key = str_in('key', 120); if (!preg_match('/^\d{1,12}$/', $lib)) fail('The Library ID has only numbers.'); if (!preg_match('/^[A-Za-z0-9\-]{20,120}$/', $key)) fail('Please copy the complete API key.');
    [$code] = bunny('GET', $lib, $key, '?page=1&itemsPerPage=1'); if ($code === 0) fail('bunny.net did not answer. Please try again.', 502); if ($code !== 200) fail('bunny.net did not accept this. Please copy the Library ID and API key again, both from the same video library.');
    q_run('UPDATE biz SET bunny_lib = ?, bunny_key = ? WHERE user_id = ?', [$lib, $key, $u['id']]); out(['message' => 'bunny.net connected.']);
}
function own_film(array $u, int $id): array { $f = q_one('SELECT f.*, g.user_id, g.title AS gallery FROM films f JOIN galleries g ON g.id = f.gallery_id WHERE f.id = ? AND g.user_id = ?', [$id, $u['id']]); if (!$f) fail('Film not found.', 404); return $f; }
/** Makes the film's place. Short videos then go through the normal upload, long films straight from the browser to bunny.net. */
function route_film_add(): void {
    $u = work_user(); require_storage($u); $g = own_gallery($u, int_in('gallery')); $kind = pick_in('kind', FILM_KINDS, 'Other video'); $title = str_in('title', 80) ?: $kind; $size = (float)str_in('size', 20); $secs = max(0, int_in('secs')); $long = $size > FILM_MAX_BYTES || $secs > FILM_MAX_SECS || int_in('bunny') === 1;
    if ((int)q_val('SELECT COUNT(*) FROM films WHERE gallery_id = ?', [$g['id']]) >= 100) fail('This gallery already has 100 films.'); $z = biz_of((int)$u['id']);
    if ($long && $z['bunny_key'] === '') fail('This film is longer than 20 minutes or bigger than 3 GB. Connect your bunny.net account once, then it can be added.', 409, 'BUNNY');
    if (!$long) { q_run('INSERT INTO films (gallery_id, kind, title, secs, tall, created_at) VALUES (?, ?, ?, ?, ?, ?)', [$g['id'], $kind, $title, $secs, int_in('tall') ? 1 : 0, time()]); out(['id' => (int)db()->lastInsertId()]); }
    [$code, $r] = bunny('POST', $z['bunny_lib'], $z['bunny_key'], '', ['title' => $g['title'] . ' - ' . $title]); $guid = (string)($r['guid'] ?? ''); if ($code !== 200 || !preg_match('/^[a-f0-9\-]{30,40}$/i', $guid)) fail($code === 401 || $code === 403 || $code === 404 ? 'bunny.net did not accept your key. Please connect it again.' : 'bunny.net did not answer. Please try again.', 502, $code === 401 ? 'BUNNY' : '');
    q_run('INSERT INTO films (gallery_id, kind, title, lib, guid, secs, tall, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$g['id'], $kind, $title, $z['bunny_lib'], $guid, $secs, int_in('tall') ? 1 : 0, time()]); $exp = time() + 47 * 3600;
    out(['id' => (int)db()->lastInsertId(), 'tus' => ['url' => setting('bunny_tus_url') ?: 'https://video.bunnycdn.com/tusupload', 'headers' => ['AuthorizationSignature' => hash('sha256', $z['bunny_lib'] . $z['bunny_key'] . $exp . $guid), 'AuthorizationExpire' => (string)$exp, 'VideoId' => $guid, 'LibraryId' => $z['bunny_lib']]]]);
}
function route_film_sent(): void { $u = work_user(); $f = own_film($u, int_in('id')); q_run("UPDATE films SET state = 'work', checked = 0 WHERE id = ? AND guid != '' AND state = 'uploading'", [$f['id']]); out(); }
function route_film_save(): void { $u = work_user(true); $f = own_film($u, int_in('id')); q_run('UPDATE films SET kind = ?, title = ? WHERE id = ?', [pick_in('kind', FILM_KINDS, $f['kind']), str_in('title', 80) ?: $f['title'], $f['id']]); out(['message' => 'Saved.']); }
function film_remove(array $f, bool $strict): void {
    foreach (q_all('SELECT * FROM media WHERE film_id = ?', [$f['id']]) as $m) { if ($m['image_uri'] !== '') smug_delete_image($m['album_image_uri'] ?: $m['image_uri']); q_run('DELETE FROM media WHERE id = ?', [$m['id']]); }
    if ($f['guid'] !== '') { $z = q_one('SELECT bunny_lib, bunny_key FROM biz WHERE user_id = ?', [$f['user_id']]); if ($z && $z['bunny_key'] !== '' && $z['bunny_lib'] === $f['lib']) { [$code] = bunny('DELETE', $f['lib'], $z['bunny_key'], '/' . $f['guid']); if ($strict && !in_array($code, [200, 204, 404], true)) fail('bunny.net did not delete the film. Please try again.', 502); } }
    q_run('DELETE FROM films WHERE id = ?', [$f['id']]);
}
function route_film_delete(): void { $u = work_user(); film_remove(own_film($u, int_in('id')), true); out(['message' => 'Film deleted.']); }
/** Films of one gallery. Asks bunny.net (not more than every 20 seconds) while a film is being prepared there. */
function films_of(array $g, bool $client): array {
    $rows = q_all('SELECT f.*, m.id AS media_id, m.state AS mstate, m.error, m.file_name, m.size, m.created_at AS mat FROM films f LEFT JOIN media m ON m.film_id = f.id WHERE f.gallery_id = ? GROUP BY f.id ORDER BY f.id', [$g['id']]); $z = null; $out = [];
    foreach ($rows as $f) {
        if ($f['guid'] !== '') {
            if ($f['state'] !== 'ready' && time() - (int)$f['checked'] > 20) {
                $z ??= q_one('SELECT bunny_lib, bunny_key FROM biz WHERE user_id = ?', [$g['user_id']]) ?: ['bunny_lib' => '', 'bunny_key' => ''];
                if ($z['bunny_key'] !== '' && $z['bunny_lib'] === $f['lib']) {
                    [$code, $v] = bunny('GET', $f['lib'], $z['bunny_key'], '/' . $f['guid']); $s = (int)($v['status'] ?? 0); $st = $f['state'];
                    if ($code === 200) { if (in_array($s, [3, 4, 7, 8], true) && (string)($v['availableResolutions'] ?? '') !== '' || $s === 4) $st = 'ready'; elseif (in_array($s, [5, 6], true)) $st = 'bad'; elseif ($s > 0) $st = 'work'; } elseif ($code === 404) $st = 'bad';
                    q_run('UPDATE films SET state = ?, checked = ?, secs = CASE WHEN ? > 0 THEN ? ELSE secs END, tall = CASE WHEN ? > 0 THEN ? ELSE tall END WHERE id = ?', [$st, time(), (int)($v['length'] ?? 0), (int)($v['length'] ?? 0), (int)($v['height'] ?? 0), (int)($v['height'] ?? 0) > (int)($v['width'] ?? 0) ? 1 : 0, $f['id']]); $f['state'] = $st; if (!empty($v['length'])) $f['secs'] = $v['length'];
                }
            }
            if ($f['state'] === 'uploading' && (int)$f['created_at'] < time() - 48 * 3600) $f['state'] = 'bad';
        } else $f['state'] = $f['media_id'] === null ? ((int)$f['created_at'] < time() - 12 * 3600 ? 'bad' : 'uploading') : (['ready' => 'ready', 'failed' => 'bad'][$f['mstate']] ?? ((int)$f['mat'] < time() - 3 * 3600 ? 'bad' : 'work'));
        if ($client && $f['state'] !== 'ready') continue;
        $r = ['id' => (int)$f['id'], 'kind' => $f['kind'], 'title' => $f['title'], 'state' => $f['state'], 'secs' => (int)$f['secs'], 'tall' => (int)$f['tall'] === 1, 'media_id' => (int)$f['media_id'], 'file_name' => (string)$f['file_name'], 'size' => (int)$f['size'], 'embed' => $f['guid'] !== '' && $f['state'] === 'ready' ? 'https://player.mediadelivery.net/embed/' . rawurlencode($f['lib']) . '/' . rawurlencode($f['guid']) : ''];
        if (!$client) $r['error'] = (string)$f['error']; $out[] = $r;
    }
    return $out;
}
/** For pages that wait while a film is being prepared. */
function route_films(): void { $u = work_user(); $g = own_gallery($u, int_in('id')); out(['films' => films_of($g, false)]); }

/** Account deleted: everything of the studio's work goes, and the logins of its team. */
function work_wipe(int $uid): void {
    q_run("DELETE FROM users WHERE role = 'team' AND id IN (SELECT login_id FROM team WHERE user_id = ?)", [$uid]);
    foreach (['bills', 'clients', 'team', 'biz'] as $t) q_run("DELETE FROM $t WHERE user_id = ?", [$uid]);   // shoots, payments, notes and deliveries go with the client
}
