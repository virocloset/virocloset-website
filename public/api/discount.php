<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vc.php';
require_once VC_APP_DIR . '/api.php';
$in = vc_api_input();
vc_rate_limit('disc', 20, 600);
[$d, $err] = vc_discount_check(vc_str($in['code'] ?? '', 40), max(0, (int) ($in['base'] ?? 0)));
if (!$d) vc_json(['error' => $err], 422);
vc_json(['code' => $d['code'], 'type' => $d['type'], 'val' => (int) $d['value'], 'min' => (int) $d['min_order'], 'exp' => (string) $d['expires'], 'limit' => 0, 'used' => 0, 'on' => 1]);
