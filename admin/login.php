<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$needsSetup = admin_count() === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid request. Please try again.';
    } elseif ($needsSetup) {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if ($username === '' || $password === '') {
            $error = 'Please enter username and password.';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Password confirmation does not match.';
        } else {
            $id = create_admin($username, $password);
            login_admin(['id' => $id, 'username' => $username]);
            flash_set('success', 'Admin account created. Please change the password later in Settings if needed.');
            redirect('dashboard.php');
        }
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'Please enter username and password.';
        } else {
            $admin = find_admin_by_username($username);
            if (!$admin || !password_verify($password, $admin['password'])) {
                $error = 'Invalid username or password.';
            } else {
                login_admin($admin);
                redirect('dashboard.php');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | <?php echo h(APP_NAME); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-body">
    <div class="auth-card">
        <div class="brand auth-brand">
            <div class="brand-mark">WM</div>
            <div>
                <strong>Website Monitor</strong>
                <span>Admin login only</span>
            </div>
        </div>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo h($error); ?></div>
        <?php endif; ?>
        <?php if ($needsSetup): ?>
            <div class="alert alert-success">No admin yet. Create the first account, then change the password in Settings.</div>
            <form method="post" autocomplete="off">
                <?php echo csrf_field(); ?>
                <label>
                    Username
                    <input type="text" name="username" value="<?php echo h($_POST['username'] ?? ''); ?>" required autofocus>
                </label>
                <label>
                    Password
                    <div class="password-wrap">
                        <input type="password" name="password" id="password" required minlength="6">
                        <button type="button" class="link-btn" data-toggle-password="password">Show</button>
                    </div>
                </label>
                <label>
                    Confirm password
                    <input type="password" name="confirm_password" required minlength="6">
                </label>
                <button type="submit" class="btn btn-primary btn-block">Create admin</button>
            </form>
        <?php else: ?>
            <form method="post" autocomplete="off">
                <?php echo csrf_field(); ?>
                <label>
                    Username
                    <input type="text" name="username" value="<?php echo h($_POST['username'] ?? ''); ?>" required autofocus>
                </label>
                <label>
                    Password
                    <div class="password-wrap">
                        <input type="password" name="password" id="password" required>
                        <button type="button" class="link-btn" data-toggle-password="password">Show</button>
                    </div>
                </label>
                <button type="submit" class="btn btn-primary btn-block">Login</button>
            </form>
            <p class="auth-footer"><a href="forgot_password.php">Forgot password?</a></p>
        <?php endif; ?>
    </div>
    <script src="../assets/js/app.js"></script>
</body>
</html>
