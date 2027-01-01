<?php
// The product list that Google Merchant Center reads once a day (virocloset.com/google-feed.xml).
declare(strict_types=1);
require __DIR__ . '/vc.php';
require_once VC_APP_DIR . '/google.php';
if (!vc_installed()) { http_response_code(503); exit; }
header('Content-Type: application/xml; charset=utf-8');
echo vc_google_feed();
