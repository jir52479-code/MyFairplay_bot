<?php
/**
 * Entry Point / Webhook Router for Fairplay Bot
 */

$rawInput = file_get_contents('php://input');
$decoded = json_decode((string)$rawInput, true);

if (!is_array($decoded)) {
    header('Content-Type: application/json');
    echo json_encode([
        'ok' => true,
        'service' => 'fairplay-bot',
        'status' => 'running',
        'time' => date('c'),
    ]);
    exit;
}

require_once __DIR__ . '/bot.php';
