<?php
// The admin area. Every page here needs you to be logged in.
declare(strict_types=1);
require dirname(__DIR__) . '/vc.php';
require_once VC_APP_DIR . '/admin.php';

$admin = vc_require_admin();
$db = vc_db();
$p = preg_replace('/[^a-z]/', '', (string) ($_GET['p'] ?? 'orders')) ?: 'orders';
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post) vc_check_csrf();
$KIND = ['socks' => 'socks', 'neckties' => 'ties', 'belts' => 'belts', 'boxers' => 'boxers', 'undershirts' => 'undershirts', 'vests' => 'vests', 'caps' => 'caps', 'vouchers' => 'voucher'];

function cat_options(array $cats, string $sel): string
{
    $o = '';
    foreach ($cats as $c) {
        $o .= '<option value="' . h($c['id']) . '"' . ($sel === $c['id'] ? ' selected' : '') . '>' . h($c['n']) . '</option>';
        foreach ($c['s'] as $s) {
            $v = $c['id'] . '/' . $s['id'];
            $o .= '<option value="' . h($v) . '"' . ($sel === $v ? ' selected' : '') . '>&nbsp;&nbsp;' . h($c['n'] . ' › ' . $s['n']) . '</option>';
        }
    }
    return $o;
}

function cat_label(array $cats, string $path): string
{
    [$t, $s] = array_pad(explode('/', $path, 2), 2, '');
    foreach ($cats as $c) {
        if ($c['id'] !== $t) continue;
        foreach ($c['s'] as $x) if ($x['id'] === $s) return $c['n'] . ' › ' . $x['n'];
        return $c['n'];
    }
    return $path;
}

function save_upload(string $field): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('The photo did not upload. Please try a smaller file (under 5 MB).');
    if ($f['size'] > 5 * 1024 * 1024) throw new RuntimeException('The photo is too big. Please use one under 5 MB.');
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) throw new RuntimeException('Please upload a JPG, PNG or WebP photo.');
    $dir = dirname(__DIR__) . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Could not save the photo.');
    return '/uploads/' . $name;
}

