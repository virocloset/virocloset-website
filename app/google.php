<?php
// Google Analytics, Google Ads and Google Merchant Center.
// The owner pastes the IDs in admin > Google. Nothing is sent to Google until they do.
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

const VC_GPC = [
    'socks' => 'Apparel & Accessories > Clothing > Underwear & Socks > Socks',
    'boxers' => 'Apparel & Accessories > Clothing > Underwear & Socks > Underwear',
    'undershirts' => 'Apparel & Accessories > Clothing > Underwear & Socks > Undershirts',
    'vests' => 'Apparel & Accessories > Clothing > Underwear & Socks > Undershirts',
    'ties' => 'Apparel & Accessories > Clothing Accessories > Neckties',
    'belts' => 'Apparel & Accessories > Clothing Accessories > Belts',
    'caps' => 'Apparel & Accessories > Clothing Accessories > Hats',
];
const VC_PHOTO_MIN = 250;  // smaller photos are left out of the product list
const VC_PHOTO_GOOD = 500; // Google asks for this from 31 January 2027

function vc_google(): array
{
    $g = vc_setting('google', []);
    return (is_array($g) ? $g : []) + ['ga' => '', 'ads' => '', 'verify' => ''];
}

/* The owner may paste the bare code or the whole snippet Google shows. These pick out the code, or return null. */

function vc_google_pick_ga(string $s): ?string
{
    return preg_match('/\bG-[A-Z0-9]{6,15}\b/i', $s, $m) ? strtoupper($m[0]) : null;
}

function vc_google_pick_ads(string $s): ?string
{
    return preg_match('#\bAW-\d{6,15}/[A-Za-z0-9_-]{6,60}#', $s, $m) ? $m[0] : null;
}

function vc_google_pick_verify(string $s): ?string
{
    if (preg_match('/content\s*=\s*["\']([A-Za-z0-9_-]{20,100})["\']/', $s, $m)) return $m[1];
    return preg_match('/^(?:google-site-verification=)?([A-Za-z0-9_-]{20,100})$/', trim($s), $m) ? $m[1] : null;
}

