<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';

$user = require_login(true);
header('Content-Type: application/json');

$pdo = db();
$userId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'ok' => true,
        'unread_count' => unread_notification_count($userId),
        'items' => recent_notifications($userId, 12),
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf(true);
    $raw = file_get_contents('php://input');
    $payload = json_decode((string)$raw, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }
    $action = (string)($payload['action'] ?? '');
    if ($action === 'mark_read') {
        $id = (int)($payload['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        echo json_encode(['ok' => true, 'unread_count' => unread_notification_count($userId)]);
        exit;
    }
    if ($action === 'mark_all_read') {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        echo json_encode(['ok' => true, 'unread_count' => 0]);
        exit;
    }
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unsupported action']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