/* ================= ORDERS ================= */
if ($p === 'orders') {
    $status = (string) ($_GET['status'] ?? '');
    $q = trim((string) ($_GET['q'] ?? ''));
    $where = [];
    $args = [];
    if (isset(VC_STATUSES[$status])) { $where[] = 'status = ?'; $args[] = $status; }
    if ($q !== '') { $where[] = '(order_no LIKE ? OR name LIKE ? OR phone LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
    $st = $db->prepare('SELECT * FROM orders' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 300');
    $st->execute($args);
    $rows = $st->fetchAll();
    $stats = $db->query("SELECT
        SUM(status='awaiting_payment') waiting,
        SUM(status='paid') topack,
        COALESCE(SUM(CASE WHEN status IN ('paid','dispatched','delivered') AND created_at >= DATE_FORMAT(NOW(),'%Y-%m-01') THEN total END),0) month_sales,
        COUNT(*) total_orders FROM orders")->fetch();

    vc_admin_head('Orders', $admin, 'orders');
    echo '<h1>Orders</h1><div class="stats">';
    echo '<div class="stat"><span class="muted">Waiting for payment</span><b>' . (int) $stats['waiting'] . '</b></div>';
    echo '<div class="stat"><span class="muted">Paid, ready to pack</span><b>' . (int) $stats['topack'] . '</b></div>';
    echo '<div class="stat"><span class="muted">Paid sales this month</span><b>' . ksh($stats['month_sales']) . '</b></div>';
    echo '<div class="stat"><span class="muted">All orders</span><b>' . (int) $stats['total_orders'] . '</b></div></div>';
    echo '<div class="toolbar"><form method="get"><input type="hidden" name="p" value="orders"><select name="status"><option value="">All statuses</option>';
    foreach (VC_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($status === $k ? ' selected' : '') . '>' . $v . '</option>';
    echo '</select><input type="search" name="q" placeholder="Order no, name or phone" value="' . h($q) . '"><button class="btn sm">Filter</button></form></div>';
    echo '<table><tr><th>Order</th><th>Date</th><th>Customer</th><th class="hide-m">Delivery</th><th class="right">Total</th><th>Status</th></tr>';
    foreach ($rows as $o) {
        echo '<tr><td><a href="/admin/?p=order&id=' . (int) $o['id'] . '"><b>' . h($o['order_no']) . '</b></a>' . ($o['kind'] === 'subscription' ? '<br><span class="muted">Subscription</span>' : '') . '</td>';
        echo '<td>' . h(date('j M Y, H:i', strtotime($o['created_at']))) . '</td><td>' . h($o['name']) . '<br><span class="muted">' . h($o['phone']) . '</span></td>';
        echo '<td class="hide-m">' . h($o['zone_name'] ?: 'Vouchers only') . '</td><td class="right">' . ksh($o['total']) . '</td>';
        echo '<td><span class="pill ' . h($o['status']) . '">' . h(VC_STATUSES[$o['status']] ?? $o['status']) . '</span></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="6" class="muted">No orders yet.</td></tr>';
    echo '</table>';
    vc_admin_foot();
    exit;
}

if ($p === 'order') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($post && ($_POST['act'] ?? '') === 'check') {
        $st = $db->prepare('SELECT pay_ref FROM orders WHERE id = ?');
        $st->execute([$id]);
        $ref = (string) $st->fetchColumn();
        try {
            $o = $ref !== '' ? vc_paystack_confirm($ref) : null;
            vc_flash($o && $o['status'] === 'paid' ? 'Paystack confirms this order is paid.' : 'Paystack has no successful payment for this order yet.', $o && $o['status'] === 'paid' ? 'ok' : 'err');
        } catch (Throwable $e) {
            vc_flash($e->getMessage(), 'err');
        }
        vc_redirect('/admin/?p=order&id=' . $id);
    }
    if ($post) {
        $s = (string) ($_POST['status'] ?? '');
        if (isset(VC_STATUSES[$s])) {
            $db->prepare('UPDATE orders SET status = ?, admin_note = ? WHERE id = ?')->execute([$s, mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 2000), $id]);
            vc_flash('Order updated.');
        }
        vc_redirect('/admin/?p=order&id=' . $id);
    }
    $st = $db->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$id]);
    $o = $st->fetch();
    if (!$o) vc_redirect('/admin/?p=orders');
    $st = $db->prepare('SELECT * FROM order_items WHERE order_id = ?');
    $st->execute([$id]);
    $items = $st->fetchAll();
    vc_admin_head('Order ' . $o['order_no'], $admin, 'orders');
    echo '<p><a href="/admin/?p=orders">← All orders</a></p><h1>Order ' . h($o['order_no']) . ' <span class="pill ' . h($o['status']) . '">' . h(VC_STATUSES[$o['status']] ?? $o['status']) . '</span></h1>';
    echo '<div class="row"><div class="card"><h2 style="margin-top:0">Customer</h2><p><b>' . h($o['name']) . '</b><br>Phone: <a href="tel:' . h($o['phone']) . '">' . h($o['phone']) . '</a>';
    $wa = preg_replace('/\D/', '', $o['phone']);
    if (str_starts_with($wa, '0')) $wa = '254' . substr($wa, 1);
    echo ' · <a href="https://wa.me/' . h($wa) . '" target="_blank">WhatsApp</a>' . ($o['email'] ? '<br>Email: ' . h($o['email']) : '') . '</p>';
    echo '<p>Pays by: <b>' . (['card' => 'Card', 'cod' => 'Cash on delivery'][$o['pay_method']] ?? 'M-Pesa') . '</b><br>Placed: ' . h(date('j M Y, H:i', strtotime($o['created_at']))) . '</p>';
    if (!empty($o['paid_at'])) echo '<p>Paid: ' . h(date('j M Y, H:i', strtotime($o['paid_at']))) . '</p>';
    if (!empty($o['pay_ref']) && $o['status'] === 'awaiting_payment') echo '<form method="post">' . vc_csrf_field() . '<input type="hidden" name="act" value="check"><button class="btn sm out">Check payment on Paystack</button></form>';
    echo '</div>';
    echo '<div class="card"><h2 style="margin-top:0">Delivery</h2><p>' . h($o['zone_name'] ?: 'Vouchers only, no delivery') . '</p><p>' . nl2br(h($o['address'])) . '</p></div></div>';
    echo '<div class="card"><h2 style="margin-top:0">Items</h2><table><tr><th>Item</th><th>Size</th><th>Qty</th><th class="right">Price</th></tr>';
    foreach ($items as $it) {
        $g = $it['gift'] ? json_decode($it['gift'], true) : null;
        echo '<tr><td>' . h($it['name']);
        if ($g) echo '<br><span class="muted">For ' . h($g['to']) . ', ' . h($g['email']) . ($g['phone'] ? ', ' . h($g['phone']) : '') . '. ' . ($g['del'] === 'collect' ? 'Collect at the shop.' : 'Email on ' . h($g['date'] ?: 'order day') . '.') . ($g['msg'] ? ' Message: “' . h($g['msg']) . '”' : '') . ' Valid 3 months, in store only.</span>';
        echo '</td><td>' . h($g ? '' : $it['size']) . '</td><td>' . (int) $it['qty'] . '</td><td class="right">' . ksh($it['unit_price'] * $it['qty']) . '</td></tr>';
    }
    if ($o['kind'] === 'subscription' && $o['details']) {
        $s = json_decode($o['details'], true) ?: [];
        echo '<tr><td colspan="4"><b>' . h($s['package'] ?? 'Subscription') . '</b>, ' . h($s['freq'] ?? '') . ', ' . (int) ($s['boxes'] ?? 1) . ' box(es) paid now, first box ' . h($s['first'] ?? '') . '<br>';
        foreach (($s['items'] ?? []) as $x) echo h(($x['n'] ?? '') . ' × ' . ($x['name'] ?? '') . (!empty($x['size']) ? ' (' . $x['size'] . ')' : '')) . '<br>';
        if (!empty($s['sotm'])) echo 'Plus Sock of the Month<br>';
        if (!empty($s['gift']['to'])) echo 'Gift for ' . h($s['gift']['to']) . ', ' . h($s['gift']['phone'] ?? '') . '<br>';
        echo '<span class="muted">Please check this total before you send the payment request.</span></td></tr>';
    }
    $tbc = !empty((json_decode((string) $o['details'], true) ?: [])['fee_tbc']);
    echo '<tr><td colspan="3">Subtotal</td><td class="right">' . ksh($o['subtotal']) . '</td></tr><tr><td colspan="3">Delivery</td><td class="right">' . ($tbc ? '<b>To be agreed with the customer</b><br><span class="muted">Not included in the total. Call them to agree the fee.</span>' : ksh($o['delivery'])) . '</td></tr>';
    if ($o['discount']) echo '<tr><td colspan="3">Discount (' . h($o['discount_code']) . ')</td><td class="right">−' . ksh($o['discount']) . '</td></tr>';
    echo '<tr><td colspan="3"><b>Total to pay</b></td><td class="right"><b>' . ksh($o['total']) . '</b></td></tr></table></div>';
    echo '<div class="card"><h2 style="margin-top:0">Update</h2><form method="post">' . vc_csrf_field() . '<label for="status">Status</label><select id="status" name="status">';
    foreach (VC_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($o['status'] === $k ? ' selected' : '') . '>' . $v . '</option>';
    echo '</select><label for="note">Private note <span class="hint">Only you see this, e.g. the M-Pesa code</span></label><textarea id="note" name="note">' . h($o['admin_note']) . '</textarea><p><button class="btn">Save</button></p></form></div>';
    vc_admin_foot();
    exit;
}

/* ================= PRODUCTS ================= */
if ($p === 'products') {
    $cats = vc_cats();
    $all = vc_products(false);
    vc_admin_head('Products', $admin, 'products');
    echo '<div class="toolbar"><h1 style="margin:0;flex:1">Products</h1><a class="btn" href="/admin/?p=product">+ Add product</a></div>';
    echo '<table><tr><th></th><th>Name</th><th class="hide-m">Category</th><th class="right">Price</th><th>Shown</th></tr>';
    foreach ($all as $x) {
        $img = !empty($x['img']) ? '/' . ltrim($x['img'], '/') : '';
        echo '<tr><td>' . ($img ? '<img class="thumb" src="' . h($img) . '" alt="">' : '<span class="thumb"></span>') . '</td>';
        echo '<td><a href="/admin/?p=product&id=' . urlencode($x['id']) . '"><b>' . h($x['n'] ?? '') . '</b></a></td><td class="hide-m">' . h(cat_label($cats, $x['cat'] ?? '')) . '</td>';
        echo '<td class="right">' . (($x['k'] ?? '') === 'voucher' ? 'From ' . ksh(1500) : ksh($x['p'])) . '</td><td>' . ($x['active'] ? 'Yes' : '<span class="muted">Hidden</span>') . '</td></tr>';
    }
    echo '</table>';
    vc_admin_foot();
    exit;
}

if ($p === 'product') {
    $cats = vc_cats();
    $id = (string) ($_GET['id'] ?? '');
    $x = $id !== '' ? vc_product($id) : null;
    $isNew = !$x;
    $x = $x ?: ['n' => '', 'cat' => 'socks', 'p' => 0, 'active' => 1, 'pop' => 5, 'a' => '#1d1d1d', 'b' => '#cccccc', 'pt' => 'stripes'];
    $err = '';
    if ($post) {
        try {
            $g = fn($k) => trim((string) ($_POST[$k] ?? ''));
            $name = mb_substr($g('n'), 0, 190);
            $cat = $g('cat');
            $top = explode('/', $cat)[0];
            if ($name === '') throw new RuntimeException('Please enter the product name.');
            if (!isset($KIND[$top])) throw new RuntimeException('Please choose a category.');
            $price = (int) round((float) str_replace(',', '', $g('p')));
            if ($KIND[$top] !== 'voucher' && $price <= 0) throw new RuntimeException('Please enter the price in KSh.');
            $x['n'] = $name;
            $x['cat'] = $cat;
            $x['k'] = $KIND[$top];
            $x['c'] = explode('/', $cat)[1] ?? $top;
            $sizes = array_values(array_filter(array_map('trim', explode(',', $g('sizes')))));
            unset($x['s'], $x['size']);
            if ($x['k'] === 'socks') $x['size'] = $sizes[0] ?? 'One size (38–44)';
            elseif ($sizes) $x['s'] = $sizes;
            $x['short'] = mb_substr($g('short'), 0, 500);
            $x['long'] = array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/', $g('long')))));
            $x['tags'] = array_values(array_filter(array_map('trim', explode(',', $g('tags')))));
            $x['mt'] = mb_substr($g('mt'), 0, 120);
            $x['md'] = mb_substr($g('md'), 0, 300);
            $slug = vc_slug($g('url') !== '' ? preg_replace('#^/?product/|/$#', '', $g('url')) : $name);
            $x['url'] = '/product/' . $slug . '/';
            $x['nw'] = isset($_POST['nw']) ? 1 : 0;
            $x['pop'] = max(0, min(10, (int) $g('pop')));
            if ($up = save_upload('photo')) $x['img'] = ltrim($up, '/');
            if (isset($_POST['rmphoto'])) unset($x['img']);
            $active = isset($_POST['active']) ? 1 : 0;
            $data = $x;
            unset($data['id'], $data['p'], $data['active']);
            if ($isNew) {
                $nid = substr(vc_slug($name), 0, 30) . '-' . bin2hex(random_bytes(2));
                $sort = (int) $db->query('SELECT COALESCE(MAX(sort),0)+1 FROM products')->fetchColumn();
                $db->prepare('INSERT INTO products (id, data, price, active, sort) VALUES (?, ?, ?, ?, ?)')->execute([$nid, json_encode($data, JSON_UNESCAPED_UNICODE), $price, $active, $sort]);
                $id = $nid;
            } else {
                $db->prepare('UPDATE products SET data = ?, price = ?, active = ? WHERE id = ?')->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $price, $active, $id]);
            }
            vc_flash('Product saved. It is ' . ($active ? 'now in your shop.' : 'hidden from your shop.'));
            vc_redirect('/admin/?p=product&id=' . urlencode($id));
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
    $sizesTxt = isset($x['s']) ? implode(', ', $x['s']) : ($x['size'] ?? '');
    vc_admin_head($isNew ? 'Add product' : 'Edit product', $admin, 'products');
    echo '<p><a href="/admin/?p=products">← All products</a></p><h1>' . ($isNew ? 'Add product' : 'Edit: ' . h($x['n'])) . '</h1>';
    if ($err) echo '<div class="flash err">' . h($err) . '</div>';
    echo '<form method="post" enctype="multipart/form-data">' . vc_csrf_field();
    echo '<div class="card"><h2 style="margin-top:0">Product</h2><label for="n">Name</label><input type="text" id="n" name="n" required value="' . h($x['n']) . '">';
    echo '<div class="row"><div><label for="cat">Category</label><select id="cat" name="cat">' . cat_options($cats, (string) ($x['cat'] ?? '')) . '</select></div>';
    echo '<div><label for="p">Price (KSh) <span class="hint">Gift vouchers: shopper picks the amount</span></label><input type="number" id="p" name="p" min="0" step="1" value="' . (int) $x['p'] . '"></div></div>';
    echo '<label for="sizes">Sizes <span class="hint">Separate with commas, e.g. S, M, L, XL. Socks: one size, e.g. One size (38–44)</span></label><input type="text" id="sizes" name="sizes" value="' . h($sizesTxt) . '">';
    echo '<label for="photo">Photo <span class="hint">JPG, PNG or WebP, under 5 MB. Square photos look best.</span></label>';
    if (!empty($x['img'])) echo '<img src="/' . h(ltrim($x['img'], '/')) . '" alt="" style="width:120px;height:120px;object-fit:cover;display:block;margin-bottom:6px"><label style="font-weight:400"><input type="checkbox" name="rmphoto"> Remove this photo</label>';
    echo '<input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">';
    echo '<div class="row"><div><label><input type="checkbox" name="active"' . ($x['active'] ? ' checked' : '') . '> Show in shop</label></div><div><label><input type="checkbox" name="nw"' . (!empty($x['nw']) ? ' checked' : '') . '> Show in "New in"</label></div>';
    echo '<div><label for="pop">Popularity (0 to 10) <span class="hint">Higher shows first</span></label><input type="number" id="pop" name="pop" min="0" max="10" value="' . (int) ($x['pop'] ?? 5) . '"></div></div></div>';
    echo '<div class="card"><h2 style="margin-top:0">Descriptions</h2><label for="short">Short description <span class="hint">One or two sentences, shown next to the price</span></label><textarea id="short" name="short">' . h($x['short'] ?? '') . '</textarea>';
    echo '<label for="long">Long description <span class="hint">Shown in the Description tab. Leave an empty line between paragraphs.</span></label><textarea id="long" name="long" style="min-height:160px">' . h(implode("\n\n", $x['long'] ?? [])) . '</textarea></div>';
    echo '<div class="card"><h2 style="margin-top:0">Google (SEO)</h2><label for="mt">Meta title <span class="hint">Up to 60 characters</span></label><input type="text" id="mt" name="mt" maxlength="120" value="' . h($x['mt'] ?? '') . '">';
    echo '<label for="md">Meta description <span class="hint">Up to 155 characters</span></label><textarea id="md" name="md" maxlength="300">' . h($x['md'] ?? '') . '</textarea>';
    echo '<label for="url">Meta URL <span class="hint">The web address, e.g. /product/black-ankle-socks/. Left empty, it is made from the name.</span></label><input type="text" id="url" name="url" value="' . h($x['url'] ?? '') . '">';
    echo '<label for="tags">Meta tags <span class="hint">Separate with commas</span></label><input type="text" id="tags" name="tags" value="' . h(implode(', ', $x['tags'] ?? [])) . '">';
    echo '<label>Google preview</label><div class="gprev"><div class="u">virocloset.com' . h($x['url'] ?? '/product/…/') . '</div><div class="t">' . h(($x['mt'] ?? '') ?: $x['n']) . '</div><div class="d">' . h(($x['md'] ?? '') ?: ($x['short'] ?? '')) . '</div></div></div>';
    echo '<p><button class="btn">Save product</button></p></form>';
    vc_admin_foot();
    exit;
}

/* ================= CATEGORIES ================= */
if ($p === 'categories') {
    if ($post) {
        $names = $_POST['n'] ?? [];
        $ids = $_POST['id'] ?? [];
        $subs = $_POST['s'] ?? [];
        $out = [];
        $used = [];
        foreach ((array) $names as $i => $n) {
            $n = trim((string) $n);
            if ($n === '') continue;
            $cid = trim((string) ($ids[$i] ?? '')) ?: vc_slug($n);
            if (isset($used[$cid])) $cid .= '-' . $i;
            $used[$cid] = 1;
            $ss = [];
            $su = [];
            foreach (preg_split('/\R/', (string) ($subs[$i] ?? '')) as $line) {
                $line = trim($line);
                if ($line === '') continue;
                $sid = vc_slug($line);
                if (isset($su[$sid])) continue;
                $su[$sid] = 1;
                $ss[] = ['id' => $sid, 'n' => $line];
            }
            // Keep the ids of subcategories that already exist, so products stay in them.
            foreach (vc_cats() as $old) {
                if ($old['id'] !== $cid) continue;
                foreach ($ss as &$s) foreach ($old['s'] as $os) if (strcasecmp($os['n'], $s['n']) === 0) $s['id'] = $os['id'];
                unset($s);
            }
            $out[] = ['id' => $cid, 'n' => mb_substr($n, 0, 60), 's' => $ss];
        }
        if ($out) { vc_set_setting('categories', $out); vc_flash('Categories saved.'); }
        vc_redirect('/admin/?p=categories');
    }
    vc_admin_head('Categories', $admin, 'categories');
    echo '<h1>Categories</h1><p class="muted">Rename a category, or list its subcategories one per line. Clear a name to remove that category. Products in a removed category stay saved but you should move them to another category.</p>';
    echo '<form method="post">' . vc_csrf_field() . '<div class="row">';
    $cats = vc_cats();
    $cats[] = ['id' => '', 'n' => '', 's' => []];
    foreach ($cats as $i => $c) {
        echo '<div class="card"><input type="hidden" name="id[' . $i . ']" value="' . h($c['id']) . '"><label>' . ($c['id'] === '' ? 'New category' : 'Category') . '</label><input type="text" name="n[' . $i . ']" value="' . h($c['n']) . '">';
        echo '<label>Subcategories <span class="hint">One per line</span></label><textarea name="s[' . $i . ']">' . h(implode("\n", array_column($c['s'], 'n'))) . '</textarea></div>';
    }
    echo '</div><p><button class="btn">Save categories</button></p></form>';
    vc_admin_foot();
    exit;
}

/* ================= DELIVERY FEES ================= */
if ($p === 'zones') {
    if ($post && ($_POST['act'] ?? '') === 'showfees') {
        vc_set_setting('show_fees', !vc_setting('show_fees', false));
        vc_flash(vc_setting('show_fees', false) ? 'Customers now see delivery fees, and they are added to the order total.' : 'Delivery fees are hidden. Customers are told you will confirm the fee after they order.');
        vc_redirect('/admin/?p=zones');
    }
    if ($post) {
        $out = [];
        foreach ((array) ($_POST['areas'] ?? []) as $i => $areas) {
            $areas = trim((string) $areas);
            if ($areas === '') continue;
            $zid = trim((string) ($_POST['zid'][$i] ?? '')) ?: 'z' . bin2hex(random_bytes(3));
            $grp = in_array($_POST['grp'][$i] ?? '', ['n', 'o', 'p'], true) ? $_POST['grp'][$i] : 'n';
            $out[] = [$zid, mb_substr($areas, 0, 3000), max(0, (int) ($_POST['fee'][$i] ?? 0)), mb_substr(trim((string) ($_POST['time'][$i] ?? '')), 0, 200), $grp];
        }
        if ($out) { vc_set_setting('zones', $out); vc_flash('Delivery fees saved.'); }
        vc_redirect('/admin/?p=zones');
    }
    vc_admin_head('Delivery fees', $admin, 'zones');
    $shown = (bool) vc_setting('show_fees', false);
    echo '<h1>Delivery fees</h1><div class="card"><p>Customers ' . ($shown ? '<b>see</b> these fees, and the fee is added to the order total.' : '<b>do not see</b> these fees. The fee is not added to the total, and checkout says you will confirm it with them after they order.') . '</p><form method="post">' . vc_csrf_field() . '<input type="hidden" name="act" value="showfees"><button class="btn sm' . ($shown ? ' out' : '') . '">' . ($shown ? 'Hide fees from customers' : 'Show fees to customers') . '</button></form></div><p class="muted">Customers pick their place at checkout. In "Nairobi and nearby", put a comma between places, and each one becomes its own choice in the list. Clear the areas box to remove a row. The last row is for adding a new area. Leave the delivery time empty for "Nairobi and nearby" and the shop shows today, tomorrow morning or Monday by itself.</p>';
    echo '<form method="post">' . vc_csrf_field() . '<table><tr><th style="width:44%">Areas</th><th>Fee (KSh)</th><th>Delivery time</th><th>Group</th></tr>';
    $zones = vc_zones();
    $zones[] = ['', '', 0, '', 'n'];
    foreach ($zones as $i => $z) {
        echo '<tr><td><input type="hidden" name="zid[' . $i . ']" value="' . h($z[0]) . '"><textarea name="areas[' . $i . ']" placeholder="New area">' . h($z[1]) . '</textarea></td>';
        echo '<td><input type="number" min="0" name="fee[' . $i . ']" value="' . (int) $z[2] . '"></td><td><textarea name="time[' . $i . ']">' . h($z[3]) . '</textarea></td><td><select name="grp[' . $i . ']">';
        foreach (['n' => 'Nairobi and nearby', 'o' => 'Other towns', 'p' => 'Pick up'] as $k => $v) echo '<option value="' . $k . '"' . ($z[4] === $k ? ' selected' : '') . '>' . $v . '</option>';
        echo '</select></td></tr>';
    }
    echo '</table><p><button class="btn">Save delivery fees</button></p></form>';
    vc_admin_foot();
    exit;
}

/* ================= DISCOUNT CODES ================= */
if ($p === 'discounts') {
    if ($post) {
        $act = (string) ($_POST['act'] ?? '');
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['code'] ?? '')));
        if ($act === 'add') {
            $type = ($_POST['type'] ?? '') === 'fixed' ? 'fixed' : 'pct';
            $val = (int) ($_POST['value'] ?? 0);
            if ($code === '' || $val <= 0 || ($type === 'pct' && $val > 90)) {
                vc_flash('Please enter a code and a value (percent up to 90).', 'err');
            } else {
                try {
                    $exp = (string) ($_POST['expires'] ?? '');
                    $db->prepare('INSERT INTO discounts (code, type, value, min_order, expires, max_uses, note) VALUES (?, ?, ?, ?, ?, ?, ?)')
                       ->execute([$code, $type, $val, max(0, (int) ($_POST['min_order'] ?? 0)), preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp) ? $exp : null, max(0, (int) ($_POST['max_uses'] ?? 0)), mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 190)]);
                    vc_flash("Code $code created.");
                } catch (PDOException $e) {
                    vc_flash("The code $code already exists.", 'err');
                }
            }
        } elseif ($act === 'toggle') {
            $db->prepare('UPDATE discounts SET active = 1 - active WHERE code = ?')->execute([$code]);
        } elseif ($act === 'delete') {
            $db->prepare('DELETE FROM discounts WHERE code = ?')->execute([$code]);
            vc_flash("Code $code deleted.");
        }
        vc_redirect('/admin/?p=discounts');
    }
    vc_admin_head('Discount codes', $admin, 'discounts');
    echo '<h1>Discount codes</h1><p class="muted">Customers type the code at checkout. Codes work on products only, not on gift vouchers or delivery.</p>';
    echo '<table><tr><th>Code</th><th>Discount</th><th class="hide-m">Minimum order</th><th class="hide-m">Expires</th><th>Used</th><th></th></tr>';
    $rows = $db->query('SELECT * FROM discounts ORDER BY created_at DESC')->fetchAll();
    foreach ($rows as $d) {
        echo '<tr><td><b>' . h($d['code']) . '</b>' . ($d['note'] ? '<br><span class="muted">' . h($d['note']) . '</span>' : '') . '</td><td>' . ($d['type'] === 'pct' ? (int) $d['value'] . '% off' : ksh($d['value']) . ' off') . '</td>';
        echo '<td class="hide-m">' . ($d['min_order'] ? ksh($d['min_order']) : 'None') . '</td><td class="hide-m">' . h($d['expires'] ?: 'Never') . '</td><td>' . (int) $d['used'] . ($d['max_uses'] ? ' of ' . (int) $d['max_uses'] : '') . '</td><td>';
        foreach (['toggle' => $d['active'] ? 'Pause' : 'Turn on', 'delete' => 'Delete'] as $a => $label) {
            echo '<form method="post" style="display:inline">' . vc_csrf_field() . '<input type="hidden" name="act" value="' . $a . '"><input type="hidden" name="code" value="' . h($d['code']) . '"><button class="btn sm ' . ($a === 'delete' ? 'red' : 'out') . '">' . $label . '</button></form> ';
        }
        echo ($d['active'] ? '' : '<span class="muted">Paused</span>') . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="6" class="muted">No codes yet.</td></tr>';
    echo '</table><div class="card" style="margin-top:18px"><h2 style="margin-top:0">New code</h2><form method="post">' . vc_csrf_field() . '<input type="hidden" name="act" value="add"><div class="row">';
    echo '<div><label for="code">Code</label><input type="text" id="code" name="code" required placeholder="WELCOME10" style="text-transform:uppercase"></div>';
    echo '<div><label for="type">Type</label><select id="type" name="type"><option value="pct">Percent off</option><option value="fixed">KSh off</option></select></div>';
    echo '<div><label for="value">Value</label><input type="number" id="value" name="value" min="1" required></div>';
    echo '<div><label for="min_order">Minimum order (KSh)</label><input type="number" id="min_order" name="min_order" min="0" value="0"></div>';
    echo '<div><label for="expires">Expires <span class="hint">Optional</span></label><input type="date" id="expires" name="expires"></div>';
    echo '<div><label for="max_uses">Maximum uses <span class="hint">0 = no limit</span></label><input type="number" id="max_uses" name="max_uses" min="0" value="0"></div></div>';
    echo '<label for="note">Note <span class="hint">Only you see this</span></label><input type="text" id="note" name="note"><p><button class="btn">Create code</button></p></form></div>';
    vc_admin_foot();
    exit;
}