function vc_js($v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

// Goes in the <head> of customer pages.
function vc_google_head(): string
{
    $g = vc_google();
    $out = $g['verify'] !== '' ? '<meta name="google-site-verification" content="' . h($g['verify']) . "\">\n" : '';
    $ids = array_values(array_filter([$g['ga'], explode('/', $g['ads'])[0]]));
    if (!$ids) return $out;
    $out .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . h($ids[0]) . "\"></script>\n";
    $out .= '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}';
    // Visitors from Europe and the UK must agree first, and the shop has no consent box, so no cookies for them.
    $out .= "gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',region:['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE','IS','LI','NO','GB','CH']});";
    $out .= "gtag('js',new Date());";
    foreach ($ids as $id) $out .= "gtag('config'," . vc_js($id) . ');';
    return $out . "</script>\n";
}

// Tells Analytics and Ads about a paid order. No name, phone, email or address is ever sent.
function vc_google_purchase(array $order): string
{
    $g = vc_google();
    if ($g['ga'] === '' && $g['ads'] === '') return '';
    // Only soon after payment, so opening an old link again does not count as a new sale.
    $st = vc_db()->prepare('SELECT COUNT(*) FROM orders WHERE id = ? AND paid_at > NOW() - INTERVAL 1 DAY');
    $st->execute([$order['id']]);
    if (!$st->fetchColumn()) return '';
    $items = [];
    $st = vc_db()->prepare('SELECT product_id, name, size, qty, unit_price, gift FROM order_items WHERE order_id = ?');
    $st->execute([$order['id']]);
    foreach ($st as $i) {
        $x = ['item_id' => $i['product_id'], 'item_name' => $i['name'], 'price' => (int) $i['unit_price'], 'quantity' => (int) $i['qty']];
        if ($i['size'] !== '' && !$i['gift']) $x['item_variant'] = $i['size'];
        $items[] = $x;
    }
    if (!$items) {
        $d = json_decode((string) $order['details'], true) ?: [];
        $items[] = ['item_id' => 'subscription', 'item_name' => 'Subscription: ' . ($d['package'] ?? 'box'), 'price' => (int) $order['total'], 'quantity' => 1];
    }
    $sale = ['transaction_id' => $order['order_no'], 'value' => (int) $order['total'], 'currency' => 'KES'];
    $js = '';
    if ($g['ga'] !== '') {
        $ev = $sale + ['send_to' => $g['ga'], 'shipping' => (int) $order['delivery'], 'items' => $items];
        if ($order['discount_code'] !== '') $ev['coupon'] = $order['discount_code'];
        $js .= "gtag('event','purchase'," . vc_js($ev) . ');';
    }
    if ($g['ads'] !== '') $js .= "gtag('event','conversion'," . vc_js($sale + ['send_to' => $g['ads']]) . ');';
    return '<script>(function(){var k=' . vc_js('vcl_sale_' . $order['order_no']) . ';try{if(localStorage.getItem(k))return;localStorage.setItem(k,1)}catch(e){}' . $js . '})()</script>';
}

/* ---------- Product list for Merchant Center ---------- */

function vc_product_link(array $p): string
{
    $u = trim((string) ($p['url'] ?? ''), '/');
    return vc_site_url() . '/' . ($u !== '' ? $u : 'product/' . $p['id']) . '/';
}

function vc_product_text(array $p): string
{
    return trim(strip_tags(implode("\n\n", array_filter(array_merge([(string) ($p['short'] ?? '')], (array) ($p['long'] ?? []))))));
}

// Google needs a colour for clothing. Product names already say it, e.g. "Boat Socks – Brown, navy polka dot".
function vc_product_colour(string $name): string
{
    if (preg_match('/multi-?colou?red|mixed colou?rs?|assorted/i', $name)) return 'Multicolour';
    preg_match_all('/\b(black|white|grey|gray|navy|(?:light |dark )?(?:blue|brown|green)|cream|beige|khaki|red|maroon|burgundy|pink|purple|yellow|mustard|orange|charcoal|silver|gold|tan)\b/i', $name, $m);
    return implode('/', array_slice(array_unique(array_map(fn($c) => ucfirst(strtolower($c)), $m[1])), 0, 3));
}

// Returns [can go to Google?, message for the owner].
function vc_google_check(array $p): array
{
    if (($p['k'] ?? '') === 'voucher') return [false, 'Not sent: gift vouchers are spent in the shop only'];
    if (empty($p['img'])) return [false, 'Not sent: needs a real photo'];
    $size = @getimagesize(VC_PUBLIC_DIR . '/' . ltrim($p['img'], '/'));
    if (!$size) return [false, 'Not sent: the photo could not be read'];
    $dim = $size[0] . ' × ' . $size[1];
    if (min($size[0], $size[1]) < VC_PHOTO_MIN) return [false, "Not sent: photo too small ($dim)"];
    if (vc_product_text($p) === '') return [false, 'Not sent: needs a description'];
    if (vc_product_colour((string) $p['n']) === '') return [true, 'Sent, but add the colour to the product name'];
    if (min($size[0], $size[1]) < VC_PHOTO_GOOD) return [true, "Sent, but replace the photo ($dim). Google wants at least 500 × 500 from 31 January 2027"];
    return [true, 'Ready'];
}

function vc_google_feed(): string
{
    // Written by hand so it works even where the hosting has no XML add-on.
    $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>'
        . '<title>Viro Closet</title><link>' . $e(vc_site_url()) . "/</link><description>Men's fashion accessories</description>\n";
    $cats = [];
    foreach (vc_cats() as $c) {
        $cats[$c['id']] = $c['n'];
        foreach ($c['s'] as $s) $cats[$c['id'] . '/' . $s['id']] = $c['n'] . ' > ' . $s['n'];
    }
    foreach (vc_products() as $p) {
        if (!vc_google_check($p)[0]) continue;
        $sizes = ($p['k'] ?? '') === 'socks' ? [$p['size'] ?? 'One size (40–45)'] : ($p['s'] ?? ['']);
        $many = count($sizes) > 1;
        foreach ($sizes as $size) {
            // One entry per size, as Google asks. They are tied together by item_group_id.
            $f = [
                'id' => $many ? substr($p['id'], 0, 40) . '-' . vc_slug($size) : $p['id'],
                'title' => mb_substr($p['n'] . ($many ? ' – ' . $size : ''), 0, 150),
                'description' => mb_substr(vc_product_text($p), 0, 5000),
                'link' => vc_product_link($p) . ($many ? '?size=' . rawurlencode($size) : ''),
                'image_link' => vc_site_url() . '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($p['img'], '/')))),
                'price' => number_format($p['p'], 2, '.', '') . ' KES',
                'availability' => 'in_stock',
                'condition' => 'new',
                'identifier_exists' => 'no',
                'google_product_category' => VC_GPC[$p['k'] ?? ''] ?? 'Apparel & Accessories',
                'product_type' => $cats[$p['cat'] ?? ''] ?? '',
                'color' => vc_product_colour((string) $p['n']),
                'size' => $size,
                'gender' => 'male',
                'age_group' => 'adult',
                'item_group_id' => $many ? $p['id'] : '',
            ];
            $out .= '<item>';
            foreach ($f as $k => $v) if ($v !== '') $out .= "<g:$k>" . $e($v) . "</g:$k>";
            $out .= "</item>\n";
        }
    }
    return $out . '</channel></rss>';
}

// Product details in the form Google reads, so the price on the page matches the product list.
function vc_product_jsonld(array $p): string
{
    if (($p['k'] ?? '') === 'voucher') return '';
    $d = [
        '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['n'], 'sku' => $p['id'],
        'description' => vc_product_text($p), 'url' => vc_product_link($p),
        'offers' => ['@type' => 'Offer', 'price' => $p['p'], 'priceCurrency' => 'KES', 'availability' => 'https://schema.org/InStock', 'itemCondition' => 'https://schema.org/NewCondition', 'url' => vc_product_link($p)],
    ];
    if (!empty($p['img'])) $d['image'] = vc_site_url() . '/' . ltrim($p['img'], '/');
    return '<link rel="canonical" href="' . h(vc_product_link($p)) . "\">\n" . '<script type="application/ld+json">' . vc_js($d) . "</script>\n";
}
