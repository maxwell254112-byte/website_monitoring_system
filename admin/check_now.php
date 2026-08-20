<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/monitor_engine.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    flash_set('error', 'Invalid request.');
    redirect('dashboard.php');
}

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$runAll = !empty($_POST['all']);
$redirectTo = $_POST['redirect'] ?? 'dashboard.php';
$allowedRedirects = ['dashboard.php', 'websites.php'];
if (!in_array($redirectTo, $allowedRedirects, true)) {
    $redirectTo = 'dashboard.php';
}

if ($runAll) {
    redirect($redirectTo);
}

$site = get_website_by_id($id);
if (!$site) {
    flash_set('error', 'Website not found.');
    redirect($redirectTo);
}

$out = process_website_check($site, true);
[$flashType, $flashMsg] = check_result_flash($out);
flash_set($flashType, $flashMsg);
redirect($redirectTo);