/* ================= REVIEWS ================= */
if ($p === 'reviews') {
    if ($post) {
        $rid = (int) ($_POST['id'] ?? 0);
        if (($_POST['act'] ?? '') === 'approve') $db->prepare('UPDATE reviews SET approved = 1 WHERE id = ?')->execute([$rid]);
        if (($_POST['act'] ?? '') === 'hide') $db->prepare('UPDATE reviews SET approved = 0 WHERE id = ?')->execute([$rid]);
        if (($_POST['act'] ?? '') === 'delete') $db->prepare('DELETE FROM reviews WHERE id = ?')->execute([$rid]);
        vc_redirect('/admin/?p=reviews');
    }
    $names = array_column(vc_products(false), 'n', 'id');
    vc_admin_head('Reviews', $admin, 'reviews');
    echo '<h1>Reviews</h1><p class="muted">New reviews only show in the shop after you approve them.</p><table><tr><th>Product</th><th>Review</th><th>Status</th><th></th></tr>';
    $rows = $db->query('SELECT * FROM reviews ORDER BY approved, created_at DESC LIMIT 300')->fetchAll();
    foreach ($rows as $r) {
        echo '<tr><td>' . h($names[$r['product_id']] ?? $r['product_id']) . '</td><td>' . str_repeat('★', (int) $r['rating']) . ' <b>' . h($r['name']) . '</b> <span class="muted">' . h(substr($r['created_at'], 0, 10)) . '</span><br>' . nl2br(h($r['body'])) . '</td>';
        echo '<td>' . ($r['approved'] ? 'Showing' : '<b>Waiting</b>') . '</td><td>';
        foreach (($r['approved'] ? ['hide' => 'Hide'] : ['approve' => 'Approve']) + ['delete' => 'Delete'] as $a => $label) {
            echo '<form method="post" style="display:inline">' . vc_csrf_field() . '<input type="hidden" name="act" value="' . $a . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="btn sm ' . ($a === 'delete' ? 'red' : ($a === 'approve' ? '' : 'out')) . '">' . $label . '</button></form> ';
        }
        echo '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="4" class="muted">No reviews yet.</td></tr>';
    echo '</table>';
    vc_admin_foot();
    exit;
}

/* ================= NEWSLETTER ================= */
if ($p === 'subscribers') {
    $rows = $db->query('SELECT email, created_at FROM subscribers ORDER BY created_at DESC')->fetchAll();
    if (isset($_GET['csv'])) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="newsletter-subscribers.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['email', 'signed_up']);
        foreach ($rows as $r) fputcsv($out, [$r['email'], $r['created_at']]);
        exit;
    }
    vc_admin_head('Newsletter', $admin, 'subscribers');
    echo '<div class="toolbar"><h1 style="margin:0;flex:1">Newsletter sign-ups (' . count($rows) . ')</h1><a class="btn out" href="/admin/?p=subscribers&csv=1">Download as spreadsheet</a></div><table><tr><th>Email</th><th>Signed up</th></tr>';
    foreach ($rows as $r) echo '<tr><td>' . h($r['email']) . '</td><td>' . h($r['created_at']) . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="2" class="muted">No sign-ups yet.</td></tr>';
    echo '</table>';
    vc_admin_foot();
    exit;
}

