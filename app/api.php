<?php
// Shared start for the shop's small web services (order, discount, review, newsletter).
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function vc_api_input(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') vc_json(['error' => 'Not allowed.'], 405);
    if (!vc_installed()) vc_json(['error' => 'The shop is not open yet.'], 503);
    vc_session();
    $t = $_SERVER['HTTP_X_CSRF'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string) $t)) {
        vc_json(['error' => 'Your page is out of date. Please refresh the page and try again.'], 400);
    }
    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in)) vc_json(['error' => 'Bad request.'], 400);
    return $in;
}

function vc_str($v, int $max): string
{
    return mb_substr(trim(is_string($v) ? $v : ''), 0, $max);
}

// Simple limit so nobody can flood the shop with fake orders or reviews.
function vc_rate_limit(string $what, int $max, int $seconds): void
{
    vc_session();
    $now = time();
    $k = 'rl_' . $what;
    $_SESSION[$k] = array_values(array_filter($_SESSION[$k] ?? [], fn($t) => $t > $now - $seconds));
    if (count($_SESSION[$k]) >= $max) vc_json(['error' => 'Too many tries. Please wait a few minutes and try again.'], 429);
    $_SESSION[$k][] = $now;
}
