<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/vc.php';
require_once VC_APP_DIR . '/admin.php';

if (!vc_installed()) vc_redirect('/admin/setup/');
vc_session();
if (vc_admin()) vc_redirect('/admin/');

$err = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    vc_check_csrf();
    $db = vc_db();
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '?', 0, 64);
    $db->prepare('DELETE FROM login_attempts WHERE at < (NOW() - INTERVAL 1 DAY)')->execute();
    $st = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND at > (NOW() - INTERVAL 15 MINUTE)');
    $st->execute([$ip]);
    if ((int) $st->fetchColumn() >= 5) {
        $err = 'Too many wrong tries. Please wait 15 minutes and try again.';
    } else {
        $st = $db->prepare('SELECT id, pass_hash FROM admins WHERE email = ?');
        $st->execute([strtolower(trim((string) ($_POST['email'] ?? '')))]);
        $a = $st->fetch();
        if ($a && password_verify((string) ($_POST['password'] ?? ''), $a['pass_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $a['id'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            if (password_needs_rehash($a['pass_hash'], PASSWORD_DEFAULT)) {
                $db->prepare('UPDATE admins SET pass_hash = ? WHERE id = ?')->execute([password_hash((string) $_POST['password'], PASSWORD_DEFAULT), $a['id']]);
            }
            $db->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
            vc_redirect('/admin/');
        }
        $db->prepare('INSERT INTO login_attempts (ip) VALUES (?)')->execute([$ip]);
        $err = 'Wrong email or password.';
    }
}

vc_admin_head('Log in');
echo '<div class="login card"><h1>Admin log in</h1>';
if ($err) echo '<div class="flash err">' . h($err) . '</div>';
echo '<form method="post">' . vc_csrf_field() .
    '<label for="email">Email</label><input type="email" id="email" name="email" autocomplete="username" required value="' . h($_POST['email'] ?? '') . '">' .
    '<label for="password">Password</label><input type="password" id="password" name="password" autocomplete="current-password" required>' .
    '<p><button class="btn">Log in</button></p></form></div>';
vc_admin_foot();
