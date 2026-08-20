<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/monitor_engine.php';
require_once dirname(__DIR__) . '/includes/auto_monitor.php';

require_login();

$error = '';
$testResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid request. Please try again.';
    } else {
        $action = $_POST['action'] ?? 'save';

        if ($action === 'telegram') {
            $token = trim($_POST['telegram_bot_token'] ?? '');
            $chatId = trim($_POST['telegram_chat_id'] ?? '');
            set_setting('telegram_bot_token', $token);
            set_setting('telegram_chat_id', $chatId);
            ensure_auto_monitor_running();
            $beat = admin_page_heartbeat(true);
            $extra = '';
            foreach ($beat['notes'] as $note) {
                $extra .= ' ' . $note['text'];
            }
            $down = (int) ($beat['summary']['down'] ?? 0);
            if ($down > 0 && empty($beat['notes'])) {
                $extra .= ' ' . $down . ' site(s) are DOWN. Telegram was not sent this time (already notified, or reminder not due yet).';
            }
            flash_set('success', 'Telegram settings saved. All websites were checked now.' . $extra);
            redirect('settings.php');
        }

        if ($action === 'monitor') {
            $slow = (int) ($_POST['slow_threshold_ms'] ?? 3000);
            $timeout = (int) ($_POST['http_timeout'] ?? 15);
            $remind = (int) ($_POST['down_remind_minutes'] ?? 5);
            if ($slow < 500 || $slow > 60000) {
                $error = 'Slow threshold must be between 500 and 60000 ms.';
            } elseif ($timeout < 5 || $timeout > 60) {
                $error = 'HTTP timeout must be between 5 and 60 seconds.';
            } elseif ($remind < 0 || $remind > 60) {
                $error = 'DOWN reminder must be between 0 and 60 minutes (0 = only once).';
            } else {
                set_setting('slow_threshold_ms', (string) $slow);
                set_setting('http_timeout', (string) $timeout);
                set_setting('down_remind_minutes', (string) $remind);
                flash_set('success', 'Monitoring settings saved.');
                redirect('settings.php');
            }
        }

        if ($action === 'password') {
            $current = $_POST['current_password'] ?? '';
            $new = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            $adminRow = find_admin_by_username($_SESSION['admin_username']);

            if (!$adminRow || !password_verify($current, $adminRow['password'])) {
                $error = 'Current password is incorrect.';
            } elseif (strlen($new) < 6) {
                $error = 'New password must be at least 6 characters.';
            } elseif ($new !== $confirm) {
                $error = 'Password confirmation does not match.';
            } else {
                update_admin_password((int) $adminRow['id'], $new);
                flash_set('success', 'Password changed.');
                redirect('settings.php');
            }
        }

        if ($action === 'test_telegram') {
            $testResult = telegram_send(
                "TEST: Website Monitor is connected.\nTime: " . date('Y-m-d H:i:s')
            );
            if (!empty($testResult['ok'])) {
                flash_set('success', 'Test message sent to Telegram.');
                redirect('settings.php');
            } else {
                $error = 'Telegram test failed: ' . ($testResult['error'] ?? 'Unknown error');
            }
        }

        if ($action === 'start_auto') {
            $result = start_auto_monitor();
            $beat = admin_page_heartbeat(true);
            $msg = $result['message'];
            foreach ($beat['notes'] as $note) {
                $msg .= ' ' . $note['text'];
            }
            flash_set(!empty($result['ok']) ? 'success' : 'error', $msg);
            redirect('settings.php');
        }

        if ($action === 'stop_auto') {
            $result = stop_auto_monitor();
            flash_set('success', $result['message']);
            redirect('settings.php');
        }

        if ($action === 'check_all') {
            ensure_auto_monitor_running();
            $beat = admin_page_heartbeat(true);
            $down = (int) ($beat['summary']['down'] ?? 0);
            $checked = (int) ($beat['summary']['checked'] ?? 0);
            $msg = 'Checked ' . $checked . ' site(s). DOWN: ' . $down . '.';
            foreach ($beat['notes'] as $note) {
                $msg .= ' ' . $note['text'];
            }
            if ($down > 0 && empty($beat['notes'])) {
                $msg .= ' Telegram was not sent this time (already notified, or reminder not due yet).';
            }
            $failed = false;
            foreach ($beat['notes'] as $note) {
                if (empty($note['ok'])) {
                    $failed = true;
                }
            }
            flash_set($failed ? 'error' : 'success', $msg);
            redirect('settings.php');
        }
    }
}

$pageTitle = 'Settings';
require_once dirname(__DIR__) . '/includes/header.php';

$botToken = get_setting('telegram_bot_token');
$chatId = get_setting('telegram_chat_id');
$slow = get_setting('slow_threshold_ms', '3000');
$timeout = get_setting('http_timeout', '15');
$remind = get_setting('down_remind_minutes', '5');
$autoRunning = auto_monitor_is_running();
$lastAuto = get_setting('last_auto_check', '');
$cronUrl = monitor_web_cron_url();
$cpanelCron = cpanel_cron_command();
$isCpanel = hosting_uses_cron();
$cronStale = ($lastAuto === '' || (time() - strtotime($lastAuto)) > 120);
?>

