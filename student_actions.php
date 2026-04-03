<?php
declare(strict_types=1);

require_once __DIR__ . '/session_guard.php';
require_session(['student'], true);

header('Content-Type: application/json');

require __DIR__ . '/config.php'; // provides $pdo

$action = $_POST['action'] ?? '';

if ($action === 'record_payment') {
    $userId    = (int) $_SESSION['user_id'];
    $bookIsbn  = trim($_POST['book_isbn'] ?? '');
    $bookTitle = trim($_POST['book_title'] ?? '');
    $amount    = (float) ($_POST['amount'] ?? 0);
    $phone     = trim($_POST['phone'] ?? '');

    if ($amount <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Payment amount must be greater than 0.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        if ($bookIsbn === '' && $bookTitle === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Book selection is required for payment.']);
            exit;
        }

        // Resolve book ID (prefer ISBN, fall back to title).
        if ($bookIsbn !== '') {
            $bookStmt = $pdo->prepare("SELECT id, title FROM books WHERE isbn = ? LIMIT 1");
            $bookStmt->execute([$bookIsbn]);
        } else {
            $bookStmt = $pdo->prepare("SELECT id, title FROM books WHERE title = ? LIMIT 1");
            $bookStmt->execute([$bookTitle]);
        }
        $book = $bookStmt->fetch();
        if (!$book) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Selected book not found.']);
            exit;
        }

        // Unpaid fines for this student + selected book.
        $totalFinesStmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(f.amount), 0) AS total_unpaid,
                MIN(f.id) AS representative_fine_id
            FROM fines f
            JOIN loans l ON f.loan_id = l.id
            WHERE l.user_id = ? AND l.book_id = ? AND f.status = 'unpaid'
        ");
        $totalFinesStmt->execute([$userId, (int)$book['id']]);
        $row = $totalFinesStmt->fetch();
        $totalUnpaid = (float) ($row['total_unpaid'] ?? 0);
        $repFineId   = $row['representative_fine_id'] ?? null;

        if ($totalUnpaid <= 0) {
            $pdo->rollBack();
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'No unpaid fines found for the selected book.']);
            exit;
        }

        if ($amount + 0.00001 < $totalUnpaid) {
            $pdo->rollBack();
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Payment amount must cover the total unpaid fines for the selected book.']);
            exit;
        }

        // Mark those fines as paid and clear loan fine amounts.
        $updFines = $pdo->prepare("
            UPDATE fines f
            JOIN loans l ON f.loan_id = l.id
            SET f.status = 'paid'
            WHERE l.user_id = ? AND l.book_id = ? AND f.status = 'unpaid'
        ");
        $updFines->execute([$userId, (int)$book['id']]);

        $updLoans = $pdo->prepare("
            UPDATE loans
            SET fine_amount = 0
            WHERE user_id = ? AND book_id = ?
        ");
        $updLoans->execute([$userId, (int)$book['id']]);

        // Insert payment record tied to one fine row (representative) for UI linking.
        $stmt = $pdo->prepare("
            INSERT INTO payments (user_id, fine_id, method, amount, phone_number, status, paid_at)
            VALUES (?, ?, 'mpesa', ?, ?, 'confirmed', NOW())
        ");
        $stmt->execute([$userId, $repFineId, $amount, $phone]);

        // Log to activity table for traceability (student record is what staff/admin see).
        $logStmt = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, details, created_at)
            VALUES (?, 'student_paid', ?, NOW())
        ");
        $details = sprintf(
            'Paid KES %.2f for book: %s (cleared unpaid fines: KES %.2f). Phone: %s',
            $amount,
            $book['title'],
            $totalUnpaid,
            $phone
        );
        $logStmt->execute([$userId, $details]);

        // Also notify staff/admin in their dashboards (recent activity log).
        $staffIdsStmt = $pdo->query("SELECT id FROM users WHERE role IN ('staff', 'admin', 'super_admin')");
        $staffIds = $staffIdsStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($staffIds)) {
            $actorName = (string) ($_SESSION['user_name'] ?? 'Student');
            $actorEmail = (string) ($_SESSION['user_email'] ?? '');
            $staffLogStmt = $pdo->prepare("
                INSERT INTO activity_log (user_id, action, details, created_at)
                VALUES (?, 'student_paid_fines', ?, NOW())
            ");
            $staffDetails = sprintf(
                'Student %s (%s) paid KES %.2f for %s. Cleared unpaid fines: KES %.2f.',
                $actorName,
                $actorEmail,
                $amount,
                $book['title'],
                $totalUnpaid
            );
            foreach ($staffIds as $sid) {
                $staffLogStmt->execute([(int) $sid, $staffDetails]);
            }
        }

        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Payment recorded. Fines cleared successfully.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to record payment']);
    }

    exit;
}



