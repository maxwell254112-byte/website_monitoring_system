<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/monitor_engine.php';
require_once dirname(__DIR__) . '/includes/auto_monitor.php';

require_login();
ensure_auto_monitor_running();

$statusAssetPrefix = '../';
$statusShowBack = true;
require dirname(__DIR__) . '/includes/status_board.php';
