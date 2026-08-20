<?php
/**
 * Telegram Bot API notification module
 */

function telegram_send($text)
{
    $token = trim((string) get_setting('telegram_bot_token'));
    $chatId = trim((string) get_setting('telegram_chat_id'));

    if ($token === '' || $chatId === '') {
        return ['ok' => false, 'error' => 'Telegram bot token or chat ID is not configured.'];
    }

    $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';
    $payload = json_encode([
        'chat_id' => $chatId,
        'text' => $text,
        'disable_web_page_preview' => true,
    ]);

    $lastError = 'Telegram send failed';
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);

        if ($errno) {
            $lastError = 'cURL error: ' . $error;
        } else {
            $json = json_decode((string) $raw, true);
            if (is_array($json) && !empty($json['ok'])) {
                return ['ok' => true, 'error' => null];
            }
            $lastError = is_array($json)
                ? (string) ($json['description'] ?? 'Unknown Telegram error')
                : 'Invalid Telegram response';
        }

        if ($attempt < 3) {
            usleep(400000);
        }
    }

    return ['ok' => false, 'error' => $lastError];
}

function telegram_format_alert($type, $website, $status, $responseTime, $eventTime, $httpCode = null, $isReminder = false)
{
    $type = strtoupper($type);
    if ($type === 'DOWN' && $isReminder) {
        $title = '🔴 STILL DOWN: Website is still offline';
    } elseif ($type === 'DOWN') {
        $title = '🔴 ALERT: Website DOWN';
    } elseif ($type === 'UP') {
        $title = '🟢 RECOVERY: Website back UP';
    } else {
        $title = '🟡 WARNING: Slow response detected';
    }

    $rt = ($responseTime === null || $responseTime === '') ? 'N/A' : ((int) $responseTime . ' ms');
    $http = $httpCode ? http_code_label($httpCode) : 'No HTTP response';

    $lines = [
        $title,
        '',
        'Website: ' . $website['name'],
        'URL: ' . $website['url'],
        'Status: ' . $status,
        'HTTP Code: ' . $http,
        'Response Time: ' . $rt,
        'Time: ' . $eventTime,
    ];
    if ($type === 'DOWN' && !empty($website['last_error'])) {
        $lines[] = 'Reason: ' . $website['last_error'];
    }
    if ($type === 'DOWN' && $isReminder && !empty($website['last_status_change'])) {
        $lines[] = 'Down since: ' . $website['last_status_change'];
        $lines[] = 'Duration: ' . format_duration_since($website['last_status_change']);
    }
    return implode("\n", $lines);
}

function save_alert($websiteId, $type, $message)
{
    global $conn;
    $sentAt = date('Y-m-d H:i:s');
    $stmt = $conn->prepare('INSERT INTO alerts (website_id, alert_type, message, sent_at) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $websiteId, $type, $message, $sentAt);
    $stmt->execute();
    $stmt->close();
}

function send_status_alert($type, $website, $status, $responseTime, $httpCode = null, $isReminder = false)
{
    $eventTime = date('Y-m-d H:i:s');
    $message = telegram_format_alert($type, $website, $status, $responseTime, $eventTime, $httpCode, $isReminder);
    $result = telegram_send($message);
    $result['type'] = $type;
    $result['reminder'] = $isReminder;
    if (!empty($result['ok'])) {
        save_alert((int) $website['id'], $type, $message);
        set_setting('telegram_last_error', '');
        set_setting('telegram_last_ok', $eventTime);
    } else {
        set_setting('telegram_last_error', $result['error'] ?? 'Telegram send failed');
    }
    return $result;
}
