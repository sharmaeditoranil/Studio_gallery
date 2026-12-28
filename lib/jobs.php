<?php
/**
 * Plan reminders and clearing out ended accounts. Runs in the background after a page answer, at most every 10 minutes.
 *  A CRM plan has its own end date and reminders (remind_crm); files follow the end of the storage part.
 *  - before a plan or trial ends: reminder emails 7, 3 and 1 day before
 *  - when it ends: an email with the date the files will be deleted (keep_days later, default 30)
 *  - 7 days and 1 day before that date: last reminders
 *  - on that date: every gallery, photo and video of the account is deleted (from SmugMug too). The account stays,
 *    so the studio can buy a plan again. Paying at any time before the date cancels the deletion.
 */
if (!defined('SG')) { http_response_code(403); exit; }

const JOB_EVERY = 600;
const PURGE_MIN_NOTICE = 7;   // days: someone who was already over when this started still gets a week

/** Days files are kept after a plan or trial ends. 0 = never delete. */
function keep_days(): int { $d = setting('keep_days'); return $d === '' ? 30 : max(0, min(365, (int)$d)); }

function user_has_files(int $id): bool {
    $st = db()->prepare('SELECT (SELECT COUNT(*) FROM galleries WHERE user_id = ?) + (SELECT COUNT(*) FROM site_photos WHERE user_id = ?)');
    $st->execute([$id, $id]);
    return (int)$st->fetchColumn() > 0;
}

/** Runs $fn after the page answer is sent: the visitor never waits for it. */
function after_answer(callable $fn): void {
    register_shutdown_function(function () use ($fn) {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        try { $fn(); } catch (Throwable $e) { error_log('Studio Gallery background: ' . $e->getMessage()); }
    });
}

function jobs_soon(): void {
    static $on = false;
    if ($on || time() - (int)setting('jobs_at') < JOB_EVERY) return;
    $on = true;
    after_answer(function () { require_once __DIR__ . '/smugmug.php'; require_once __DIR__ . '/mail.php'; run_jobs(); });
}

function run_jobs(bool $force = false): array {
    $now = time();
    $last = setting('jobs_at');
    if (!$force && $now - (int)$last < JOB_EVERY) return [];
    if ($last === '') set_setting('jobs_at', '0');
    $lock = db()->prepare("UPDATE settings SET v = ? WHERE k = 'jobs_at' AND v = ?");   // only one runner at a time
    $lock->execute([(string)$now, $last === '' ? '0' : $last]);
    if ($lock->rowCount() !== 1) return [];
    @set_time_limit(120);
    ignore_user_abort(true);
    $done = ['mails' => 0, 'purged' => 0, 'scheduled' => 0];
    $keep = keep_days();

    // Paid again: no deletion (a CRM plan does not keep the files)
    db()->prepare('UPDATE users SET purge_at = 0 WHERE purge_at > 0 AND ' . STORAGE_END . ' > ?')->execute([$now]);
    if ($keep === 0) db()->exec('UPDATE users SET purge_at = 0 WHERE purge_at > 0');

    $st = db()->prepare("SELECT * FROM users WHERE role = 'user' AND status = 'active' AND plan_expires_at > 0 AND (plan_expires_at <= ? OR storage_until BETWEEN 2 AND ?) ORDER BY plan_expires_at DESC LIMIT 500");
    $st->execute([$now + 7 * 86400 + 3600, $now + 7 * 86400 + 3600]);
    foreach ($st->fetchAll() as $u) {
        if ($done['mails'] >= 40 || time() - $now > 60) break;
        $files = user_has_files((int)$u['id']);
        if (storage_end($u) === (int)$u['plan_expires_at']) { remind_storage($u, $u['plan_id'] ? 'plan' : 'free trial', $files, $keep, $now, $done); continue; }
        // Storage and CRM end on different days
        if ($files) remind_storage($u, 'photo storage', true, $keep, $now, $done);
        remind_crm($u, $now, $done);
    }

    // Domains that studios have added: they go live by themselves
    require_once __DIR__ . '/studio_site.php';
    $st = db()->prepare(SITE_SELECT . " WHERE s.domain_status = 'waiting' AND s.domain != '' AND s.domain_checked < ? ORDER BY s.domain_checked LIMIT 4");
    $st->execute([$now - 1800]);
    foreach ($st->fetchAll() as $s) { if (time() - $now > 70) break; try { domain_check($s); } catch (Throwable $e) { error_log('Studio Gallery domain: ' . $e->getMessage()); } }

    // Delete what is due
    if ($keep > 0) {
        $st = db()->prepare("SELECT * FROM users WHERE role = 'user' AND status = 'active' AND purge_at > 0 AND purge_at <= ? AND " . STORAGE_END . " <= ? LIMIT 5");
        $st->execute([$now, $now]);
        foreach ($st->fetchAll() as $u) {
            if (time() - $now > 80) break;
            if (storage_on($u)) continue;   // never while the storage is paid for
            if (purge_user_files($u, $now + 80)) {
                $done['purged']++;
                $sent = notices($u); $sent[] = 'gone';
                db()->prepare('UPDATE users SET purge_at = 0, purged_at = ?, notice = ? WHERE id = ?')->execute([time(), storage_end($u) . ':' . implode(',', $sent), $u['id']]);
                $crm = plan_active($u);   // still has the CRM
                try { send_mail($u['email'], 'Your ' . site_name() . ' files were deleted', "Hello {$u['name']},\n\nYour " . ($crm ? 'photo storage' : 'plan') . ' ended on ' . date('d M Y', storage_end($u)) . " and was not recharged, so your galleries, photos and videos have now been deleted.\n\n" . ($crm ? 'Your CRM keeps working: leads, shoots, payments and bills are all there. To store photos again, choose a plan with storage: ' : 'Your account is still there. Choose a plan to start again: ') . plan_link() . "\n\n" . site_name_line()); }
                catch (Throwable $e) { error_log('Studio Gallery reminder: ' . $e->getMessage()); }
            }
        }
    }
    return $done;
}

