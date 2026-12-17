<?php
// Loads the shop's private code, which sits next to public_html in the folder "virocloset-app".
declare(strict_types=1);
if (!defined('VC_APP_DIR')) define('VC_APP_DIR', dirname(__DIR__) . '/virocloset-app');
require_once VC_APP_DIR . '/bootstrap.php';
