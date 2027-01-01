<?php
// Shared code for the ViroCloset shop. This folder lives OUTSIDE public_html,
// so nobody can open these files from a browser.
declare(strict_types=1);

const VC_APP = __DIR__;

function vc_home(): string
{
    $h = getenv('VC_HOME') ?: (getenv('HOME') ?: '');
    if ($h === '' && function_exists('posix_getpwuid')) {
        $h = posix_getpwuid(posix_geteuid())['dir'] ?? '';
    }
    return rtrim($h ?: dirname(VC_APP), '/');
}

// The database password lives in this file in the hosting home folder, never in GitHub.
function vc_config_path(): string
{
    return getenv('VC_CONFIG') ?: vc_home() . '/virocloset-config.php';
}

function vc_config(): ?array
{
    static $cfg = false;
    if ($cfg === false) {
        $p = vc_config_path();
        $cfg = is_file($p) ? (include $p) : null;
        if (!is_array($cfg)) $cfg = null;
    }
    return $cfg;
}

function vc_db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = vc_config();
    if (!$c) throw new RuntimeException('Shop is not set up yet.');
    $pdo = vc_connect($c['db_host'] ?? 'localhost', $c['db_name'], $c['db_user'], $c['db_pass']);
    return $pdo;
}

function vc_connect(string $host, string $name, string $user, string $pass): PDO
{
    return new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function vc_installed(): bool
{
    if (!vc_config()) return false;
    try {
        $ok = (int) vc_db()->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
    if ($ok) vc_migrate();
    return $ok;
}

// Small database updates for new features, run once.
function vc_migrate(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $v = (int) vc_setting('schema_version', 1);
    if ($v < 2) {
        $db = vc_db();
        $cols = array_column($db->query('SHOW COLUMNS FROM orders')->fetchAll(), 'Field');
        if (!in_array('pay_ref', $cols, true)) $db->exec("ALTER TABLE orders ADD pay_ref VARCHAR(80) NOT NULL DEFAULT '', ADD paid_at DATETIME NULL, ADD INDEX (pay_ref)");
        vc_set_setting('schema_version', 2);
    }
    if ($v < 3) {
        // Replace the example delivery areas with the owner's rider fare chart (1 January 2027) and show fees.
        // Skipped if the owner has already typed in their own areas.
        foreach (vc_zones() as $z) {
            if ($z[0] === 'n1' && $z[1] === 'Westlands, Parklands, Ngara, Kilimani, Hurlingham, South B & C') {
                $seed = json_decode((string) file_get_contents(__DIR__ . '/seed.json'), true);
                vc_set_setting('zones', $seed['zones']);
                vc_set_setting('show_fees', true);
                break;
            }
        }
        vc_set_setting('schema_version', 3);
    }
    if ($v < 4) {
        // The owner's delivery times (1 January 2027). Times the owner typed in themselves are kept.
        $times = ['o' => ['1 to 3 days', 'Sent by courier the same day you order'], 'p' => ['Ready in 2 hours', 'Ready to collect, no waiting']];
        $zones = vc_zones();
        foreach ($zones as &$z) {
            $t = $times[$z[4] ?? 'n'] ?? null;
            if ($t && $z[3] === $t[0]) $z[3] = $t[1];
        }
        unset($z);
        if ($zones) vc_set_setting('zones', $zones);
        vc_set_setting('schema_version', 4);
    }
    if ($v < 5) {
        // Nairobi rows go back to empty: the checkout then works out one short line from the time of day.
        $zones = vc_zones();
        foreach ($zones as &$z) if (str_starts_with((string) $z[3], 'Order 6 am to 6 pm, Monday to Saturday')) $z[3] = '';
        unset($z);
        if ($zones) vc_set_setting('zones', $zones);
        vc_set_setting('schema_version', 5);
    }
}

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function ksh($n): string
{
    return 'KSh ' . number_format((float) $n, 2);
}

function vc_setting(string $key, $default = null)
{
    $st = vc_db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : json_decode($v, true);
}

function vc_set_setting(string $key, $value): void
{
    $st = vc_db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $st->execute([$key, json_encode($value, JSON_UNESCAPED_UNICODE)]);
}

function vc_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('vcsess');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function vc_csrf(): string
{
    vc_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function vc_csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(vc_csrf()) . '">';
}

function vc_check_csrf(): void
{
    vc_session();
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!is_string($t) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(400);
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

function vc_admin(): ?array
{
    vc_session();
    if (empty($_SESSION['admin_id'])) return null;
    $st = vc_db()->prepare('SELECT id, email, name FROM admins WHERE id = ?');
    $st->execute([$_SESSION['admin_id']]);
    return $st->fetch() ?: null;
}

function vc_require_admin(): array
{
    $a = vc_installed() ? vc_admin() : null;
    if (!$a) {
        header('Location: /admin/login/');
        exit;
    }
    header('X-Robots-Tag: noindex');
    return $a;
}

function vc_json($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function vc_slug(string $s): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return $s !== '' ? $s : 'item';
}

function vc_phone_ok(string $v): bool
{
    return (bool) preg_match('/^(?:\+?254|0)(?:7|1)\d{8}$/', preg_replace('/[\s-]/', '', $v));
}

/* ---------- Catalogue ---------- */

function vc_products(bool $activeOnly = true): array
{
    $sql = 'SELECT id, data, price, active, sort FROM products' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, id';
    $out = [];
    foreach (vc_db()->query($sql) as $r) {
        $p = json_decode($r['data'], true) ?: [];
        $p['id'] = $r['id'];
        $p['p'] = (int) $r['price'];
        $p['active'] = (int) $r['active'];
        $out[] = $p;
    }
    return $out;
}

function vc_product(string $id): ?array
{
    $st = vc_db()->prepare('SELECT id, data, price, active FROM products WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) return null;
    $p = json_decode($r['data'], true) ?: [];
    $p['id'] = $r['id'];
    $p['p'] = (int) $r['price'];
    $p['active'] = (int) $r['active'];
    return $p;
}

function vc_cats(): array
{
    return vc_setting('categories', []);
}

function vc_zones(): array
{
    return vc_setting('zones', []);
}

function vc_zone(string $id): ?array
{
    foreach (vc_zones() as $z) if ($z[0] === $id) return $z;
    return null;
}

// Customers pick one place, sent as "zone|place". Returns [zone row, place name], or null if it is not on the list.
function vc_zone_pick(string $pick): ?array
{
    [$id, $place] = array_pad(explode('|', $pick, 2), 2, '');
    $z = vc_zone($id);
    if (!$z) return null;
    if (($z[4] ?? 'n') !== 'n') return [$z, $z[1]];
    return in_array($place, array_map('trim', explode(',', $z[1])), true) && $place !== '' ? [$z, $place] : null;
}

/* ---------- Discounts ---------- */

// Returns [discount row or null, error message].
function vc_discount_check(string $code, int $base): array
{
    $code = strtoupper(trim($code));
    if ($code === '') return [null, 'Please enter a code.'];
    $st = vc_db()->prepare('SELECT * FROM discounts WHERE code = ?');
    $st->execute([$code]);
    $d = $st->fetch();
    if (!$d) return [null, 'That code is not valid. Please check the spelling.'];
    if (!$d['active']) return [null, 'This code is no longer active.'];
    if ($d['expires'] && $d['expires'] < date('Y-m-d')) return [null, 'This code has expired.'];
    if ($d['max_uses'] && $d['used'] >= $d['max_uses']) return [null, 'This code has reached its usage limit.'];
    if ($base <= 0) return [null, 'Discount codes cannot be used on gift vouchers.'];
    if ($d['min_order'] && $base < $d['min_order']) return [null, 'This code needs an order of at least ' . ksh($d['min_order']) . ' (gift vouchers not counted).'];
    return [$d, ''];
}

function vc_discount_amount(array $d, int $base): int
{
    return $d['type'] === 'pct' ? (int) round($base * $d['value'] / 100) : min((int) $d['value'], $base);
}

const VC_STATUSES = [
    'awaiting_payment' => 'Awaiting payment',
    'paid' => 'Paid',
    'dispatched' => 'Dispatched',
    'delivered' => 'Delivered / collected',
    'cancelled' => 'Cancelled',
];

/* ---------- Paystack ---------- */

function vc_paystack(): ?array
{
    $k = vc_setting('paystack', null);
    return (is_array($k) && !empty($k['secret'])) ? $k : null;
}

function vc_paystack_call(string $method, string $path, ?array $body = null): array
{
    $k = vc_paystack();
    if (!$k) throw new RuntimeException('Paystack is not connected.');
    $ch = curl_init((getenv('VC_PAYSTACK_BASE') ?: 'https://api.paystack.co') . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $k['secret'], 'Content-Type: application/json'],
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j)) throw new RuntimeException('Could not reach Paystack. ' . $err);
    if (empty($j['status'])) throw new RuntimeException('Paystack said: ' . ($j['message'] ?? 'unknown error'));
    return $j['data'] ?? [];
}

function vc_site_url(): string
{
    $host = preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? 'virocloset.com');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https' : 'http') . '://' . $host;
}

// Starts a Paystack payment for an order and returns the page to send the customer to.
function vc_paystack_start(array $order): string
{
    $email = filter_var($order['email'], FILTER_VALIDATE_EMAIL) ? $order['email'] : preg_replace('/\D/', '', $order['phone']) . '@customers.virocloset.com';
    $ref = $order['order_no'] . '-' . bin2hex(random_bytes(3));
    $d = vc_paystack_call('POST', '/transaction/initialize', [
        'email' => $email,
        'amount' => (int) $order['total'] * 100,
        'currency' => 'KES',
        'reference' => $ref,
        'callback_url' => vc_site_url() . '/api/paystack-return.php',
        'channels' => $order['pay_method'] === 'card' ? ['card'] : ['mobile_money', 'card'],
        'metadata' => ['order_no' => $order['order_no'], 'phone' => $order['phone'], 'name' => $order['name']],
    ]);
    vc_db()->prepare('UPDATE orders SET pay_ref = ? WHERE id = ?')->execute([$ref, $order['id']]);
    return (string) $d['authorization_url'];
}

// Asks Paystack whether a payment went through, and marks the order paid. Returns the order.
function vc_paystack_confirm(string $ref): ?array
{
    $st = vc_db()->prepare('SELECT * FROM orders WHERE pay_ref = ?');
    $st->execute([$ref]);
    $o = $st->fetch();
    if (!$o) return null;
    if ($o['status'] !== 'awaiting_payment') return $o;
    $d = vc_paystack_call('GET', '/transaction/verify/' . rawurlencode($ref));
    if (($d['status'] ?? '') === 'success' && (int) ($d['amount'] ?? 0) >= (int) $o['total'] * 100 && strtoupper($d['currency'] ?? '') === 'KES') {
        $note = trim(($o['admin_note'] ?? '') . "\nPaid on Paystack (" . ($d['channel'] ?? '') . '), reference ' . $ref);
        vc_db()->prepare("UPDATE orders SET status = 'paid', paid_at = NOW(), admin_note = ? WHERE id = ? AND status = 'awaiting_payment'")->execute([$note, $o['id']]);
        $o['status'] = 'paid';
    }
    return $o;
}
