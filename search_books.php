<?php
declare(strict_types=1);

require_once __DIR__ . '/session_guard.php';
require_session(['student'], true);
header('Content-Type: application/json');

require __DIR__ . '/config.php'; // provides $pdo

$q = trim((string) ($_GET['q'] ?? ''));
if ($q === '') {
    echo json_encode(['success' => true, 'books' => []]);
    exit;
}

$like = '%' . $q . '%';

try {
    $stmt = $pdo->prepare("
        SELECT
            title,
            author,
            isbn,
            category,
            cover_url,
            available_copies
        FROM books
        WHERE status = 'active'
          AND (isbn LIKE ? OR title LIKE ? OR author LIKE ?)
        ORDER BY available_copies DESC, title ASC
        LIMIT 10
    ");
    $stmt->execute([$like, $like, $like]);
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'books' => $books]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Search failed']);
}
?>

