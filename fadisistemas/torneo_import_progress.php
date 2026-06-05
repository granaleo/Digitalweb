<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/torneo_import_progress.php';

requireNivel('admin');

header('Content-Type: application/json; charset=UTF-8');

$token = isset($_GET['token']) ? (string) $_GET['token'] : '';
if (!torneo_import_progress_valid_token($token)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'token'], JSON_UNESCAPED_UNICODE);

    exit;
}

$path = torneo_import_progress_path($token);
$sessionMatch = isset($_SESSION['torneo_import_prog_token']) && hash_equals((string) $_SESSION['torneo_import_prog_token'], $token);

if (!$sessionMatch && !is_readable($path)) {
    echo json_encode([
        'ok' => true,
        'pct' => 0,
        'step' => 'Preparando servidor…',
        'done' => false,
        'error' => null,
        'waiting' => true,
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$raw = @file_get_contents($path);
if ($raw === false || $raw === '') {
    echo json_encode([
        'ok' => true,
        'pct' => 0,
        'step' => 'En progreso…',
        'done' => false,
        'error' => null,
        'waiting' => !$sessionMatch,
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    echo json_encode([
        'ok' => true,
        'pct' => 0,
        'step' => 'En progreso…',
        'done' => false,
        'error' => null,
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE);
