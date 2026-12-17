<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vc.php';
require_once VC_APP_DIR . '/api.php';
$in = vc_api_input();
vc_rate_limit('rev', 5, 3600);
$id = vc_str($in['id'] ?? '', 40);
$name = vc_str($in['name'] ?? '', 120);
$text = vc_str($in['text'] ?? '', 2000);
$rating = (int) ($in['rating'] ?? 0);
if (!vc_product($id)) vc_json(['error' => 'Product not found.'], 404);
if ($name === '' || mb_strlen($text) < 3 || $rating < 1 || $rating > 5) vc_json(['error' => 'Please add your name, a rating and a few words.'], 422);
vc_db()->prepare('INSERT INTO reviews (product_id, name, rating, body) VALUES (?, ?, ?, ?)')->execute([$id, $name, $rating, $text]);
vc_json(['ok' => true]);
