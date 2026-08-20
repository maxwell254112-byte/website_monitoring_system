<?php
/**
 * Copy this file to config.php and fill in YOUR values.
 * Do not commit config.php.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');

define('APP_NAME', 'Website Monitor');
define('APP_URL', 'https://example.com/website_monitoring_system');
define('APP_TIMEZONE', 'Asia/Shanghai');

/** Used by cron.php?key=YOUR_CRON_SECRET */
define('CRON_SECRET', 'change_this_cron_secret');

/** Used on admin/forgot_password.php */
define('RECOVERY_KEY', 'change_this_recovery_key');

define('SESSION_NAME', 'wms_admin');

date_default_timezone_set(APP_TIMEZONE);
