<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/monitor_engine.php';

$lastPublicCheck = get_setting('status_page_last_check', '');
$shouldCheck = ($lastPublicCheck === '' || (time() - strtotime($lastPublicCheck)) >= 20);
if ($shouldCheck) {
    live_refresh_status();
    set_setting('status_page_last_check', date('Y-m-d H:i:s'));
    set_setting('last_auto_check', date('Y-m-d H:i:s'));
}

$sites = [];
$res = $conn->query('SELECT * FROM websites ORDER BY name ASC');
$sum24 = [];
$sum7 = [];
$sum30 = [];
while ($row = $res->fetch_assoc()) {
    $id = (int) $row['id'];
    $row['bars'] = website_daily_bars($id, 90);
    $row['uptime24'] = website_uptime_percent($id, '24 HOUR');
    $row['uptime7'] = website_uptime_percent($id, '7 DAY');
    $row['uptime30'] = website_uptime_percent($id, '30 DAY');
    $row['stats24'] = website_period_stats($id, '24 HOUR');
    $row['avg_ms'] = $row['stats24']['avg_ms'];
    $row['recent'] = website_recent_logs($id, 12);
    $row['outages'] = website_outages($id, 5);
    $row['since'] = $row['last_status_change'] ?: $row['last_checked'];
    $sites[] = $row;
    if ($row['uptime24'] !== null) {
        $sum24[] = $row['uptime24'];
    }
    if ($row['uptime7'] !== null) {
        $sum7[] = $row['uptime7'];
    }
    if ($row['uptime30'] !== null) {
        $sum30[] = $row['uptime30'];
    }
}

$upCount = 0;
$downCount = 0;
$unknownCount = 0;
$slowCount = 0;
$downSites = [];
foreach ($sites as $site) {
    $st = strtoupper((string) $site['status']);
    if ($st === 'UP') {
        $upCount++;
        if (!empty($site['is_slow'])) {
            $slowCount++;
        }
    } elseif ($st === 'DOWN') {
        $downCount++;
        $downSites[] = $site;
    } else {
        $unknownCount++;
    }
}

$totalSites = count($sites);
if ($totalSites === 0) {
    $overall = 'empty';
    $overallText = 'No services yet';
} elseif ($downCount === 0 && $unknownCount === 0 && $slowCount === 0) {
    $overall = 'ok';
    $overallText = 'All systems operational';
} elseif ($downCount === $totalSites) {
    $overall = 'major';
    $overallText = 'Major outage';
} elseif ($downCount > 0) {
    $overall = 'partial';
    $overallText = 'Partial system outage';
} else {
    $overall = 'partial';
    $overallText = 'Degraded performance';
}

$avg = function ($arr) {
    return $arr ? round(array_sum($arr) / count($arr), 2) : null;
};
$overall24 = $avg($sum24);
$overall7 = $avg($sum7);
$overall30 = $avg($sum30);

$lastUpdated = '';
foreach ($sites as $site) {
    if (!empty($site['last_checked']) && $site['last_checked'] > $lastUpdated) {
        $lastUpdated = $site['last_checked'];
    }
}

$assetPrefix = $statusAssetPrefix ?? '';
$showBack = !empty($statusShowBack);
$refreshSeconds = 60;
$publicUrl = public_status_url();
$tz = defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Shanghai';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Service status | <?php echo h(APP_NAME); ?></title>
    <link rel="stylesheet" href="<?php echo h($assetPrefix); ?>assets/css/status.css">
