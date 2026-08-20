<?php
/**
 * Background auto-monitor (Telegram alerts without opening the dashboard)
 */

if (defined('WMS_AUTO_MONITOR_LOADED')) {
    return;
}
define('WMS_AUTO_MONITOR_LOADED', true);

if (!defined('PHP_OS_FAMILY')) {
    define('PHP_OS_FAMILY', strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? 'Windows' : 'Linux');
}

if (!function_exists('get_setting')) {
    require_once __DIR__ . '/functions.php';
}
if (!function_exists('live_refresh_status')) {
    require_once __DIR__ . '/monitor_engine.php';
}

function auto_monitor_dir()
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron';
}

function auto_monitor_runtime_dir()
{
    $dir = rtrim(sys_get_temp_dir(), '\\/');
    if ($dir !== '' && is_dir($dir) && is_writable($dir)) {
        return $dir;
    }
    return auto_monitor_dir();
}

function auto_monitor_pid_file()
{
    return auto_monitor_runtime_dir() . DIRECTORY_SEPARATOR . 'wms_watch.pid';
}

function auto_monitor_log($message)
{
    $file = auto_monitor_runtime_dir() . DIRECTORY_SEPARATOR . 'wms_watch.log';
    @file_put_contents(
        $file,
        '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL,
        FILE_APPEND
    );
}

function find_php_cli()
{
    $candidates = [
        'C:\\php\\php.exe',
        'C:\\xampp\\php\\php.exe',
        '/usr/bin/php',
        '/usr/local/bin/php',
    ];
    $binary = defined('PHP_BINARY') ? PHP_BINARY : '';
    if ($binary) {
        array_unshift(
            $candidates,
            $binary,
            dirname($binary) . DIRECTORY_SEPARATOR . 'php.exe',
            dirname($binary) . DIRECTORY_SEPARATOR . 'php'
        );
    }

    foreach ($candidates as $path) {
        if (!$path || !is_file($path)) {
            continue;
        }
        $base = strtolower(basename($path));
        if (strpos($base, 'cgi') !== false || strpos($base, 'fpm') !== false) {
            continue;
        }
        return $path;
    }
    return null;
}

function process_is_alive($pid)
{
    $pid = (int) $pid;
    if ($pid <= 0) {
        return false;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        $out = [];
        exec('tasklist /FI "PID eq ' . $pid . '" /NH 2>NUL', $out);
        $text = strtolower(implode("\n", $out));
        return (strpos($text, (string) $pid) !== false) && (strpos($text, 'no tasks') === false);
    }
    if (function_exists('posix_kill')) {
        return @posix_kill($pid, 0);
    }
    return is_dir('/proc/' . $pid);
}

function auto_monitor_pid()
{
    $fromDb = (int) get_setting('watch_pid', '0');
    if ($fromDb > 0) {
        return $fromDb;
    }
    $file = auto_monitor_pid_file();
    if (!is_file($file)) {
        return 0;
    }
    return (int) trim((string) file_get_contents($file));
}

function save_auto_monitor_pid($pid)
{
    $pid = (int) $pid;
    set_setting('watch_pid', (string) $pid);
    @file_put_contents(auto_monitor_pid_file(), (string) $pid);
}

function auto_monitor_is_running()
{
    $pid = auto_monitor_pid();
    if ($pid && process_is_alive($pid)) {
        return true;
    }
    $last = get_setting('last_auto_check', '');
    if ($last !== '') {
        $age = time() - strtotime($last);
        if ($age >= 0 && $age <= 90) {
            return true;
        }
    }
    return false;
}

function mark_auto_check_run()
{
    set_setting('last_auto_check', date('Y-m-d H:i:s'));
}

