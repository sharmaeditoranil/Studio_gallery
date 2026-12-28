<?php
/** A studio's own enquiry form for Instagram, Google or a visiting card: book.php?s=KEY&from=google. Sent answers become leads. */
require __DIR__ . '/lib/site.php';
require_once __DIR__ . '/lib/studio_site.php';
$k = (string)(is_scalar($_GET['s'] ?? '') ? $_GET['s'] ?? '' : ''); $u = q_one('SELECT u.* FROM biz b JOIN users u ON u.id = b.user_id WHERE b.form_key = ?', [$k]); $host = site_for_host();
if ($u && ($host && (int)$host['user_id'] !== (int)$u['id'] || !owner_service_on((int)$u['id']))) $u = null;
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: private, no-cache'); header('X-Content-Type-Options: nosniff');
$name = $u ? ($u['studio_name'] ?: $u['name']) : ''; if (!$u) http_response_code(404); ?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title><?= $u ? 'Book ' . h($name) : 'Form closed' ?></title><link rel="stylesheet" href="assets/public.css?v=<?= SITE_V ?>"></head><body class="wine"><main class="card">
<?php if (!$u): ?><h1>This form is closed</h1><p>Please call the studio directly.</p><?php else: ?>
<h1>Book <?= h($name) ?></h1><p>Tell us about your function. We will call you back.</p>
<form id="bf"><input type="hidden" name="s" value="<?= h($k) ?>"><input type="hidden" name="from" value="<?= h(mb_substr((string)(is_scalar($_GET['from'] ?? '') ? $_GET['from'] ?? '' : ''), 0, 20)) ?>">
<label>Your name<input name="name" required maxlength="80" autocomplete="name"></label><label>Mobile number<input name="phone" required type="tel" minlength="10" maxlength="16" autocomplete="tel"></label>
<label>Function<select name="event"><?php foreach (['Wedding', 'Pre-wedding', 'Engagement', 'Haldi and Mehndi', 'Reception', 'Birthday', 'Other'] as $e): ?><option><?= $e ?></option><?php endforeach ?></select></label><label>Date<input name="event_date" type="date" min="<?= date('Y-m-d') ?>" max="2099-12-31"></label>
<label>City or venue<input name="place" maxlength="160"></label><label>Anything else<textarea name="message" rows="3" maxlength="500"></textarea></label>
<p class="red" id="err" role="alert" hidden></p><button class="b gold">Send</button></form>
<div id="ok" hidden><h1>Thank you</h1><p><?= h($name) ?> has your details and will call you.</p></div><?php endif ?></main>
<script src="assets/public.js?v=<?= SITE_V ?>"></script></body></html>