/* ================= PAYMENTS (PAYSTACK) ================= */
if ($p === 'google') {
    require_once VC_APP_DIR . '/google.php';
    $fields = [
        'ga' => ['Google Analytics', 'Measurement ID', 'Starts with G-, for example G-AB12CD34EF. You find it in Google Analytics under Admin › Data streams.', 'vc_google_pick_ga', 'That does not look right. The Measurement ID starts with G- and has about 10 letters and numbers after it.'],
        'ads' => ['Google Ads', 'Purchase event snippet', 'In Google Ads, open your Purchase conversion and copy the whole "event snippet". Paste all of it here and your shop picks out the code it needs.', 'vc_google_pick_ads', 'We could not find your conversion code in that. It looks like AW-123456789/AbCdEfGhIj. Copy the whole "event snippet", not the "Google tag".'],
        'verify' => ['Google Merchant Center', 'HTML tag', 'Merchant Center gives you this to prove the website is yours. Paste the whole tag.', 'vc_google_pick_verify', 'We could not find the code in that. Copy the whole tag that starts with <meta name="google-site-verification".'],
    ];
    if ($post) {
        $k = (string) ($_POST['field'] ?? '');
        if (isset($fields[$k])) {
            $g = vc_google();
            $v = trim((string) ($_POST['value'] ?? ''));
            $code = $v === '' ? '' : $fields[$k][3]($v);
            if ($code === null) vc_flash($fields[$k][4], 'err');
            else {
                $g[$k] = $code;
                vc_set_setting('google', $g);
                vc_flash($code === '' ? $fields[$k][0] . ' is disconnected.' : $fields[$k][0] . ' saved: ' . $code);
            }
        }
        vc_redirect('/admin/?p=google');
    }
    $g = vc_google();
    vc_admin_head('Google', $admin, 'google');
    echo '<h1>Google</h1><p class="muted">Connect your shop to your Google accounts. Customers\' names, phone numbers, emails and addresses are never sent to Google.</p>';
    foreach ($fields as $k => [$title, $label, $hint]) {
        echo '<div class="card"><h2 style="margin-top:0">' . h($title) . ' <span class="pill' . ($g[$k] !== '' ? ' paid' : '') . '">' . ($g[$k] !== '' ? 'Code saved' : 'Not connected') . '</span></h2>';
        echo '<form method="post" autocomplete="off">' . vc_csrf_field() . '<input type="hidden" name="field" value="' . $k . '"><label for="g-' . $k . '">' . h($label) . ' <span class="hint">' . h($hint) . '</span></label>';
        echo $k === 'ads' ? '<textarea id="g-ads" name="value">' . h($g[$k]) . '</textarea>' : '<input type="text" id="g-' . $k . '" name="value" value="' . h($g[$k]) . '">';
        echo '<p><button class="btn">Save</button> <span class="hint">To disconnect, empty the box and save.</span></p></form></div>';
    }
    $rows = '';
    $sent = 0;
    foreach (vc_products() as $x) {
        [$ok, $msg] = vc_google_check($x);
        $sent += $ok ? 1 : 0;
        $rows .= '<tr><td><a href="/admin/?p=product&id=' . urlencode($x['id']) . '"><b>' . h($x['n']) . '</b></a></td><td><span class="pill ' . ($msg === 'Ready' ? 'paid' : ($ok ? 'awaiting_payment' : 'cancelled')) . '">' . ($ok ? 'Sent' : 'Not sent') . '</span></td><td>' . h($msg) . '</td></tr>';
    }
    echo '<div class="card"><h2 style="margin-top:0">Your product list for Merchant Center</h2><p>Give Merchant Center this address. It reads your products and prices from it every day, so changes you make here reach Google by themselves.</p>';
    echo '<label>Product list address</label><input type="text" readonly value="' . h(vc_site_url() . '/google-feed.xml') . '" onclick="this.select()"><p><b>' . $sent . '</b> of your products are on the list.</p>';
    echo '<table><tr><th>Product</th><th>Google</th><th>What to do</th></tr>' . $rows . '</table></div>';
    vc_admin_foot();
    exit;
}

