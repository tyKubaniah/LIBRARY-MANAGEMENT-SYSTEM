<?php
declare(strict_types=1);

session_start();
require __DIR__ . '/config.php';

try {
    if (isset($_SESSION['user_id'])) {
        $userId = (int) $_SESSION['user_id'];
        $userRole = (string) ($_SESSION['user_role'] ?? '');

        $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, details, created_at) VALUES (?, 'user_logout', ?, NOW())");
        $stmt->execute([$userId, 'Logout']);

        // Student recent activity should be cleared after logout.
        if ($userRole === 'student') {
            $del = $pdo->prepare("DELETE FROM activity_log WHERE user_id = ?");
            $del->execute([$userId]);
        }
    }
} catch (Throwable $e) {
    // ignore logging failure on logout
}

$_SESSION = [];
session_destroy();

header("Location: index.php");
exit();
?>