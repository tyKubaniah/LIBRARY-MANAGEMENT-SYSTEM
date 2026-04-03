<?php
declare(strict_types=1);

require_once __DIR__ . '/session_guard.php';
require_session(['staff', 'admin', 'super_admin'], true);
header('Content-Type: application/json');
require __DIR__ . '/config.php';

try {
    $staffSeenAt = (string) ($_SESSION['staff_activity_seen_at'] ?? '1970-01-01 00:00:00');
    $stmt = $pdo->prepare("
        SELECT a.action, a.details, a.created_at, u.name AS user_name
        FROM activity_log a
        LEFT JOIN users u ON u.id = a.user_id
        WHERE a.created_at > ? AND a.created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
        ORDER BY a.created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$staffSeenAt]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['created_at_fmt'] = !empty($r['created_at']) ? date('M d, Y H:i', strtotime((string) $r['created_at'])) : '';
    }
    echo json_encode(['success' => true, 'activities' => $rows]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to load activity']);
}