if ($p === 'payments') {
    $cur = vc_setting('paystack', []) ?: [];
    if ($post) {
        $act = (string) ($_POST['act'] ?? 'save');
        if ($act === 'save') {
            $pub = trim((string) ($_POST['public'] ?? ''));
            $sec = trim((string) ($_POST['secret'] ?? ''));
            if ($sec === '') $sec = (string) ($cur['secret'] ?? '');
            if ($pub !== '' && !preg_match('/^pk_(test|live)_[A-Za-z0-9]+$/', $pub)) vc_flash('The public key should start with pk_live_ or pk_test_.', 'err');
            elseif ($sec !== '' && !preg_match('/^sk_(test|live)_[A-Za-z0-9]+$/', $sec)) vc_flash('The secret key should start with sk_live_ or sk_test_.', 'err');
            else {
                vc_set_setting('paystack', ['public' => $pub, 'secret' => $sec]);
                try {
                    vc_paystack_call('GET', '/transaction?perPage=1');
                    vc_flash('Paystack is connected. Customers will now pay on Paystack at checkout.');
                } catch (Throwable $e) {
                    vc_flash('Keys saved, but Paystack did not accept them: ' . $e->getMessage(), 'err');
                }
            }
        } elseif ($act === 'cod') {
            vc_set_setting('cod', !vc_setting('cod', false));
            vc_flash(vc_setting('cod', false) ? 'Cash on delivery is on.' : 'Cash on delivery is off.');
        } elseif ($act === 'off') {
            vc_set_setting('paystack', []);
            vc_flash('Paystack is switched off. New orders wait for you to send a payment request.');
        }
        vc_redirect('/admin/?p=payments');
    }
    $mode = !empty($cur['secret']) ? (str_starts_with($cur['secret'], 'sk_live_') ? 'Live (real money)' : 'Test mode (no real money)') : 'Not connected';
    vc_admin_head('Payments', $admin, 'payments');
    echo '<h1>Payments (Paystack)</h1><div class="card"><p>Status: <b>' . h($mode) . '</b></p>';
    echo '<p class="muted">Find your keys in your Paystack dashboard under <b>Settings › API Keys &amp; Webhooks</b>. Use the test keys first to try it, then the live keys. Never share your secret key with anyone.</p>';
    echo '<form method="post" autocomplete="off">' . vc_csrf_field() . '<input type="hidden" name="act" value="save">';
    echo '<label for="public">Public key</label><input type="text" id="public" name="public" value="' . h($cur['public'] ?? '') . '" placeholder="pk_live_...">';
    echo '<label for="secret">Secret key <span class="hint">' . (!empty($cur['secret']) ? 'Saved (ends in ' . h(substr($cur['secret'], -4)) . '). Leave empty to keep it.' : 'Starts with sk_live_ or sk_test_') . '</span></label><input type="password" id="secret" name="secret" autocomplete="new-password">';
    echo '<p><button class="btn">Save and check</button></p></form>';
    if (!empty($cur['secret'])) echo '<form method="post">' . vc_csrf_field() . '<input type="hidden" name="act" value="off"><button class="btn sm out">Switch Paystack off</button></form>';
    echo '</div><div class="card"><h2 style="margin-top:0">Cash on delivery</h2><p>Status: <b>' . (vc_setting('cod', false) ? 'On' : 'Off') . '</b>. Customers pay the rider, or pay at the shop when they pick up. Not offered for gift vouchers or subscriptions.</p><form method="post">' . vc_csrf_field() . '<input type="hidden" name="act" value="cod"><button class="btn sm out">' . (vc_setting('cod', false) ? 'Turn cash on delivery off' : 'Turn cash on delivery on') . '</button></form>';
    echo '</div><div class="card"><h2 style="margin-top:0">Paste these into Paystack</h2><p class="muted">In the same Paystack page (API Keys &amp; Webhooks), paste these two addresses and save. This lets Paystack tell your shop when a payment succeeds.</p>';
    echo '<label>Callback URL</label><input type="text" readonly value="' . h(vc_site_url() . '/api/paystack-return.php') . '" onclick="this.select()">';
    echo '<label>Webhook URL</label><input type="text" readonly value="' . h(vc_site_url() . '/api/paystack-webhook.php') . '" onclick="this.select()"></div>';
    vc_admin_foot();
    exit;
}

