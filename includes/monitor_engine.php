<?php
/**
 * Core monitoring engine
 * Used by cron/monitor.php and the admin "Check now" action.
 */

function check_website_url($url)
{
    $timeout = (int) get_setting('http_timeout', '15');
    if ($timeout < 5) {
        $timeout = 5;
    }
    if ($timeout > 60) {
        $timeout = 60;
    }

    $url = normalize_url($url);
    $start = microtime(true);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
        CURLOPT_USERAGENT => 'WebsiteMonitoringSystem/1.0',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HEADER => false,
        CURLOPT_NOBODY => false,
    ]);

    $body = curl_exec($ch);
    $elapsedMs = (int) round((microtime(true) - $start) * 1000);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno = curl_errno($ch);

    // UP only when the page actually succeeds (2xx / 3xx).
    // HTTP 500/502/503 etc. means the site is down even if the host still answers.
    $isUp = ($errno === 0 && $httpCode >= 200 && $httpCode < 400);

    $error = null;
    if ($errno) {
        $error = 'Connection failed or timeout';
    } elseif ($httpCode >= 500) {
        $error = 'HTTP ' . $httpCode . ' server error';
    } elseif ($httpCode >= 400) {
        $error = 'HTTP ' . $httpCode . ' client error';
    } elseif ($httpCode === 0) {
        $error = 'No HTTP response';
    }

    return [
        'status' => $isUp ? 'UP' : 'DOWN',
        'response_time' => $elapsedMs,
        'http_code' => $httpCode ?: null,
        'error' => $error,
    ];
}

function website_is_due(array $website, $force = false)
{
    if ($force) {
        return true;
    }
    if (empty($website['last_checked'])) {
        return true;
    }
    $interval = max(1, (int) $website['interval_minutes']);
    $elapsed = time() - strtotime($website['last_checked']);
    return $elapsed >= ($interval * 60);
}

