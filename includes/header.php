<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/monitor_engine.php';
require_once __DIR__ . '/auto_monitor.php';

require_login();

$admin = current_admin();
$pageTitle = $pageTitle ?? 'Dashboard';
$flash = flash_get();
$formPages = ['settings.php', 'website_form.php', 'website_delete.php', 'forgot_password.php'];
$showAutoRefresh = !in_array(current_page(), $formPages, true);

if (empty($skipAdminHeartbeat)) {
    $adminHeartbeat = admin_page_heartbeat();
    $liveCheck = $adminHeartbeat['summary'];
    $alertNotes = $adminHeartbeat['notes'];
    $autoRunning = $adminHeartbeat['auto_running'];
    $telegramReady = $adminHeartbeat['telegram_ready'];
    $telegramError = $adminHeartbeat['telegram_error'];
    $telegramOk = $adminHeartbeat['telegram_ok'];
    $lastAuto = $adminHeartbeat['last_auto'];
} else {
    $liveCheck = $liveCheck ?? current_status_summary();
    $alertNotes = $alertNotes ?? [];
    $autoRunning = $autoRunning ?? auto_monitor_is_running();
    $telegramReady = $telegramReady ?? (trim((string) get_setting('telegram_bot_token', '')) !== ''
        && trim((string) get_setting('telegram_chat_id', '')) !== '');
    $telegramError = $telegramError ?? trim((string) get_setting('telegram_last_error', ''));
    $telegramOk = $telegramOk ?? get_setting('telegram_last_ok', '');
    $lastAuto = $lastAuto ?? get_setting('last_auto_check', '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($pageTitle); ?> | <?php echo h(APP_NAME); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body data-heartbeat="1">
<div class="app">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark">WM</div>
            <div>
                <strong>Website Monitor</strong>
                <span>Admin panel</span>
            </div>
        </div>
        <nav class="nav">
            <a class="<?php echo nav_active('dashboard.php'); ?>" href="dashboard.php">Dashboard</a>
            <a class="<?php echo nav_active('websites.php'); ?>" href="websites.php">Websites</a>
            <a class="<?php echo nav_active('website_form.php'); ?>" href="website_form.php">Add website</a>
            <a class="<?php echo nav_active('status_page.php'); ?>" href="status_page.php">Status page</a>
            <a class="<?php echo nav_active('logs.php'); ?>" href="logs.php">Monitoring logs</a>
            <a class="<?php echo nav_active('settings.php'); ?>" href="settings.php">Settings</a>
            <a href="logout.php">Logout</a>
        </nav>
    </aside>
    <div class="main">
        <header class="topbar">
            <h1><?php echo h($pageTitle); ?></h1>
            <div class="topbar-user">
                <?php if ($showAutoRefresh): ?>
                    <label class="check-inline">
                        Auto refresh
                        <select data-auto-refresh>
                            <option value="0">Off</option>
                            <option value="15">Every 15s</option>
                            <option value="30">Every 30s</option>
                            <option value="60">Every 60s</option>
                        </select>
                    </label>
                <?php endif; ?>
                Signed in as <strong><?php echo h($admin['username']); ?></strong>
            </div>
        </header>
        <div class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?php echo h($flash['type']); ?>"><?php echo h($flash['message']); ?></div>
            <?php endif; ?>
            <div id="heartbeat-banner"></div>
            <?php foreach ($alertNotes as $note): ?>
                <div class="alert <?php echo !empty($note['ok']) ? 'alert-success' : 'alert-error'; ?>"><?php echo h($note['text']); ?></div>
            <?php endforeach; ?>
            <?php if ((int) ($liveCheck['down'] ?? 0) > 0 && !$alertNotes): ?>
                <div class="alert alert-error">
                    <?php echo (int) $liveCheck['down']; ?> website(s) currently DOWN.
                    Telegram is sent from Settings and every admin page. If you did not get a message, click Check all websites now.
                </div>
            <?php endif; ?>
