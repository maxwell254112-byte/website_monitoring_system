<?php
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid request. Please try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $recoveryKey = trim($_POST['recovery_key'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($username === '' || $recoveryKey === '' || $password === '' || $confirm === '') {
            $error = 'Please fill in all fields.';
        } elseif ($recoveryKey !== RECOVERY_KEY) {
            $error = 'Recovery key is incorrect. Check config/config.php.';
        } elseif (strlen($password) < 6) {
            $error = 'New password must be at least 6 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Password confirmation does not match.';
        } else {
            $admin = find_admin_by_username($username);
            if (!$admin) {
                $error = 'Admin username not found.';
            } else {
                update_admin_password((int) $admin['id'], $password);
                $success = 'Password updated. You can now login.';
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
    <title>Forgot Password | <?php echo h(APP_NAME); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-body">
    <div class="auth-card">
        <div class="brand auth-brand">
            <div class="brand-mark">WM</div>
            <div>
                <strong>Reset password</strong>
                <span>Use the recovery key from config.php</span>
            </div>
        </div>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo h($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo h($success); ?></div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
            <?php echo csrf_field(); ?>
            <label>
                Admin username
                <input type="text" name="username" value="<?php echo h($_POST['username'] ?? ''); ?>" required>
            </label>
            <label>
                Recovery key
                <input type="password" name="recovery_key" required>
            </label>
            <label>
                New password
                <div class="password-wrap">
                    <input type="password" name="password" id="new_password" required>
                    <button type="button" class="link-btn" data-toggle-password="new_password">Show</button>
                </div>
            </label>
            <label>
                Confirm password
                <input type="password" name="confirm_password" required>
            </label>
            <button type="submit" class="btn btn-primary btn-block">Reset password</button>
        </form>
        <p class="auth-footer"><a href="login.php">Back to login</a></p>
    </div>
    <script src="../assets/js/app.js"></script>
</body>
</html>
