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
        $stage = 'connect';
        try {
            if (!extension_loaded('pdo_mysql')) {
                throw new RuntimeException('Your hosting has the MySQL connector for PHP switched off. In cPanel, open "Select PHP Version" (or "PHP Selector"), click Extensions, tick pdo_mysql and mysqli, save, then try again.');
            }
            if ($haveConfig) {
                $db = vc_db();
            } else {
                $cfg = ['db_host' => 'localhost', 'db_name' => $f('db_name'), 'db_user' => $f('db_user'), 'db_pass' => trim((string) ($_POST['db_pass'] ?? ''))];
                $db = vc_setup_connect($cfg);
                $stage = 'save';
                $php = "<?php\n// ViroCloset shop settings. Keep this file private. Never upload it to GitHub.\nreturn " . var_export($cfg, true) . ";\n";
                if (@file_put_contents(vc_config_path(), $php) === false) {
                    throw new RuntimeException('The database works, but the shop could not save its settings file in your home folder. Please contact Namecheap support and ask them to check that PHP can write to your home folder.');
                }
                @chmod(vc_config_path(), 0600);
            }
            $stage = 'install';
            vc_install($db);
            $stage = 'admin';
            if ((int) $db->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0) {
                $db->prepare('INSERT INTO admins (email, name, pass_hash) VALUES (?, ?, ?)')
                   ->execute([strtolower($f('email')), $f('name'), password_hash((string) $_POST['pass'], PASSWORD_DEFAULT)]);
            }
            @unlink($codeFile);
            vc_flash('Your shop is set up. Log in with the email and password you just chose.');
            vc_redirect('/admin/login/');
        } catch (PDOException $e) {
            error_log('Setup ' . $stage . ' failed: ' . $e->getMessage());
            $err = vc_setup_error($e, $stage);
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
}

// Connects with what was typed. If the cPanel prefix (e.g. "abcd_") was left off, tries again with it.
function vc_setup_connect(array &$cfg): PDO
{
    $prefix = basename(vc_home()) . '_';
    $tries = [[$cfg['db_name'], $cfg['db_user']]];
    if (!str_starts_with($cfg['db_name'], $prefix) || !str_starts_with($cfg['db_user'], $prefix)) {
        $tries[] = [str_starts_with($cfg['db_name'], $prefix) ? $cfg['db_name'] : $prefix . $cfg['db_name'], str_starts_with($cfg['db_user'], $prefix) ? $cfg['db_user'] : $prefix . $cfg['db_user']];
    }
    $first = null;
    foreach (['localhost', '127.0.0.1'] as $host) {
        foreach ($tries as [$name, $user]) {
            try {
                $db = vc_connect($host, $name, $user, $cfg['db_pass']);
                $cfg = ['db_host' => $host, 'db_name' => $name, 'db_user' => $user, 'db_pass' => $cfg['db_pass']];
                return $db;
            } catch (PDOException $e) {
                $first = $first ?? $e;
            }
        }
    }
    throw $first;
}

// Turns a database error into plain words. Never shows the password.
function vc_setup_error(PDOException $e, string $stage): string
{
    $code = (int) ($e->errorInfo[1] ?? 0);
    if (!$code && preg_match('/\[(\d{4})\]/', $e->getMessage(), $m)) $code = (int) $m[1];
    if ($stage === 'connect') {
        switch ($code) {
            case 1045: return 'The database said the user name or password is wrong. Click "Show password" to check what you pasted. If unsure, go to cPanel › MySQL Databases, scroll to "Current Users", click "Change Password" next to the user, set a new one, and paste that here.';
            case 1044: return 'The password is right, but this user is not allowed into that database, or the database name is not exactly right. Check the name in cPanel › MySQL Databases ("Current Databases"). Then, In cPanel › MySQL Databases, under "Add User To Database", pick the user and the database, click Add, tick ALL PRIVILEGES and save.';
            case 1049: return 'There is no database with that name. Copy the exact name from cPanel › MySQL Databases ("Current Databases"), including the part before the underscore.';
            case 2002: case 2003: case 2006: return 'The shop could not reach the database server. Please try again in a minute. If it keeps happening, ask Namecheap support whether MySQL is running on your hosting.';
        }
        return 'Could not connect to the database (error ' . ($code ?: 'unknown') . '). Please check the database name, user and password exactly as cPanel shows them.';
    }
    if ($stage === 'install') {
        if (in_array($code, [1044, 1142, 1227], true)) {
            return 'Connected, but this user is not allowed to create tables. In cPanel › MySQL Databases, under "Add User To Database", add the user to the database again and tick ALL PRIVILEGES.';
        }
        return 'Connected, but creating the shop\'s tables failed (error ' . ($code ?: 'unknown') . '). Please send Claude a screenshot of this message.';
    }
    return 'Connected, but creating your admin login failed (error ' . ($code ?: 'unknown') . '). Please send Claude a screenshot of this message.';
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
    echo '<label for="db_pass">Database user password</label><input type="password" id="db_pass" name="db_pass" required autocomplete="off">';
    echo '<label style="font-weight:400"><input type="checkbox" onclick="document.getElementById(\'db_pass\').type=this.checked?\'text\':\'password\'"> Show password</label>';
    echo '<input type="hidden" name="db_host" value="localhost">';
}
echo '<h2>Your admin login</h2><div class="row"><div><label for="name">Your name</label><input type="text" id="name" name="name" value="' . h($_POST['name'] ?? '') . '"></div>';
echo '<div><label for="email">Email</label><input type="email" id="email" name="email" required value="' . h($_POST['email'] ?? '') . '"></div></div>';
echo '<div class="row"><div><label for="pass">Password <span class="hint">At least 10 characters</span></label><input type="password" id="pass" name="pass" required autocomplete="new-password"></div>';
echo '<div><label for="pass2">Type it again</label><input type="password" id="pass2" name="pass2" required autocomplete="new-password"></div></div>';
echo '<p><button class="btn">Set up my shop</button></p></form></div>';
vc_admin_foot();
