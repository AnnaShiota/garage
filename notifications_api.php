<?php
require_once __DIR__ . '/functions.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'not_authenticated']);
    exit;
}

$browserNotifications = [];

if (isset($_GET['browser'])) {
    $browserNotifications = get_unsent_browser_notifications((int) $user['id']);
    mark_browser_notifications_sent(
        (int) $user['id'],
        array_map(static fn($notification) => (int) $notification['id'], $browserNotifications)
    );
}

echo json_encode([
    'unread_count' => count_unread_notifications((int) $user['id']),
    'notifications' => array_map(static fn($notification) => [
        'id' => (int) $notification['id'],
        'title' => $notification['title'],
        'body' => $notification['body'] ?? '',
        'url' => $notification['url'] ?: 'notifications.php',
        'created_at' => $notification['created_at'],
    ], $browserNotifications),
], JSON_UNESCAPED_UNICODE);
