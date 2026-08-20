<?php
/**
 * Shared helpers
 */

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect($path)
{
    header('Location: ' . $path);
    exit;
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function csrf_verify()
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function flash_set($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get()
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function get_setting($key, $default = '')
{
    global $conn;
    $stmt = $conn->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$result) {
        return $default;
    }
    $value = $result['setting_value'];
    if ($value === null || $value === '') {
        return $default;
    }
    return $value;
}

function set_setting($key, $value)
{
    global $conn;
    $stmt = $conn->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->bind_param('ss', $key, $value);
    $stmt->execute();
    $stmt->close();
}

function format_datetime($value)
{
    if (empty($value)) {
        return 'Never';
    }
    $ts = strtotime($value);
    if (!$ts) {
        return 'Never';
    }
    $label = date('Y-m-d H:i:s', $ts);
    $diff = time() - $ts;
    if ($diff >= 0 && $diff < 20) {
        return $label . ' · just now';
    }
    return $label;
}

function website_daily_bars($websiteId, $days = 90)
{
    global $conn;
    $days = max(7, min(90, (int) $days));
    $map = [];
    $stmt = $conn->prepare(
        "SELECT DATE(checked_at) AS d,
                SUM(status = 'UP') AS up_count,
                COUNT(*) AS total
         FROM logs
         WHERE website_id = ? AND checked_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
         GROUP BY DATE(checked_at)"
    );
    $stmt->bind_param('ii', $websiteId, $days);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $map[$row['d']] = $row;
    }
    $stmt->close();

    $bars = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime('-' . $i . ' days'));
        if (!isset($map[$date])) {
            $bars[] = ['date' => $date, 'ratio' => null, 'class' => 'none'];
            continue;
        }
        $total = max(1, (int) $map[$date]['total']);
        $ratio = ((int) $map[$date]['up_count'] / $total) * 100;
        if ($ratio >= 99.5) {
            $class = 'excellent';
        } elseif ($ratio >= 95) {
            $class = 'good';
        } else {
            $class = 'bad';
        }
        $bars[] = ['date' => $date, 'ratio' => $ratio, 'class' => $class];
    }
    return $bars;
}

function website_uptime_percent($websiteId, $intervalSql)
{
    global $conn;
    $sql = "SELECT SUM(status = 'UP') AS up_count, COUNT(*) AS total
            FROM logs
            WHERE website_id = ? AND checked_at >= DATE_SUB(NOW(), INTERVAL $intervalSql)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $websiteId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $total = (int) ($row['total'] ?? 0);
    if ($total < 1) {
        return null;
    }
    return round(((int) $row['up_count'] / $total) * 100, 2);
}

function website_avg_response($websiteId, $intervalSql = '24 HOUR')
{
    global $conn;
    $sql = "SELECT AVG(response_time) AS avg_ms
            FROM logs
            WHERE website_id = ? AND response_time IS NOT NULL
              AND checked_at >= DATE_SUB(NOW(), INTERVAL $intervalSql)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $websiteId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row['avg_ms'] === null) {
        return null;
    }
    return (int) round($row['avg_ms']);
}

