<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/monitor_engine.php';
require_once dirname(__DIR__) . '/includes/auto_monitor.php';

require_login();

$pageTitle = 'Websites';
require_once dirname(__DIR__) . '/includes/header.php';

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

$sql .= ' ORDER BY name ASC';
$stmt = $conn->prepare($sql);
stmt_bind_params($stmt, $types, $params);
$stmt->execute();
$websites = $stmt->get_result();
?>

<div class="live-banner">
    <div>
        <?php if (!empty($liveCheck['empty'])): ?>
            <strong>No websites yet.</strong> Add one, then refresh to check live status.
        <?php else: ?>
            <strong>Live check:</strong>
            <?php echo (int) $liveCheck['checked']; ?> site(s) just probed —
            UP <?php echo (int) $liveCheck['up']; ?>,
            DOWN <?php echo (int) $liveCheck['down']; ?>.
            Refresh this page anytime to update status. If a site is DOWN, Telegram is sent from this page too.
        <?php endif; ?>
    </div>
    <a class="btn btn-accent" href="websites.php">Refresh status</a>
</div>
<?php if (!$telegramReady): ?>
    <div class="alert alert-error">Telegram is not configured. Open Settings and save Bot Token + Chat ID, then send a test message.</div>
<?php elseif ($telegramError !== '' && !$alertNotes): ?>
    <div class="alert alert-error">Telegram send failed: <?php echo h($telegramError); ?></div>
<?php endif; ?>

<div class="toolbar">
    <form class="filter-form" method="get">
        <input type="text" name="q" placeholder="Search by name or URL" value="<?php echo h($search); ?>">
        <select name="filter">
            <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All websites</option>
            <option value="up" <?php echo $filter === 'up' ? 'selected' : ''; ?>>UP only</option>
            <option value="down" <?php echo $filter === 'down' ? 'selected' : ''; ?>>DOWN only</option>
            <option value="today" <?php echo $filter === 'today' ? 'selected' : ''; ?>>Checked today</option>
            <option value="week" <?php echo $filter === 'week' ? 'selected' : ''; ?>>Last 7 days</option>
        </select>
        <button type="submit" class="btn btn-primary">Filter</button>
        <a class="btn" href="websites.php">Reset</a>
    </form>
    <a class="btn btn-primary" href="website_form.php">Add website</a>
</div>

<div class="card">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Name</th>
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
                <tr><td colspan="8" class="empty">No websites match this filter.</td></tr>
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
                                <input type="hidden" name="redirect" value="websites.php">
                                <button class="btn btn-sm" type="submit">Check</button>
                            </form>
                            <a class="btn btn-sm" href="website_form.php?id=<?php echo (int) $site['id']; ?>">Edit</a>
                            <a class="btn btn-sm btn-danger" href="website_delete.php?id=<?php echo (int) $site['id']; ?>">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
