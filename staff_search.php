<?php
declare(strict_types=1);

require_once __DIR__ . '/session_guard.php';
require_session(['staff', 'admin', 'super_admin'], true);
header('Content-Type: application/json');

require __DIR__ . '/config.php'; // provides $pdo

$q = trim((string) ($_GET['q'] ?? ''));
if ($q === '') {
    echo json_encode(['success' => true, 'members' => [], 'books' => [], 'transactions' => []]);
    exit;
}

$like = '%' . $q . '%';

try {
    $memberStmt = $pdo->prepare("
        SELECT id, name, email, role
        FROM users
        WHERE name LIKE ? OR email LIKE ?
        ORDER BY role DESC, name ASC
        LIMIT 8
    ");
    $memberStmt->execute([$like, $like]);
    $members = $memberStmt->fetchAll(PDO::FETCH_ASSOC);

    $bookStmt = $pdo->prepare("
        SELECT id, title, author, isbn, category, available_copies
        FROM books
        WHERE status = 'active'
          AND (title LIKE ? OR author LIKE ? OR isbn LIKE ?)
        ORDER BY available_copies DESC, title ASC
        LIMIT 8
    ");
    $bookStmt->execute([$like, $like, $like]);
    $books = $bookStmt->fetchAll(PDO::FETCH_ASSOC);

    $txStmt = $pdo->prepare("
        SELECT
            l.id AS loan_id,
            l.status,
            l.issue_date,
            l.due_date,
            u.name AS student_name,
            u.email AS student_email,
            b.title AS book_title,
            b.isbn AS book_isbn
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN books b ON b.id = l.book_id
        WHERE
            (b.title LIKE ? OR b.isbn LIKE ? OR u.name LIKE ? OR u.email LIKE ?)
        ORDER BY l.id DESC
        LIMIT 10
    ");
    $txStmt->execute([$like, $like, $like, $like]);
    $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'members' => $members, 'books' => $books, 'transactions' => $transactions]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Search failed']);
}
?>

