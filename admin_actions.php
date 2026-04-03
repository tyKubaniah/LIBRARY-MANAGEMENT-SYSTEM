<?php
declare(strict_types=1);

require_once __DIR__ . '/session_guard.php';
require_session(['admin', 'super_admin', 'staff'], true);
header('Content-Type: application/json');

require __DIR__ . '/config.php'; // provides $pdo

$action = $_POST['action'] ?? '';
$adminId = (int) $_SESSION['user_id'];
$userRole = (string) ($_SESSION['user_role'] ?? 'staff');

function log_activity(PDO $pdo, int $userId, string $action, string $details = ''): void {
    $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, details, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$userId, $action, $details]);
}

try {
    if ($action === 'issue_loan') {
        $memberIdPost = (int) ($_POST['member_id'] ?? 0);
        $bookIdPost   = (int) ($_POST['book_id'] ?? 0);
        $memberEmail  = trim($_POST['member_email'] ?? '');
        $bookIsbn     = trim($_POST['book_isbn'] ?? '');
        $issueDate    = $_POST['issue_date'] ?? date('Y-m-d');
        $dueDate      = $_POST['due_date'] ?? date('Y-m-d', strtotime('+2 days'));
        $reason       = trim($_POST['reason'] ?? '');

        if ($memberIdPost <= 0 && $memberEmail === '') {
            throw new RuntimeException('Member ID or member email is required.');
        }
        if ($bookIdPost <= 0 && $bookIsbn === '') {
            throw new RuntimeException('Book ID or book ISBN is required.');
        }

        // Find user (issue to students only)
        if ($memberIdPost > 0) {
            $u = $pdo->prepare("SELECT id, role, email FROM users WHERE id = ? LIMIT 1");
            $u->execute([$memberIdPost]);
        } else {
            $u = $pdo->prepare("SELECT id, role, email FROM users WHERE email = ? LIMIT 1");
            $u->execute([$memberEmail]);
        }
        $user = $u->fetch();
        if (!$user) {
            throw new RuntimeException('Member not found.');
        }
        if (($user['role'] ?? '') !== 'student') {
            throw new RuntimeException('Books can only be issued to student accounts.');
        }
        $userId = (int) $user['id'];
        $memberEmail = trim((string) ($user['email'] ?? $memberEmail));

        // Find book
        if ($bookIdPost > 0) {
            $b = $pdo->prepare("SELECT id, available_copies, isbn FROM books WHERE id = ? LIMIT 1");
            $b->execute([$bookIdPost]);
        } else {
            $b = $pdo->prepare("SELECT id, available_copies, isbn FROM books WHERE isbn = ? LIMIT 1");
            $b->execute([$bookIsbn]);
        }
        $book = $b->fetch();
        if (!$book) {
            throw new RuntimeException($bookIdPost > 0 ? 'Book not found (by ID).' : 'Book not found (by ISBN).');
        }
        if ((int) $book['available_copies'] <= 0) {
            throw new RuntimeException('No available copies for this book.');
        }
        $bookId = (int) $book['id'];
        $bookIsbn = trim((string) ($book['isbn'] ?? $bookIsbn));

        $pdo->beginTransaction();

        // Insert loan
        $stmt = $pdo->prepare("
            INSERT INTO loans (user_id, book_id, issued_by, issue_date, due_date, status, notes, created_at)
            VALUES (?, ?, ?, ?, ?, 'issued', ?, NOW())
        ");
        $stmt->execute([$userId, $bookId, $adminId, $issueDate, $dueDate, $reason]);

        // Record the issue event separately for reporting/audit.
        $issueStmt = $pdo->prepare("
            INSERT INTO issues (user_id, book_id, issued_by, issue_date, due_date, notes, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $issueStmt->execute([$userId, $bookId, $adminId, $issueDate, $dueDate, $reason]);

        // Update inventory
        $upd = $pdo->prepare("UPDATE books SET available_copies = available_copies - 1 WHERE id = ?");
        $upd->execute([$bookId]);

        log_activity($pdo, $adminId, 'issue_loan', "User {$memberEmail}, Book ISBN {$bookIsbn}");

        // Student-facing activity log (so they see the issue in their dashboard).
        $studentLog = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, details, created_at)
            VALUES (?, 'book_issued', ?, NOW())
        ");
        $studentLog->execute([
            $userId,
            "Your book has been issued: {$bookIsbn} (approved by staff/admin)."
        ]);

        $pdo->commit();
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'return_loan') {
        $bookIsbn  = trim($_POST['book_isbn'] ?? '');
        $returnDate = $_POST['return_date'] ?? date('Y-m-d');
        $condition = $_POST['condition'] ?? 'good';
        $fine      = (float) ($_POST['fine'] ?? 0);
        $waive     = ($_POST['waive'] ?? '0') === '1';
        $memberEmail = trim($_POST['member_email'] ?? '');

        if ($bookIsbn === '') {
            throw new RuntimeException('Book ISBN is required.');
        }

        // Find book id
        $b = $pdo->prepare("SELECT id FROM books WHERE isbn = ? LIMIT 1");
        $b->execute([$bookIsbn]);
        $book = $b->fetch();
        if (!$book) {
            throw new RuntimeException("Book not found in system (ISBN: {$bookIsbn}).");
        }
        $bookId = (int) $book['id'];

        // Find latest open loan for this book
        if ($memberEmail !== '') {
            $memberStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $memberStmt->execute([$memberEmail]);
            $memberRow = $memberStmt->fetch();
            if (!$memberRow) {
                throw new RuntimeException("Student not found in system (Email: {$memberEmail}).");
            }

            $l = $pdo->prepare("
                SELECT id, user_id FROM loans
                WHERE book_id = ? AND user_id = ? AND status IN ('issued','overdue')
                ORDER BY id DESC LIMIT 1
            ");
            $l->execute([$bookId, (int) $memberRow['id']]);
        } else {
            $l = $pdo->prepare("
                SELECT id, user_id FROM loans
                WHERE book_id = ? AND status IN ('issued','overdue')
                ORDER BY id DESC LIMIT 1
            ");
            $l->execute([$bookId]);
        }
        $loan = $l->fetch();
        if (!$loan) {
            // FALLBACK: No active loan - create books_returned record without loan reference
            // This allows staff to process returns for books that may have had loans already closed
            // or for books returned outside normal workflow
            if (in_array($userRole, ['staff', 'admin', 'super_admin'], true)) {
                $pdo->beginTransaction();
                
                // Get the borrower if specified
                $borrowerIdForReturn = null;
                if ($memberEmail !== '') {
                    $memberStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                    $memberStmt->execute([$memberEmail]);
                    $memberRow = $memberStmt->fetch();
                    if ($memberRow) {
                        $borrowerIdForReturn = (int) $memberRow['id'];
                    }
                }
                
                // Create books_returned record without loan_id
                if ($borrowerIdForReturn) {
                    $returnStmt = $pdo->prepare("
                        INSERT INTO books_returned (book_id, user_id, return_date, condition, fine_amount, processed_by, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $returnStmt->execute([$bookId, $borrowerIdForReturn, $returnDate, $condition, $fine, $adminId]);
                    
                    // Create fine if applicable
                    if ($fine > 0 && !$waive) {
                        $fineStmt = $pdo->prepare("
                            INSERT INTO fines (amount, currency, reason, status, created_at)
                            VALUES (?, 'KES', ?, 'unpaid', NOW())
                        ");
                        $fineStmt->execute([$fine, 'Return processing (no active loan)']);
                    }
                    
                    log_activity($pdo, $adminId, 'return_loan', "Book ISBN {$bookIsbn}, condition {$condition}, fine {$fine}, (no active loan - fallback)");
                    
                    $studentLog = $pdo->prepare("
                        INSERT INTO activity_log (user_id, action, details, created_at)
                        VALUES (?, 'book_return_processed', ?, NOW())
                    ");
                    $studentLog->execute([
                        $borrowerIdForReturn,
                        "Your return was processed for ISBN {$bookIsbn}. Condition: {$condition}. Fine: {$fine}."
                    ]);
                } else {
                    // No member specified - can't record return without borrower info
                    // This would require staff to specify a member email to enable override
                    throw new RuntimeException("Unable to process return: No active loan found and no Student Email specified. Please specify a Student Email to enable staff override.");
                }
                
                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Book return processed (no active loan found - created generic return record).']);
                exit;
            } else {
                throw new RuntimeException("No active loan found for ISBN {$bookIsbn}. " . 
                    ($memberEmail ? "Please verify the student email is correct." : "Please ensure a book was issued before marking as returned."));
            }
        }
        $loanId = (int) $loan['id'];

        $pdo->beginTransaction();

        // Update loan
        $status = ($condition === 'lost') ? 'lost' : 'returned';
        $updLoan = $pdo->prepare("
            UPDATE loans
            SET return_date = ?, status = ?, fine_amount = ?
            WHERE id = ?
        ");
        $fineAmount = $waive ? 0.0 : $fine;
        $updLoan->execute([$returnDate, $status, $fineAmount, $loanId]);

        // Increase inventory if not lost
        if ($status !== 'lost') {
            $updBook = $pdo->prepare("UPDATE books SET available_copies = available_copies + 1 WHERE id = ?");
            $updBook->execute([$bookId]);
        }

        // Create fine record if applicable and not waived
        if ($fine > 0 && !$waive) {
            $fineStmt = $pdo->prepare("
                INSERT INTO fines (loan_id, amount, currency, reason, status, created_at)
                VALUES (?, ?, 'KES', ?, 'unpaid', NOW())
            ");
            $fineStmt->execute([$loanId, $fine, 'Return processing']);
        }

        // Insert into books_returned if returned
        if ($status === 'returned') {
            $returnStmt = $pdo->prepare("
                INSERT INTO books_returned (loan_id, book_id, user_id, return_date, condition, fine_amount, processed_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $returnStmt->execute([$loanId, $bookId, $loan['user_id'], $returnDate, $condition, $fineAmount, $adminId]);

            if ($condition === 'damaged' && $fineAmount > 0) {
                $payStmt = $pdo->prepare("
                    INSERT INTO payments (user_id, fine_id, method, amount, phone_number, mpesa_reference, status, paid_at, created_at)
                    VALUES (?, NULL, 'other', ?, NULL, NULL, 'pending', NOW(), NOW())
                ");
                $payStmt->execute([(int) $loan['user_id'], $fineAmount]);
            }
        }

        // If a staff marks the returned item as lost, also create a lost_books record.
        if ($status === 'lost') {
            $lostStmt = $pdo->prepare("
                INSERT INTO lost_books (loan_id, book_id, user_id, reported_date, replacement_cost, status, reported_by, created_at)
                VALUES (?, ?, ?, ?, ?, 'reported', ?, NOW())
            ");
            $lostStmt->execute([$loanId, $bookId, $loan['user_id'], $returnDate, $fineAmount, $adminId]);
        }

        log_activity($pdo, $adminId, 'return_loan', "Book ISBN {$bookIsbn}, condition {$condition}, fine {$fineAmount}, waive=" . ($waive ? 'yes' : 'no'));

        // Student-facing activity log.
        $studentLog = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, details, created_at)
            VALUES (?, 'book_return_processed', ?, NOW())
        ");
        $studentLog->execute([
            (int) $loan['user_id'],
            "Your return was processed for ISBN {$bookIsbn}. Condition: {$condition}. Fine: {$fineAmount}."
        ]);

        $pdo->commit();
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'mark_lost') {
        $bookIsbn = trim($_POST['book_isbn'] ?? '');
        $cost     = (float) ($_POST['replacement_cost'] ?? 0);
        $reportedDate = trim((string) ($_POST['reported_date'] ?? date('Y-m-d')));
        $memberEmail = trim($_POST['member_email'] ?? '');
        $lossDetails = trim($_POST['loss_details'] ?? '');
        $staffAuthority = (bool) ($_POST['staff_authority'] ?? false);

        if ($bookIsbn === '') {
            throw new RuntimeException('Book ISBN is required.');
        }

        $b = $pdo->prepare("SELECT id FROM books WHERE isbn = ? LIMIT 1");
        $b->execute([$bookIsbn]);
        $book = $b->fetch();
        if (!$book) {
            throw new RuntimeException("Book ISBN {$bookIsbn} not found in system.");
        }
        $bookId = (int) $book['id'];

        // Get member/borrower info
        $borrowerId = null;
        if ($memberEmail !== '') {
            $memberStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND role = 'student' LIMIT 1");
            $memberStmt->execute([$memberEmail]);
            $memberRow = $memberStmt->fetch();
            if (!$memberRow) {
                throw new RuntimeException("No student account found for email: {$memberEmail}.");
            }
            $borrowerId = (int) $memberRow['id'];
        }

        // Try to find an active loan (staff authority: optional)
        $loanId = null;
        if ($borrowerId) {
            $l = $pdo->prepare("
                SELECT id, user_id FROM loans
                WHERE book_id = ? AND user_id = ? AND status IN ('issued','overdue')
                ORDER BY id DESC LIMIT 1
            ");
            $l->execute([$bookId, $borrowerId]);
            $loan = $l->fetch();
            if ($loan) {
                $loanId = (int) $loan['id'];
            }
        } else {
            // No member specified - find ANY active loan for this book
            $l = $pdo->prepare("
                SELECT id, user_id FROM loans
                WHERE book_id = ? AND status IN ('issued','overdue')
                ORDER BY id DESC LIMIT 1
            ");
            $l->execute([$bookId]);
            $loan = $l->fetch();
            if ($loan) {
                $loanId = (int) $loan['id'];
                $borrowerId = (int) $loan['user_id'];
            }
        }

        // STAFF AUTHORITY: Mark lost even without active loan
        // If no active loan found, create a lost_books record without a loan_id
        if (!$loanId && !$borrowerId) {
            // Neither loan nor borrower found - staff authority required to log this
            if (in_array($userRole, ['staff', 'admin', 'super_admin'], true)) {
                // Staff can mark book as lost without a borrower - it will be marked as system-lost
                $pdo->beginTransaction();
                
                $lostStmt = $pdo->prepare("
                    INSERT INTO lost_books (book_id, reported_date, replacement_cost, status, reported_by, created_at)
                    VALUES (?, ?, ?, 'reported', ?, NOW())
                ");
                $lostStmt->execute([$bookId, $reportedDate, $cost, $adminId]);

                $inv = $pdo->prepare("UPDATE books SET available_copies = GREATEST(available_copies - 1, 0) WHERE id = ?");
                $inv->execute([$bookId]);

                $logMsg = "Book ISBN {$bookIsbn}, replacement cost {$cost} [SYSTEM MARK - NO ACTIVE LOAN] [STAFF AUTHORITY]";
                if ($lossDetails !== '') {
                    $logMsg .= " | Details: {$lossDetails}";
                }
                log_activity($pdo, $adminId, 'mark_lost', $logMsg);

                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Book marked as lost (system record).']);
                exit;
            } else {
                throw new RuntimeException('Unauthorized: No active loan or borrower found.');
            }
        }

        // If we have a borrower but no loan, create the lost record anyway (STAFF AUTHORITY)
        if ($loanId) {
            // Update existing loan
            $pdo->beginTransaction();

            $updLoan = $pdo->prepare("UPDATE loans SET status = 'lost', fine_amount = ? WHERE id = ?");
            $updLoan->execute([$cost, $loanId]);

            $fineStmt = $pdo->prepare("
                INSERT INTO fines (loan_id, amount, currency, reason, status, created_at)
                VALUES (?, ?, 'KES', ?, 'unpaid', NOW())
            ");
            $fineStmt->execute([$loanId, $cost, 'Book marked lost']);

            $lostStmt = $pdo->prepare("
                INSERT INTO lost_books (loan_id, book_id, user_id, reported_date, replacement_cost, status, reported_by, created_at)
                VALUES (?, ?, ?, ?, ?, 'reported', ?, NOW())
            ");
            $lostStmt->execute([$loanId, $bookId, $borrowerId, $reportedDate, $cost, $adminId]);

            $logMsg = "Book ISBN {$bookIsbn}, replacement cost {$cost}, borrower {$borrowerId}";
            if ($staffAuthority) {
                $logMsg .= " [STAFF AUTHORITY]";
            }
            if ($lossDetails !== '') {
                $logMsg .= " | Details: {$lossDetails}";
            }
            log_activity($pdo, $adminId, 'mark_lost', $logMsg);

            $studentLog = $pdo->prepare("
                INSERT INTO activity_log (user_id, action, details, created_at)
                VALUES (?, 'book_marked_lost', ?, NOW())
            ");
            $studentLog->execute([
                $borrowerId,
                "Your loan for ISBN {$bookIsbn} was marked lost. Replacement cost: {$cost}.",
            ]);

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Book marked as lost with fine created.']);
            exit;
        } else if ($borrowerId) {
            // Has borrower but no loan — create a loan row so fines/payments link correctly in the database
            if (in_array($userRole, ['staff', 'admin', 'super_admin'], true)) {
                $pdo->beginTransaction();

                $loanNotes = 'Staff marked lost (no active loan in system).';
                if ($lossDetails !== '') {
                    $loanNotes .= ' ' . $lossDetails;
                }
                $loanIns = $pdo->prepare("
                    INSERT INTO loans (user_id, book_id, issued_by, issue_date, due_date, status, return_date, fine_amount, notes, created_at)
                    VALUES (?, ?, ?, ?, ?, 'lost', ?, ?, ?, NOW())
                ");
                $loanIns->execute([
                    $borrowerId,
                    $bookId,
                    $adminId,
                    $reportedDate,
                    $reportedDate,
                    $reportedDate,
                    $cost,
                    $loanNotes,
                ]);
                $newLoanId = (int) $pdo->lastInsertId();

                $fineStmt = $pdo->prepare("
                    INSERT INTO fines (loan_id, amount, currency, reason, status, created_at)
                    VALUES (?, ?, 'KES', 'Book marked lost (replacement)', 'unpaid', NOW())
                ");
                $fineStmt->execute([$newLoanId, $cost]);

                $lostStmt = $pdo->prepare("
                    INSERT INTO lost_books (loan_id, book_id, user_id, reported_date, replacement_cost, status, reported_by, created_at)
                    VALUES (?, ?, ?, ?, ?, 'reported', ?, NOW())
                ");
                $lostStmt->execute([$newLoanId, $bookId, $borrowerId, $reportedDate, $cost, $adminId]);

                $inv = $pdo->prepare("UPDATE books SET available_copies = GREATEST(available_copies - 1, 0) WHERE id = ?");
                $inv->execute([$bookId]);

                $logMsg = "Book ISBN {$bookIsbn}, replacement cost {$cost}, borrower {$borrowerId} [NO ACTIVE LOAN] [STAFF AUTHORITY]";
                if ($lossDetails !== '') {
                    $logMsg .= " | Details: {$lossDetails}";
                }
                log_activity($pdo, $adminId, 'mark_lost', $logMsg);

                $studentLog = $pdo->prepare("
                    INSERT INTO activity_log (user_id, action, details, created_at)
                    VALUES (?, 'book_marked_lost', ?, NOW())
                ");
                $studentLog->execute([
                    $borrowerId,
                    "Book ISBN {$bookIsbn} was marked lost. Fine: {$cost}.",
                ]);

                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Book marked as lost (no active loan found).']);
                exit;
            } else {
                throw new RuntimeException('Unauthorized: No active loan found.');
            }
        }
    }

    if ($action === 'announcement') {
        $title    = trim($_POST['title'] ?? '');
        $body     = trim($_POST['body'] ?? '');
        $audience = $_POST['audience'] ?? 'all';
        $priority = $_POST['priority'] ?? 'normal';

        if ($title === '' || $body === '') {
            throw new RuntimeException('Title and message are required.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO announcements (title, body, audience, priority, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$title, $body, $audience, $priority, $adminId]);

        log_activity($pdo, $adminId, 'announcement', $title);

        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'emergency') {
        $emAction = trim($_POST['emergency_action'] ?? 'System lockdown');
        log_activity($pdo, $adminId, 'emergency', $emAction);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'send_overdue_reminder') {
        $studentEmail = trim((string) ($_POST['student_email'] ?? ''));
        $studentName = trim((string) ($_POST['student_name'] ?? ''));
        $bookTitle = trim((string) ($_POST['book_title'] ?? ''));
        $dueDate = trim((string) ($_POST['due_date'] ?? ''));
        $loanId = (int) ($_POST['loan_id'] ?? 0);

        if ($studentEmail === '' || $bookTitle === '') {
            throw new RuntimeException('Student email and book title are required for a reminder.');
        }

        $studentStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND role = 'student' LIMIT 1");
        $studentStmt->execute([$studentEmail]);
        $stu = $studentStmt->fetch();
        if (!$stu) {
            throw new RuntimeException('Student not found for this email.');
        }
        $studentUserId = (int) $stu['id'];

        $details = sprintf(
            'Overdue reminder sent for "%s" (due %s). Loan #%d.',
            $bookTitle,
            $dueDate !== '' ? $dueDate : 'n/a',
            $loanId > 0 ? $loanId : 0
        );
        log_activity($pdo, $adminId, 'send_overdue_reminder', $details);

        $studentLog = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, details, created_at)
            VALUES (?, 'overdue_reminder', ?, NOW())
        ");
        $studentLog->execute([
            $studentUserId,
            sprintf(
                'Library reminder: "%s" is overdue (due %s). Please return or renew to avoid further fines.',
                $bookTitle,
                $dueDate !== '' ? $dueDate : 'see your loans'
            ),
        ]);

        echo json_encode(['success' => true, 'message' => 'Reminder logged for the student.']);
        exit;
    }

    if ($action === 'approve_reservation') {
        $reservationId = (int) ($_POST['reservation_id'] ?? 0);

        if ($reservationId <= 0) {
            throw new RuntimeException('Reservation id is required.');
        }

        // Fetch pending reservation
        $stmt = $pdo->prepare("
            SELECT
                r.id AS reservation_id,
                r.user_id,
                r.book_id,
                u.email AS student_email,
                u.name  AS student_name,
                b.title AS book_title,
                b.isbn   AS book_isbn,
                b.available_copies
            FROM reservations r
            JOIN users u ON u.id = r.user_id
            JOIN books b ON b.id = r.book_id
            WHERE r.id = ? AND r.status = 'pending'
            LIMIT 1
        ");
        $stmt->execute([$reservationId]);
        $res = $stmt->fetch();

        if (!$res) {
            throw new RuntimeException('Reservation not found or not pending.');
        }

        if ((int) $res['available_copies'] <= 0) {
            throw new RuntimeException('No available copies left to issue this reservation.');
        }

        $studentId = (int) $res['user_id'];
        $bookId    = (int) $res['book_id'];

        $pdo->beginTransaction();

        // Create the actual loan
        $loanStmt = $pdo->prepare("
            INSERT INTO loans (user_id, book_id, issued_by, issue_date, due_date, status, notes, created_at)
            VALUES (?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'issued', ?, NOW())
        ");
        $notes = "Approved reservation #{$reservationId}. Requested by {$res['student_name']}.";
        $loanStmt->execute([$studentId, $bookId, $adminId, $notes]);

        // Record the issue event separately.
        $issueStmt = $pdo->prepare("
            INSERT INTO issues (user_id, book_id, issued_by, issue_date, due_date, notes, created_at)
            VALUES (?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 2 DAY), ?, NOW())
        ");
        $issueStmt->execute([$studentId, $bookId, $adminId, $notes]);

        // Update inventory
        $updBook = $pdo->prepare("UPDATE books SET available_copies = available_copies - 1 WHERE id = ?");
        $updBook->execute([$bookId]);

        // Mark reservation as collected (issued to student)
        $updRes = $pdo->prepare("UPDATE reservations SET status = 'collected' WHERE id = ?");
        $updRes->execute([$reservationId]);

        // Staff/admin activity log
        log_activity($pdo, $adminId, 'reservation_approved', "Reservation #{$reservationId} approved for {$res['student_email']} · Book {$res['book_isbn']}");

        // Student activity log (so it appears in student's recent activity)
        $studentLog = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, details, created_at)
            VALUES (?, 'borrow_request_approved', ?, NOW())
        ");
        $studentLog->execute([$studentId, "Your borrow request (Reservation #{$reservationId}) was approved. Book issued: {$res['book_title']}"]);

        $pdo->commit();

        echo json_encode(['success' => true]);
        exit;
    }

    // =========================
    // ADMIN: Manage Members
    // =========================
    if ($action === 'add_member') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'student');
        $status = (string) ($_POST['status'] ?? 'active');

        if ($name === '' || $email === '' || $password === '') {
            throw new RuntimeException('Name, email, and password are required.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid email address.');
        }
        if (!in_array($role, ['staff', 'student'], true)) {
            throw new RuntimeException('Invalid member role.');
        }
        if (!in_array($status, ['active', 'suspended', 'pending'], true)) {
            $status = 'active';
        }
        if (strlen($password) < 6) {
            throw new RuntimeException('Password must be at least 6 characters.');
        }

        $existsStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $existsStmt->execute([$email]);
        if ($existsStmt->fetch()) {


        
            throw new RuntimeException('Email already exists.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare("
            INSERT INTO users (name, email, password, role, status, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$name, $email, $hash, $role, $status]);

        log_activity($pdo, $adminId, 'member_added', "Created {$email} ({$role})");
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'set_member_status') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $newStatus = (string) ($_POST['status'] ?? 'active');

        if ($userId <= 0) {
            throw new RuntimeException('User id is required.');
        }
        if ($userId === $adminId) {
            throw new RuntimeException('You cannot change your own status.');
        }
        if (!in_array($newStatus, ['active', 'suspended', 'pending'], true)) {
            throw new RuntimeException('Invalid status. Must be "active", "suspended", or "pending".');
        }

        // Fetch complete user info
        $target = $pdo->prepare("SELECT id, name, email, role, status FROM users WHERE id = ? LIMIT 1");
        $target->execute([$userId]);
        $targetRow = $target->fetch(PDO::FETCH_ASSOC);
        if (!$targetRow) {
            throw new RuntimeException('User not found.');
        }
        
        // Only staff and student accounts can be suspended
        if (!in_array($targetRow['role'], ['staff', 'student'], true)) {
            throw new RuntimeException('Only staff/student accounts can be suspended/activated.');
        }

        // Don't update if already in that status
        $currentStatus = (string) ($targetRow['status'] ?? 'active');
        if ($currentStatus === $newStatus) {
            throw new RuntimeException('User is already ' . $newStatus . '.');
        }

        // Update database with timestamp
        $upd = $pdo->prepare("UPDATE users SET status = ?, updated_at = NOW() WHERE id = ?");
        $upd->execute([$newStatus, $userId]);

        // Detailed logging for admin actions
        $userName = htmlspecialchars((string) $targetRow['name']);
        $userEmail = htmlspecialchars((string) $targetRow['email']);
        $userRole = htmlspecialchars((string) $targetRow['role']);
        
        if ($newStatus === 'suspended') {
            $logDetails = "SUSPENDED user #{$userId} ({$userName}, {$userEmail}). Role: {$userRole}. They cannot log in until approved.";
        } else {
            $logDetails = "APPROVED user #{$userId} ({$userName}, {$userEmail}). Role: {$userRole}. They can now log in.";
        }
        
        log_activity($pdo, $adminId, 'member_status_changed', $logDetails);

        // Return success with actionable message
        $message = $newStatus === 'suspended' 
            ? "{$userName} has been suspended and cannot log in until approval." 
            : "{$userName} has been approved and can now log in.";
        
        echo json_encode([
            'success' => true,
            'message' => $message,
            'user_id' => $userId,
            'user_name' => $userName,
            'user_email' => $userEmail,
            'new_status' => $newStatus
        ]);
        exit;
    }

    if ($action === 'delete_member') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($userId <= 0) {
            throw new RuntimeException('User id is required.');
        }
        if ($userId === $adminId) {
            throw new RuntimeException('You cannot delete your own account.');
        }

        $target = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
        $target->execute([$userId]);
        $targetRow = $target->fetch();
        if (!$targetRow) {
            throw new RuntimeException('User not found.');
        }
        if (!in_array($targetRow['role'], ['staff', 'student'], true)) {
            throw new RuntimeException('Only staff/student accounts can be removed.');
        }

        $del = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $del->execute([$userId]);

        log_activity($pdo, $adminId, 'member_deleted', "Deleted user #{$userId}");
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action']);
} catch (Throwable $e) {
    http_response_code(400);
    // Log error details for debugging
    $debugInfo = [
        'action' => $_POST['action'] ?? 'unknown',
        'timestamp' => date('Y-m-d H:i:s'),
        'error' => $e->getMessage(),
        'line' => $e->getLine(),
        'file' => basename($e->getFile()),
        'trace' => $e->getTraceAsString()
    ];
    error_log("ACTION ERROR: " . json_encode($debugInfo));
    echo json_encode(['success' => false, 'message' => $e->getMessage(), 'debug' => $debugInfo]);
}

