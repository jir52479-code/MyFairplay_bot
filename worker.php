<?php
/**
 * Background Worker for Fairplay Auto Register + Withdraw Password Bot
 */

define('BOT_LIB_ONLY', true);
require_once __DIR__ . '/bot.php';

$payloadRaw = null;
$token = null;

if (PHP_SAPI === 'cli') {
    $b64 = $argv[1] ?? '';
    $token = $argv[2] ?? '';
    if ($b64 !== '') {
        $decoded = base64_decode($b64, true);
        if ($decoded !== false) $payloadRaw = $decoded;
    }
} else {
    header('Content-Type: application/json');
    $token = $_SERVER['HTTP_X_WORKER_TOKEN'] ?? '';
    $payloadRaw = file_get_contents('php://input');
    echo '{"ok":true}';
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    else { while (ob_get_level()) ob_end_flush(); flush(); }
}

if (!$payloadRaw || !$token) {
    exit;
}

$expectedToken = hash_hmac('sha256', $payloadRaw, WORKER_SECRET);
if (!hash_equals($expectedToken, $token)) {
    error_log('Worker rejected: invalid signature');
    exit;
}

$data = json_decode($payloadRaw, true);
if (!is_array($data)) {
    exit;
}

$uid = (int)($data['uid'] ?? 0);
$chat_id = (int)($data['chat_id'] ?? 0);
$urls = is_array($data['urls'] ?? null) ? $data['urls'] : [];
$scan_msg_id = $data['scan_msg_id'] ?? null;
$regPass = isset($data['reg_pass']) && $data['reg_pass'] !== '' ? (string)$data['reg_pass'] : null;
$withdrawPass = isset($data['withdraw_pass']) && $data['withdraw_pass'] !== '' ? (string)$data['withdraw_pass'] : null;

if ($uid <= 0 || $chat_id <= 0 || empty($urls)) {
    exit;
}

try {
    runAutoFlow($uid, $chat_id, $urls, $scan_msg_id, $regPass, $withdrawPass);
} catch (Throwable $e) {
    error_log('Worker error: ' . $e->getMessage());
    send_premium($chat_id, [
        ['❌', null],
        [" WORKER ERROR: " . substr($e->getMessage(), 0, 120), null],
    ], mainMenuKeyboard($uid));
}