function website_recent_logs($websiteId, $limit = 8)
{
    global $conn;
    $limit = max(1, min(30, (int) $limit));
    $stmt = $conn->prepare(
        "SELECT status, response_time, http_code, checked_at, is_status_change
         FROM logs WHERE website_id = ? ORDER BY checked_at DESC, id DESC LIMIT $limit"
    );
    $stmt->bind_param('i', $websiteId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function recent_incidents($limit = 15)
{
    global $conn;
    $limit = max(1, min(50, (int) $limit));
    $sql = "SELECT l.status, l.checked_at, l.http_code, l.response_time, w.name, w.url
            FROM logs l
            INNER JOIN websites w ON w.id = l.website_id
            WHERE l.is_status_change = 1
            ORDER BY l.checked_at DESC, l.id DESC
            LIMIT $limit";
    $res = $conn->query($sql);
    $out = [];
    while ($row = $res->fetch_assoc()) {
        $out[] = $row;
    }
    return $out;
}

function format_duration_seconds($sec)
{
    $sec = (int) $sec;
    if ($sec < 0) {
        $sec = 0;
    }
    if ($sec < 60) {
        return $sec . 's';
    }
    if ($sec < 3600) {
        return floor($sec / 60) . ' min';
    }
    if ($sec < 86400) {
        $h = floor($sec / 3600);
        $m = floor(($sec % 3600) / 60);
        return $h . 'h ' . $m . 'm';
    }
    $d = floor($sec / 86400);
    $h = floor(($sec % 86400) / 3600);
    return $d . 'd ' . $h . 'h';
}

function format_duration_since($datetime)
{
    if (empty($datetime)) {
        return '—';
    }
    $ts = strtotime($datetime);
    if (!$ts) {
        return '—';
    }
    return format_duration_seconds(time() - $ts);
}

function format_relative($value)
{
    if (empty($value)) {
        return '—';
    }
    $ts = strtotime($value);
    if (!$ts) {
        return '—';
    }
    $diff = time() - $ts;
    if ($diff < 10) {
        return 'just now';
    }
    if ($diff < 60) {
        return $diff . 's ago';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . 'h ago';
    }
    return floor($diff / 86400) . 'd ago';
}

function http_code_label($code)
{
    $code = (int) $code;
    if ($code <= 0) {
        return 'No HTTP response';
    }
    $map = [
        200 => 'OK',
        201 => 'Created',
        204 => 'No content',
        301 => 'Moved permanently',
        302 => 'Redirect',
        304 => 'Not modified',
        400 => 'Bad request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not found',
        408 => 'Request timeout',
        429 => 'Too many requests',
        500 => 'Internal server error',
        502 => 'Bad gateway',
        503 => 'Service unavailable',
        504 => 'Gateway timeout',
        520 => 'Unknown error',
        521 => 'Web server is down',
        522 => 'Connection timed out',
        523 => 'Origin unreachable',
        524 => 'A timeout occurred',
        525 => 'SSL handshake failed',
        526 => 'Invalid SSL certificate',
    ];
    return isset($map[$code]) ? ($code . ' ' . $map[$code]) : ('HTTP ' . $code);
}

function public_status_url()
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/status.php'));
    if (strpos($script, '/admin/') !== false) {
        $script = preg_replace('#/admin/[^/]*$#', '/status.php', $script);
    } else {
        $script = preg_replace('#/[^/]*$#', '/status.php', $script);
    }
    return $scheme . '://' . $host . $script;
}

function website_period_stats($websiteId, $intervalSql = '24 HOUR')
{
    global $conn;
    $sql = "SELECT
                SUM(status = 'UP') AS up_count,
                SUM(status = 'DOWN') AS down_count,
                COUNT(*) AS total,
                AVG(response_time) AS avg_ms,
                MIN(response_time) AS min_ms,
                MAX(response_time) AS max_ms
            FROM logs
            WHERE website_id = ? AND checked_at >= DATE_SUB(NOW(), INTERVAL $intervalSql)";
    $stmt = $conn->prepare($sql);
    $websiteId = (int) $websiteId;
    $stmt->bind_param('i', $websiteId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $total = (int) ($row['total'] ?? 0);
    return [
        'up' => (int) ($row['up_count'] ?? 0),
        'down' => (int) ($row['down_count'] ?? 0),
        'total' => $total,
        'avg_ms' => $row['avg_ms'] === null ? null : (int) round($row['avg_ms']),
        'min_ms' => $row['min_ms'] === null ? null : (int) $row['min_ms'],
        'max_ms' => $row['max_ms'] === null ? null : (int) $row['max_ms'],
    ];
}

function pair_outages(array $changes, $limit = 15)
{
    $open = [];
    $done = [];
    foreach ($changes as $row) {
        $wid = (int) ($row['website_id'] ?? 0);
        $st = strtoupper((string) ($row['status'] ?? ''));
        if ($st === 'DOWN') {
            $open[$wid] = $row;
        } elseif ($st === 'UP' && isset($open[$wid])) {
            $start = $open[$wid]['checked_at'];
            $end = $row['checked_at'];
            $done[] = [
                'website_id' => $wid,
                'name' => $open[$wid]['name'] ?? ($row['name'] ?? ''),
                'url' => $open[$wid]['url'] ?? ($row['url'] ?? ''),
                'started' => $start,
                'ended' => $end,
                'ongoing' => false,
                'duration' => format_duration_seconds(strtotime((string) $end) - strtotime((string) $start)),
                'http_code' => $open[$wid]['http_code'] ?? null,
                'response_time' => $open[$wid]['response_time'] ?? null,
            ];
            unset($open[$wid]);
        }
    }
    foreach ($open as $row) {
        $done[] = [
            'website_id' => (int) ($row['website_id'] ?? 0),
            'name' => $row['name'] ?? '',
            'url' => $row['url'] ?? '',
            'started' => $row['checked_at'] ?? null,
            'ended' => null,
            'ongoing' => true,
            'duration' => format_duration_since($row['checked_at'] ?? null),
            'http_code' => $row['http_code'] ?? null,
            'response_time' => $row['response_time'] ?? null,
        ];
    }
    usort($done, static function ($a, $b) {
        return strcmp((string) ($b['started'] ?? ''), (string) ($a['started'] ?? ''));
    });
    return array_slice($done, 0, max(1, (int) $limit));
}

function website_outages($websiteId, $limit = 6)
{
    global $conn;
    $websiteId = (int) $websiteId;
    $stmt = $conn->prepare(
        "SELECT website_id, status, checked_at, http_code, response_time
         FROM logs
         WHERE website_id = ? AND is_status_change = 1
         ORDER BY checked_at ASC, id ASC
         LIMIT 80"
    );
    $stmt->bind_param('i', $websiteId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return pair_outages($rows, $limit);
}

function recent_incident_details($limit = 15)
{
    global $conn;
    $res = $conn->query(
        "SELECT l.website_id, l.status, l.checked_at, l.http_code, l.response_time, w.name, w.url
         FROM logs l
         INNER JOIN websites w ON w.id = l.website_id
         WHERE l.is_status_change = 1
         ORDER BY l.checked_at ASC, l.id ASC
         LIMIT 120"
    );
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    return pair_outages($rows, $limit);
}

function format_uptime($value)
{
    return $value === null ? '—' : number_format((float) $value, 2) . '%';
}

function format_ms($ms)
{
    if ($ms === null || $ms === '') {
        return '—';
    }
    return number_format((int) $ms) . ' ms';
}

function telegram_notes_from_cycle(array $summary)
{
    $notes = [];
    foreach ($summary['details'] ?? [] as $detail) {
        if (empty($detail['alert']) || empty($detail['website']['name'])) {
            continue;
        }
        $siteName = $detail['website']['name'];
        if (!empty($detail['alert']['ok'])) {
            $kind = !empty($detail['alert']['reminder']) ? 'still DOWN' : ($detail['alert']['type'] ?? 'alert');
            $notes[] = ['ok' => true, 'text' => 'Telegram sent for ' . $siteName . ' (' . $kind . ').'];
        } else {
            $notes[] = [
                'ok' => false,
                'text' => 'Telegram failed for ' . $siteName . ': ' . ($detail['alert']['error'] ?? 'unknown error'),
            ];
        }
    }
    return $notes;
}

function check_result_flash(array $out)
{
    $site = $out['website'] ?? [];
    $name = $site['name'] ?? 'Website';
    $status = $site['status'] ?? 'UNKNOWN';
    $msg = $name . ' is ' . $status . ' (' . format_ms($site['response_time'] ?? null) . ').';
    if (!empty($out['alert'])) {
        if (!empty($out['alert']['ok'])) {
            $kind = !empty($out['alert']['reminder']) ? 'still DOWN reminder' : ($out['alert']['type'] ?? 'alert');
            return ['success', $msg . ' Telegram ' . $kind . ' sent.'];
        }
        return ['error', $msg . ' Telegram failed: ' . ($out['alert']['error'] ?? 'unknown error')];
    }
    if ($status === 'DOWN') {
        $msg .= ' Telegram was not sent this time (already notified, or reminder not due yet).';
    }
    return ['success', $msg];
}

function status_badge($status, $isSlow = false)
{
    $status = strtoupper((string) $status);
    if ($status === 'UP' && $isSlow) {
        return '<span class="badge badge-slow">🟡 SLOW</span>';
    }
    if ($status === 'UP') {
        return '<span class="badge badge-up">🟢 UP</span>';
    }
    if ($status === 'DOWN') {
        return '<span class="badge badge-down">🔴 DOWN</span>';
    }
    return '<span class="badge badge-unknown">⚪ UNKNOWN</span>';
}

function normalize_url($url)
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . $url;
    }
    return $url;
}

function current_page()
{
    return basename($_SERVER['SCRIPT_NAME'] ?? '');
}

function nav_active($file)
{
    return current_page() === $file ? 'active' : '';
}

function stmt_bind_params($stmt, $types, array $params)
{
    if ($types === '' || $params === []) {
        return;
    }
    $refs = [];
    $refs[] = $types;
    foreach ($params as $key => $value) {
        $refs[] = &$params[$key];
    }
    call_user_func_array([$stmt, 'bind_param'], $refs);
}

function pagination($total, $perPage, $page, $baseUrl)
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    if ($pages <= 1) {
        return '';
    }

    $html = '<div class="pagination">';
    for ($i = 1; $i <= $pages; $i++) {
        $sep = (strpos($baseUrl, '?') === false) ? '?' : '&';
        $url = $baseUrl . $sep . 'page=' . $i;
        $cls = $i === $page ? 'page-link active' : 'page-link';
        $html .= '<a class="' . $cls . '" href="' . h($url) . '">' . $i . '</a>';
    }
    $html .= '</div>';
    return $html;
}