function start_windows_watch_process($php, $script)
{
    $loopCmd = auto_monitor_runtime_dir() . DIRECTORY_SEPARATOR . 'wms_loop.cmd';
    $body = "@echo off\r\n"
        . ":loop\r\n"
        . '"' . $php . '" "' . $script . '" --force' . "\r\n"
        . "timeout /t 60 /nobreak >nul\r\n"
        . "goto loop\r\n";
    if (@file_put_contents($loopCmd, $body) === false) {
        auto_monitor_log('Could not write loop script: ' . $loopCmd);
        return false;
    }

    $vbs = auto_monitor_runtime_dir() . DIRECTORY_SEPARATOR . 'wms_start.vbs';
    $vbsCmd = str_replace('"', '""', $loopCmd);
    $vbsBody = "Set s = CreateObject(\"Wscript.Shell\")\r\n"
        . 's.Run """' . $vbsCmd . '""", 0, False' . "\r\n";
    if (@file_put_contents($vbs, $vbsBody) === false) {
        auto_monitor_log('Could not write start script: ' . $vbs);
        return false;
    }

    $wscript = getenv('SystemRoot') ? (getenv('SystemRoot') . '\\System32\\wscript.exe') : 'wscript.exe';
    $handle = @popen('"' . $wscript . '" //B //nologo ' . escapeshellarg($vbs), 'r');
    if ($handle) {
        @pclose($handle);
    }
    return true;
}

function watch_loop_script()
{
    return __FILE__;
}

function hosting_uses_cron()
{
    return PHP_OS_FAMILY !== 'Windows';
}

