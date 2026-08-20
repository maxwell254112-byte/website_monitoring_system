<?php
/**
 * UptimeRobot public status page integration
 * Page: https://stats.uptimerobot.com/{pageId}
 */

function uptimerobot_page_id()
{
    $page = trim((string) get_setting('uptimerobot_page_id', 'rjqsmVv9qb'));
    if ($page === '') {
        $page = 'rjqsmVv9qb';
    }
    if (preg_match('#stats\.uptimerobot\.com/([A-Za-z0-9]+)#', $page, $m)) {
        return $m[1];
    }
    return $page;
}

function uptimerobot_enabled()
{
    return get_setting('uptimerobot_enabled', '1') === '1';
}

function uptimerobot_status_url()
{
    return 'https://stats.uptimerobot.com/' . uptimerobot_page_id();
}

function uptimerobot_http_get($url)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT => 'WebsiteMonitoringSystem/1.0',
    ]);
    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return [
        'ok' => ($errno === 0 && $code >= 200 && $code < 400 && $body !== false),
        'body' => (string) $body,
        'error' => $errno ? 'cURL error' : null,
        'http_code' => $code,
    ];
}

function fetch_uptimerobot_monitors()
{
    $pageId = uptimerobot_page_id();
    $res = uptimerobot_http_get('https://stats.uptimerobot.com/api/getMonitorList/' . rawurlencode($pageId));
    if (empty($res['ok'])) {
        return ['ok' => false, 'error' => $res['error'] ?: ('HTTP ' . $res['http_code']), 'monitors' => []];
    }
    $json = json_decode($res['body'], true);
    if (!is_array($json) || ($json['status'] ?? '') !== 'ok' || empty($json['data']) || !is_array($json['data'])) {
        return ['ok' => false, 'error' => 'Could not read UptimeRobot status page.', 'monitors' => []];
    }
    return ['ok' => true, 'error' => null, 'monitors' => $json['data']];
}

function uptimerobot_map_status($statusClass)
{
    $statusClass = strtolower((string) $statusClass);
    if ($statusClass === 'success') {
        return 'UP';
    }
    if ($statusClass === 'danger') {
        return 'DOWN';
    }
    return 'UNKNOWN';
}

function uptimerobot_monitor_url($name, $url)
{
    $url = trim((string) $url);
    if ($url !== '' && preg_match('#^https?://#i', $url)) {
        return $url;
    }
    $name = trim((string) $name);
    if (preg_match('#^https?://#i', $name)) {
        return $name;
    }
    if ($name !== '') {
        return 'https://' . ltrim($name, '/');
    }
    return uptimerobot_status_url();
}

function upsert_uptimerobot_website(array $monitor)
{
    global $conn;
    $externalId = (string) ($monitor['monitorId'] ?? '');
    if ($externalId === '') {
        return null;
    }
    $name = trim((string) ($monitor['name'] ?? ('Monitor ' . $externalId)));
    $url = uptimerobot_monitor_url($name, $monitor['url'] ?? '');
    $source = 'uptimerobot';
    $interval = 1;

    $stmt = $conn->prepare('SELECT * FROM websites WHERE check_source = ? AND external_id = ? LIMIT 1');
    $stmt->bind_param('ss', $source, $externalId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $upd = $conn->prepare('UPDATE websites SET name = ?, url = ? WHERE id = ?');
        $id = (int) $row['id'];
        $upd->bind_param('ssi', $name, $url, $id);
        $upd->execute();
        $upd->close();
        return get_website_by_id($id);
    }

    $ins = $conn->prepare(
        'INSERT INTO websites (name, url, interval_minutes, check_source, external_id) VALUES (?, ?, ?, ?, ?)'
    );
    $ins->bind_param('ssiss', $name, $url, $interval, $source, $externalId);
    $ins->execute();
    $id = (int) $conn->insert_id;
    $ins->close();
    return get_website_by_id($id);
}

function sync_uptimerobot_monitors()
{
    $summary = [
        'ok' => false,
        'checked' => 0,
        'up' => 0,
        'down' => 0,
        'alerts' => 0,
        'error' => null,
    ];

    if (!uptimerobot_enabled()) {
        $summary['error'] = 'disabled';
        return $summary;
    }

    $fetched = fetch_uptimerobot_monitors();
    if (empty($fetched['ok'])) {
        $summary['error'] = $fetched['error'];
        set_setting('uptimerobot_last_error', (string) $fetched['error']);
        return $summary;
    }

    set_setting('uptimerobot_last_error', '');
    set_setting('uptimerobot_last_sync', date('Y-m-d H:i:s'));

    foreach ($fetched['monitors'] as $monitor) {
        $website = upsert_uptimerobot_website($monitor);
        if (!$website) {
            continue;
        }
        $status = uptimerobot_map_status($monitor['statusClass'] ?? '');
        if ($status === 'UNKNOWN') {
            continue;
        }
        $result = [
            'status' => $status,
            'response_time' => null,
            'http_code' => $status === 'UP' ? 200 : 0,
            'error' => $status === 'DOWN' ? 'UptimeRobot reported DOWN' : null,
        ];
        $out = process_website_check($website, true, $result);
        if (!empty($out['checked'])) {
            $summary['checked']++;
            if ($out['website']['status'] === 'UP') {
                $summary['up']++;
            } else {
                $summary['down']++;
            }
            if (!empty($out['alert']['ok'])) {
                $summary['alerts']++;
            }
        }
    }

    $summary['ok'] = true;
    return $summary;
}
