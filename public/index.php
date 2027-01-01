<?php
// The shop. Products, categories and delivery fees come from the database.
declare(strict_types=1);
require __DIR__ . '/vc.php';
require_once VC_APP_DIR . '/google.php';

if (!vc_installed()) {
    readfile(VC_APP_DIR . '/coming-soon.html');
    exit;
}

$products = vc_products();
$reviews = [];
foreach (vc_db()->query('SELECT product_id, name, rating, body, created_at FROM reviews WHERE approved = 1 ORDER BY created_at DESC') as $r) {
    $reviews[$r['product_id']][] = ['name' => $r['name'], 'r' => (int) $r['rating'], 't' => $r['body'], 'd' => substr($r['created_at'], 0, 10)];
}

// A product address like /product/ankle-socks-black/ opens that product, with its own title for Google.
$open = null;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (preg_match('#^/product/([^/]+)/?$#', $path, $m)) {
    foreach ($products as $p) {
        if (trim((string) ($p['url'] ?? ''), '/') === 'product/' . $m[1] || $p['id'] === $m[1]) { $open = $p; break; }
    }
    if (!$open) http_response_code(404);
}

$feesHidden = !vc_setting('show_fees', false);
$data = [
    'cats' => vc_cats(),
    'products' => $products,
    'zones' => $feesHidden ? array_map(fn($z) => [$z[0], $z[1], 0, $z[3], $z[4]], vc_zones()) : vc_zones(),
    'feesHidden' => $feesHidden,
    'reviews' => $reviews,
    'open' => $open['id'] ?? null,
    'openSize' => is_string($_GET['size'] ?? null) ? $_GET['size'] : null,
    'csrf' => vc_csrf(),
    'paystack' => (bool) vc_paystack(),
    'cod' => (bool) vc_setting('cod', false),
];

$html = file_get_contents(VC_APP_DIR . '/shop.html');
$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$html = str_replace('<script>/*VC_DATA*/</script>', '<script>window.VC=' . $json . ';</script>', $html);
if ($open) {
    $t = $open['mt'] ?? ($open['n'] . ' | Viro Closet Kenya');
    $d = $open['md'] ?? ($open['short'] ?? '');
    $html = preg_replace('#<title>.*?</title>#s', '<title>' . h($t) . '</title>', $html, 1);
    $html = preg_replace('#<meta name="description" content="[^"]*">#', '<meta name="description" content="' . h($d) . '">', $html, 1);
}
$html = str_replace('</head>', vc_google_head() . ($open ? vc_product_jsonld($open) : '') . '</head>', $html);
header('Content-Type: text/html; charset=utf-8');
echo $html;
