<?php
/**
 * Browser / cPanel cron trigger:
 * /cron.php?key=CRON_SECRET
 */
if (!defined('WMS_RUN_MONITOR')) {
    define('WMS_RUN_MONITOR', true);
}
require __DIR__ . '/includes/auto_monitor.php';
