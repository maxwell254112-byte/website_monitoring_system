<?php
/**
 * MySQL connection (mysqli) — cPanel and local
 */

$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    $msg = 'Missing config/config.php. Copy config/config.example.php to config/config.php and fill in your values.';
    if (php_sapi_name() === 'cli') {
        fwrite(STDERR, $msg . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    echo '<h2>Configuration missing</h2><p>' . htmlspecialchars($msg) . '</p>';
    exit;
}

require_once $configFile;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
    try {
        $needed = [
            'last_http_code' => 'ALTER TABLE websites ADD COLUMN last_http_code INT DEFAULT NULL AFTER response_time',
            'last_error' => "ALTER TABLE websites ADD COLUMN last_error VARCHAR(255) DEFAULT NULL AFTER last_http_code",
            'last_notified_status' => "ALTER TABLE websites ADD COLUMN last_notified_status VARCHAR(10) DEFAULT NULL AFTER last_status_change",
            'last_alert_at' => "ALTER TABLE websites ADD COLUMN last_alert_at DATETIME DEFAULT NULL AFTER last_notified_status",
            'check_source' => "ALTER TABLE websites ADD COLUMN check_source VARCHAR(20) NOT NULL DEFAULT 'http' AFTER last_alert_at",
            'external_id' => "ALTER TABLE websites ADD COLUMN external_id VARCHAR(50) DEFAULT NULL AFTER check_source",
        ];
        foreach ($needed as $column => $sql) {
            $col = $conn->query("SHOW COLUMNS FROM websites LIKE '" . $conn->real_escape_string($column) . "'");
            if ($col && $col->num_rows === 0) {
                $conn->query($sql);
            }
        }
    } catch (mysqli_sql_exception $ignored) {
        // Table may not exist yet during first import.
    }
} catch (mysqli_sql_exception $e) {
    if (php_sapi_name() === 'cli') {
        fwrite(STDERR, 'Database connection failed: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }

    http_response_code(500);
    echo '<h2>Database connection failed</h2>';
    echo '<p>Check <code>config/config.php</code> (cPanel: host is usually <code>localhost</code>).</p>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
    exit;
}