function process_website_check(array $website, $force = false, $result = null)
{
    global $conn;

    if (!website_is_due($website, $force)) {
        return ['checked' => false, 'skipped' => true, 'website' => $website];
    }

    if ($result === null) {
        $result = check_website_url($website['url']);
    }
    $newStatus = $result['status'];
    $responseTime = $result['response_time'];
    $httpCode = $result['http_code'];
    $checkedAt = date('Y-m-d H:i:s');
    $websiteId = (int) $website['id'];

    $slowThreshold = (int) get_setting('slow_threshold_ms', '3000');
    if ($slowThreshold < 500) {
        $slowThreshold = 500;
    }
    $isSlow = ($newStatus === 'UP' && $responseTime > $slowThreshold) ? 1 : 0;

    $conn->begin_transaction();
    $lock = $conn->prepare('SELECT status, is_slow, last_notified_status, last_alert_at, last_status_change FROM websites WHERE id = ? FOR UPDATE');
    $lock->bind_param('i', $websiteId);
    $lock->execute();
    $locked = $lock->get_result()->fetch_assoc();
    $lock->close();
    if (!$locked) {
        $conn->rollback();
        return ['checked' => false, 'skipped' => true, 'website' => $website];
    }

    $previousStatus = $locked['status'] ?: 'UNKNOWN';
    $wasSlow = (int) $locked['is_slow'] === 1;
    $lastNotified = strtoupper(trim((string) ($locked['last_notified_status'] ?? '')));
    $statusChanged = ($previousStatus !== 'UNKNOWN' && $previousStatus !== $newStatus);
    $firstDown = ($previousStatus === 'UNKNOWN' && $newStatus === 'DOWN');
    $isStatusChange = ($statusChanged || $firstDown) ? 1 : 0;
    $httpCodeBind = $httpCode ? (int) $httpCode : 0;

    $remindMinutes = (int) get_setting('down_remind_minutes', '5');
    if ($remindMinutes < 0) {
        $remindMinutes = 0;
    }
    if ($remindMinutes > 60) {
        $remindMinutes = 60;
    }

    $alertType = null;
    $isReminder = false;
    if ($newStatus === 'DOWN' && $lastNotified !== 'DOWN') {
        $alertType = 'DOWN';
    } elseif ($newStatus === 'DOWN' && $lastNotified === 'DOWN' && $remindMinutes > 0) {
        $lastAlertAt = $locked['last_alert_at'] ?? null;
        $due = empty($lastAlertAt) || (time() - strtotime((string) $lastAlertAt) >= $remindMinutes * 60);
        if ($due) {
            $alertType = 'DOWN';
            $isReminder = true;
        }
    } elseif ($newStatus === 'UP' && $lastNotified === 'DOWN') {
        $alertType = 'UP';
    } elseif ($newStatus === 'UP' && $isSlow && $lastNotified !== 'SLOW' && $lastNotified !== 'DOWN') {
        $alertType = 'SLOW';
    }

    $errorText = '';
    if ($newStatus === 'DOWN') {
        $errorText = (string) ($result['error'] ?? 'Website is down');
    }

    $stmt = $conn->prepare(
        'INSERT INTO logs (website_id, status, response_time, http_code, is_status_change, is_slow, checked_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'isiiiis',
        $websiteId,
        $newStatus,
        $responseTime,
        $httpCodeBind,
        $isStatusChange,
        $isSlow,
        $checkedAt
    );
    $stmt->execute();
    $stmt->close();

    if ($isStatusChange) {
        $upd = $conn->prepare(
            'UPDATE websites
             SET status = ?, last_checked = ?, response_time = ?, last_http_code = ?, is_slow = ?, last_error = ?, last_status_change = ?
             WHERE id = ?'
        );
        $upd->bind_param('ssiiissi', $newStatus, $checkedAt, $responseTime, $httpCodeBind, $isSlow, $errorText, $checkedAt, $websiteId);
    } else {
        $upd = $conn->prepare(
            'UPDATE websites
             SET status = ?, last_checked = ?, response_time = ?, last_http_code = ?, is_slow = ?, last_error = ?
             WHERE id = ?'
        );
        $upd->bind_param('ssiiisi', $newStatus, $checkedAt, $responseTime, $httpCodeBind, $isSlow, $errorText, $websiteId);
    }
    $upd->execute();
    $upd->close();
    $conn->commit();

    $alertSent = null;
    if ($alertType) {
        $website['last_status_change'] = $locked['last_status_change'] ?? $website['last_status_change'] ?? null;
        if ($isStatusChange) {
            $website['last_status_change'] = $checkedAt;
        }
        $website['last_error'] = $errorText;
        $alertSent = send_status_alert($alertType, $website, $newStatus, $responseTime, $httpCode, $isReminder);
        if (!empty($alertSent['ok'])) {
            $alertAt = date('Y-m-d H:i:s');
            $mark = $conn->prepare('UPDATE websites SET last_notified_status = ?, last_alert_at = ? WHERE id = ?');
            $mark->bind_param('ssi', $alertType, $alertAt, $websiteId);
            $mark->execute();
            $mark->close();
        }
    }

    $website['status'] = $newStatus;
    $website['last_checked'] = $checkedAt;
    $website['response_time'] = $responseTime;
    $website['is_slow'] = $isSlow;

    return [
        'checked' => true,
        'skipped' => false,
        'website' => $website,
        'status_changed' => (bool) $isStatusChange,
        'alert' => $alertSent,
        'result' => $result,
    ];
}

function run_monitoring_cycle($forceAll = false)
{
    global $conn;

    @set_time_limit(0);

    $rows = $conn->query('SELECT * FROM websites ORDER BY id ASC');
    $summary = [
        'checked' => 0,
        'skipped' => 0,
        'up' => 0,
        'down' => 0,
        'alerts' => 0,
        'details' => [],
    ];

    while ($website = $rows->fetch_assoc()) {
        $out = process_website_check($website, $forceAll);
        if ($out['skipped']) {
            $summary['skipped']++;
            continue;
        }
        $summary['checked']++;
        if ($out['website']['status'] === 'UP') {
            $summary['up']++;
        } else {
            $summary['down']++;
        }
        if (!empty($out['alert'])) {
            $summary['alerts']++;
        }
        $summary['details'][] = $out;
    }

    return $summary;
}

function live_refresh_status()
{
    global $conn;
    $row = $conn->query('SELECT COUNT(*) AS c FROM websites')->fetch_assoc();
    if ((int) $row['c'] === 0) {
        return [
            'checked' => 0,
            'skipped' => 0,
            'up' => 0,
            'down' => 0,
            'alerts' => 0,
            'empty' => true,
        ];
    }

    $summary = run_monitoring_cycle(true);
    $summary['empty'] = false;
    return $summary;
}

function get_website_by_id($id)
{
    global $conn;
    $stmt = $conn->prepare('SELECT * FROM websites WHERE id = ? LIMIT 1');
    $id = (int) $id;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}