/** Sends one reminder and remembers it in $col, so nobody gets the same mail twice for one end date. */
function tell(array &$u, string $col, int $end, string $key, string $subject, string $text, array &$done, array $also = []): void {
    $sent = [...notices($u, $col, $end), $key, ...$also];
    $u[$col] = $end . ':' . implode(',', $sent);
    db()->prepare("UPDATE users SET $col = ? WHERE id = ?")->execute([$u[$col], $u['id']]);
    try { send_mail($u['email'], $subject, "Hello {$u['name']},\n\n$text\n\n" . site_name_line()); $done['mails']++; }
    catch (Throwable $e) { error_log('Studio Gallery reminder: ' . $e->getMessage()); }
}
/** 7, 3 or 1 day before $end: the step that is due now and was not sent yet, or 0. */
function step_due(array $sent, int $end, int $now): int {
    $left = (int)ceil(($end - $now) / 86400);
    if ($left > 7) return 0;
    $stage = $left <= 1 ? 1 : ($left <= 3 ? 3 : 7);
    return array_intersect($sent, array_map(fn($d) => "b$d", array_filter([1, 3, 7], fn($d) => $d <= $stage))) ? 0 : $stage;
}
function in_days(int $end, int $now): string { $left = (int)ceil(($end - $now) / 86400); return $left <= 1 ? 'tomorrow' : "in $left days"; }

/** The plan, the free trial or the storage part ends: uploads and client links stop, later the files are deleted. */
function remind_storage(array &$u, string $what, bool $files, int $keep, int $now, array &$done): void {
    $exp = storage_end($u); $sent = notices($u, 'notice', $exp); $site = site_name();
    $crm = (int)$u['plan_expires_at'] > $exp ? "\n\nYour CRM (leads, shoots, team, payments and bills) keeps working till " . date('d M Y', (int)$u['plan_expires_at']) . '.' : '';
    $pick = $crm === '' ? 'Choose a plan: ' : 'Choose a plan with storage: ';
    if ($exp > $now) {   // ending soon
        if ($stage = step_due($sent, $exp, $now)) {
            $when = in_days($exp, $now);
            tell($u, 'notice', $exp, "b$stage", "Your $site $what ends $when", "Your $what ends $when, on " . date('d M Y', $exp) . ".\n\nRecharge before then so your client links keep working. "
                . ($keep ? "If the $what ends, your photos and videos are kept for $keep days and then deleted." : '') . "$crm\n\n$pick" . plan_link(), $done);
        }
        return;
    }
    if ($keep === 0) return;
    $purge = (int)$u['purge_at'];
    if (!$files) {   // nothing to delete: one message that it ended
        if (!in_array('x', $sent, true)) tell($u, 'notice', $exp, 'x', "Your $site $what has ended", "Your $what ended on " . date('d M Y', $exp) . ".\n\nChoose a plan to upload and share galleries again: " . plan_link(), $done);
        return;
    }
    if ($purge === 0) {
        $purge = max($exp + $keep * 86400, $now + PURGE_MIN_NOTICE * 86400);
        db()->prepare('UPDATE users SET purge_at = ? WHERE id = ?')->execute([$purge, $u['id']]);
        $done['scheduled']++;
    }
    $date = date('d M Y', $purge);
    if (!in_array('x', $sent, true)) {
        tell($u, 'notice', $exp, 'x', "Your $site $what has ended. Files will be deleted on $date",
            "Your $what ended on " . date('d M Y', $exp) . ". Client links and uploads are stopped.\n\nYour photos and videos are kept until $date. On that day they will be permanently deleted and cannot be brought back.\n\nRecharge before $date to keep everything: " . plan_link() . "\n\nYou can also log in and download your files before then.$crm",
            $done, $purge - $now <= 7 * 86400 ? ['d7'] : []);   // this mail already says it
        return;
    }
    $daysTo = (int)ceil(($purge - $now) / 86400);
    foreach ([1, 7] as $d) if ($daysTo <= $d && $purge > $now) {
        if (!in_array("d$d", $sent, true) && !($d === 7 && in_array('d1', $sent, true))) tell($u, 'notice', $exp, "d$d", ($d === 1 ? 'Last day: ' : '') . "Your $site files will be deleted on $date",
            "Your photos and videos will be permanently deleted on $date" . ($d === 1 ? ' (tomorrow)' : '') . ".\n\nRecharge now to keep them: " . plan_link() . "\n\nOr log in and download them before then.$crm", $done);
        break;
    }
}

