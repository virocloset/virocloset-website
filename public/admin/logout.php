<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vc.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    vc_check_csrf();
    $_SESSION = [];
    session_destroy();
}
header('Location: /admin/login/');
