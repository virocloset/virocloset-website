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
        return (int) vc_db()->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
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
