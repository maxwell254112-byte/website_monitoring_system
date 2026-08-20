<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/monitor_engine.php';
require_once dirname(__DIR__) . '/includes/auto_monitor.php';

require_login();

$beat = admin_page_heartbeat(true);
$summary = $beat['summary'] ?? [];
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode([
    'ok' => true,
    'checked' => (int) ($summary['checked'] ?? 0),
    'up' => (int) ($summary['up'] ?? 0),
    'down' => (int) ($summary['down'] ?? 0),
    'notes' => $beat['notes'] ?? [],
    'auto_running' => !empty($beat['auto_running']),
    'telegram_ready' => !empty($beat['telegram_ready']),
    'telegram_error' => $beat['telegram_error'] ?? '',
]);
