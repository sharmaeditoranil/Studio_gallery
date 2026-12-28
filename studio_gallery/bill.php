<?php
/** The bill a client opens from WhatsApp: bill.php?t=TOKEN. Printing it (or "Save as PDF") gives a clean A4 page. */
require __DIR__ . '/lib/site.php';
require_once __DIR__ . '/lib/studio_site.php';
$b = q_one('SELECT * FROM bills WHERE token = ?', [(string)(is_scalar($_GET['t'] ?? '') ? $_GET['t'] ?? '' : '')]);
$host = site_for_host();
if ($b && $host && (int)$host['user_id'] !== (int)$b['user_id']) $b = null;
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: private, no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
$head = fn(string $t) => '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . h($t) . '</title><link rel="stylesheet" href="assets/public.css?v=' . SITE_V . '"></head>';
if (!$b) { http_response_code(404); echo $head('Bill not found'); ?><body><main class="card"><h1>This bill was not found</h1><p>Please ask your studio to send the link again.</p></main></body></html><?php exit; }
$z = json_decode($b['biz'], true) ?: []; $s = bill_sum($b); $gst = (int)$b['gst'] === 1; $no = bill_no($b); $r = (int)$b['rate'];
$got = (int)$b['cancelled'] ? 0 : (int)q_val('SELECT COALESCE(SUM(amount), 0) FROM receipts WHERE client_id = ?', [$b['client_id']]); $due = max(0, $s['total'] - $got);
$pays = q_all('SELECT day, amount, mode FROM receipts WHERE client_id = ? ORDER BY day, id', [$b['client_id']]);
$m = fn($x) => '₹' . ltrim(rupees((int)floor(abs($x) + 0.0001)), '₹') . (abs($x) - floor(abs($x) + 0.0001) > 0.004 ? substr(sprintf('%.2f', abs($x)), -3) : ''); $d = fn(string $x) => date('d M Y', strtotime($x));
$st = fn(string $c) => isset(GST_STATES[$c]) ? GST_STATES[$c] . " ($c)" : '';
$upi = $z['upi'] ?? ''; $pay = $upi !== '' && $due > 0 && !(int)$b['cancelled'] ? 'upi://pay?' . http_build_query(['pa' => $upi, 'pn' => $z['name'], 'am' => $due, 'cu' => 'INR', 'tn' => 'Bill ' . $no], '', '&', PHP_QUERY_RFC3986) : '';
echo $head(($gst ? 'Tax invoice ' : 'Bill ') . $no . ' – ' . $z['name']); ?>
<body><main class="bill<?= (int)$b['cancelled'] ? ' void' : '' ?>">
<header><div><b class="nm"><?= h($z['name']) ?></b><p><?= nl2br(h($z['address'] ?? '')) ?></p><p><?= h(implode(' · ', array_filter([$z['phone'] ?? '', $z['email'] ?? '']))) ?></p><?php if ($gst): ?><p>GSTIN <b><?= h($z['gstin']) ?></b>, <?= h($st($z['state'] ?? '')) ?></p><?php endif ?></div>
<div class="no"><h1><?= $gst ? 'Tax Invoice' : 'Bill' ?></h1><p>No. <b><?= h($no) ?></b></p><p><?= h($d($b['day'])) ?></p><?php if ((int)$b['cancelled']): ?><p class="red"><b>Cancelled</b></p><?php endif ?></div></header>
<section class="to"><small>Bill to</small><b><?= h($b['to_name']) ?></b><?php if ($b['to_address'] !== ''): ?><p><?= nl2br(h($b['to_address'])) ?></p><?php endif ?><?php if ($b['to_gstin'] !== ''): ?><p>GSTIN <?= h($b['to_gstin']) ?></p><?php endif ?><?php if ($gst && $b['to_state'] !== ''): ?><p>Place of supply: <?= h($st($b['to_state'])) ?></p><?php endif ?></section>
<table><thead><tr><th>Description</th><?php if ($gst): ?><th class="sac">SAC</th><?php endif ?><th>Amount</th></tr></thead><tbody>
<?php foreach (json_decode($b['items'], true) ?: [] as $i): ?><tr><td><?= h($i['text']) ?></td><?php if ($gst): ?><td class="sac"><?= h($z['sac'] ?? '') ?></td><?php endif ?><td><?= $m($i['amount']) ?></td></tr><?php endforeach ?></tbody></table>
<dl class="sum"><?php $row = function (string $l, string $v, string $c = '') { echo "<div class=\"$c\"><dt>" . h($l) . '</dt><dd>' . $v . '</dd></div>'; };
if ((int)$b['discount']) { $row('Total', $m($s['sub'])); $row('Discount', '− ' . $m((int)$b['discount'])); }
if ($gst) { $row('Taxable amount', $m($s['taxable'])); if ($s['igst'] > 0) $row("IGST $r%", $m($s['igst'])); else { $h2 = rtrim(rtrim(sprintf('%.1f', $r / 2), '0'), '.'); $row("CGST $h2%", $m($s['cgst'])); $row("SGST $h2%", $m($s['sgst'])); } if (abs($s['round']) > 0.004) $row('Round off', ($s['round'] < 0 ? '− ' : '+ ') . $m($s['round'])); }
$row('Bill total', $m($s['total']), 'tot'); if (!(int)$b['cancelled']) { foreach ($pays as $p) $row('Received ' . $d($p['day']) . ($p['mode'] !== '' ? ', ' . $p['mode'] : ''), $m((int)$p['amount']), 'got'); $row($due ? 'Still to pay' : 'Fully paid', $m($due), 'due' . ($due ? '' : ' ok')); } ?></dl>
<?php if ($pay !== '' || ($z['bank'] ?? '') !== '' || $upi !== ''): ?><section class="pay"><small>Payment</small><?php if ($upi !== ''): ?><p>UPI: <b><?= h($upi) ?></b></p><?php endif ?><?php if (($z['bank'] ?? '') !== ''): ?><p><?= nl2br(h($z['bank'])) ?></p><?php endif ?></section><?php endif ?>
<?php if ($b['note'] !== '' || ($z['terms'] ?? '') !== ''): ?><section class="note"><?php if ($b['note'] !== ''): ?><p><?= nl2br(h($b['note'])) ?></p><?php endif ?><?php if (($z['terms'] ?? '') !== ''): ?><p><?= nl2br(h($z['terms'])) ?></p><?php endif ?></section><?php endif ?>
<footer>For <?= h($z['name']) ?><span>Authorised signature</span></footer></main>
<div class="acts"><?php if ($pay !== ''): ?><a class="b gold ph" href="<?= h($pay) ?>">Pay <?= $m($due) ?> by UPI</a><?php endif ?><button class="b" type="button" id="print">Print or save as PDF</button></div>
<script src="assets/public.js?v=<?= SITE_V ?>"></script></body></html>
