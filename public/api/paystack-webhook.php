<?php
// Paystack tells us here when a payment succeeds, even if the customer closes their browser.
declare(strict_types=1);
require dirname(__DIR__) . '/vc.php';
$body = file_get_contents('php://input') ?: '';
if (!vc_installed() || !($k = vc_paystack())) { http_response_code(503); exit; }
$sig = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
if (!is_string($sig) || !hash_equals(hash_hmac('sha512', $body, $k['secret']), $sig)) { http_response_code(401); exit; }
$e = json_decode($body, true);
if (($e['event'] ?? '') === 'charge.success' && !empty($e['data']['reference'])) {
    try {
        vc_paystack_confirm((string) $e['data']['reference']);
    } catch (Throwable $ex) {
        error_log('Paystack webhook: ' . $ex->getMessage());
        http_response_code(500);
        exit;
    }
}
http_response_code(200);
echo 'ok';