<?php if ($error): ?>
    <div class="alert alert-error"><?php echo h($error); ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <h2>Automatic Telegram alerts</h2>
        <?php if ($autoRunning): ?>
            <span class="badge badge-up">Running</span>
        <?php else: ?>
            <span class="badge badge-down">Stopped</span>
        <?php endif; ?>
    </div>
    <?php if ($isCpanel): ?>
        <?php if ($cronStale): ?>
            <div class="alert alert-error">
                Automatic checks are not running in the background. If you close this page, Telegram will <strong>not</strong> send when a site goes DOWN.
                Add a cPanel Cron Job now (step below).
            </div>
        <?php endif; ?>
        <p>This server will <strong>not</strong> keep checking after you close the dashboard unless cPanel Cron is added.</p>
        <ol>
            <li>cPanel → <strong>Cron Jobs</strong></li>
            <li>Common Settings: <strong>Once Per Minute</strong></li>
            <li>Paste this command:</li>
        </ol>
        <code class="code-block"><?php echo h($cpanelCron); ?></code>
        <p class="muted">That URL is also: <a href="<?php echo h($cronUrl); ?>" target="_blank" rel="noopener"><?php echo h($cronUrl); ?></a></p>
    <?php else: ?>
        <p>This runs in the background on this computer. You can close the dashboard. Telegram DOWN / STILL DOWN / UP messages will still send if the computer stays on.</p>
    <?php endif; ?>
    <p class="muted">Last automatic check: <?php echo $lastAuto ? h(format_datetime($lastAuto)) : 'Never — start the monitor'; ?></p>
    <p><strong>Currently DOWN: <?php echo (int) ($liveCheck['down'] ?? 0); ?></strong> · UP <?php echo (int) ($liveCheck['up'] ?? 0); ?></p>
    <div class="form-actions">
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="start_auto">
            <button class="btn btn-accent" type="submit">Start automatic monitor</button>
        </form>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="stop_auto">
            <button class="btn" type="submit">Stop</button>
        </form>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="check_all">
            <button class="btn btn-primary" type="submit">Check all websites now</button>
        </form>
    </div>
    <p class="muted">Click <strong>Start automatic monitor</strong> once. It also installs a Windows task that checks every 1 minute. After reboot, click Start again or run <code>install_windows_task.bat</code>.</p>
</div>

<div class="split">
    <div class="card">
        <div class="card-head"><h2>Telegram alerts</h2></div>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="telegram">
            <label>
                Bot token
                <input type="text" name="telegram_bot_token" value="<?php echo h($botToken); ?>" placeholder="123456:ABC-DEF...">
            </label>
            <label>
                Chat ID
                <input type="text" name="telegram_chat_id" value="<?php echo h($chatId); ?>" placeholder="123456789">
            </label>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Save Telegram</button>
            </div>
        </form>
        <form method="post" class="inline-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="test_telegram">
            <button class="btn" type="submit">Send test message</button>
        </form>
    </div>

    <div class="card">
        <div class="card-head"><h2>Monitoring options</h2></div>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="monitor">
            <label>
                Slow response threshold (ms)
                <input type="number" name="slow_threshold_ms" min="500" max="60000" value="<?php echo h($slow); ?>">
            </label>
            <label>
                HTTP timeout (seconds)
                <input type="number" name="http_timeout" min="5" max="60" value="<?php echo h($timeout); ?>">
            </label>
            <label>
                Repeat Telegram while DOWN (minutes)
                <input type="number" name="down_remind_minutes" min="0" max="60" value="<?php echo h($remind); ?>">
            </label>
            <p class="muted">First DOWN is sent immediately. Then a STILL DOWN reminder is sent every N minutes until the site recovers. Use 0 to send only once.</p>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Save options</button>
            </div>
        </form>
    </div>
</div>

<div class="split">
    <div class="card">
        <div class="card-head"><h2>Change password</h2></div>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="password">
            <label>
                Current password
                <div class="password-wrap">
                    <input type="password" name="current_password" id="current_password" required>
                    <button type="button" class="link-btn" data-toggle-password="current_password">Show</button>
                </div>
            </label>
            <label>
                New password
                <input type="password" name="new_password" required minlength="6">
            </label>
            <label>
                Confirm new password
                <input type="password" name="confirm_password" required minlength="6">
            </label>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Update password</button>
            </div>
        </form>
    </div>

    <div class="card">
        <div class="card-head"><h2>cPanel Cron / auto check</h2></div>
        <p>On cPanel, add a Cron Job every minute so Telegram sends while the admin page is closed:</p>
        <code class="code-block"><?php echo h($cpanelCron); ?></code>
        <p>Or open this URL every minute (browser / wget):</p>
        <code class="code-block"><?php echo h($cronUrl); ?></code>
        <p class="muted">Forgot-password recovery key is <code>RECOVERY_KEY</code> in <code>config/config.php</code>.</p>
    </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
