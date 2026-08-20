<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/monitor_engine.php';
require_once dirname(__DIR__) . '/includes/auto_monitor.php';

require_login();

$pageTitle = 'Dashboard';
require_once dirname(__DIR__) . '/includes/header.php';

$stats = [
    'total' => 0,
    'up' => 0,
    'down' => 0,
    'unknown' => 0,
];

$countRes = $conn->query("SELECT status, COUNT(*) AS c FROM websites GROUP BY status");
while ($row = $countRes->fetch_assoc()) {
    $stats['total'] += (int) $row['c'];
    $key = strtolower($row['status']);
    if (isset($stats[$key])) {
        $stats[$key] = (int) $row['c'];
    }
}

$search = trim($_GET['q'] ?? '');
$filter = $_GET['filter'] ?? 'all';
$allowedFilters = ['all', 'up', 'down', 'today', 'week'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

$sql = 'SELECT * FROM websites WHERE 1=1';
$types = '';
$params = [];

if ($search !== '') {
    $sql .= ' AND (name LIKE ? OR url LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}

if ($filter === 'up') {
    $sql .= " AND status = 'UP'";
} elseif ($filter === 'down') {
    $sql .= " AND status = 'DOWN'";
} elseif ($filter === 'today') {
    $sql .= ' AND last_checked >= CURDATE()';
} elseif ($filter === 'week') {
    $sql .= ' AND last_checked >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
}

$sql .= ' ORDER BY last_checked IS NULL DESC, last_checked DESC';

$stmt = $conn->prepare($sql);
stmt_bind_params($stmt, $types, $params);
$stmt->execute();
$websites = $stmt->get_result();

$recentAlerts = $conn->query(
    "SELECT a.*, w.name AS website_name, w.url
     FROM alerts a
     LEFT JOIN websites w ON w.id = a.website_id
     ORDER BY a.sent_at DESC
     LIMIT 8"
);

$recentLogs = $conn->query(
    "SELECT l.*, w.name AS website_name
     FROM logs l
     INNER JOIN websites w ON w.id = l.website_id
     ORDER BY l.checked_at DESC
     LIMIT 8"
);
?>

<div class="stat-grid">
    <div class="stat-card">
        <span>Total websites</span>
        <strong><?php echo (int) $stats['total']; ?></strong>
    </div>
    <div class="stat-card stat-up">
        <span>UP</span>
        <strong><?php echo (int) $stats['up']; ?></strong>
    </div>
    <div class="stat-card stat-down">
        <span>DOWN</span>
        <strong><?php echo (int) $stats['down']; ?></strong>
    </div>
    <div class="stat-card">
        <span>Not checked yet</span>
        <strong><?php echo (int) $stats['unknown']; ?></strong>
    </div>
</div>

<div class="live-banner<?php echo $autoRunning ? '' : ' live-banner-warn'; ?>">
    <div>
        <?php if ($autoRunning): ?>
            <strong>Automatic Telegram monitor is running.</strong>
            Last background check: <?php echo $lastAuto ? h(format_datetime($lastAuto)) : 'starting...'; ?>.
            DOWN alerts, still-DOWN reminders, and UP recovery are sent even if this page is closed.
        <?php else: ?>
            <strong>Automatic Telegram monitor is OFF.</strong>
            Alerts will not send unless you start it.
            Open <a href="settings.php">Settings</a> and click <strong>Start automatic monitor</strong>,
            or double-click <code>start_auto_monitor.bat</code>.
        <?php endif; ?>
    </div>
    <div class="live-actions">
        <a class="btn btn-accent" href="dashboard.php">Refresh status</a>
    </div>
</div>
<?php if (!$telegramReady): ?>
    <div class="alert alert-error">Telegram is not configured. Open Settings and save Bot Token + Chat ID, then send a test message.</div>
<?php elseif ($telegramError !== '' && !$alertNotes): ?>
    <div class="alert alert-error">Telegram send failed: <?php echo h($telegramError); ?>. The system will retry automatically while the site stays DOWN.</div>
<?php elseif ($telegramOk && !$alertNotes): ?>
    <div class="alert alert-success">Last Telegram delivery: <?php echo h(format_datetime($telegramOk)); ?></div>
<?php endif; ?>

<div class="toolbar">
    <form class="filter-form" method="get">
        <input type="text" name="q" placeholder="Search name or URL" value="<?php echo h($search); ?>">
        <select name="filter">
            <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All websites</option>
            <option value="up" <?php echo $filter === 'up' ? 'selected' : ''; ?>>UP only</option>
            <option value="down" <?php echo $filter === 'down' ? 'selected' : ''; ?>>DOWN only</option>
            <option value="today" <?php echo $filter === 'today' ? 'selected' : ''; ?>>Checked today</option>
            <option value="week" <?php echo $filter === 'week' ? 'selected' : ''; ?>>Last 7 days</option>
        </select>
        <button type="submit" class="btn btn-primary">Search</button>
        <a class="btn" href="dashboard.php">Reset</a>
    </form>
</div>

<div class="card">
    <div class="card-head">
        <h2>Monitoring dashboard</h2>
        <div>
            <a class="btn" href="status_page.php">Status page</a>
            <a class="btn btn-primary" href="website_form.php">Add website</a>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Website</th>
                    <th>URL</th>
                    <th>Status</th>
                    <th>HTTP</th>
                    <th>Response time</th>
                    <th>Last checked</th>
                    <th>Interval</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($websites->num_rows === 0): ?>
                <tr><td colspan="8" class="empty">No websites found. Add one to start monitoring.</td></tr>
            <?php else: ?>
                <?php while ($site = $websites->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo h($site['name']); ?></td>
                        <td><a href="<?php echo h($site['url']); ?>" target="_blank" rel="noopener"><?php echo h($site['url']); ?></a></td>
                        <td>
                            <?php echo status_badge($site['status'], $site['is_slow']); ?>
                            <?php if (strtoupper((string) $site['status']) === 'DOWN' && !empty($site['last_error'])): ?>
                                <div class="muted small"><?php echo h($site['last_error']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo !empty($site['last_http_code']) ? h(http_code_label($site['last_http_code'])) : '—'; ?></td>
                        <td><?php echo format_ms($site['response_time']); ?></td>
                        <td><?php echo h(format_datetime($site['last_checked'])); ?></td>
                        <td><?php echo (int) $site['interval_minutes']; ?> min</td>
                        <td class="actions">
                            <form method="post" action="check_now.php">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="id" value="<?php echo (int) $site['id']; ?>">
                                <input type="hidden" name="redirect" value="dashboard.php">
                                <button class="btn btn-sm" type="submit">Check</button>
                            </form>
                            <a class="btn btn-sm" href="website_form.php?id=<?php echo (int) $site['id']; ?>">Edit</a>
                            <a class="btn btn-sm" href="logs.php?website_id=<?php echo (int) $site['id']; ?>">Logs</a>
                            <a class="btn btn-sm btn-danger" href="website_delete.php?id=<?php echo (int) $site['id']; ?>&amp;back=dashboard.php">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="split">
    <div class="card">
        <div class="card-head"><h2>Recent alerts</h2></div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Website</th>
                        <th>Time</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($recentAlerts->num_rows === 0): ?>
                    <tr><td colspan="3" class="empty">No alerts yet.</td></tr>
                <?php else: ?>
                    <?php while ($alert = $recentAlerts->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo status_badge($alert['alert_type'] === 'SLOW' ? 'UP' : $alert['alert_type'], $alert['alert_type'] === 'SLOW'); ?></td>
                            <td><?php echo h($alert['website_name'] ?: 'Deleted website'); ?></td>
                            <td><?php echo h(format_datetime($alert['sent_at'])); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-head"><h2>Latest monitoring activity</h2></div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Website</th>
                        <th>Status</th>
                        <th>Time</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($recentLogs->num_rows === 0): ?>
                    <tr><td colspan="3" class="empty">No checks yet. Run the monitor or wait for cron.</td></tr>
                <?php else: ?>
                    <?php while ($log = $recentLogs->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo h($log['website_name']); ?></td>
                            <td><?php echo status_badge($log['status'], $log['is_slow']); ?></td>
                            <td><?php echo h(format_datetime($log['checked_at'])); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