/* ================= MY ACCOUNT ================= */
if ($p === 'account') {
    if ($post) {
        $st = $db->prepare('SELECT pass_hash FROM admins WHERE id = ?');
        $st->execute([$admin['id']]);
        $new = (string) ($_POST['new'] ?? '');
        if (!password_verify((string) ($_POST['current'] ?? ''), (string) $st->fetchColumn())) vc_flash('Your current password is wrong.', 'err');
        elseif (strlen($new) < 10) vc_flash('Please choose a new password with at least 10 characters.', 'err');
        elseif ($new !== ($_POST['new2'] ?? '')) vc_flash('The two new passwords are different.', 'err');
        else {
            $db->prepare('UPDATE admins SET pass_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
            session_regenerate_id(true);
            vc_flash('Password changed.');
        }
        vc_redirect('/admin/?p=account');
    }
    vc_admin_head('My account', $admin, 'account');
    echo '<h1>My account</h1><div class="card" style="max-width:480px"><p>Logged in as <b>' . h($admin['email']) . '</b></p><h2>Change password</h2><form method="post">' . vc_csrf_field();
    echo '<label for="current">Current password</label><input type="password" id="current" name="current" required autocomplete="current-password">';
    echo '<label for="new">New password <span class="hint">At least 10 characters</span></label><input type="password" id="new" name="new" required autocomplete="new-password">';
    echo '<label for="new2">New password again</label><input type="password" id="new2" name="new2" required autocomplete="new-password"><p><button class="btn">Change password</button></p></form></div>';
    vc_admin_foot();
    exit;
}

vc_redirect('/admin/?p=orders');
