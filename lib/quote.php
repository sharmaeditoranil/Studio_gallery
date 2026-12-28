<?php
/** Quotations: what a studio sends to someone who asked. The client reads it on the phone (quote.php) and accepts it; booking and bill are then filled from it. */
defined('SG') || exit;

/** Ready rules of a wedding photography studio. Every studio can change them; its own list is kept in biz.quote_set. */
const QUOTE_RULES = [
    ['Booking the date', 'Your date is booked only when the advance reaches us. Until then the date stays open for others.'],
    ['Payment', 'Please pay each part on time, as written in the payment steps. Final files, films and the album are given after the full payment.'],
    ['If you cancel', 'Please tell us in writing. The advance is not returned, because we kept the date for you and refused other work.'],
    ['If you change the date', 'Tell us at least 30 days before. The advance moves to the new date one time, if our team is free on that day.'],
    ['Extra hours and functions', 'The price is for the functions, hours and team written here. Extra time, functions or people are charged extra and agreed with you first.'],
    ['Travel, stay and food', 'For functions outside our city, travel and stay of the team are paid by you unless written in the price. Please arrange food for the team at every function.'],
    ['Venue permission', 'Permission and charges of the venue for photography, lights, parking or drone are arranged by you.'],
    ['Drone', 'The drone flies only where the law, the venue and the weather allow it. If it cannot fly, we film with our other cameras.'],
    ['Album selection', 'Please select the album photos within 30 days after we share them. Work on the album starts when your selection reaches us.'],
    ['Delivery time', 'Delivery days are counted from the last function, and for the album from the day of your selection.'],
    ['Changes', 'Two rounds of changes in the album design and in the films are included. More changes are charged extra.'],
    ['RAW files', 'Unedited photos and videos are given only if they are written in this quotation.'],
    ['Keeping your files', 'We keep your photos and films for 90 days after delivery. Please save a copy in two places.'],
    ['Use of photos', 'You can print and share your photos freely. We may show a few on our page and album samples. If you do not want this, tell us in writing and we will not use them.'],
    ['Things nobody can control', 'If illness, an accident, weather or a government order stops us, we send another team of the same level. If that is not possible, we return the money for the part we could not cover.'],
];
const QUOTE_PAY = [['Advance, to book the date', 50], ['On the day of the main function', 40], ['Before the final delivery', 10]];
const QUOTE_GIVES = [['Edited photos', 30], ['Highlight video', 45], ['Full wedding film', 60], ['Album', 60]];

