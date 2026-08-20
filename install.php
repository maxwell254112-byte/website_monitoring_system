<?php
/**
 * First-time installer for XAMPP / local PHP + MySQL
 */

$lockFile = __DIR__ . '/config/installed.lock';
$configFile = __DIR__ . '/config/config.php';
$schemaFile = __DIR__ . '/sql/schema.sql';

$alreadyInstalled = is_file($lockFile);
$error = '';
$success = false;

function install_h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function write_config_file($path, $host, $name, $user, $pass)
{
    $host = addslashes($host);
    $name = addslashes($name);
    $user = addslashes($user);
    $pass = addslashes($pass);
    $cron = bin2hex(random_bytes(8));
    $recovery = 'monitor-reset-' . date('Y');

    $content = <<<PHP
<?php
/**
 * Application configuration
 * Edit these values for your local XAMPP / MySQL setup.
 */

define('DB_HOST', '{$host}');
define('DB_NAME', '{$name}');
define('DB_USER', '{$user}');
define('DB_PASS', '{$pass}');

define('APP_NAME', 'Website Monitor');
define('APP_URL', '');
define('APP_TIMEZONE', 'Asia/Shanghai');

/** Secret used by cron.php?key=YOUR_CRON_SECRET */
define('CRON_SECRET', '{$cron}');

/** Used on the Forgot Password page to set a new admin password */
define('RECOVERY_KEY', '{$recovery}');

define('SESSION_NAME', 'wms_admin');

date_default_timezone_set(APP_TIMEZONE);

PHP;

    if (file_put_contents($path, $content) === false) {
        throw new RuntimeException('Could not write config/config.php. Check folder permissions.');
    }
}

function run_sql_file(mysqli $mysqli, $sql)
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $parts = array_filter(array_map('trim', explode(';', $sql)));
    foreach ($parts as $part) {
        if ($part === '') {
            continue;
        }
        if (preg_match('/^\s*(CREATE DATABASE|USE)\b/i', $part)) {
            continue;
        }
        $mysqli->query($part);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyInstalled) {
    $dbHost = trim($_POST['db_host'] ?? 'localhost');
    $dbName = trim($_POST['db_name'] ?? 'website_monitor');
    $dbUser = trim($_POST['db_user'] ?? 'root');
    $dbPass = $_POST['db_pass'] ?? '';
    $adminUser = trim($_POST['admin_user'] ?? 'admin');
    $adminPass = $_POST['admin_pass'] ?? '';
    $adminPass2 = $_POST['admin_pass2'] ?? '';

    try {
        if ($dbHost === '' || $dbName === '' || $dbUser === '') {
            throw new RuntimeException('Please fill in database host, name, and username.');
        }
        if ($adminUser === '' || $adminPass === '') {
            throw new RuntimeException('Please create an admin username and password.');
        }
        if (strlen($adminPass) < 6) {
            throw new RuntimeException('Admin password must be at least 6 characters.');
        }
        if ($adminPass !== $adminPass2) {
            throw new RuntimeException('Admin password confirmation does not match.');
        }
        if (!is_file($schemaFile)) {
            throw new RuntimeException('Missing sql/schema.sql');
        }
        if (!function_exists('mysqli_connect')) {
            throw new RuntimeException('PHP mysqli extension is not enabled.');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is not enabled (required for website checks and Telegram).');
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $mysqli = new mysqli($dbHost, $dbUser, $dbPass);
        $mysqli->set_charset('utf8mb4');

        $safeDb = $mysqli->real_escape_string($dbName);
        $mysqli->query("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $mysqli->select_db($dbName);

        run_sql_file($mysqli, file_get_contents($schemaFile));

        $hash = password_hash($adminPass, PASSWORD_DEFAULT);
        $stmt = $mysqli->prepare('SELECT id FROM admins WHERE username = ? LIMIT 1');
        $stmt->bind_param('s', $adminUser);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($exists) {
            $stmt = $mysqli->prepare('UPDATE admins SET password = ? WHERE username = ?');
            $stmt->bind_param('ss', $hash, $adminUser);
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $mysqli->prepare('INSERT INTO admins (username, password) VALUES (?, ?)');
            $stmt->bind_param('ss', $adminUser, $hash);
            $stmt->execute();
            $stmt->close();
        }

        write_config_file($configFile, $dbHost, $dbName, $dbUser, $dbPass);
        file_put_contents($lockFile, date('c'));
        $alreadyInstalled = true;
        $success = true;
        $mysqli->close();
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$dbHost = $_POST['db_host'] ?? 'localhost';
$dbName = $_POST['db_name'] ?? 'website_monitor';
$dbUser = $_POST['db_user'] ?? 'root';
$adminUser = $_POST['admin_user'] ?? 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Install | Website Monitor</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
    <div class="auth-card install-card">
        <div class="brand auth-brand">
            <div class="brand-mark">WM</div>
            <div>
                <strong>Website Monitor</strong>
                <span>XAMPP installer</span>
            </div>
        </div>

        <?php if ($success || $alreadyInstalled): ?>
            <div class="alert alert-success">Installation complete. You can login to the admin panel.</div>
            <p><a class="btn btn-primary btn-block" href="admin/login.php">Go to admin login</a></p>
            <p class="muted">To reinstall later, delete <code>config/installed.lock</code>.</p>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo install_h($error); ?></div>
            <?php endif; ?>
            <form method="post" autocomplete="off">
                <h3>Database</h3>
                <label>Host <input type="text" name="db_host" value="<?php echo install_h($dbHost); ?>" required></label>
                <label>Database name <input type="text" name="db_name" value="<?php echo install_h($dbName); ?>" required></label>
                <label>Username <input type="text" name="db_user" value="<?php echo install_h($dbUser); ?>" required></label>
                <label>Password <input type="password" name="db_pass" value=""></label>

                <h3>Admin account</h3>
                <label>Admin username <input type="text" name="admin_user" value="<?php echo install_h($adminUser); ?>" required></label>
                <label>
                    Admin password
                    <div class="password-wrap">
                        <input type="password" name="admin_pass" id="admin_pass" required minlength="6">
                        <button type="button" class="link-btn" data-toggle-password="admin_pass">Show</button>
                    </div>
                </label>
                <label>Confirm password <input type="password" name="admin_pass2" required minlength="6"></label>
                <button type="submit" class="btn btn-primary btn-block">Install</button>
            </form>
        <?php endif; ?>
    </div>
    <script src="assets/js/app.js"></script>
</body>
</html>