// Student borrow book
if ($action === 'borrow_book') {
    $userId   = (int) $_SESSION['user_id'];
    $bookIsbn = trim($_POST['book_isbn'] ?? '');
    $reason   = trim($_POST['reason'] ?? 'Student borrow via dashboard');

    if ($bookIsbn === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Book ISBN required.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Check for outstanding fines
        $finesStmt = $pdo->prepare("
            SELECT SUM(f.amount) as total_fines 
            FROM fines f 
            JOIN loans l ON f.loan_id = l.id 
            WHERE l.user_id = ? AND f.status = 'unpaid'
        ");
        $finesStmt->execute([$userId]);
        $finesData = $finesStmt->fetch();
        $totalFines = (float) ($finesData['total_fines'] ?? 0);

        if ($totalFines > 0) {
            $pdo->rollBack();
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You have outstanding fines of KES ' . number_format($totalFines, 2) . '. Please pay your fines before borrowing new books.']);
            exit;
        }

        $bookStmt = $pdo->prepare("SELECT id, title, available_copies FROM books WHERE isbn = ? OR title = ? LIMIT 1");
        $bookStmt->execute([$bookIsbn, $bookIsbn]);
        $book = $bookStmt->fetch();

        if (!$book) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Book not found by ISBN/title. Please check exact book identifier.']);
            exit;
        }

        if ((int) $book['available_copies'] <= 0) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Book is currently not available for borrowing; no copies in stock.']);
            exit;
        }

        // Create a pending reservation request for staff approval.
        $posStmt = $pdo->prepare("
            SELECT COALESCE(MAX(position), 0) + 1 AS next_position
            FROM reservations
            WHERE book_id = ? AND status IN ('pending', 'ready')
        ");
        $posStmt->execute([(int)$book['id']]);
        $posRow = $posStmt->fetch();
        $position = (int) ($posRow['next_position'] ?? 1);

        $resStmt = $pdo->prepare("
            INSERT INTO reservations (user_id, book_id, position, status, created_at)
            VALUES (?, ?, ?, 'pending', NOW())
        ");
        $resStmt->execute([$userId, (int)$book['id'], $position]);

        $logStmt = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, details, created_at)
            VALUES (?, 'student_borrow_request', ?, NOW())
        ");
        $logStmt->execute([$userId, "Requested book {$bookIsbn} to staff. (Reservation position #{$position})"]);

        // Notify staff/admin about the pending borrow request.
        $staffIdsStmt = $pdo->query("SELECT id FROM users WHERE role IN ('staff', 'admin', 'super_admin')");
        $staffIds = $staffIdsStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($staffIds)) {
            $actorName = (string) ($_SESSION['user_name'] ?? 'Student');
            $actorEmail = (string) ($_SESSION['user_email'] ?? '');
            $staffLogStmt = $pdo->prepare("
                INSERT INTO activity_log (user_id, action, details, created_at)
                VALUES (?, 'borrow_request_received', ?, NOW())
            ");
            $staffDetails = sprintf(
                'Student %s (%s) requested book %s. Reservation position #%d.',
                $actorName,
                $actorEmail,
                $bookIsbn,
                $position
            );
            foreach ($staffIds as $sid) {
                $staffLogStmt->execute([(int) $sid, $staffDetails]);
            }
        }

        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Borrow request sent to staff for approval.']);
    } catch (Throwable $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Borrowing failed: ' . $e->getMessage()]);
    }
    exit;
}