function quote_schema(PDO $pdo): void {
    if ($pdo->query("SELECT 1 FROM settings WHERE k = 'quote_v1'")->fetchColumn()) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS quotes (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, client_id INTEGER NOT NULL UNIQUE REFERENCES clients(id) ON DELETE CASCADE, fy TEXT NOT NULL, seq INTEGER NOT NULL, rev INTEGER NOT NULL DEFAULT 1, day TEXT NOT NULL, valid_till TEXT NOT NULL,
        to_name TEXT NOT NULL, event TEXT NOT NULL DEFAULT '', intro TEXT NOT NULL DEFAULT '', functions TEXT NOT NULL, gives TEXT NOT NULL, items TEXT NOT NULL, extras TEXT NOT NULL, pay TEXT NOT NULL, rules TEXT NOT NULL,
        discount INTEGER NOT NULL DEFAULT 0, gst INTEGER NOT NULL DEFAULT 0, rate INTEGER NOT NULL DEFAULT 0, incl INTEGER NOT NULL DEFAULT 0, to_state TEXT NOT NULL DEFAULT '', biz TEXT NOT NULL, total INTEGER NOT NULL, token TEXT NOT NULL UNIQUE,
        seen_at INTEGER NOT NULL DEFAULT 0, accepted_at INTEGER NOT NULL DEFAULT 0, accepted_name TEXT NOT NULL DEFAULT '', created_at INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS quotes_no ON quotes (user_id, fy, seq);");
    try { $pdo->exec("ALTER TABLE biz ADD COLUMN quote_set TEXT NOT NULL DEFAULT ''"); } catch (Throwable $e) { if (!str_contains($e->getMessage(), 'duplicate column')) throw $e; }
    $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('quote_v1', '1')");
}

function quote_no(array $q): string { return 'Q' . $q['fy'] . '/' . str_pad((string)$q['seq'], 3, '0', STR_PAD_LEFT); }
function quote_url(array $q): string { return studio_base((int)$q['user_id']) . '/quote.php?t=' . rawurlencode($q['token']); }
function quote_of(int $client, int $uid): ?array { return q_one('SELECT * FROM quotes WHERE client_id = ? AND user_id = ?', [$client, $uid]); }
function quote_over(array $q): bool { return !(int)$q['accepted_at'] && $q['valid_till'] < date('Y-m-d'); }
/** The payment steps in rupees. Rounding goes into the last step, so they always make the full total. */
function quote_pays(int $total, array $pay): array {
    $left = $total; $n = count($pay); $out = [];
    foreach (array_values($pay) as $i => $p) { $a = $i === $n - 1 ? $left : (int)round($total * $p['pct'] / 100); $left -= $a; $out[] = $p + ['amount' => $a]; }
    return $out;
}
/** Short form for the client's page in the CRM. */
function quote_brief(array $q): array {
    $pays = quote_pays((int)$q['total'], json_decode($q['pay'], true) ?: []);
    return ['no' => quote_no($q), 'rev' => (int)$q['rev'], 'day' => $q['day'], 'total' => (int)$q['total'], 'valid_till' => $q['valid_till'], 'over' => quote_over($q), 'seen_at' => (int)$q['seen_at'], 'accepted_at' => (int)$q['accepted_at'], 'accepted_name' => $q['accepted_name'], 'advance' => $pays[0]['amount'] ?? 0, 'url' => quote_url($q)];
}

/** A list from the page, as clean rows. $make gets one row and returns a clean row, or null to leave it out. */
function rows_in(string $k, int $max, callable $make): array {
    $out = []; $list = input()[$k] ?? null;
    foreach (is_array($list) ? array_slice($list, 0, $max) : [] as $r) if (is_array($r) && ($x = $make(fn(string $f, int $len) => mb_substr(trim((string)(is_scalar($r[$f] ?? '') ? $r[$f] ?? '' : '')), 0, $len)))) $out[] = $x;
    return $out;
}
/** Lines with an amount, for quotations and bills. */
function lines_in(string $k): array {
    return rows_in($k, 40, function ($g) {
        $t = $g('text', 160); $a = (int)round((float)preg_replace('/[^\d.]/', '', $g('amount', 20))); if ($t === '' && !$a) return null;
        if ($t === '') fail('Please write what the amount is for.'); if ($a > 999999999) fail('This amount is too big.');
        return ['text' => $t, 'amount' => $a];
    });
}

/** The studio's own ready texts, else ours. */
function quote_set(array $z): array {
    $s = json_decode((string)($z['quote_set'] ?? ''), true) ?: [];
    return ['rules' => $s['rules'] ?? array_map(fn($r) => ['head' => $r[0], 'text' => $r[1]], QUOTE_RULES), 'pay' => $s['pay'] ?? array_map(fn($p) => ['text' => $p[0], 'pct' => $p[1]], QUOTE_PAY),
        'gives' => $s['gives'] ?? array_map(fn($g) => ['text' => $g[0], 'days' => $g[1]], QUOTE_GIVES), 'days' => (int)($s['days'] ?? 15), 'intro' => $s['intro'] ?? '', 'own' => (bool)$s];
}

function route_quote(): void {
    $u = work_user(); $c = own_client($u, int_in('id')); $z = biz_of((int)$u['id']); $q = quote_of((int)$c['id'], (int)$u['id']); $j = fn(string $k) => json_decode($q[$k], true) ?: [];
    out(['client' => client_out($c), 'today' => date('Y-m-d'), 'biz' => biz_out($z), 'kinds' => WORK_KINDS, 'set' => quote_set($z), 'ready_rules' => array_map(fn($r) => ['head' => $r[0], 'text' => $r[1]], QUOTE_RULES),
        'quote' => $q ? quote_brief($q) + ['to_name' => $q['to_name'], 'event' => $q['event'], 'intro' => $q['intro'], 'functions' => $j('functions'), 'gives' => $j('gives'), 'items' => $j('items'), 'extras' => $j('extras'), 'pay' => $j('pay'), 'rules' => $j('rules'), 'discount' => (int)$q['discount'], 'gst' => (int)$q['gst'], 'rate' => (int)$q['rate'], 'incl' => (int)$q['incl']] : null]);
}

function route_quote_save(): void {
    $u = work_user(true); $uid = (int)$u['id']; $c = own_client($u, int_in('id')); $id = (int)$c['id']; $z = biz_of($uid); $today = date('Y-m-d');
    if ($c['stage'] === 'booked') fail('This is already a booking. Please make a bill.');
    $fn = rows_in('functions', 20, function ($g) {
        $r = ['name' => $g('name', 60), 'day' => $g('day', 10), 'hours' => $g('hours', 60), 'place' => $g('place', 160), 'team' => $g('team', 200)]; if (implode('', $r) === '') return null;
        if ($r['name'] === '') fail('Please write the name of each function.'); if ($r['day'] !== '' && !is_day($r['day'])) fail('Please choose a correct date.'); return $r;
    });
    if (!$fn) fail('Add at least one function.'); usort($fn, fn($a, $b) => ($a['day'] ?: '9') <=> ($b['day'] ?: '9'));
    $gives = rows_in('gives', 30, fn($g) => ($t = $g('text', 160)) === '' ? null : ['text' => $t, 'days' => max(0, min(730, (int)$g('days', 4)))]);
    $items = lines_in('items'); if (!$items) fail('Please write the price.'); $extras = lines_in('extras');
    $pay = rows_in('pay', 8, function ($g) { $p = max(0, min(100, (int)$g('pct', 3))); $t = $g('text', 120); if (!$p && $t === '') return null; if ($t === '' || !$p) fail('Each payment step needs a text and a percentage.'); return ['text' => $t, 'pct' => $p]; });
    if ($pay && array_sum(array_column($pay, 'pct')) !== 100) fail('The payment steps must add up to 100%.');
    $rules = rows_in('rules', 40, function ($g) { $h = $g('head', 80); $t = $g('text', 600); return $h . $t === '' ? null : ['head' => $h, 'text' => $t]; });
    $valid = day_in('valid_till', true); if ($valid < $today) fail('“Valid until” must be today or later.'); $intro = str_in('intro', 600); $follow = day_in('follow_at');
    $gst = int_in('gst') === 1; if ($gst && $z['gstin'] === '') fail('Add your GST number in Bill details first, or send the quotation without GST.', 400, 'BIZ');
    $js = fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
    $q = ['rev' => 1, 'day' => $today, 'valid_till' => $valid, 'to_name' => str_in('to_name', 120) ?: $c['name'], 'event' => str_in('event', 60) ?: ($c['event'] ?: 'Wedding'), 'intro' => $intro, 'functions' => $js($fn), 'gives' => $js($gives), 'items' => $js($items), 'extras' => $js($extras), 'pay' => $js($pay), 'rules' => $js($rules),
        'discount' => money_in('discount'), 'gst' => $gst ? 1 : 0, 'rate' => $gst ? (in_array(int_in('rate'), [5, 12, 18, 28], true) ? int_in('rate') : 18) : 0, 'incl' => $gst && int_in('incl') ? 1 : 0, 'to_state' => $gst ? $z['state'] : '',
        'biz' => $js(['name' => $u['studio_name'] ?: $u['name'], 'phone' => $u['studio_phone'] ?: $u['phone'], 'email' => $u['email'], 'insta' => $u['studio_insta'], 'address' => $z['address'], 'gstin' => $gst ? $z['gstin'] : '', 'state' => $z['state'], 'upi' => $z['upi'], 'bank' => $z['bank']])];
    $total = $q['total'] = bill_sum($q)['total']; if ($total <= 0) fail('Please write the price. The total is zero.');
    $pdo = db(); $pdo->exec('BEGIN IMMEDIATE');
    try {
        $old = quote_of($id, $uid);
        if ($old) {   // changed: a new version, and the client has to say yes again
            $q['rev'] = (int)$old['rev'] + 1; $q += ['seen_at' => 0, 'accepted_at' => 0, 'accepted_name' => ''];
            q_run('UPDATE quotes SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($q))) . ' WHERE id = ?', [...array_values($q), $old['id']]);
        } else {
            $y = fy_of($today); $fy = sprintf('%02d-%02d', $y % 100, ($y + 1) % 100);
            $q += ['user_id' => $uid, 'client_id' => $id, 'fy' => $fy, 'seq' => 1 + (int)q_val('SELECT MAX(seq) FROM quotes WHERE user_id = ? AND fy = ?', [$uid, $fy]), 'token' => random_token(18), 'created_at' => time()];
            q_run('INSERT INTO quotes (' . implode(', ', array_keys($q)) . ') VALUES (' . implode(', ', array_fill(0, count($q), '?')) . ')', array_values($q));
        }
        // The lead gets the date and place of the main function, if they are not among the functions of the quotation
        $days = array_filter($fn, fn($f) => $f['day'] !== ''); $main = array_values(array_filter($days, fn($f) => preg_match('/wedding|shaadi|baraat|phera/i', $f['name'])))[0] ?? array_values($days)[0] ?? null;
        $date = $main && !in_array($c['event_date'], array_column($days, 'day'), true) ? $main['day'] : $c['event_date'];
        q_run("UPDATE clients SET stage = 'quote', total = ?, follow_at = ?, lost_why = '', event = ?, event_date = ?, place = ? WHERE id = ?", [$total, $follow, $c['event'] ?: $q['event'], $date, $c['place'] ?: ($main['place'] ?? ''), $id]);
        if (int_in('keep')) q_run('UPDATE biz SET quote_set = ? WHERE user_id = ?', [$js(['rules' => $rules, 'pay' => $pay, 'gives' => $gives, 'days' => max(1, (int)round((strtotime($valid) - strtotime($today)) / 86400)), 'intro' => $intro]), $uid]);
        $n = quote_of($id, $uid); client_log($id, 'Quotation ' . quote_no($n) . ($old ? ' changed (version ' . $n['rev'] . ')' : ' made') . ': ' . rupees($total)); $pdo->exec('COMMIT');
    } catch (Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (Throwable $x) {} throw $e; }
    out(['message' => 'Quotation saved.'] + quote_brief($n));
}

// ----------------------------------------------------------------- the client's side: no login, the token in the link is the key
function quote_by_token(): array {
    $q = q_one('SELECT * FROM quotes WHERE token = ?', [str_in('t', 60)]); $h = site_for_host();
    if (!$q || ($h && (int)$h['user_id'] !== (int)$q['user_id'])) fail('This quotation was not found. Please ask your studio for the link.', 404);
    return $q;
}
/** Sent by the page itself, so the preview that WhatsApp makes of a link does not count. */
function route_quote_seen(): void {
    $q = quote_by_token(); $me = current_user();
    if (!($me && (int)$me['id'] === (int)$q['user_id']) && q_run('UPDATE quotes SET seen_at = ? WHERE id = ? AND rev = ? AND seen_at = 0', [time(), $q['id'], int_in('rev')])) client_log((int)$q['client_id'], 'Opened the quotation');
    out();
}
function route_quote_accept(): void {
    $q = quote_by_token(); $name = str_in('name', 80); if ($name === '') fail('Please write your name.'); if (int_in('agree') !== 1) fail('Please read the rules and tick the box.');
    if ((int)$q['accepted_at']) out(['message' => 'This quotation is already accepted.']);
    if ((int)$q['rev'] !== int_in('rev')) fail('The studio has changed this quotation. Please open the link again and read the new one.', 409);
    if (quote_over($q)) fail('This quotation is over. Please ask the studio for a new one.');
    if (q_val('SELECT stage FROM clients WHERE id = ?', [$q['client_id']]) === 'booked') fail('This booking is already made. Please talk to your studio.');
    $pdo = db(); $pdo->beginTransaction();
    if (q_run('UPDATE quotes SET accepted_at = ?, accepted_name = ?, seen_at = CASE WHEN seen_at = 0 THEN ? ELSE seen_at END WHERE id = ? AND rev = ? AND accepted_at = 0', [time(), $name, time(), $q['id'], $q['rev']])) {
        q_run("UPDATE clients SET stage = 'quote', lost_why = '', seen = 0, follow_at = ? WHERE id = ?", [date('Y-m-d'), $q['client_id']]);
        client_log((int)$q['client_id'], "$name accepted the quotation " . quote_no($q) . ' for ' . rupees((int)$q['total']));
    }
    $pdo->commit(); out(['message' => 'Accepted.']);
}

/** Booking made from a quotation: each function becomes a shoot day and each promise a delivery with its date. */
function quote_to_booking(array $u, array $c): void {
    $id = (int)$c['id']; $q = quote_of($id, (int)$u['id']); if (!$q) return;
    $days = array_values(array_filter(json_decode($q['functions'], true) ?: [], fn($f) => $f['day'] !== ''));
    if ($c['event_date'] !== '' && !in_array($c['event_date'], array_column($days, 'day'), true)) return;   // another date was fixed on the phone: the old days are not right any more
    if ($days && !q_val('SELECT 1 FROM shoots WHERE client_id = ?', [$id])) foreach ($days as $f) q_run('INSERT INTO shoots (user_id, client_id, name, day, place, note) VALUES (?, ?, ?, ?, ?, ?)', [$u['id'], $id, $f['name'], $f['day'], $f['place'] ?: $c['place'], implode("\n", array_filter([$f['hours'], $f['team']]))]);
    $last = $days ? max(array_column($days, 'day')) : $c['event_date'];
    if (!q_val('SELECT 1 FROM deliveries WHERE client_id = ?', [$id])) foreach (json_decode($q['gives'], true) ?: [] as $g) q_run('INSERT INTO deliveries (user_id, client_id, kind, due) VALUES (?, ?, ?, ?)', [$u['id'], $id, mb_substr($g['text'], 0, 60), $g['days'] && $last !== '' ? date('Y-m-d', strtotime($last . ' +' . (int)$g['days'] . ' days')) : '']);
}
/** First lines of a bill, from the quotation. A lower price fixed on the phone is shown as a discount. */
function quote_to_bill(array $c, int $uid, bool $gstin): ?array {
    $q = quote_of((int)$c['id'], $uid); if (!$q) return null; $items = json_decode($q['items'], true) ?: []; $d = (int)$q['discount'];
    if ((int)$q['total'] !== (int)$c['total']) { if ((int)$q['gst'] && !(int)$q['incl']) return null; $d = array_sum(array_column($items, 'amount')) - (int)$c['total']; if ($d < 0) return null; }
    return ['no' => quote_no($q), 'items' => $items, 'discount' => $d, 'gst' => (int)$q['gst'] || $gstin ? 1 : 0, 'rate' => (int)$q['rate'] ?: 18, 'incl' => (int)$q['gst'] ? (int)$q['incl'] : 1];
}
