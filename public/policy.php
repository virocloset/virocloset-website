<?php
// The Returns, Terms and Privacy pages: /returns/, /terms/ and /privacy/.
declare(strict_types=1);
require __DIR__ . '/vc.php';
require_once VC_APP_DIR . '/google.php';
if (!vc_installed()) { http_response_code(503); exit('The shop is not open yet.'); }

$page = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '', '/');
$titles = ['returns' => 'Returns & Replacement Policy', 'terms' => 'Terms and Conditions', 'privacy' => 'Privacy Policy'];
if (!isset($titles[$page])) $page = 'returns';
$feesShown = (bool) vc_setting('show_fees', false);
$title = $titles[$page];
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> | Viro Closet</title>
<link rel="canonical" href="<?= h(vc_site_url() . '/' . $page . '/') ?>">
<link rel="icon" href="/img/logo-black.png">
<link href="https://fonts.googleapis.com/css2?family=Karla:wght@400;700&family=Rosarivo&display=swap" rel="stylesheet">
<style>*{box-sizing:border-box}body{margin:0;font-family:Karla,Arial,sans-serif;color:#444;line-height:1.65;font-size:16px}header{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:12px 20px;border-bottom:1px solid #e8e8e8}header img{height:64px;display:block}main{max-width:760px;margin:0 auto;padding:32px 20px 48px}h1{font-family:Rosarivo,Georgia,serif;font-weight:400;font-size:34px;line-height:1.2;color:#000;margin:0 0 8px}h2{font-size:19px;color:#000;margin:28px 0 6px}a{color:#000}li{margin:6px 0}.btn{background:#000;color:#fff;padding:11px 18px;text-decoration:none;font-weight:700}footer{border-top:1px solid #e8e8e8;padding:22px 20px;text-align:center;font-size:15px}footer a{margin:0 9px}.small{color:#767676;font-size:14px}</style>
<?= vc_google_head() ?></head><body>
<header><a href="/" aria-label="Viro Closet home"><img src="/img/logo-black.png" alt="Viro Closet"></a><a class="btn" href="/#shop">Shop</a></header>
<main><h1><?= h($title) ?></h1><p class="small">Last updated: 1 January 2027</p>
<?php if ($page === 'returns'): ?>
<p><b>We replace items that are faulty or that we sent by mistake. Tell us within 24 hours of delivery. We do not give refunds.</b></p>
<h2>What we replace</h2>
<ul><li>An item that is faulty.</li><li>An item that is not what you ordered.</li><li>An item we sent in the wrong colour or the wrong size.</li></ul>
<h2>Conditions</h2>
<ul><li>Tell us within 24 hours of receiving your order.</li><li>The item must be in the same condition it was delivered in: not worn, washed or altered.</li><li>The tags must still be attached.</li></ul>
<h2>What we do not replace</h2>
<ul><li>Items reported more than 24 hours after delivery.</li><li>Items that are worn, washed, damaged after delivery or missing their tags.</li><li>Items where we sent exactly what you ordered but you changed your mind or chose the wrong size or colour. Please check the size before you order, or ask us on WhatsApp.</li></ul>
<h2>How to ask for a replacement</h2>
<ol><li>WhatsApp or call us on <a href="https://wa.me/254710867965">+254 710 867965</a> within 24 hours of delivery.</li><li>Send your order number and a clear photo of the item, its tags and the problem.</li><li>We check it and arrange the replacement with you. You can also bring the item to our shop at Comet Mall, Monrovia Street, 2nd floor, room 23, Nairobi.</li></ol>
<p>When the mistake or fault is ours, we pay for the delivery of the replacement and for collecting the first item.</p>
<h2>No refunds</h2>
<p>We do not give refunds. This also applies to gift vouchers and subscriptions. If you cancel a subscription, the boxes you have paid for are still delivered, or you can transfer them to someone else.</p>
<p>Nothing in this policy takes away rights you have under the laws of Kenya.</p>
<?php elseif ($page === 'terms'): ?>
<p>These terms apply when you buy from Viro Closet at virocloset.com. By placing an order you agree to them.</p>
<h2>Who we are</h2>
<p>Viro Closet, Comet Mall, Monrovia Street, 2nd floor, room 23, Nairobi, Kenya. Phone and WhatsApp: +254 710 867965.</p>
<h2>Prices and payment</h2>
<p>Prices are in Kenyan Shillings (KSh). You pay when you order, by M-Pesa or card, on the secure page of our payment company, Paystack. We start packing your order once payment is confirmed.</p>
<h2>Delivery</h2>
<?php if ($feesShown): ?>
<p>We deliver across Kenya. The delivery fee depends on your area, and you see it at checkout before you pay. You can also pick up your order free of charge at our Comet Mall shop.</p>
<?php else: ?>
<p>We deliver across Kenya. The delivery fee depends on your area. It is not included in the total at checkout, and we confirm it with you by phone after you order. You can also pick up your order free of charge at our Comet Mall shop.</p>
<?php endif; ?>
<h2>Replacements and refunds</h2>
<p>We replace items that are faulty, not what you ordered, or sent in the wrong colour or size, if you tell us within 24 hours of delivery. We do not give refunds. Please read our <a href="/returns/">Returns &amp; Replacement Policy</a>.</p>
<h2>Gift vouchers</h2>
<p>Vouchers start at KSh 1,500, are valid for 3 months from the day of purchase, and can be spent only in our Comet Mall shop, not on this website.</p>
<h2>Subscriptions</h2>
<p>Subscription boxes are paid for before they are sent. You can cancel at any time. Boxes you have already paid for are still delivered, or you can transfer them to someone else. They are not refunded.</p>
<h2>Discount codes</h2>
<p>Codes work on shop products only, not on gift vouchers or delivery, and may have an end date, a minimum order or a limited number of uses.</p>
<h2>Product pictures</h2>
<p>We try to show colours and sizes accurately. Some products show a drawing instead of a photo, and colours can look slightly different on your screen.</p>
<h2>Law</h2>
<p>The laws of Kenya apply to these terms. Nothing in them takes away rights you have under those laws.</p>
<?php else: ?>
<p>This page explains what information Viro Closet collects when you use virocloset.com, and what we do with it.</p>
<h2>What we collect and why</h2>
<ul><li><b>Orders:</b> your name, phone number, delivery address, what you bought and, if you give it, your email. We need these to fulfil your order. Without them we cannot deliver.</li>
<li><b>Gift vouchers and gift subscriptions:</b> the name and phone number of the person receiving the gift, their email for a voucher, and your message, so we can deliver the gift.</li>
<li><b>Newsletter:</b> your email, only if you sign up.</li>
<li><b>Reviews:</b> the name and review you write. We may publish them on the product page.</li>
<li><b>Visits:</b> which pages and products are viewed, the type of device and the approximate area, so we can improve the shop.</li></ul>
<h2>Payments</h2>
<p>You pay on Paystack's secure page. We never see or store your card number or M-Pesa PIN.</p>
<h2>Who receives your information</h2>
<ul><li><b>Paystack</b>, to take your payment.</li><li><b>Our delivery riders and couriers</b>, to bring your order.</li><li><b>Our website hosting company</b>, which stores the shop's data.</li><li><b>Google</b>, which measures visits and sales for us through Google Analytics and Google Ads. We do not send Google your name, phone number, email or address.</li></ul>
<p>Some of these companies may store information outside Kenya. We do not sell your information.</p>
<h2>Cookies</h2>
<p>Cookies are small files saved in your browser. We use them to keep the shop working, and Google uses them to count visits and measure advertising. Your cart and wishlist are saved in your own browser. You can delete or block cookies in your browser settings, or stop Google Analytics with <a href="https://tools.google.com/dlpage/gaoptout" rel="noopener">Google's opt-out tool</a>.</p>
<h2>How long we keep it, and how we protect it</h2>
<p>We keep order records for as long as we need them for your order, replacements and our business and tax records. We keep your newsletter email until you ask us to remove it. The website uses a secure connection, and only people who run the shop can log in to see orders.</p>
<h2>Your rights</h2>
<p>You can ask to see the information we hold about you, correct it, have it deleted, or stop us using it for marketing. WhatsApp or call +254 710 867965. If you are not happy with our answer, you can complain to the <a href="https://www.odpc.go.ke/" rel="noopener">Office of the Data Protection Commissioner</a> of Kenya.</p>
<?php endif; ?>
</main>
<footer><a href="/returns/">Returns</a><a href="/terms/">Terms</a><a href="/privacy/">Privacy</a><a href="/#contact">Contact us</a></footer>
</body></html>
