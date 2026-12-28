<?php
require __DIR__ . '/lib/site.php';
$trial = (int)setting('trial_days', '0'); $k = keep_days(); $rz = pay_mode() === 'razorpay';
page_head('Pricing: unlimited storage and studio management | ' . site_name(), 'Monthly and yearly plans for wedding photographers and studios. Unlimited photos and videos, leads, shoots, team and bills included. Prices in Indian rupees.', 'pricing');
?>
<section class="phead"><div class="in"><h1>One price. Any amount of data.</h1><p><?= $trial > 0 ? "Use everything free for $trial days. " : '' ?>Storage, client galleries, leads, shoots, team, bills and your website are in every plan. You only choose how long you want to pay for.</p></div></section>
<section class="price"><div class="in" style="padding-top:clamp(28px,4vw,56px)"><?php plan_cards(); ?></div></section>
<section class="bento"><div class="in" style="padding-top:0"><h2>Included in every plan</h2><dl class="incl">
<div><dt>Unlimited storage</dt><dd>Photos, films and weddings, as many as your studio shoots while the plan is active.</dd></div>
<div><dt>Galleries and folders</dt><dd>A gallery for each wedding, with a folder for each function.</dd></div>
<div><dt>Original downloads</dt><dd>Photos download as the original file you uploaded.</dd></div>
<div><dt>Album selection</dt><dd>Clients tap hearts and submit. You download just those photos.</dd></div>
<div><dt>Films on the link</dt><dd>Full film, highlight, teaser, reels and status. Up to 20 minutes and 3 GB each, longer with your own bunny.net account.</dd></div>
<div><dt>Client controls</dt><dd>Allow or stop downloads and videos for each gallery.</dd></div>
<div><dt>Selfie photo search</dt><dd>Guests find the photos they are in. Switch it on or off.</dd></div>
<div><dt>Your own website</dt><dd>Portfolio, services, prices and a booking form.</dd></div>
<div><dt>Your own domain</dt><dd>Website, client links and bills open on your name. You buy the domain, we add no charge.</dd></div>
<div><dt>Leads and follow-up</dt><dd>From Google, Instagram, Facebook, JustDial and Google Ads, with the day to call again.</dd></div>
<div><dt>Shoots and team</dt><dd>Who goes where, with a separate login for each person.</dd></div>
<div><dt>Delivery dates</dt><dd>Photos, films and albums, each with a date and a person.</dd></div>
<div><dt>Payments and bills</dt><dd>Advance, balance and reminders. Bills with GST or without.</dd></div>
<div><dt>Your branding</dt><dd>Your logo, poster and contact on every gallery, and a follow screen if you want it.</dd></div>
<div><dt>QR code and slideshow</dt><dd>For the venue, the album cover and the family TV.</dd></div>
</dl></div></section>
<section class="bento" id="addons"><div class="in" style="padding-top:0"><h2>Add-on, only if you want it</h2><div class="pcards"><div class="pcard"><h3>Your own Android app</h3>
<p class="amt"><?= money(((int)setting('app_price') ?: 20000) * 100) ?><small> one time</small></p><p class="note">An app with your studio’s name and logo. It is separate from the monthly and yearly plan.</p>
<ul class="inc"><li>Your studio’s name, logo and icon</li><li>You and your team run the studio in it</li><li>Clients open their photos and films in it</li><li>Works on your own domain</li><li>The same login and the same data</li></ul>
<a class="b dark big" href="<?= h(wa_url('Hello, we want our own app in the name of our studio. Studio name: ') ?: 'contact') ?>" target="_blank" rel="noopener">I want my app</a><p class="note">The studio needs an active plan and a connected domain. A Google Play developer account is the studio’s own and is paid to Google.</p></div></div></div></section>
<section class="faq" id="payment-terms"><div class="in"><h2>Payment terms</h2><div>
<details open><summary>How do I pay, and when does the plan start?</summary><p><?= $rz ? 'Pay online by UPI, card, net banking or wallet through Razorpay. The plan starts by itself as soon as the payment succeeds.' : 'Scan our UPI QR on the Plan page with any UPI app and send the payment details. The plan starts after we check the payment, normally within 1 working day.' ?></p></details>
<?php if ($trial > 0): ?><details><summary>What happens after the <?= $trial ?> free days?</summary><p>Choose a monthly or yearly plan to continue. We never take money by ourselves. If you do not choose a plan, the same rule as for an ended plan applies (see below).</p></details>
<?php endif ?><details><summary>Will you take money automatically?</summary><p>No. Each payment is for one period and does not renew by itself. If you pay early, the new days are added to the days you still have.</p></details>
<details open><summary>What happens to my files when a plan ends?</summary><p><?= end_rule() ?></p></details>
<details><summary>Will you remind me before that?</summary><p>Yes. <?= remind_rule() ?></p></details>
<details><summary>Can I get my money back?</summary><p><?= refund_days() > 0 ? 'Yes, within ' . refund_days() . ' days of paying, if the service is not right for you. ' : '' ?>Read the <a href="refund">cancellation and refund policy</a> and the <a href="terms">terms</a>. Prices are in Indian rupees (INR).</p></details>
</div></div></section>
<?php page_foot();
