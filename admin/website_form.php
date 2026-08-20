<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/monitor_engine.php';
require_once dirname(__DIR__) . '/includes/auto_monitor.php';

require_login();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$site = [
    'name' => '',
    'url' => '',
    'interval_minutes' => 5,
];

if ($id > 0) {
    $found = get_website_by_id($id);
    if (!$found) {
        flash_set('error', 'Website not found.');
        redirect('websites.php');
    }
    $site = $found;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid request. Please try again.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $url = normalize_url($_POST['url'] ?? '');
        $interval = (int) ($_POST['interval_minutes'] ?? 5);

        if ($name === '' || $url === '') {
            $error = 'Name and URL are required.';
        } elseif (!filter_var($url, FILTER_VALIDATE_URL)) {
            $error = 'Please enter a valid URL (example: https://example.com).';
        } elseif ($interval < 1 || $interval > 1440) {
            $error = 'Interval must be between 1 and 1440 minutes.';
        } else {
            $oldUrl = normalize_url((string) ($site['url'] ?? ''));
            if ($id > 0) {
                if ($oldUrl !== $url) {
                    $stmt = $conn->prepare(
                        "UPDATE websites
                         SET name = ?, url = ?, interval_minutes = ?,
                             status = 'UNKNOWN', last_notified_status = NULL, last_alert_at = NULL, last_error = NULL
                         WHERE id = ?"
                    );
                } else {
                    $stmt = $conn->prepare('UPDATE websites SET name = ?, url = ?, interval_minutes = ? WHERE id = ?');
                }
                $stmt->bind_param('ssii', $name, $url, $interval, $id);
                $stmt->execute();
                $stmt->close();
                $savedId = $id;
                $prefix = 'Website updated. ';
            } else {
                $stmt = $conn->prepare('INSERT INTO websites (name, url, interval_minutes) VALUES (?, ?, ?)');
                $stmt->bind_param('ssi', $name, $url, $interval);
                $stmt->execute();
                $savedId = (int) $stmt->insert_id;
                $stmt->close();
                $prefix = 'Website added. ';
            }

            ensure_auto_monitor_running();
            $fresh = get_website_by_id($savedId);
            $out = process_website_check($fresh, true);
            [$flashType, $flashMsg] = check_result_flash($out);
            flash_set($flashType, $prefix . $flashMsg);
            redirect('websites.php');
        }

        $site['name'] = $name;
        $site['url'] = $url;
        $site['interval_minutes'] = $interval;
    }
}

$pageTitle = $id > 0 ? 'Edit website' : 'Add website';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="card form-card">
    <form method="post">
        <?php echo csrf_field(); ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo h($error); ?></div>
        <?php endif; ?>
        <label>
            Website name
            <input type="text" name="name" value="<?php echo h($site['name']); ?>" required placeholder="My company site">
        </label>
        <label>
            Website URL
            <input type="text" name="url" value="<?php echo h($site['url']); ?>" required placeholder="https://example.com">
        </label>
        <label>
            Monitoring interval (minutes)
            <input type="number" name="interval_minutes" min="1" max="1440" value="<?php echo (int) $site['interval_minutes']; ?>" required>
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?php echo $id ? 'Save changes' : 'Add website'; ?></button>
            <a class="btn" href="websites.php">Cancel</a>
        </div>
        <p class="muted">After save, the site is checked immediately. If it is DOWN, a Telegram alert is sent now.</p>
        </div>
    </form>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
