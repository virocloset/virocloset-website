<?php
// Saves an order. Prices, delivery fee and discount are worked out here on the server,
// so nobody can change them in their browser.
declare(strict_types=1);
require dirname(__DIR__) . '/vc.php';
require_once VC_APP_DIR . '/api.php';
$in = vc_api_input();
vc_rate_limit('order', 8, 3600);

$kind = ($in['kind'] ?? 'shop') === 'subscription' ? 'subscription' : 'shop';
$name = vc_str($in['name'] ?? '', 160);
$phone = vc_str($in['phone'] ?? '', 40);
$email = vc_str($in['email'] ?? '', 190);
$addr = vc_str($in['addr'] ?? '', 255);
$pay = in_array($in['pay'] ?? '', ['card', 'cod'], true) ? $in['pay'] : 'mpesa';
$zonePick = vc_str($in['zone'] ?? '', 200);
$zoneId = explode('|', $zonePick, 2)[0];

if ($name === '') vc_json(['error' => 'Please enter your name.'], 422);
if (!vc_phone_ok($phone)) vc_json(['error' => 'Please enter a Kenyan phone number, e.g. 0712 345 678.'], 422);
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) vc_json(['error' => 'Please check your email address.'], 422);

$items = [];
$subtotal = 0;
$voucherTotal = 0;
$details = null;

if ($kind === 'shop') {
    $lines = $in['lines'] ?? [];
    if (!is_array($lines) || !$lines || count($lines) > 60) vc_json(['error' => 'Your cart is empty.'], 422);
    foreach ($lines as $l) {
        $p = vc_product(vc_str($l['id'] ?? '', 40));
        if (!$p || !$p['active']) vc_json(['error' => 'One of the items in your cart is no longer available. Please remove it and try again.'], 422);
        $qty = (int) ($l['n'] ?? 0);
        if ($qty < 1 || $qty > 50) vc_json(['error' => 'Please check the quantities in your cart.'], 422);
        $size = vc_str($l['size'] ?? '', 60);
        $gift = null;
        if (($p['k'] ?? '') === 'voucher') {
            $unit = (int) str_replace(',', '', $size);
            $g = is_array($l['gift'] ?? null) ? $l['gift'] : [];
            $gift = [
                'to' => vc_str($g['to'] ?? '', 120), 'phone' => vc_str($g['phone'] ?? '', 40), 'email' => vc_str($g['email'] ?? '', 190),
                'msg' => vc_str($g['msg'] ?? '', 500), 'del' => ($g['del'] ?? '') === 'collect' ? 'collect' : 'email', 'date' => vc_str($g['date'] ?? '', 10),
            ];
            if ($unit < 1500 || $unit > 500000) vc_json(['error' => 'Gift vouchers start at KSh 1,500.'], 422);
            if ($gift['to'] === '' || !filter_var($gift['email'], FILTER_VALIDATE_EMAIL)) vc_json(['error' => 'Please add the voucher recipient\'s name and email.'], 422);
            $voucherTotal += $unit * $qty;
        } else {
            $unit = (int) $p['p'];
            $sizes = $p['s'] ?? (isset($p['size']) ? [$p['size']] : []);
            if ($sizes && !in_array($size, $sizes, true)) {
                if (count($sizes) === 1) $size = $sizes[0];
                else vc_json(['error' => 'Please choose a size for ' . $p['n'] . '.'], 422);
            }
        }
        $subtotal += $unit * $qty;
        $items[] = ['id' => $p['id'], 'name' => $p['n'], 'size' => $size, 'qty' => $qty, 'unit' => $unit, 'gift' => $gift];
    }
    $onlyVouchers = $voucherTotal === $subtotal;
    $delivery = 0;
    $zoneName = '';
    if (!$onlyVouchers) {
        [$z, $place] = vc_zone_pick($zonePick) ?? [null, ''];
        if (!$z) vc_json(['error' => 'Please choose your delivery area.'], 422);
        if ($zoneId !== 'pick' && $addr === '') vc_json(['error' => 'Please tell us where to deliver.'], 422);
        $delivery = vc_setting('show_fees', false) ? (int) $z[2] : 0;
        $zoneName = mb_substr($place, 0, 250);
        if (!vc_setting('show_fees', false) && $zoneId !== 'pick') $details = json_encode(['fee_tbc' => true]);
    } else {
        $zoneId = '';
    }
    if ($pay === 'cod' && ($onlyVouchers || !vc_setting('cod', false))) vc_json(['error' => 'Cash on delivery is not available for this order. Please choose M-Pesa or card.'], 422);
} else {
    if ($pay === 'cod') vc_json(['error' => 'Subscriptions are paid upfront. Please choose M-Pesa or card.'], 422);
    $s = is_array($in['sub'] ?? null) ? $in['sub'] : [];
    $quoted = (int) ($s['quoted_total'] ?? 0);
    if ($quoted <= 0 || $quoted > 2000000 || empty($s['items'])) vc_json(['error' => 'Please choose what goes in your box.'], 422);
    [$z, $place] = vc_zone_pick($zonePick) ?? [null, ''];
    if (!$z || $addr === '') vc_json(['error' => 'Please tell us where to deliver.'], 422);
    $zoneName = mb_substr($place, 0, 250);
    $delivery = 0;
    $subtotal = $quoted;
    if (!vc_setting('show_fees', false)) $s['fee_tbc'] = true;
    $details = json_encode($s, JSON_UNESCAPED_UNICODE);
}