</head>
<body class="sp-body" data-has-down="<?php echo $downCount > 0 ? '1' : '0'; ?>" data-refresh="<?php echo (int) $refreshSeconds; ?>">
<div class="sp-wrap">
    <?php if ($showBack): ?>
        <div class="sp-admin-bar">
            <a class="sp-back" href="dashboard.php">&larr; Back to dashboard</a>
            <a class="sp-back sp-back-ghost" href="<?php echo h($publicUrl); ?>" target="_blank" rel="noopener">Open public page</a>
        </div>
    <?php endif; ?>

    <header class="sp-head">
        <div class="sp-brand">
            <span class="sp-logo">WM</span>
            <div>
                <strong><?php echo h(APP_NAME); ?></strong>
                <span>Public status · timezone <?php echo h($tz); ?></span>
            </div>
        </div>
        <div class="sp-tools">
            <button type="button" class="sp-tool" id="sp-sound" data-on="0">Alert sound off</button>
            <button type="button" class="sp-tool" id="sp-full">Fullscreen</button>
            <button type="button" class="sp-tool" id="sp-copy">Copy public link</button>
        </div>
    </header>

    <section class="sp-overall sp-overall-<?php echo h($overall); ?>">
        <h1>Service status</h1>
        <p class="sp-overall-text"><?php echo h($overallText); ?></p>
        <p class="sp-updated">
            Last check <?php echo $lastUpdated ? h($lastUpdated) . ' (' . h(format_relative($lastUpdated)) . ')' : 'just now'; ?>
            &nbsp;|&nbsp; Auto-refresh in <span id="sp-count"><?php echo (int) $refreshSeconds; ?></span> sec
            &nbsp;|&nbsp; <?php echo h($tz); ?>
        </p>
        <div class="sp-kpis">
            <div><span>Services</span><strong><?php echo $totalSites; ?></strong></div>
            <div><span>Operational</span><strong><?php echo $upCount; ?></strong></div>
            <div><span>Down</span><strong><?php echo $downCount; ?></strong></div>
            <div><span>Slow</span><strong><?php echo $slowCount; ?></strong></div>
            <div><span>Unknown</span><strong><?php echo $unknownCount; ?></strong></div>
            <div><span>Uptime 24h</span><strong><?php echo h(format_uptime($overall24)); ?></strong></div>
            <div><span>Uptime 7d</span><strong><?php echo h(format_uptime($overall7)); ?></strong></div>
            <div><span>Uptime 30d</span><strong><?php echo h(format_uptime($overall30)); ?></strong></div>
        </div>
    </section>

    <?php if ($downSites): ?>
        <section class="sp-now-down">
            <h2>Currently down</h2>
            <?php foreach ($downSites as $site): ?>
                <div class="sp-now-card">
                    <div>
                        <strong><?php echo h($site['name']); ?></strong>
                        <span><?php echo h($site['url']); ?></span>
                    </div>
                    <p>
                        Down for <?php echo h(format_duration_since($site['since'])); ?>
                        · <?php echo h(http_code_label($site['last_http_code'] ?? 0)); ?>
                        · Last check <?php echo h(format_relative($site['last_checked'])); ?>
                        <?php if (!empty($site['last_error'])): ?>
                            · <?php echo h($site['last_error']); ?>
                        <?php endif; ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="sp-services">
        <div class="sp-section-head">
            <h2>Services</h2>
            <div class="sp-filters">
                <button type="button" class="sp-filter active" data-filter="all">All</button>
                <button type="button" class="sp-filter" data-filter="up">Operational</button>
                <button type="button" class="sp-filter" data-filter="degraded">Degraded</button>
                <button type="button" class="sp-filter" data-filter="down">Down</button>
            </div>
        </div>
        <p class="sp-hint">Click a service to expand last checks and outage history. Green / orange / red bars = last 90 days.</p>
        <?php if (!$sites): ?>
            <p class="sp-empty">No websites added yet. Add your servers in Websites.</p>
        <?php else: ?>
            <?php foreach ($sites as $site): ?>
                <?php
                $st = strtoupper((string) $site['status']);
                $isSlow = !empty($site['is_slow']);
                if ($st === 'DOWN') {
                    $rowClass = 'down';
                    $label = 'Down';
                } elseif ($st === 'UP' && $isSlow) {
                    $rowClass = 'degraded';
                    $label = 'Degraded';
                } elseif ($st === 'UP') {
                    $rowClass = 'up';
                    $label = 'Operational';
                } else {
                    $rowClass = 'unknown';
                    $label = 'Not checked';
                }
                $stats = $site['stats24'];
                $sinceLabel = ($st === 'DOWN') ? 'Down for' : (($st === 'UP') ? 'Up for' : 'Since');
                ?>
                <article class="sp-row sp-row-<?php echo $rowClass; ?>" data-state="<?php echo $rowClass; ?>">
                    <button type="button" class="sp-row-toggle" aria-expanded="false">
                        <div class="sp-row-top">
                            <div>
                                <h3><?php echo h($site['name']); ?></h3>
                                <span class="sp-url"><?php echo h($site['url']); ?></span>
                            </div>
                            <div class="sp-state"><?php echo h($label); ?></div>
                        </div>
                    </button>
                    <?php if ($st === 'DOWN' && !empty($site['last_error'])): ?>
                        <p class="sp-reason">Reason: <?php echo h($site['last_error']); ?></p>
                    <?php endif; ?>
                    <div class="sp-grid">
                        <div><span>Last check</span><strong><?php echo $site['last_checked'] ? h($site['last_checked']) : '—'; ?></strong><em><?php echo h(format_relative($site['last_checked'])); ?></em></div>
                        <div><span>Response now</span><strong><?php echo format_ms($site['response_time']); ?></strong></div>
                        <div><span>Avg / min / max 24h</span><strong><?php echo format_ms($stats['avg_ms']); ?></strong><em><?php echo format_ms($stats['min_ms']); ?> – <?php echo format_ms($stats['max_ms']); ?></em></div>
                        <div><span>HTTP</span><strong><?php echo h(http_code_label($site['last_http_code'] ?? 0)); ?></strong></div>
                        <div><span><?php echo h($sinceLabel); ?></span><strong><?php echo h(format_duration_since($site['since'])); ?></strong><em><?php echo $site['since'] ? h($site['since']) : ''; ?></em></div>
                        <div><span>Check interval</span><strong><?php echo (int) $site['interval_minutes']; ?> min</strong></div>
                        <div><span>Checks 24h</span><strong><?php echo (int) $stats['total']; ?></strong><em><?php echo (int) $stats['up']; ?> up · <?php echo (int) $stats['down']; ?> down</em></div>
                        <div><span>Uptime</span><strong><?php echo h(format_uptime($site['uptime24'])); ?></strong><em>7d <?php echo h(format_uptime($site['uptime7'])); ?> · 30d <?php echo h(format_uptime($site['uptime30'])); ?></em></div>
                    </div>
                    <div class="sp-bars" title="Last 90 days">
                        <?php foreach ($site['bars'] as $bar): ?>
                            <?php
                            $title = $bar['date'];
                            $title .= $bar['ratio'] === null ? ': no data' : (': ' . number_format($bar['ratio'], 1) . '% uptime');
                            ?>
                            <span class="sp-bar sp-bar-<?php echo h($bar['class']); ?>" title="<?php echo h($title); ?>"></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="sp-details">
                        <p class="sp-detail-links">
                            <a href="<?php echo h($site['url']); ?>" target="_blank" rel="noopener">Open website</a>
                            <?php if ($showBack): ?>
                                · <a href="logs.php?website_id=<?php echo (int) $site['id']; ?>">Full logs</a>
                                · <a href="website_form.php?id=<?php echo (int) $site['id']; ?>">Edit</a>
                            <?php endif; ?>
                        </p>
                        <h4>Latest checks</h4>
                        <table class="sp-mini">
                            <thead>
                                <tr>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>HTTP</th>
                                    <th>Response</th>
                                    <th>Event</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (!$site['recent']): ?>
                                <tr><td colspan="5">No checks yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($site['recent'] as $log): ?>
                                    <tr>
                                        <td><?php echo h($log['checked_at']); ?> <span class="sp-ago"><?php echo h(format_relative($log['checked_at'])); ?></span></td>
                                        <td><?php echo h($log['status']); ?></td>
                                        <td><?php echo h(http_code_label($log['http_code'] ?? 0)); ?></td>
                                        <td><?php echo format_ms($log['response_time']); ?></td>
                                        <td><?php echo !empty($log['is_status_change']) ? 'Status changed' : '—'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                        <h4>Recent outages</h4>
                        <?php if (!$site['outages']): ?>
                            <p class="sp-empty">No recorded outages for this service.</p>
                        <?php else: ?>
                            <ul class="sp-outage-list">
                                <?php foreach ($site['outages'] as $outage): ?>
                                    <li>
                                        <strong><?php echo !empty($outage['ongoing']) ? 'Ongoing' : 'Resolved'; ?></strong>
                                        started <?php echo h($outage['started']); ?>
                                        · lasted <?php echo h($outage['duration']); ?>
                                        <?php if (!empty($outage['ended'])): ?>
                                            · recovered <?php echo h($outage['ended']); ?>
                                        <?php endif; ?>
                                        · <?php echo h(http_code_label($outage['http_code'] ?? 0)); ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
        <p class="sp-legend">
            <span class="sp-bar sp-bar-excellent"></span> 99.5%+ &nbsp;
            <span class="sp-bar sp-bar-good"></span> 95–99.5% &nbsp;
            <span class="sp-bar sp-bar-bad"></span> below 95% &nbsp;
            <span class="sp-bar sp-bar-none"></span> no data
        </p>
    </section>

    <footer class="sp-foot">
        Public page: <code><?php echo h($publicUrl); ?></code>
        · timezone <?php echo h($tz); ?>
        · Telegram alerts are sent by the admin monitor
    </footer>
</div>
<script src="<?php echo h($assetPrefix); ?>assets/js/status.js"></script>
</body>
</html>