/** A CRM plan ends. Nothing is deleted: leads, payments and bills stay in the account. */
function remind_crm(array &$u, int $now, array &$done): void {
    $exp = (int)$u['plan_expires_at']; $sent = notices($u, 'notice_crm', $exp); $site = site_name(); $on = date('d M Y', $exp);
    if ($exp > $now) {
        if ($stage = step_due($sent, $exp, $now)) tell($u, 'notice_crm', $exp, "b$stage", "Your $site CRM plan ends " . in_days($exp, $now), 'Your CRM plan ends ' . in_days($exp, $now) . ", on $on.\n\nRecharge before then so new leads keep coming in and your team can see their shoots. Your leads, payments and bills stay in your account.\n\nChoose a plan: " . plan_link(), $done);
    } elseif (!in_array('x', $sent, true)) {
        tell($u, 'notice_crm', $exp, 'x', "Your $site CRM plan has ended", "Your CRM plan ended on $on. You can still log in and see your leads, payments and bills, but you cannot add or change anything, and new leads do not come in.\n\nChoose a plan to go on: " . plan_link(), $done);
    }
}

/** Deletes every gallery (in SmugMug too) and website photo of one account. True when all is gone. */
function purge_user_files(array $u, int $until): bool {
    $id = (int)$u['id'];
    $gs = db()->prepare('SELECT id, album_key FROM galleries WHERE user_id = ?');
    $gs->execute([$id]);
    foreach ($gs->fetchAll() as $g) {
        if (time() > $until) return false;
        if (!smug_connected()) return false;   // try again later; nothing is half removed
        try { smug_delete_album((string)$g['album_key']); }
        catch (Throwable $e) { error_log("Studio Gallery purge user $id: " . $e->getMessage()); return false; }
        db()->prepare('DELETE FROM galleries WHERE id = ?')->execute([$g['id']]);
    }
    $ps = db()->prepare('SELECT file, thumb FROM site_photos WHERE user_id = ?');
    $ps->execute([$id]);
    foreach ($ps->fetchAll() as $p) foreach ([$p['file'], $p['thumb']] as $f) if ($f !== '' && !str_contains($f, '..')) @unlink(sg_data_dir() . '/' . $f);
    db()->prepare('DELETE FROM site_photos WHERE user_id = ?')->execute([$id]);
    db()->prepare('UPDATE sites SET live = 0, cover = 0 WHERE user_id = ?')->execute([$id]);
    return true;
}

/** Reminders already sent for the current end date. */
function notices(array $u, string $col = 'notice', ?int $end = null): array {
    [$exp, $list] = array_pad(explode(':', (string)$u[$col], 2), 2, '');
    return $exp === (string)($end ?? storage_end($u)) && $list !== '' ? explode(',', $list) : [];
}

/** Our own address, as last seen by the admin (never taken from a stranger's request). */
function plan_link(): string { $a = setting('app_url'); return $a !== '' ? $a . '#/plan' : 'log in and open Plan'; }
function site_name_line(): string { return setting('site_name', 'Studio Gallery') . (setting('home_url') !== '' ? "\n" . setting('home_url') : ''); }

function route_admin_run_jobs(): void {
    require_admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Unknown request', 404);
    out(['done' => run_jobs(true)]);
}
