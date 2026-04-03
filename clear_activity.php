<?php
declare(strict_types=1);

require_once __DIR__ . '/session_guard.php';
require_session(['student', 'staff', 'admin', 'super_admin'], true);
header('Content-Type: application/json');

$scope = (string) ($_POST['scope'] ?? '');
$role = (string) ($_SESSION['user_role'] ?? '');

$allowed = [
    'student' => ['student'],
    'staff' => ['staff', 'admin', 'super_admin'],
    'admin' => ['admin', 'super_admin'],
];

if (!isset($allowed[$scope]) || !in_array($role, $allowed[$scope], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized scope']);
    exit;
}

$_SESSION[$scope . '_activity_seen_at'] = date('Y-m-d H:i:s');
echo json_encode(['success' => true]);

