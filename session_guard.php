<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const SESSION_IDLE_LIMIT_SECONDS = 1800; // 30 minutes

/**
 * Enforce login + role + idle timeout + suspension check.
 * Does not log users out on page refresh; only on inactivity window.
 */
function require_session(array $allowedRoles, bool $json = false): void
{
    $isLoggedIn = isset($_SESSION['user_id'], $_SESSION['user_role']);
    $role = (string) ($_SESSION['user_role'] ?? '');

    if (!$isLoggedIn || !in_array($role, $allowedRoles, true)) {
        if ($json) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        } else {
            header('Location: login.php');
        }
        exit;
    }

    $now = time();
    $lastActivity = (int) ($_SESSION['last_activity'] ?? $now);
    if (($now - $lastActivity) > SESSION_IDLE_LIMIT_SECONDS) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();

        if ($json) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Session expired after 30 minutes of inactivity.']);
        } else {
            header('Location: login.php?timeout=1');
        }
        exit;
    }

    // Check if user is suspended (require_once config.php for $pdo)
    $userId = (int) $_SESSION['user_id'];
    if ($userId > 0) {
        require_once __DIR__ . '/config.php';
        try {
            $checkStmt = $pdo->prepare("SELECT status FROM users WHERE id = ? LIMIT 1");
            $checkStmt->execute([$userId]);
            $userRow = $checkStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($userRow && (string)($userRow['status'] ?? 'active') === 'suspended') {
                // User has been suspended - destroy session immediately
                $_SESSION = [];
                if (ini_get('session.use_cookies')) {
                    $params = session_get_cookie_params();
                    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
                }
                session_destroy();

                if ($json) {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Your account has been suspended. Contact the administrator.']);
                } else {
                    header('Location: login.php?suspended=1');
                }
                exit;
            }
        } catch (Throwable $e) {
            // If database check fails, allow access to prevent system failure
            error_log('Suspension check failed: ' . $e->getMessage());
        }
    }

    // Refresh activity timestamp on each valid request.
    $_SESSION['last_activity'] = $now;
    if (!isset($_SESSION['login_time'])) {
        $_SESSION['login_time'] = $now;
    }
}

