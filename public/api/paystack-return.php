<?php
// Paystack sends the customer back here after they pay.
declare(strict_types=1);
require dirname(__DIR__) . '/vc.php';
require_once VC_APP_DIR . '/google.php';
$ref = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($_GET['reference'] ?? $_GET['trxref'] ?? ''));
$o = null;
$err = '';
try {
    if ($ref !== '' && vc_installed()) $o = vc_paystack_confirm($ref);
} catch (Throwable $e) {
    $err = $e->getMessage();
    error_log('Paystack return: ' . $err);
}
$paid = $o && in_array($o['status'], ['paid', 'dispatched', 'delivered'], true);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= $paid ? 'Payment received' : 'Payment not finished' ?> | Viro Closet</title>
<link href="https://fonts.googleapis.com/css2?family=Karla:wght@400;700&family=Rosarivo&display=swap" rel="stylesheet">
<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:Karla,Arial,sans-serif;text-align:center;padding:24px;color:#222}main{max-width:520px}img{height:90px}h1{font-family:Rosarivo,Georgia,serif;font-weight:400;font-size:32px}p{color:#555;line-height:1.6}a.btn{display:inline-block;margin:8px;padding:13px 22px;background:#000;color:#fff;text-decoration:none;font-weight:700;text-transform:uppercase;font-size:14px;letter-spacing:.05em;border:2px solid #000}a.o{background:#fff;color:#000}</style>
<?= $paid ? vc_google_head() . vc_google_purchase($o) : '' ?></head><body><main>
<img src="/img/logo-black.png" alt="Viro Closet">
<?php if ($paid): ?>
<h1>Thank you, payment received</h1>
<p>Order <b><?= h($o['order_no']) ?></b> is paid (<?= ksh($o['total']) ?>). <?= $o['zone'] === 'pick' ? 'It is ready to collect at our shop: Comet Mall, Monrovia Street, 2nd floor, room 23. Please bring your order number.' : 'We are packing it now and will call or text ' . h($o['phone']) . ' when it is on the way.' ?></p>
<script>try{localStorage.removeItem('vcl_cart')}catch(e){}</script>
<a class="btn" href="/#shop">Continue shopping</a>
<?php elseif ($o): ?>
<h1>Your payment did not go through</h1>
<p>Order <b><?= h($o['order_no']) ?></b> is saved but not paid yet. If money left your M-Pesa, please WhatsApp us with your order number and we will check.</p>
<a class="btn" href="/#shop">Back to the shop</a><a class="btn o" href="https://wa.me/254710867965">WhatsApp us</a>
<?php else: ?>
<h1>We could not find that payment</h1>
<p>Please WhatsApp us on 0710 867965 with your order number and we will help.</p>
<a class="btn" href="/">Back to the shop</a>
<?php endif; ?>
</main></body></html>