function public_base_url()
{
    if (defined('APP_URL') && trim((string) APP_URL) !== '' && trim((string) APP_URL) !== '-') {
        return rtrim((string) APP_URL, '/');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '') {
        return '';
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = dirname($script);
    if (substr($dir, -6) === '/admin') {
        $dir = dirname($dir);
    }
    if (substr($dir, -9) === '/includes') {
        $dir = dirname($dir);
    }
    $dir = rtrim(str_replace('\\', '/', $dir), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function monitor_web_cron_url()
{
    $key = defined('CRON_SECRET') ? (string) CRON_SECRET : '';
    return public_base_url() . '/cron.php?key=' . rawurlencode($key);
}

function cpanel_cron_command()
{
    return 'curl -fsS "' . monitor_web_cron_url() . '" >/dev/null 2>&1';
}

function start_linux_watch_process($php, $script)
{
    if (!$php || !is_file($script)) {
        return false;
    }
    $lastSpawn = get_setting('watch_spawn_at', '');
    if ($lastSpawn !== '' && (time() - strtotime($lastSpawn)) < 60 && process_is_alive(auto_monitor_pid())) {
        return true;
    }
    set_setting('watch_spawn_at', date('Y-m-d H:i:s'));
    $log = auto_monitor_runtime_dir() . DIRECTORY_SEPARATOR . 'wms_watch.log';
    $cmd = 'nohup ' . escapeshellarg($php) . ' ' . escapeshellarg($script)
        . ' --loop >> ' . escapeshellarg($log) . ' 2>&1 & echo $!';
    $out = [];
    @exec($cmd, $out);
    $pid = (int) trim(implode("\n", $out));
    auto_monitor_log('linux spawn php=' . $php . ' pid=' . $pid);
    if ($pid > 0) {
        save_auto_monitor_pid($pid);
        return true;
    }
    return false;
}

function start_auto_monitor()
{
    set_setting('auto_monitor_enabled', '1');

    if (hosting_uses_cron()) {
        $php = find_php_cli();
        $script = watch_loop_script();
        $spawned = $php ? start_linux_watch_process($php, $script) : false;
        $msg = 'Add this cPanel Cron Job (every 1 minute). Without it, Telegram will not send after you close the dashboard: '
            . cpanel_cron_command();
        if ($spawned) {
            $msg = 'Background monitor started. Also add this cPanel Cron Job so it continues after reboot: '
                . cpanel_cron_command();
        }
        return ['ok' => true, 'message' => $msg];
    }

    if (auto_monitor_is_running() && process_is_alive(auto_monitor_pid())) {
        install_windows_minute_task();
        return ['ok' => true, 'message' => 'Automatic monitor is already running.'];
    }

    $php = find_php_cli();
    if (!$php) {
        return ['ok' => false, 'message' => 'Could not find php.exe. Double-click start_auto_monitor.bat, or run install_windows_task.bat.'];
    }

    $script = watch_loop_script();
    if (!is_file($script)) {
        return ['ok' => false, 'message' => 'Missing includes/auto_monitor.php'];
    }
    auto_monitor_log('Starting watcher with ' . $php . ' ' . $script);

    start_windows_watch_process($php, $script);
    install_windows_minute_task();

    usleep(2500000);
    if (process_is_alive(auto_monitor_pid()) || auto_monitor_is_running()) {
        return ['ok' => true, 'message' => 'Automatic monitor started. Telegram alerts will send without opening the dashboard.'];
    }

    $task = install_windows_minute_task();
    if (!empty($task['ok'])) {
        return ['ok' => true, 'message' => 'Windows minute task is installed. Telegram will send even if the dashboard is closed.'];
    }

    return ['ok' => false, 'message' => 'Could not start the background process. Double-click start_auto_monitor.bat instead.'];
}

function run_monitor_bat_path()
{
    $php = find_php_cli();
    $script = watch_loop_script();
    $content = "@echo off\r\n\"" . $php . "\" \"" . $script . "\" --force\r\n";
    $project = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'run_monitor.bat';
    @file_put_contents($project, $content);
    if (is_file($project)) {
        return $project;
    }
    $temp = auto_monitor_runtime_dir() . DIRECTORY_SEPARATOR . 'wms_run_monitor.bat';
    @file_put_contents($temp, $content);
    return $temp;
}

function install_windows_minute_task()
{
    if (PHP_OS_FAMILY !== 'Windows') {
        return ['ok' => false, 'message' => 'Scheduled task is only for Windows.'];
    }
    $bat = run_monitor_bat_path();
    if (!$bat || !is_file($bat)) {
        return ['ok' => false, 'message' => 'Could not create run_monitor.bat'];
    }
    $cmd = 'schtasks /Create /TN "WebsiteMonitoringSystem" /TR ' . escapeshellarg($bat)
        . ' /SC MINUTE /MO 1 /RL LIMITED /F';
    $out = [];
    $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    auto_monitor_log('schtasks: ' . implode(' | ', $out) . ' code=' . $code);
    return [
        'ok' => $code === 0,
        'message' => $code === 0
            ? 'Windows will check websites every 1 minute even if the dashboard is closed.'
            : trim(implode("\n", $out)),
    ];
}

function stop_auto_monitor()
{
    set_setting('auto_monitor_enabled', '0');
    $pid = auto_monitor_pid();
    if ($pid && process_is_alive($pid)) {
        if (PHP_OS_FAMILY === 'Windows') {
            exec('taskkill /PID ' . $pid . ' /F 2>NUL');
        } elseif (function_exists('posix_kill')) {
            @posix_kill($pid, SIGTERM);
        }
    }
    save_auto_monitor_pid(0);
    @unlink(auto_monitor_pid_file());
    return ['ok' => true, 'message' => 'Automatic monitor stopped.'];
}

function ensure_auto_monitor_running()
{
    if (get_setting('auto_monitor_enabled', '1') === '0') {
        return false;
    }
    try {
        if (process_is_alive(auto_monitor_pid()) || auto_monitor_is_running()) {
            return true;
        }
        $result = start_auto_monitor();
        return !empty($result['ok']);
    } catch (Throwable $e) {
        auto_monitor_log('ensure_auto_monitor_running: ' . $e->getMessage());
        return false;
    }
}

function current_status_summary()
{
    global $conn;
    $summary = [
        'checked' => 0,
        'skipped' => 0,
        'up' => 0,
        'down' => 0,
        'unknown' => 0,
        'alerts' => 0,
        'details' => [],
        'empty' => true,
    ];
    if (!isset($conn) || !($conn instanceof mysqli)) {
        return $summary;
    }
    try {
        $res = $conn->query("SELECT status, COUNT(*) AS c FROM websites GROUP BY status");
    } catch (Throwable $e) {
        auto_monitor_log('current_status_summary: ' . $e->getMessage());
        return $summary;
    }
    if (!$res) {
        return $summary;
    }
    while ($row = $res->fetch_assoc()) {
        $count = (int) $row['c'];
        $summary['checked'] += $count;
        $key = strtolower((string) $row['status']);
        if (isset($summary[$key])) {
            $summary[$key] = $count;
        }
    }
    $summary['empty'] = $summary['checked'] === 0;
    return $summary;
}

function admin_page_heartbeat($force = false)
{
    static $done = false;
    static $payload = null;
    if ($done && !$force) {
        return $payload;
    }
    $done = true;

    try {
        ensure_auto_monitor_running();

        $last = get_setting('last_admin_heartbeat', '');
        $age = $last !== '' ? (time() - strtotime($last)) : 999;
        if (!$force && $age >= 0 && $age < 12) {
            $payload = [
                'summary' => current_status_summary(),
                'notes' => [],
                'auto_running' => auto_monitor_is_running(),
                'telegram_ready' => trim((string) get_setting('telegram_bot_token', '')) !== ''
                    && trim((string) get_setting('telegram_chat_id', '')) !== '',
                'telegram_error' => trim((string) get_setting('telegram_last_error', '')),
                'telegram_ok' => get_setting('telegram_last_ok', ''),
                'last_auto' => get_setting('last_auto_check', ''),
                'probed' => false,
            ];
            return $payload;
        }

        set_setting('last_admin_heartbeat', date('Y-m-d H:i:s'));
        try {
            $summary = function_exists('live_refresh_status')
                ? live_refresh_status()
                : current_status_summary();
        } catch (Throwable $e) {
            auto_monitor_log('live_refresh_status: ' . $e->getMessage());
            $summary = current_status_summary();
        }
        mark_auto_check_run();
        $payload = [
            'summary' => $summary,
            'notes' => function_exists('telegram_notes_from_cycle')
                ? telegram_notes_from_cycle(is_array($summary) ? $summary : [])
                : [],
            'auto_running' => auto_monitor_is_running(),
            'telegram_ready' => trim((string) get_setting('telegram_bot_token', '')) !== ''
                && trim((string) get_setting('telegram_chat_id', '')) !== '',
            'telegram_error' => trim((string) get_setting('telegram_last_error', '')),
            'telegram_ok' => get_setting('telegram_last_ok', ''),
            'last_auto' => get_setting('last_auto_check', ''),
            'probed' => true,
        ];
        return $payload;
    } catch (Throwable $e) {
        auto_monitor_log('admin_page_heartbeat: ' . $e->getMessage());
        $payload = [
            'summary' => current_status_summary(),
            'notes' => [],
            'auto_running' => false,
            'telegram_ready' => false,
            'telegram_error' => $e->getMessage(),
            'telegram_ok' => '',
            'last_auto' => '',
            'probed' => false,
        ];
        return $payload;
    }
}

function wms_this_file_is_entry_point()
{
    $self = realpath(__FILE__);
    if ($self === false) {
        return false;
    }
    if (php_sapi_name() === 'cli') {
        $argv0 = $_SERVER['argv'][0] ?? '';
        $cli = $argv0 !== '' ? realpath($argv0) : false;
        return $cli !== false && strcasecmp($cli, $self) === 0;
    }
    $script = $_SERVER['SCRIPT_FILENAME'] ?? '';
    $web = $script !== '' ? realpath($script) : false;
    return $web !== false && strcasecmp($web, $self) === 0;
}

if (wms_this_file_is_entry_point() || defined('WMS_RUN_MONITOR')) {
    if (php_sapi_name() !== 'cli') {
        require_once dirname(__DIR__) . '/config/config.php';
        $key = $_GET['key'] ?? '';
        if (!defined('CRON_SECRET') || !hash_equals((string) CRON_SECRET, (string) $key)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Forbidden';
            exit;
        }
    }

    require_once dirname(__DIR__) . '/config/database.php';
    require_once __DIR__ . '/functions.php';
    require_once __DIR__ . '/telegram.php';
    require_once __DIR__ . '/monitor_engine.php';

    @set_time_limit(0);
    ignore_user_abort(true);

    $isLoop = php_sapi_name() === 'cli' && in_array('--loop', $_SERVER['argv'] ?? [], true);
    if ($isLoop) {
        save_auto_monitor_pid(getmypid());
        while (get_setting('auto_monitor_enabled', '1') !== '0') {
            mark_auto_check_run();
            run_monitoring_cycle(true);
            sleep(60);
        }
        save_auto_monitor_pid(0);
        exit(0);
    }

    mark_auto_check_run();
    $summary = run_monitoring_cycle(true);
    $line = sprintf(
        "[%s] Monitor complete. Checked: %d, Skipped: %d, UP: %d, DOWN: %d, Alerts: %d",
        date('Y-m-d H:i:s'),
        (int) ($summary['checked'] ?? 0),
        (int) ($summary['skipped'] ?? 0),
        (int) ($summary['up'] ?? 0),
        (int) ($summary['down'] ?? 0),
        (int) ($summary['alerts'] ?? 0)
    );

    if (php_sapi_name() === 'cli') {
        echo $line . PHP_EOL;
        exit(0);
    }

    header('Content-Type: text/plain; charset=utf-8');
    echo $line;
}
