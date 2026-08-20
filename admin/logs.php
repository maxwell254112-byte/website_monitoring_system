<?php
$pageTitle = 'Monitoring logs';
require_once dirname(__DIR__) . '/includes/header.php';

$search = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'all';
$changeOnly = isset($_GET['changes']) && $_GET['changes'] === '1';
$websiteId = isset($_GET['website_id']) ? (int) $_GET['website_id'] : 0;
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$allowedStatus = ['all', 'UP', 'DOWN'];
if (!in_array($status, $allowedStatus, true)) {
    $status = 'all';
}

$where = ' WHERE 1=1';
$types = '';
$params = [];

if ($websiteId > 0) {
    $where .= ' AND l.website_id = ?';
    $types .= 'i';
    $params[] = $websiteId;
}

if ($search !== '') {
    $where .= ' AND (w.name LIKE ? OR w.url LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}

if ($status === 'UP' || $status === 'DOWN') {
    $where .= ' AND l.status = ?';
    $types .= 's';
    $params[] = $status;
}

if ($changeOnly) {
    $where .= ' AND l.is_status_change = 1';
}

$countSql = 'SELECT COUNT(*) AS c FROM logs l INNER JOIN websites w ON w.id = l.website_id' . $where;
$countStmt = $conn->prepare($countSql);
stmt_bind_params($countStmt, $types, $params);
$countStmt->execute();
$total = (int) $countStmt->get_result()->fetch_assoc()['c'];
$countStmt->close();

$sql = 'SELECT l.*, w.name AS website_name, w.url
        FROM logs l
        INNER JOIN websites w ON w.id = l.website_id'
        . $where .
        ' ORDER BY l.checked_at DESC, l.id DESC
        LIMIT ? OFFSET ?';

$types2 = $types . 'ii';
$params2 = $params;
$params2[] = $perPage;
$params2[] = $offset;

$stmt = $conn->prepare($sql);
stmt_bind_params($stmt, $types2, $params2);
$stmt->execute();
$logs = $stmt->get_result();

$queryBase = 'logs.php?q=' . urlencode($search) . '&status=' . urlencode($status) . '&website_id=' . $websiteId . ($changeOnly ? '&changes=1' : '');
?>

<div class="toolbar">
    <form class="filter-form" method="get">
        <input type="text" name="q" placeholder="Search website name or URL" value="<?php echo h($search); ?>">
        <select name="status">
            <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All status</option>
            <option value="UP" <?php echo $status === 'UP' ? 'selected' : ''; ?>>UP</option>
            <option value="DOWN" <?php echo $status === 'DOWN' ? 'selected' : ''; ?>>DOWN</option>
        </select>
        <label class="check-inline">
            <input type="checkbox" name="changes" value="1" <?php echo $changeOnly ? 'checked' : ''; ?>>
            Status changes only
        </label>
        <?php if ($websiteId): ?>
            <input type="hidden" name="website_id" value="<?php echo $websiteId; ?>">
        <?php endif; ?>
        <button type="submit" class="btn btn-primary">Filter</button>
        <a class="btn" href="logs.php">Reset</a>
    </form>
</div>

<div class="card">
    <div class="card-head">
        <h2>Full history logs</h2>
        <span class="muted"><?php echo (int) $total; ?> records</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Website</th>
                    <th>Status</th>
                    <th>Response time</th>
                    <th>HTTP</th>
                    <th>Checked at</th>
                    <th>Change</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($logs->num_rows === 0): ?>
                <tr><td colspan="6" class="empty">No logs found.</td></tr>
            <?php else: ?>
                <?php while ($log = $logs->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <?php echo h($log['website_name']); ?>
                            <div class="muted small"><?php echo h($log['url']); ?></div>
                        </td>
                        <td><?php echo status_badge($log['status'], $log['is_slow']); ?></td>
                        <td><?php echo format_ms($log['response_time']); ?></td>
                        <td><?php echo $log['http_code'] ? h(http_code_label($log['http_code'])) : '—'; ?></td>
                        <td><?php echo h(format_datetime($log['checked_at'])); ?></td>
                        <td><?php echo $log['is_status_change'] ? '<span class="badge badge-change">Changed</span>' : '—'; ?></td>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php echo pagination($total, $perPage, $page, $queryBase); ?>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