$db = vc_db();
$db->beginTransaction();
try {
    $discount = 0;
    $code = '';
    $want = vc_str($in['code'] ?? '', 40);
    if ($kind === 'shop' && $want !== '') {
        $lock = $db->prepare('SELECT code FROM discounts WHERE code = ? FOR UPDATE');
        $lock->execute([strtoupper($want)]);
        $base = $subtotal - $voucherTotal;
        [$d, $err] = vc_discount_check($want, $base);
        if (!$d) { $db->rollBack(); vc_json(['error' => $err], 422); }
        $discount = vc_discount_amount($d, $base);
        $code = $d['code'];
        $db->prepare('UPDATE discounts SET used = used + 1 WHERE code = ?')->execute([$code]);
    }
    $total = max(0, $subtotal + $delivery - $discount);
    $tmp = 'T' . bin2hex(random_bytes(6));
    $db->prepare('INSERT INTO orders (order_no, kind, name, phone, email, zone, zone_name, address, pay_method, subtotal, delivery, discount, discount_code, total, details)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
       ->execute([$tmp, $kind, $name, $phone, $email, $zoneId, $zoneName, $addr, $pay, $subtotal, $delivery, $discount, $code, $total, $details]);
    $oid = (int) $db->lastInsertId();
    $no = ($kind === 'subscription' ? 'S' : 'VC') . (1000 + $oid);
    $db->prepare('UPDATE orders SET order_no = ? WHERE id = ?')->execute([$no, $oid]);
    $ins = $db->prepare('INSERT INTO order_items (order_id, product_id, name, size, qty, unit_price, gift) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($items as $it) {
        $ins->execute([$oid, $it['id'], $it['name'], $it['size'], $it['qty'], $it['unit'], $it['gift'] ? json_encode($it['gift'], JSON_UNESCAPED_UNICODE) : null]);
    }
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('Order failed: ' . $e->getMessage());
    vc_json(['error' => 'We could not save your order. Please try again, or WhatsApp us on 0710 867965.'], 500);
}
$payUrl = null;
if ($total > 0 && $pay !== 'cod' && vc_paystack()) {
    try {
        $payUrl = vc_paystack_start(['id' => $oid, 'order_no' => $no, 'total' => $total, 'email' => $email, 'phone' => $phone, 'name' => $name, 'pay_method' => $pay]);
    } catch (Throwable $e) {
        error_log('Paystack start failed for ' . $no . ': ' . $e->getMessage());
    }
}
vc_json(['order_no' => $no, 'total' => $total, 'pay_url' => $payUrl]);