// Student return book
if ($action === 'return_book') {
    $userId   = (int) $_SESSION['user_id'];
    $bookIsbn = trim($_POST['book_isbn'] ?? '');
    $condition = trim($_POST['condition'] ?? 'good');
    $fine      = (float) ($_POST['fine'] ?? 0);

    if ($bookIsbn === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Book ISBN required.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $bookStmt = $pdo->prepare("SELECT id FROM books WHERE isbn = ? LIMIT 1");
        $bookStmt->execute([$bookIsbn]);
        $book = $bookStmt->fetch();

        if (!$book) {
            throw new RuntimeException('Book not found.');
        }

        $loanStmt = $pdo->prepare("SELECT id FROM loans WHERE user_id = ? AND book_id = ? AND status IN ('issued','overdue') ORDER BY id DESC LIMIT 1");
        $loanStmt->execute([$userId, $book['id']]);
        $loan = $loanStmt->fetch();

        if (!$loan) {
            throw new RuntimeException('Active loan not found for this student.');
        }

        $updateLoan = $pdo->prepare("UPDATE loans SET return_date = CURDATE(), status = 'returned', fine_amount = ? WHERE id = ?");
        $updateLoan->execute([$fine, $loan['id']]);

        $invStmt = $pdo->prepare("UPDATE books SET available_copies = available_copies + 1 WHERE id = ?");
        $invStmt->execute([$book['id']]);

        if ($fine > 0) {
            // If a fine already exists for this loan, update it (avoid duplicate unpaid fines).
            $existingFineStmt = $pdo->prepare("SELECT id FROM fines WHERE loan_id = ? AND status = 'unpaid' ORDER BY id DESC LIMIT 1");
            $existingFineStmt->execute([(int)$loan['id']]);
            $existingFineId = $existingFineStmt->fetchColumn();

            if ($existingFineId) {
                $updFineStmt = $pdo->prepare("UPDATE fines SET amount = ? WHERE id = ?");
                $updFineStmt->execute([$fine, (int)$existingFineId]);
            } else {
                $fineStmt = $pdo->prepare("INSERT INTO fines (loan_id, amount, currency, reason, status, created_at) VALUES (?, ?, 'KES', 'Overdue return', 'unpaid', NOW())");
                $fineStmt->execute([$loan['id'], $fine]);
            }
        }

        $returnStmt = $pdo->prepare("INSERT INTO books_returned (loan_id, book_id, user_id, return_date, `condition`, fine_amount, processed_by, created_at) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, NOW())");
        $returnStmt->execute([$loan['id'], $book['id'], $userId, $condition, $fine, $userId]);

        $logStmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, details, created_at) VALUES (?, 'student_return', ?, NOW())");
        $logStmt->execute([$userId, "Returned {$bookIsbn} with condition {$condition}"]);

        // Notify staff/admin about the return.
        $staffIdsStmt = $pdo->query("SELECT id FROM users WHERE role IN ('staff', 'admin', 'super_admin')");
        $staffIds = $staffIdsStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($staffIds)) {
            $actorName = (string) ($_SESSION['user_name'] ?? 'Student');
            $actorEmail = (string) ($_SESSION['user_email'] ?? '');
            $staffLogStmt = $pdo->prepare("
                INSERT INTO activity_log (user_id, action, details, created_at)
                VALUES (?, 'student_return_processed', ?, NOW())
            ");
            $staffDetails = sprintf(
                'Student %s (%s) returned %s. Condition: %s. Fine: %.2f.',
                $actorName,
                $actorEmail,
                $bookIsbn,
                $condition,
                $fine
            );
            foreach ($staffIds as $sid) {
                $staffLogStmt->execute([(int) $sid, $staffDetails]);
            }
        }

        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Book returned successfully.']);
    } catch (Throwable $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Return failed: ' . $e->getMessage()]);
    }
    exit;
}

// Student cancels a pending reservation
if ($action === 'cancel_reservation') {
    $userId = (int) $_SESSION['user_id'];
    $reservationId = (int) ($_POST['reservation_id'] ?? 0);

    if ($reservationId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Reservation id is required.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $resStmt = $pdo->prepare("
            SELECT id FROM reservations
            WHERE id = ? AND user_id = ? AND status = 'pending'
            LIMIT 1
        ");
        $resStmt->execute([$reservationId, $userId]);
        $res = $resStmt->fetch();

        if (!$res) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Reservation not found or not cancellable.']);
            exit;
        }

        $upd = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ?");
        $upd->execute([$reservationId]);

        $logStmt = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, details, created_at)
            VALUES (?, 'reservation_cancelled', ?, NOW())
        ");
        $logStmt->execute([$userId, "Cancelled reservation #{$reservationId}"]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Reservation cancelled.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Cancellation failed: ' . $e->getMessage()]);
    }

    exit;
}

