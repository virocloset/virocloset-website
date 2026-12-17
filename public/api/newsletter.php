<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vc.php';
require_once VC_APP_DIR . '/api.php';
$in = vc_api_input();
vc_rate_limit('news', 5, 3600);
$email = strtolower(vc_str($in['email'] ?? '', 190));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) vc_json(['error' => 'Please enter a valid email address.'], 422);
vc_db()->prepare('INSERT IGNORE INTO subscribers (email) VALUES (?)')->execute([$email]);
vc_json(['ok' => true]);
