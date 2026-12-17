<?php
// One-time setup: connects the database, creates the tables and the first admin login.
// It switches itself off as soon as an admin exists.
declare(strict_types=1);
require dirname(__DIR__, 2) . '/vc.php';
require_once VC_APP_DIR . '/admin.php';
require_once VC_APP_DIR . '/install.php';

if (vc_installed()) {
    vc_admin_head('Setup');
    echo '<div class="login card"><h1>Already set up</h1><p>Your shop is connected. <a href="/admin/login/">Go to the admin log in</a>.</p></div>';
    vc_admin_foot();
    exit;
}

// A secret code in your hosting home folder proves you own this hosting.
$codeFile = vc_home() . '/virocloset-setup-code.txt';
if (!is_file($codeFile)) {
    @file_put_contents($codeFile, strtoupper(bin2hex(random_bytes(5))) . "\n");
    @chmod($codeFile, 0600);
}
$code = trim((string) @file_get_contents($codeFile));
$haveConfig = (bool) vc_config();
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    vc_check_csrf();
    $f = fn($k) => trim((string) ($_POST[$k] ?? ''));
    if ($code === '' || !hash_equals($code, strtoupper($f('code')))) {
        $err = 'The setup code is not right. Open virocloset-setup-code.txt in File Manager (your home folder) and copy the code.';
    } elseif (!filter_var($f('email'), FILTER_VALIDATE_EMAIL)) {
        $err = 'Please enter a valid email for your admin login.';
    } elseif (strlen((string) ($_POST['pass'] ?? '')) < 10) {
        $err = 'Please choose a password with at least 10 characters.';
    } elseif (($_POST['pass'] ?? '') !== ($_POST['pass2'] ?? '')) {
        $err = 'The two passwords are different.';
    } else {
        try {
            if ($haveConfig) {
                $db = vc_db();
            } else {
                $cfg = ['db_host' => $f('db_host') ?: 'localhost', 'db_name' => $f('db_name'), 'db_user' => $f('db_user'), 'db_pass' => (string) ($_POST['db_pass'] ?? '')];
                $db = vc_connect($cfg['db_host'], $cfg['db_name'], $cfg['db_user'], $cfg['db_pass']);
                $php = "<?php\n// ViroCloset shop settings. Keep this file private. Never upload it to GitHub.\nreturn " . var_export($cfg, true) . ";\n";
                if (@file_put_contents(vc_config_path(), $php) === false) throw new RuntimeException('Could not save the settings file in your home folder.');
                @chmod(vc_config_path(), 0600);
            }
            vc_install($db);
            if ((int) $db->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0) {
                $db->prepare('INSERT INTO admins (email, name, pass_hash) VALUES (?, ?, ?)')
                   ->execute([strtolower($f('email')), $f('name'), password_hash((string) $_POST['pass'], PASSWORD_DEFAULT)]);
            }
            @unlink($codeFile);
            vc_flash('Your shop is set up. Log in with the email and password you just chose.');
            vc_redirect('/admin/login/');
        } catch (PDOException $e) {
            $err = 'Could not connect to the database. Please check the database name, user and password (they usually start with your cPanel username and an underscore).';
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
}

vc_admin_head('Setup');
echo '<div class="card" style="max-width:640px;margin:30px auto"><h1>Set up your shop</h1>';
echo '<p>You only do this once. It connects the shop to its database and creates your admin login.</p>';
if ($err) echo '<div class="flash err">' . h($err) . '</div>';
echo '<form method="post" autocomplete="off">' . vc_csrf_field();
echo '<label for="code">Setup code <span class="hint">In cPanel File Manager, open your home folder (one level above public_html) and open <b>virocloset-setup-code.txt</b>.</span></label><input type="text" id="code" name="code" required>';
if (!$haveConfig) {
    echo '<h2>Database</h2><p class="hint">Create these in cPanel under <b>MySQL Database Wizard</b>, giving the user ALL PRIVILEGES.</p>';
    echo '<div class="row"><div><label for="db_name">Database name</label><input type="text" id="db_name" name="db_name" required placeholder="cpaneluser_shop" value="' . h($_POST['db_name'] ?? '') . '"></div>';
    echo '<div><label for="db_user">Database user</label><input type="text" id="db_user" name="db_user" required placeholder="cpaneluser_shopuser" value="' . h($_POST['db_user'] ?? '') . '"></div></div>';
    echo '<label for="db_pass">Database user password</label><input type="password" id="db_pass" name="db_pass" required>';
    echo '<input type="hidden" name="db_host" value="localhost">';
}
echo '<h2>Your admin login</h2><div class="row"><div><label for="name">Your name</label><input type="text" id="name" name="name" value="' . h($_POST['name'] ?? '') . '"></div>';
echo '<div><label for="email">Email</label><input type="email" id="email" name="email" required value="' . h($_POST['email'] ?? '') . '"></div></div>';
echo '<div class="row"><div><label for="pass">Password <span class="hint">At least 10 characters</span></label><input type="password" id="pass" name="pass" required autocomplete="new-password"></div>';
echo '<div><label for="pass2">Type it again</label><input type="password" id="pass2" name="pass2" required autocomplete="new-password"></div></div>';
echo '<p><button class="btn">Set up my shop</button></p></form></div>';
vc_admin_foot();