// Student renew loan (extend due date)
if ($action === 'renew_loan') {
    $userId    = (int) $_SESSION['user_id'];
    $bookIsbn  = trim($_POST['book_isbn'] ?? '');
    $days      = (int) ($_POST['days'] ?? 2);

    if ($bookIsbn === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Book ISBN required.']);
        exit;
    }
    if ($days < 1) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Renewal days must be at least 1.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Check for outstanding fines
        $finesStmt = $pdo->prepare("
            SELECT COALESCE(SUM(f.amount), 0) AS total_fines
            FROM fines f
            JOIN loans l ON f.loan_id = l.id
            WHERE l.user_id = ? AND f.status = 'unpaid'
        ");
        $finesStmt->execute([$userId]);
        $finesData = $finesStmt->fetch();
        $totalFines = (float) ($finesData['total_fines'] ?? 0);

        if ($totalFines > 0) {
            $pdo->rollBack();
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'You have outstanding fines of KES ' . number_format($totalFines, 2) . '. Please pay before renewing.'
            ]);
            exit;
        }

        // Find the most recent active loan by ISBN
        $loanStmt = $pdo->prepare("
            SELECT l.id
            FROM loans l
            JOIN books b ON l.book_id = b.id
            WHERE l.user_id = ? AND b.isbn = ? AND l.status IN ('issued','overdue')
            ORDER BY l.id DESC
            LIMIT 1
        ");
        $loanStmt->execute([$userId, $bookIsbn]);
        $loan = $loanStmt->fetch();

        if (!$loan) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Active loan not found for this book.']);
            $pdo->rollBack();
            exit;
        }

        $loanId = (int) $loan['id'];

        // Extend due date from max(current due_date, today) by N days
        $updLoan = $pdo->prepare("
            UPDATE loans
            SET due_date = DATE_ADD(GREATEST(due_date, CURDATE()), INTERVAL ? DAY),
                status = 'issued'
            WHERE id = ?
        ");
        $updLoan->execute([$days, $loanId]);

        $logStmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, details, created_at) VALUES (?, 'student_renew', ?, NOW())");
        $logStmt->execute([$userId, "Renewed {$bookIsbn} by {$days} days"]);

        // Notify staff/admin about renewal request.
        $staffIdsStmt = $pdo->query("SELECT id FROM users WHERE role IN ('staff', 'admin', 'super_admin')");
        $staffIds = $staffIdsStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($staffIds)) {
            $actorName = (string) ($_SESSION['user_name'] ?? 'Student');
            $actorEmail = (string) ($_SESSION['user_email'] ?? '');
            $staffLogStmt = $pdo->prepare("
                INSERT INTO activity_log (user_id, action, details, created_at)
                VALUES (?, 'renewal_requested', ?, NOW())
            ");
            $staffDetails = sprintf(
                'Student %s (%s) renewed book %s for %d days.',
                $actorName,
                $actorEmail,
                $bookIsbn,
                $days
            );
            foreach ($staffIds as $sid) {
                $staffLogStmt->execute([(int) $sid, $staffDetails]);
            }
        }

        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Book renewed successfully.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Renewal failed: ' . $e->getMessage()]);
    }

    exit;
}

// Student report lost book
if ($action === 'report_lost') {
    $userId   = (int) $_SESSION['user_id'];
    $bookIsbn = trim($_POST['book_isbn'] ?? '');
    $cost     = (float) ($_POST['replacement_cost'] ?? 0);

    if ($bookIsbn === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Book ISBN required.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $bookStmt = $pdo->prepare("SELECT id FROM books WHERE isbn = ? LIMIT 1");
        $bookStmt->execute([$bookIsbn]);
        $book = $bookStmt->fetch();

        if (!$book) {
            throw new RuntimeException('Book not found.');
        }

        $loanStmt = $pdo->prepare("SELECT id FROM loans WHERE user_id = ? AND book_id = ? AND status IN ('issued','overdue') ORDER BY id DESC LIMIT 1");
        $loanStmt->execute([$userId, $book['id']]);
        $loan = $loanStmt->fetch();

        if (!$loan) {
            throw new RuntimeException('Active loan not found for this student.');
        }

        $updateLoan = $pdo->prepare("UPDATE loans SET status = 'lost', fine_amount = ? WHERE id = ?");
        $updateLoan->execute([$cost, $loan['id']]);

        $lostStmt = $pdo->prepare("INSERT INTO lost_books (loan_id, book_id, user_id, reported_date, replacement_cost, status, reported_by, created_at) VALUES (?, ?, ?, CURDATE(), ?, 'reported', ?, NOW())");
        $lostStmt->execute([$loan['id'], $book['id'], $userId, $cost, $userId]);

        $fineStmt = $pdo->prepare("INSERT INTO fines (loan_id, amount, currency, reason, status, created_at) VALUES (?, ?, 'KES', 'Lost book replacement', 'unpaid', NOW())");
        $fineStmt->execute([$loan['id'], $cost]);

        $logStmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, details, created_at) VALUES (?, 'student_lost', ?, NOW())");
        $logStmt->execute([$userId, "Reported lost book {$bookIsbn}"]);

        // Notify staff/admin about lost report.
        $staffIdsStmt = $pdo->query("SELECT id FROM users WHERE role IN ('staff', 'admin', 'super_admin')");
        $staffIds = $staffIdsStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($staffIds)) {
            $actorName = (string) ($_SESSION['user_name'] ?? 'Student');
            $actorEmail = (string) ($_SESSION['user_email'] ?? '');
            $staffLogStmt = $pdo->prepare("
                INSERT INTO activity_log (user_id, action, details, created_at)
                VALUES (?, 'lost_report_received', ?, NOW())
            ");
            $staffDetails = sprintf(
                'Student %s (%s) reported lost book %s. Replacement cost: %.2f.',
                $actorName,
                $actorEmail,
                $bookIsbn,
                $cost
            );
            foreach ($staffIds as $sid) {
                $staffLogStmt->execute([(int) $sid, $staffDetails]);
            }
        }

        $pdo->commit();

        echo json_encode(['success' => true, 'message' => 'Lost report recorded successfully.']);
    } catch (Throwable $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Report lost failed: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action']);
exit;
