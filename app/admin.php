<?php
// Page layout for the admin area.
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function vc_admin_head(string $title, ?array $admin = null, string $active = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');
    header('X-Robots-Tag: noindex');
    $nav = [
        'orders' => 'Orders', 'products' => 'Products', 'categories' => 'Categories', 'zones' => 'Delivery fees',
        'discounts' => 'Discount codes', 'reviews' => 'Reviews', 'subscribers' => 'Newsletter', 'payments' => 'Payments', 'google' => 'Google', 'account' => 'My account',
    ];
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' | Viro Closet admin</title>';
    echo '<link rel="icon" href="/img/logo-black.png"><style>' . vc_admin_css() . '</style></head><body>';
    echo '<header class="top"><a href="/admin/" class="brand"><img src="/img/logo-black.png" alt="Viro Closet"><span>Admin</span></a>';
    if ($admin) {
        echo '<nav>';
        foreach ($nav as $k => $v) echo '<a href="/admin/?p=' . $k . '"' . ($active === $k ? ' class="on"' : '') . '>' . $v . '</a>';
        echo '</nav><div class="who"><a href="/" target="_blank">View shop ↗</a><form method="post" action="/admin/logout.php">' . vc_csrf_field() . '<button class="lnk">Log out</button></form></div>';
    }
    echo '</header><main>';
    foreach (vc_flash_take() as [$type, $msg]) echo '<div class="flash ' . h($type) . '">' . h($msg) . '</div>';
}

function vc_admin_foot(): void
{
    echo '</main></body></html>';
}

function vc_flash(string $msg, string $type = 'ok'): void
{
    vc_session();
    $_SESSION['flash'][] = [$type, $msg];
}

function vc_flash_take(): array
{
    vc_session();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function vc_redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function vc_admin_css(): string
{
    return <<<CSS
*{box-sizing:border-box}body{margin:0;font-family:Karla,Arial,sans-serif;color:#222;background:#f6f6f6;font-size:15px}
a{color:#000}.top{background:#fff;border-bottom:1px solid #e5e5e5;display:flex;flex-wrap:wrap;align-items:center;gap:12px 24px;padding:10px 24px}
.brand{display:flex;align-items:center;gap:10px;text-decoration:none;font-weight:700;letter-spacing:.06em;text-transform:uppercase;font-size:13px}.brand img{height:44px}
nav{display:flex;flex-wrap:wrap;gap:4px;flex:1}nav a{padding:8px 12px;text-decoration:none;border-radius:4px;font-size:14px}nav a.on,nav a:hover{background:#000;color:#fff}
.who{display:flex;gap:14px;align-items:center;font-size:14px}.who form{margin:0}
main{max-width:1180px;margin:0 auto;padding:24px}h1{font-weight:600;font-size:26px;margin:0 0 18px}h2{font-size:18px;margin:26px 0 10px}
.card{background:#fff;border:1px solid #e5e5e5;padding:20px;margin-bottom:18px}
table{width:100%;border-collapse:collapse;background:#fff}th,td{text-align:left;padding:10px;border-bottom:1px solid #eee;vertical-align:top}th{font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#666;background:#fafafa}
label{display:block;font-weight:700;font-size:13px;margin:12px 0 4px}.hint{font-weight:400;color:#777;font-size:13px}
input[type=text],input[type=email],input[type=password],input[type=number],input[type=date],input[type=search],select,textarea{width:100%;padding:10px;border:1px solid #ccc;font:inherit;background:#fff;border-radius:2px}
textarea{min-height:90px}.row{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:0 16px}
.btn{display:inline-block;background:#000;color:#fff;border:2px solid #000;padding:10px 18px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none;border-radius:2px}
.btn.out{background:#fff;color:#000}.btn.red{background:#b00020;border-color:#b00020}.btn.sm{padding:5px 10px;font-size:13px}
.lnk{background:none;border:0;padding:0;font:inherit;color:#000;text-decoration:underline;cursor:pointer}
.flash{padding:12px 16px;margin-bottom:16px;border-left:4px solid #1b7f3b;background:#eaf6ee}.flash.err{border-color:#b00020;background:#fdecee}
.pill{display:inline-block;padding:2px 8px;border-radius:20px;font-size:12px;font-weight:700;background:#eee}
.pill.awaiting_payment{background:#fff1c7}.pill.paid{background:#d7f0de}.pill.dispatched{background:#dbe8fb}.pill.delivered{background:#e6e6e6}.pill.cancelled{background:#fbdada}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:18px}.stat{background:#fff;border:1px solid #e5e5e5;padding:16px}.stat b{display:block;font-size:24px}
.muted{color:#777}.thumb{width:48px;height:48px;object-fit:cover;background:#eee;display:block}.right{text-align:right}
.toolbar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px}.toolbar form{display:flex;gap:8px;margin:0}
.gprev{border:1px solid #e5e5e5;padding:14px;background:#fff;max-width:620px}.gprev .t{color:#1a0dab;font-size:19px}.gprev .u{color:#006621;font-size:13px}.gprev .d{color:#545454;font-size:14px}
.login{max-width:400px;margin:60px auto}
@media(max-width:700px){main{padding:14px}.top{padding:10px 14px}td,th{padding:8px 6px}.hide-m{display:none}}
CSS;
}
