<?php
require_once __DIR__ . '/session_guard.php';
require_session(['student']);
$studentName  = $_SESSION['user_name']  ?? 'Student';
$studentEmail = $_SESSION['user_email'] ?? 'student@example.com';

require __DIR__ . '/config.php';

// Ensure overdue loans have unpaid fine records so the UI + payment flow are consistent.
// Fine rate: KES 25 per overdue day.
$fineRatePerDay = 25;
try {
    $pdo->beginTransaction();

    $pdo->prepare("
        UPDATE loans
        SET status = 'overdue'
        WHERE user_id = ?
          AND due_date < CURDATE()
          AND status IN ('issued', 'overdue')
    ")->execute([(int) $_SESSION['user_id']]);

    $pdo->prepare("
        INSERT INTO fines (loan_id, amount, currency, reason, status, created_at)
        SELECT
            l.id AS loan_id,
            (GREATEST(DATEDIFF(CURDATE(), l.due_date), 0) * ?) AS amount,
            'KES' AS currency,
            'Auto overdue fine' AS reason,
            'unpaid' AS status,
            NOW() AS created_at
        FROM loans l
        WHERE l.user_id = ?
          AND l.due_date < CURDATE()
          AND l.status IN ('issued', 'overdue')
          AND GREATEST(DATEDIFF(CURDATE(), l.due_date), 0) > 0
          AND NOT EXISTS (
              SELECT 1 FROM fines f
              WHERE f.loan_id = l.id AND f.status = 'unpaid'
          )
    ")->execute([$fineRatePerDay, (int) $_SESSION['user_id']]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

try {
    $studentSeenAt = (string) ($_SESSION['student_activity_seen_at'] ?? '1970-01-01 00:00:00');
    $activityStmt = $pdo->prepare("SELECT action, details, created_at FROM activity_log WHERE user_id = ? AND created_at > ? ORDER BY created_at DESC LIMIT 10");
    $activityStmt->execute([(int) $_SESSION['user_id'], $studentSeenAt]);
    $studentActivities = $activityStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $studentActivities = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student dashboard · Granvine Aureum</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body data-auto-refresh-seconds="15">
    <div class="dashboard-container">
        <!-- SIDEBAR (gold / black / silver) -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <i class="fas fa-book-reader"></i>
                    <h1>Granvine Aureum<span>Library</span></h1>
                    <p>Student Portal</p>
                </div>
            
                <div class="student-info">
                    <div class="student-details">
                        <h3><?php echo htmlspecialchars($studentName); ?></h3>
                        <p class="student-contact"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($studentEmail); ?></p>
                    </div>
                </div>
                <div class="fine-summary">
                    <?php
                    try {
                        $finesStmt = $pdo->prepare("
                            SELECT SUM(f.amount) as total_fines, COUNT(f.id) as fine_count
                            FROM fines f 
                            JOIN loans l ON f.loan_id = l.id 
                            WHERE l.user_id = ? AND f.status = 'unpaid'
                        ");
                        $finesStmt->execute([(int) $_SESSION['user_id']]);
                        $finesData = $finesStmt->fetch();

                        $totalFines = $finesData['total_fines'] ?? 0;
                        $fineCount = $finesData['fine_count'] ?? 0;

                        if ($totalFines > 0) {
                            echo '<h4><i class="fas fa-exclamation-triangle"></i> Outstanding Fines</h4>
                            <div class="fine-amount-large">KES ' . number_format($totalFines, 0) . '</div>
                            <div class="fine-breakdown">
                                <p>' . $fineCount . ' unpaid fine' . ($fineCount != 1 ? 's' : '') . '</p>
                            </div>
                            <div class="fine-warning">
                                <i class="fas fa-info-circle"></i> Pay fines to borrow new books
                            </div>';
                        } else {
                            echo '<h4><i class="fas fa-check-circle" style="color: var(--success);"></i> No Outstanding Fines</h4>
                            <div class="fine-amount-large" style="color: var(--success);">KES 0</div>
                            <div class="fine-breakdown">
                                <p>All fines cleared</p>
                            </div>
                            <div class="fine-warning" style="background: rgba(75, 181, 67, 0.1); color: var(--success);">
                                <i class="fas fa-info-circle"></i> You can borrow books freely
                            </div>';
                        }
                    } catch (Throwable $e) {
                        echo '<h4><i class="fas fa-exclamation-triangle"></i> Outstanding Fines</h4>
                        <div class="fine-amount-large">KES 0</div>
                        <div class="fine-breakdown">
                            <p>Unable to load fine data</p>
                        </div>';
                    }
                    ?>
                </div>
            </div>
            <nav class="sidebar-nav">
                <ul>
                    <li class="active"><a href="#"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    <li><a href="#"><i class="fas fa-search"></i> Browse Books</a></li>
                    <li><a href="#"><i class="fas fa-bookmark"></i> My Borrowed Books <?php
                        try {
                            $borrowedCountStmt = $pdo->prepare("SELECT COUNT(*) as count FROM loans WHERE user_id = ? AND status IN ('issued', 'overdue')");
                            $borrowedCountStmt->execute([(int) $_SESSION['user_id']]);
                            $count = $borrowedCountStmt->fetch()['count'];
                            if ($count > 0) echo '<span class="notification-count">' . $count . '</span>';
                        } catch (Throwable $e) {}
                    ?></a></li>
                    <li><a href="#"><i class="fas fa-history"></i> Borrowing History</a></li>
                    <li><a href="#"><i class="fas fa-star"></i> Wishlist <span class="notification-count">8</span></a></li>
                    <li><a href="#"><i class="fas fa-calendar-alt"></i> Due Dates</a></li>
                    <li><a href="#"><i class="fas fa-chart-line"></i> Reading Stats</a></li>
                    <li><a href="#"><i class="fas fa-cog"></i> Account Settings</a></li>
                    <li><a href="#"><i class="fas fa-bell"></i> Notifications <span class="notification-count">3</span></a></li>
                </ul>
            </nav>
            <div class="student-sidebar-footer">
                <div class="quick-links">
                    <h4>Quick Links</h4>
                    <ul>
                        <li><a href="#"><i class="fas fa-question-circle"></i> Help & FAQ</a></li>
                        <li><a href="#"><i class="fas fa-clock"></i> Library Hours</a></li>
                        <li><a href="#"><i class="fas fa-calendar"></i> Events</a></li>
                        <li><a href="#"><i class="fas fa-file-alt"></i> Study Rooms</a></li>
                    </ul>
                </div>
                <div class="current-borrows">
                    <?php
                    try {
                        $activeLoansStmt = $pdo->prepare("
                            SELECT COUNT(*) as count
                            FROM loans
                            WHERE user_id = ?
                              AND status IN ('issued', 'overdue')
                        ");
                        $activeLoansStmt->execute([(int) $_SESSION['user_id']]);
                        $activeLoansCount = (int) ($activeLoansStmt->fetch()['count'] ?? 0);

                        // Borrow progress includes borrow requests that are pending/ready (not yet issued).
                        $pendingReservationsStmt = $pdo->prepare("
                            SELECT COUNT(*) as count
                            FROM reservations
                            WHERE user_id = ?
                              AND status IN ('pending', 'ready')
                        ");
                        $pendingReservationsStmt->execute([(int) $_SESSION['user_id']]);
                        $pendingReservationsCount = (int) ($pendingReservationsStmt->fetch()['count'] ?? 0);

                        $borrowedCount = $activeLoansCount + $pendingReservationsCount;

                        $maxBorrow = 8; // Assuming max 8 books
                        $percentage = min(($borrowedCount / $maxBorrow) * 100, 100);

                        echo '<div class="borrow-limit">
                            <span><i class="fas fa-book"></i> Borrowed: ' . $borrowedCount . '/' . $maxBorrow . '</span>
                            <div class="limit-progress">
                                <div class="limit-progress-bar" style="width: ' . $percentage . '%"></div>
                            </div>
                        </div>';
                    } catch (Throwable $e) {
                        echo '<div class="borrow-limit">
                            <span><i class="fas fa-book"></i> Borrowed: 0/8</span>
                            <div class="limit-progress">
                                <div class="limit-progress-bar" style="width: 0%"></div>
                            </div>
                        </div>';
                    }
                    ?>
                </div>
                <button class="logout-btn" onclick="window.location.href='logout.php'">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </aside>

        <!-- MAIN CONTENT -->
        <main class="main-content">
            <!-- header -->
            <header class="top-header">
                <div class="welcome-section">
                    <h2>Welcome back <span class="highlight"><?php echo htmlspecialchars($studentName); ?></span></h2>
                    <p>Today is <span id="currentDate">Monday, March 11, 2026</span> • <span id="currentTime">10:45 AM</span></p>
                </div>
                <div class="header-controls">
                    <div class="search-container">
                        <i class="fas fa-search"></i>
                        <input id="studentSearchInput" type="text" placeholder="Search for books, authors, ISBN...">
                        <button type="button" class="btn-search" onclick="handleSearch(document.getElementById('studentSearchInput')?.value || '')">Search</button>
                    </div>
                    <div class="header-actions">
                        <button class="btn-refresh"><i class="fas fa-sync-alt"></i></button>
                        <button class="btn-borrow-student"><i class="fas fa-book-medical"></i> Borrow Book</button>
                        <button class="btn-help" onclick="openModal('helpModal')"><i class="fas fa-question-circle"></i> Help</button>
                    </div>
                </div>
            </header>

            <!-- STATS -->
            <section class="quick-stats-section">
                <h2 class="section-title">Your Library Overview</h2>
                <div class="stats-grid">
                    <?php
                    try {
                        // Get borrowed books count
                        $borrowedCountStmt = $pdo->prepare("SELECT COUNT(*) as count FROM loans WHERE user_id = ? AND status IN ('issued', 'overdue')");
                        $borrowedCountStmt->execute([(int) $_SESSION['user_id']]);
                        $borrowedCount = $borrowedCountStmt->fetch()['count'];

                        // Get overdue books count
                        $overdueCountStmt = $pdo->prepare("SELECT COUNT(*) as count FROM loans WHERE user_id = ? AND status = 'overdue'");
                        $overdueCountStmt->execute([(int) $_SESSION['user_id']]);
                        $overdueCount = $overdueCountStmt->fetch()['count'];

                        // Get total fines
                        $finesStmt = $pdo->prepare("SELECT SUM(amount) as total FROM fines f JOIN loans l ON f.loan_id = l.id WHERE l.user_id = ? AND f.status = 'unpaid'");
                        $finesStmt->execute([(int) $_SESSION['user_id']]);
                        $totalFines = $finesStmt->fetch()['total'] ?? 0;

                        // Get books due soon (within 2 days)
                        $dueSoonStmt = $pdo->prepare("SELECT COUNT(*) as count FROM loans WHERE user_id = ? AND status = 'issued' AND DATEDIFF(due_date, CURDATE()) BETWEEN 1 AND 2");
                        $dueSoonStmt->execute([(int) $_SESSION['user_id']]);
                        $dueSoonCount = $dueSoonStmt->fetch()['count'];

                        echo '<div class="stat-card">
                            <div class="stat-icon" style="background: rgba(212, 175, 55, 0.1);">
                                <i class="fas fa-book-open" style="color: #D4AF37;"></i>
                            </div>
                            <div class="stat-details">
                                <h3>' . $borrowedCount . '</h3>
                                <p>Books Borrowed</p>
                            </div>
                            <div class="stat-trend neutral">
                                <i class="fas fa-minus"></i> ' . $dueSoonCount . ' due soon
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon" style="background: rgba(255, 107, 107, 0.1);">
                                <i class="fas fa-exclamation-triangle" style="color: #ff6b6b;"></i>
                            </div>
                            <div class="stat-details">
                                <h3>' . $overdueCount . '</h3>
                                <p>Overdue Books</p>
                            </div>
                            <div class="stat-trend down">
                                <i class="fas fa-arrow-down"></i> KES ' . number_format($totalFines, 0) . ' fine
                            </div>
                        </div>';
                    } catch (Throwable $e) {
                        // Fallback to default stats if database error
                        echo '<div class="stat-card">
                            <div class="stat-icon" style="background: rgba(212, 175, 55, 0.1);">
                                <i class="fas fa-book-open" style="color: #D4AF37;"></i>
                            </div>
                            <div class="stat-details">
                                <h3>0</h3>
                                <p>Books Borrowed</p>
                            </div>
                            <div class="stat-trend neutral">
                                <i class="fas fa-minus"></i> 0 due soon
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon" style="background: rgba(255, 107, 107, 0.1);">
                                <i class="fas fa-exclamation-triangle" style="color: #ff6b6b;"></i>
                            </div>
                            <div class="stat-details">
                                <h3>0</h3>
                                <p>Overdue Books</p>
                            </div>
                            <div class="stat-trend down">
                                <i class="fas fa-arrow-down"></i> KES 0 fine
                            </div>
                        </div>';
                    }
                    ?>
                    <?php
                    $avgDaysUntilDue = 0;
                    $returnedCount = 0;
                    $totalBorrowed = 0;
                    $readPercentage = 0;
                    try {
                        $daysStmt = $pdo->prepare("
                            SELECT AVG(DATEDIFF(due_date, CURDATE())) AS avg_days_left
                            FROM loans
                            WHERE user_id = ? AND status IN ('issued','overdue')
                        ");
                        $daysStmt->execute([(int) $_SESSION['user_id']]);
                        $avgDaysUntilDue = (int) round((float) ($daysStmt->fetch()['avg_days_left'] ?? 0));

                        $countsStmt = $pdo->prepare("
                            SELECT
                                COUNT(*) AS total,
                                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) AS returned_count
                            FROM loans
                            WHERE user_id = ?
                        ");
                        $countsStmt->execute([(int) $_SESSION['user_id']]);
                        $countsRow = $countsStmt->fetch();
                        $totalBorrowed = (int) ($countsRow['total'] ?? 0);
                        $returnedCount = (int) ($countsRow['returned_count'] ?? 0);
                        $readPercentage = ($totalBorrowed > 0) ? (int) round(($returnedCount / $totalBorrowed) * 100) : 0;
                    } catch (Throwable $e) {}
                    ?>
                    <div class="stat-card">
                        <div class="stat-icon" style="background: rgba(192, 192, 192, 0.1);">
                            <i class="fas fa-clock" style="color: #C0C0C0;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo htmlspecialchars((string) max(0, $avgDaysUntilDue)); ?></h3>
                            <p>Days Until Due (Avg)</p>
                        </div>
                        <div class="stat-trend neutral">
                            <i class="fas fa-minus"></i> Avg
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon" style="background: rgba(75, 181, 67, 0.1);">
                            <i class="fas fa-star" style="color: #4BB543;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo htmlspecialchars((string) $returnedCount); ?></h3>
                            <p>Books Read (<?php echo htmlspecialchars((string) $readPercentage); ?>%)</p>
                        </div>
                        <div class="stat-trend up">
                            <i class="fas fa-arrow-up"></i> Done
                        </div>
                    </div>
                </div>
            </section>

            <!-- Overdue alert -->
            <section class="overdue-books-section">
                <div class="section-header">
                    <h2 class="section-title" style="color: var(--danger);">⚠️ Overdue Books - Action Required</h2>
                    <button class="btn-view-all" onclick="openModal('mpesaPaymentModal')"><i class="fas fa-mobile-alt"></i> Pay Fines Now</button>
                </div>
                <div class="books-grid">
                    <?php
                    $overdueStmt = $pdo->prepare("
                        SELECT
                            l.id AS loan_id,
                            b.title, b.author, b.isbn, b.category, b.cover_url,
                            l.issue_date, l.due_date,
                            DATEDIFF(l.due_date, CURDATE()) AS days_left,
                            COALESCE(SUM(f.amount), 0) AS unpaid_fine_amount
                        FROM loans l
                        JOIN books b ON l.book_id = b.id
                        LEFT JOIN fines f ON f.loan_id = l.id AND f.status = 'unpaid'
                        WHERE l.user_id = ?
                          AND l.status IN ('issued', 'overdue')
                          AND l.due_date < CURDATE()
                        GROUP BY
                            l.id, b.title, b.author, b.isbn, b.category, b.cover_url, l.issue_date, l.due_date
                        ORDER BY l.due_date ASC
                        LIMIT 6
                    ");
                    $overdueStmt->execute([(int) $_SESSION['user_id']]);
                    $overdueBooks = $overdueStmt->fetchAll(PDO::FETCH_ASSOC);

                    if (empty($overdueBooks)) {
                        echo '<div class="no-books-message">
                            <i class="fas fa-check-circle"></i>
                            <h3>No overdue books</h3>
                            <p>All your books are currently within the due date.</p>
                        </div>';
                    } else {
                        foreach ($overdueBooks as $book) {
                            $dueDays = (int) abs((int) $book['days_left']);
                            $fineAmount = (float) ($book['unpaid_fine_amount'] ?? 0);
                            if ($fineAmount <= 0 && $dueDays > 0) {
                                // Fallback (should usually already exist via overdue auto-fine).
                                $fineAmount = $dueDays * (float) $fineRatePerDay;
                            }

                            $coverUrl = $book['cover_url'] ?: 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?auto=format&fit=crop&w=200&q=80';
                            $dueText = 'Due: ' . date('M d, Y', strtotime($book['due_date']));
                            echo '<div class="book-card overdue">
                                <div class="book-cover-large">
                                    <img src="' . htmlspecialchars($coverUrl) . '" alt="' . htmlspecialchars($book['title']) . '">
                                </div>
                                <div class="book-details">
                                    <h4>' . htmlspecialchars($book['title']) . '</h4>
                                    <p class="author">' . htmlspecialchars($book['author']) . '</p>
                                    <p class="isbn">ISBN: ' . htmlspecialchars($book['isbn']) . '</p>
                                    <div class="book-meta">
                                        <div class="meta-item">
                                            <i class="fas fa-calendar-check"></i>
                                            <span>Issued: ' . date('M d, Y', strtotime($book['issue_date'])) . '</span>
                                        </div>
                                        <div class="meta-item">
                                            <i class="fas fa-calendar-times" style="color: var(--danger);"></i>
                                            <span style="color: var(--danger);">' . htmlspecialchars($dueText) . '</span>
                                        </div>
                                        <div class="meta-item">
                                            <i class="fas fa-exclamation-circle" style="color: var(--danger);"></i>
                                            <span class="fine-badge">Fine: KES ' . number_format($fineAmount, 0) . ' (' . $dueDays . ' days)</span>
                                        </div>
                                    </div>
                                    <div class="book-actions-student">
                                        <button class="btn-student btn-pay-student" onclick="setPaymentBookSelection(\'' . addslashes($book['isbn']) . '\'); openModal(\'mpesaPaymentModal\')"><i class="fas fa-mobile-alt"></i> Pay Fine</button>
                                        <button class="btn-student btn-return-student" onclick="handleStudentReturn(event)"><i class="fas fa-undo-alt"></i> Return</button>
                                    </div>
                                </div>
                            </div>';
                        }
                    }
                    ?>
                </div>
            </section>

            <!-- Currently Borrowed -->
            <section class="quick-actions-section">
                <div class="section-header">
                    <h2 class="section-title">📚 Currently Borrowed Books</h2>
                    <div style="display: flex; gap: 1rem;">
                        <button class="renew-all-btn"><i class="fas fa-redo-alt"></i> Renew All Eligible</button>
                        <button class="btn-view-all">View All <i class="fas fa-chevron-right"></i></button>
                    </div>
                </div>
                <div class="books-grid">
                    <?php
                    try {
                        $borrowedBooksStmt = $pdo->prepare("
                            SELECT 
                                b.title, b.author, b.isbn, b.category, b.cover_url,
                                l.id AS loan_id,
                                l.issue_date, l.due_date, l.status,
                                DATEDIFF(l.due_date, CURDATE()) as days_left,
                                COALESCE(SUM(f.amount), 0) AS unpaid_fine_amount
                            FROM loans l
                            JOIN books b ON l.book_id = b.id
                            LEFT JOIN fines f ON f.loan_id = l.id AND f.status = 'unpaid'
                            WHERE l.user_id = ? AND l.status IN ('issued', 'overdue')
                            GROUP BY l.id, b.title, b.author, b.isbn, b.category, b.cover_url, l.issue_date, l.due_date, l.status
                            ORDER BY l.due_date ASC
                            LIMIT 6
                        ");
                        $borrowedBooksStmt->execute([(int) $_SESSION['user_id']]);
                        $borrowedBooks = $borrowedBooksStmt->fetchAll(PDO::FETCH_ASSOC);

                        if (empty($borrowedBooks)) {
                            echo '<div class="no-books-message">
                                <i class="fas fa-book-open"></i>
                                <h3>No books currently borrowed</h3>
                                <p>Browse available books and borrow some!</p>
                            </div>';
                        } else {
                            foreach ($borrowedBooks as $book) {
                                $cardClass = '';
                                $dueText = '';
                                $dueColor = '';
                                
                                if ($book['days_left'] < 0) {
                                    $cardClass = 'overdue';
                                    $dueText = 'Overdue by ' . abs($book['days_left']) . ' days';
                                    $dueColor = 'var(--danger)';
                                } elseif ($book['days_left'] <= 2) {
                                    $cardClass = 'warning';
                                    $dueText = 'Due in ' . $book['days_left'] . ' days';
                                    $dueColor = '#ffc107';
                                } else {
                                    $dueText = 'Due in ' . $book['days_left'] . ' days';
                                    $dueColor = 'var(--silver)';
                                }

                                $coverUrl = $book['cover_url'] ?: 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?ixlib=rb-4.0.3&auto=format&fit=crop&w=200&q=80';
                                
                                echo '<div class="book-card ' . $cardClass . '">
                                    <div class="book-cover-large">
                                        <img src="' . htmlspecialchars($coverUrl) . '" alt="' . htmlspecialchars($book['title']) . '">
                                    </div>
                                    <div class="book-details">
                                        <h4>' . htmlspecialchars($book['title']) . '</h4>
                                        <p class="author">' . htmlspecialchars($book['author']) . '</p>
                                        <p class="isbn">ISBN: ' . htmlspecialchars($book['isbn']) . '</p>
                                        <span class="book-genre-tag">' . htmlspecialchars($book['category']) . '</span>
                                        <div class="book-meta">
                                            <div class="meta-item">
                                                <i class="fas fa-calendar-check"></i>
                                                <span>Issued: ' . date('M d, Y', strtotime($book['issue_date'])) . '</span>
                                            </div>
                                            <div class="meta-item">
                                                <i class="fas fa-calendar' . ($book['days_left'] < 0 ? '-times' : ($book['days_left'] <= 2 ? '-exclamation' : '')) . '" style="color: ' . $dueColor . ';"></i>
                                                <span style="color: ' . $dueColor . ';">' . $dueText . '</span>
                                            </div>';
                                
                                if ((float)($book['unpaid_fine_amount'] ?? 0) > 0) {
                                    echo '<div class="meta-item">
                                        <i class="fas fa-exclamation-circle" style="color: var(--danger);"></i>
                                        <span class="fine-badge">Fine: KES ' . number_format((float)($book['unpaid_fine_amount'] ?? 0), 0) . '</span>
                                    </div>';
                                }
                                
                                echo '</div>
                                        <div class="book-actions-student">
                                            <button class="btn-student btn-renew-student" onclick="handleStudentRenew(event)"><i class="fas fa-redo-alt"></i> Renew</button>
                                            <button class="btn-student btn-return-student" onclick="handleStudentReturn(event)"><i class="fas fa-undo-alt"></i> Return</button>
                                        </div>
                                    </div>
                                </div>';
                            }
                        }
                    } catch (Throwable $e) {
                        echo '<div class="error-message">
                            <i class="fas fa-exclamation-triangle"></i>
                            <p>Unable to load borrowed books. Please try refreshing the page.</p>
                        </div>';
                    }
                    ?>
                </div>
            </section>

            <!-- Available Books Section -->
            <section class="available-books-section">
                <div class="section-header">
                    <h2 class="section-title">📖 Library catalog</h2>
                    <p class="section-subtitle">Full catalog from the library database (Borrow Now when copies are in stock)</p>
                </div>
                <div class="books-grid">
                    <?php
                    try {
                        $availableBooksStmt = $pdo->query("
                            SELECT title, author, isbn, category, available_copies, cover_url, status
                            FROM books
                            ORDER BY title ASC, id ASC
                        ");
                        $availableBooks = $availableBooksStmt ? $availableBooksStmt->fetchAll(PDO::FETCH_ASSOC) : [];

                        if (empty($availableBooks)) {
                            echo '<div class="no-books-message">
                                <i class="fas fa-book-open"></i>
                                <h3>No books in catalog</h3>
                                <p>The library catalog is empty. Check back later.</p>
                            </div>';
                        } else {
                            foreach ($availableBooks as $book) {
                                $copies = (int) ($book['available_copies'] ?? 0);
                                $canBorrow = $copies > 0;
                                $coverUrl = $book['cover_url'] ?: 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?ixlib=rb-4.0.3&auto=format&fit=crop&w=200&q=80';
                                $statusNote = htmlspecialchars((string) ($book['status'] ?? ''));
                                echo '<div class="book-card available' . ($canBorrow ? '' : ' unavailable-copy') . '">
                                    <div class="book-cover-large">
                                        <img src="' . htmlspecialchars($coverUrl) . '" alt="' . htmlspecialchars($book['title']) . '">
                                    </div>
                                    <div class="book-details">
                                        <h4>' . htmlspecialchars($book['title']) . '</h4>
                                        <p class="author">' . htmlspecialchars($book['author']) . '</p>
                                        <p class="isbn">ISBN: ' . htmlspecialchars($book['isbn']) . '</p>
                                        <span class="book-genre-tag">' . htmlspecialchars($book['category']) . '</span>
                                        <div class="book-meta">
                                            <div class="meta-item">
                                                <i class="fas fa-layer-group" style="color: ' . ($canBorrow ? 'var(--success)' : 'var(--silver)') . ';"></i>
                                                <span style="color: ' . ($canBorrow ? 'var(--success)' : 'var(--silver)') . ';">' . $copies . ' copies available</span>
                                            </div>';
                                if ($statusNote !== '') {
                                    echo '<div class="meta-item"><span style="color: var(--silver); font-size: 0.85rem;">Status: ' . $statusNote . '</span></div>';
                                }
                                echo '</div>
                                        <div class="book-actions-student">';
                                if ($canBorrow) {
                                    echo '<button type="button" class="btn-student btn-borrow-available" data-isbn="' . htmlspecialchars($book['isbn']) . '" onclick="handleBorrowAvailable(this)">
                                                <i class="fas fa-book-medical"></i> Borrow Now
                                            </button>';
                                } else {
                                    echo '<button type="button" class="btn-student" disabled style="opacity:0.6;cursor:not-allowed;"><i class="fas fa-book"></i> None available — reserve later</button>';
                                }
                                echo '</div>
                                    </div>
                                </div>';
                            }
                        }
                    } catch (Throwable $e) {
                        echo '<div class="error-message">
                            <i class="fas fa-exclamation-triangle"></i>
                            <p>Unable to load available books. Please try refreshing the page.</p>
                        </div>';
                    }
                    ?>
                </div>
            </section>

            <!-- M-PESA section (Transaction Code field removed) -->
            <section class="mpesa-payment-section">
                <div class="mpesa-header">
                    <div class="mpesa-logo">M</div>
                    <div class="mpesa-title">
                        <h3>Pay Library Fines via M-Pesa</h3>
                        <p>Clear your outstanding fines quickly and securely</p>
                    </div>
                </div>
                <div class="payment-details-grid">
                    <div class="payment-card">
                        <h4><i class="fas fa-building"></i> Paybill Details</h4>
                        <div class="paybill-detail">
                            <div style="color: var(--text-light); margin-bottom: 0.5rem;">Business Number</div>
                            <div class="paybill-number">247247</div>
                        </div>
                        <div class="paybill-detail">
                            <div style="color: var(--text-light); margin-bottom: 0.5rem;">Account Number</div>
                            <div class="account-number">071634</div>
                        </div>
                        <p style="margin-top:1rem; font-size:0.8rem;"><i class="fas fa-info-circle"></i> Use Student ID as reference</p>
                    </div>
                    <div class="payment-card">
                        <h4><i class="fas fa-list-ol"></i> How to Pay</h4>
                        <ul class="instructions-list">
                            <li><span class="step-number">1</span> Go to M-Pesa menu</li>
                            <li><span class="step-number">2</span> Select "Lipa Na M-Pesa"</li>
                            <li><span class="step-number">3</span> Select "Paybill"</li>
                            <li><span class="step-number">4</span> Enter Business: <strong>247247</strong></li>
                            <li><span class="step-number">5</span> Enter Account: <strong>071634</strong></li>
                            <li><span class="step-number">6</span> Enter Amount and PIN</li>
                            <li><span class="step-number">7</span> Complete payment - no verification needed</li>
                        </ul>
                    </div>
                </div>
                <div class="payment-form">
                    <h4 style="color: var(--gold-dark);"><i class="fas fa-receipt"></i> Payment Information</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-book"></i> Select Book</label>
                            <select id="paymentBookTitle">
                                <?php
                                try {
                                    $paymentBooksStmt = $pdo->prepare("
                                        SELECT
                                            b.isbn,
                                            b.title,
                                            COALESCE(SUM(f.amount), 0) AS total_unpaid
                                        FROM fines f
                                        JOIN loans l ON f.loan_id = l.id
                                        JOIN books b ON l.book_id = b.id
                                        WHERE l.user_id = ? AND f.status = 'unpaid'
                                        GROUP BY b.isbn, b.title
                                        ORDER BY b.title ASC
                                    ");
                                    $paymentBooksStmt->execute([(int) $_SESSION['user_id']]);
                                    $paymentBooks = $paymentBooksStmt->fetchAll(PDO::FETCH_ASSOC);
                                } catch (Throwable $e) {
                                    $paymentBooks = [];
                                }

                                if (empty($paymentBooks)) {
                                    echo '<option value="">No unpaid fines</option>';
                                } else {
                                    foreach ($paymentBooks as $b) {
                                        $isbn = htmlspecialchars($b['isbn']);
                                        $title = htmlspecialchars($b['title']);
                                        $amt = number_format((float) ($b['total_unpaid'] ?? 0), 0);
                                        echo '<option value="' . $isbn . '" data-amount="' . htmlspecialchars($b['total_unpaid']) . '">' . $title . ' (KES ' . $amt . ')</option>';
                                    }
                                }
                                ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-money-bill-wave"></i> Amount</label>
                            <input type="number" id="paymentAmount" value="<?php echo htmlspecialchars((string) round((float) (($paymentBooks[0]['total_unpaid'] ?? 0)), 2)); ?>" min="0" step="0.01">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-phone"></i> Phone Number (Optional)</label>
                            <input type="tel" id="paymentPhone" value="0712345678" placeholder="07XXXXXXXX">
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-calendar"></i> Payment Date</label>
                            <input type="text" id="paymentDate" value="<?php echo htmlspecialchars(date('F j, Y')); ?>" readonly>
                        </div>
                    </div>
                    <div class="payment-note" style="background: var(--black-lighter); padding: 1rem; border-radius: var(--border-radius-sm); margin: 1rem 0; border-left: 4px solid var(--gold-primary);">
                        <p style="color: var(--silver); margin-bottom: 0.3rem;"><i class="fas fa-info-circle" style="color: var(--gold-primary);"></i> <strong>Important:</strong></p>
                        <p style="color: var(--silver); font-size: 0.9rem;">Make payment via M-Pesa Paybill <strong style="color: var(--gold-primary);">247247</strong> Account <strong style="color: var(--gold-primary);">071634</strong>. Your fine will be automatically cleared within 5 minutes.</p>
                    </div>
                    <button class="mpesa-pay-btn" onclick="processStudentPayment()"><i class="fas fa-check-circle"></i> I've Made the Payment</button>
                </div>
                <div class="payment-history">
                    <h4 style="color: var(--gold-dark);"><i class="fas fa-history"></i> Recent Payments</h4>
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Book</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            try {
                                $paymentsStmt = $pdo->prepare("
                                    SELECT
                                        p.paid_at,
                                        p.amount,
                                        p.status,
                                        COALESCE(b.title, 'Unknown') AS book_title
                                    FROM payments p
                                    LEFT JOIN fines f ON p.fine_id = f.id
                                    LEFT JOIN loans l ON f.loan_id = l.id
                                    LEFT JOIN books b ON l.book_id = b.id
                                    WHERE p.user_id = ?
                                    ORDER BY p.paid_at DESC
                                    LIMIT 5
                                ");
                                $paymentsStmt->execute([(int) $_SESSION['user_id']]);
                                $payments = $paymentsStmt->fetchAll(PDO::FETCH_ASSOC);
                            } catch (Throwable $e) {
                                $payments = [];
                            }

                            if (empty($payments)) {
                                echo '<tr><td colspan="4">No payments yet.</td></tr>';
                            } else {
                                foreach ($payments as $p) {
                                    echo '<tr>
                                        <td>' . htmlspecialchars(date('M d, Y', strtotime($p['paid_at'] ?? ''))) . '</td>
                                        <td>' . htmlspecialchars($p['book_title'] ?? 'Unknown') . '</td>
                                        <td>KES ' . htmlspecialchars(number_format((float) ($p['amount'] ?? 0), 0)) . '</td>
                                        <td><span class="status-badge status-paid">Paid</span></td>
                                    </tr>';
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Recent Activity -->
            <section class="content-section">
                <div class="recent-activity">
                    <div class="section-header">
                        <h2 class="section-title">📋 Recent Activity</h2>
                    <button class="btn-view-all" type="button" onclick="clearStudentActivity()">Refresh Activity</button>
                    </div>
                    <div class="activity-list">
                        <?php if (!empty($studentActivities)): ?>
                            <?php foreach ($studentActivities as $act): ?>
                                <div class="activity-item">
                                    <div class="activity-icon gold"><i class="fas fa-history"></i></div>
                                    <div class="activity-details">
                                        <h4><?php echo htmlspecialchars($act['action']); ?></h4>
                                        <p><?php echo htmlspecialchars($act['details']); ?></p>
                                    </div>
                                    <div class="activity-status"><span class="badge silver"><?php echo date('M d, Y H:i', strtotime($act['created_at'])); ?></span></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="activity-item">
                                <p>No activities recorded yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- Reservations & Recommendations -->
            <section class="content-section">
                <div class="recent-activity">
                    <div class="section-header">
                        <h2 class="section-title">📋 Your Reservations</h2>
                        <button class="btn-view-all">View All <i class="fas fa-chevron-right"></i></button>
                    </div>
                    <div class="activity-list">
                        <?php
                        try {
                            $resStmt = $pdo->prepare("
                                SELECT
                                    r.id AS reservation_id,
                                    r.status,
                                    r.position,
                                    r.created_at,
                                    b.title,
                                    b.author,
                                    b.isbn,
                                    b.cover_url
                                FROM reservations r
                                JOIN books b ON b.id = r.book_id
                                WHERE r.user_id = ?
                                ORDER BY
                                    FIELD(r.status,'pending','ready','collected','cancelled') ASC,
                                    r.position ASC,
                                    r.created_at DESC
                                LIMIT 6
                            ");
                            $resStmt->execute([(int) $_SESSION['user_id']]);
                            $reservations = $resStmt->fetchAll(PDO::FETCH_ASSOC);
                        } catch (Throwable $e) {
                            $reservations = [];
                        }

                        if (empty($reservations)) {
                            echo '<div class="activity-item"><p>No reservations yet.</p></div>';
                        } else {
                            foreach ($reservations as $r) {
                                $badgeClass = 'silver';
                                if ($r['status'] === 'collected') $badgeClass = 'gold';
                                if ($r['status'] === 'ready') $badgeClass = 'gold';
                                if ($r['status'] === 'cancelled') $badgeClass = 'silver';

                                $statusLabel = ucfirst(str_replace('_', ' ', $r['status']));
                                if ($r['status'] === 'pending') $statusLabel = 'Pending';
                                if ($r['status'] === 'collected') $statusLabel = 'Collected';
                                if ($r['status'] === 'ready') $statusLabel = 'Ready';
                                if ($r['status'] === 'cancelled') $statusLabel = 'Cancelled';

                                echo '<div class="activity-item">
                                    <div class="activity-icon ' . htmlspecialchars($badgeClass) . '"><i class="fas fa-book"></i></div>
                                    <div class="activity-details">
                                        <h4>' . htmlspecialchars($r['title']) . '</h4>
                                        <p>' . htmlspecialchars($r['author'] ?? '') . ' • Position #' . (int) $r['position'] . '</p>
                                        <p style="color: var(--silver); font-size: 0.9rem;">' . date('M d, Y H:i', strtotime($r['created_at'])) . '</p>
                                    </div>
                                    <div class="activity-status"><span class="badge ' . htmlspecialchars($badgeClass) . '">' . htmlspecialchars($statusLabel) . '</span>';

                                if ($r['status'] === 'pending') {
                                    echo ' <button style="margin-top:0.5rem; background: transparent; border: 1px solid #555; color: var(--silver); padding: 0.35rem 0.6rem; border-radius: 6px; cursor:pointer;" onclick="cancelReservation(' . (int) $r['reservation_id'] . ')">Cancel</button>';
                                }

                                echo '</div></div>';
                            }
                        }
                        ?>
                    </div>
                </div>

                <div class="overdue-books">
                    <div class="section-header">
                        <h2 class="section-title">⭐ Recommended For You</h2>
                        <button class="btn-view-all">More <i class="fas fa-chevron-right"></i></button>
                    </div>
                    <?php
                    // Simple recommendation: prefer the most frequent category from books the student already returned.
                    $preferredCategory = null;
                    try {
                        $catStmt = $pdo->prepare("
                            SELECT b.category, COUNT(*) AS cnt
                            FROM loans l
                            JOIN books b ON b.id = l.book_id
                            WHERE l.user_id = ? AND l.status = 'returned' AND b.category IS NOT NULL AND b.category <> ''
                            GROUP BY b.category
                            ORDER BY cnt DESC
                            LIMIT 1
                        ");
                        $catStmt->execute([(int) $_SESSION['user_id']]);
                        $preferredCategory = $catStmt->fetchColumn();
                    } catch (Throwable $e) {
                        $preferredCategory = null;
                    }

                    try {
                        $recommended = [];
                        if ($preferredCategory) {
                            $recStmt = $pdo->prepare("
                                SELECT title, author, isbn, category, cover_url, available_copies
                                FROM books
                                WHERE category = ?
                                ORDER BY title ASC, id ASC
                                LIMIT 12
                            ");
                            $recStmt->execute([$preferredCategory]);
                            $recommended = $recStmt->fetchAll(PDO::FETCH_ASSOC);
                        }
                        if (empty($recommended)) {
                            $recommended = $pdo->query("
                                SELECT title, author, isbn, category, cover_url, available_copies
                                FROM books
                                ORDER BY title ASC, id ASC
                                LIMIT 12
                            ")->fetchAll(PDO::FETCH_ASSOC);
                        }
                    } catch (Throwable $e) {
                        $recommended = [];
                    }

                    if (empty($recommended)) {
                        echo '<p style="color: var(--silver); margin: 1rem 0;">No recommendations available right now.</p>';
                    } else {
                        foreach ($recommended as $b) {
                            $coverUrl = $b['cover_url'] ?: 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?auto=format&fit=crop&w=100&q=80';
                            echo '<div class="recommendation-card">
                                <div class="rec-book-cover-small">
                                    <img src="' . htmlspecialchars($coverUrl) . '" alt="' . htmlspecialchars($b['title']) . '">
                                </div>
                                <div class="rec-book-info-small">
                                    <h5>' . htmlspecialchars($b['title']) . '</h5>
                                    <p class="author">' . htmlspecialchars($b['author']) . '</p>
                                    <div style="color: var(--silver); font-size: 0.9rem; margin-top: 0.3rem;">
                                        Available: ' . (int) ($b['available_copies'] ?? 0) . '
                                    </div>
                                    <button class="btn-reserve" data-isbn="' . htmlspecialchars($b['isbn']) . '"><i class="fas fa-bookmark"></i> Reserve</button>
                                </div>
                            </div>';
                        }
                    }
                    ?>
                </div>
            </section>

            <!-- Announcements -->
            <section class="payment-history-section">
                <div class="section-header">
                    <h2 class="section-title"><i class="fas fa-bullhorn"></i> Library Announcements</h2>
                </div>
                <div class="announcements">
                    <?php
                    try {
                        $annStmt = $pdo->prepare("
                            SELECT title, body, priority, created_at
                            FROM announcements
                            WHERE audience IN ('all', 'students')
                            ORDER BY
                                CASE priority
                                    WHEN 'critical' THEN 1
                                    WHEN 'high' THEN 2
                                    WHEN 'normal' THEN 3
                                    ELSE 4
                                END ASC,
                                created_at DESC
                            LIMIT 3
                        ");
                        $annStmt->execute();
                        $announcements = $annStmt->fetchAll(PDO::FETCH_ASSOC);
                    } catch (Throwable $e) {
                        $announcements = [];
                    }

                    if (empty($announcements)) {
                        echo '<div class="announcement"><div class="announcement-content"><h5>No announcements</h5><p>You are up to date.</p></div></div>';
                    } else {
                        foreach ($announcements as $a) {
                            $priority = $a['priority'] ?? 'normal';
                            $iconClass = 'info';
                            if ($priority === 'critical' || $priority === 'high') $iconClass = 'urgent';
                            if ($priority === 'low') $iconClass = 'info';
                            $posted = $a['created_at'] ? date('M d, Y', strtotime($a['created_at'])) : '';
                            echo '<div class="announcement">
                                <div class="announcement-icon ' . htmlspecialchars($iconClass) . '"><i class="fas fa-bullhorn"></i></div>
                                <div class="announcement-content">
                                    <h5>' . htmlspecialchars($a['title']) . '</h5>
                                    <p>' . htmlspecialchars($a['body']) . '</p>
                                    <span class="announcement-date">Posted: ' . htmlspecialchars($posted) . '</span>
                                </div>
                            </div>';
                        }
                    }
                    ?>
                </div>
            </section>

            <!-- Footer -->
            <footer class="dashboard-footer">
                <div class="footer-content">
                    <div class="footer-left">
                        <p><i class="fas fa-shield-alt"></i> Granvine Aureum Library</p>
                        <p>© 2026 Digital Library. All rights reserved.</p>
                    </div>
                    <div class="footer-right">
                        <div class="footer-links">
                            <a href="#"><i class="fas fa-question-circle"></i> Help</a>
                            <a href="#"><i class="fas fa-file-alt"></i> Policies</a>
                        </div>
                        <div class="system-status">
                            <span class="status-dot online"></span>
                            <span>System: Online</span>
                        </div>
                    </div>
                </div>
            </footer>
        </main>
    </div>

    <!-- M-Pesa Payment Modal (Transaction Code field removed) -->
    <div class="modal" id="mpesaPaymentModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-mobile-alt" style="color:#4BB543;"></i> M-Pesa Payment</h3>
                <button class="modal-close" onclick="closeModal('mpesaPaymentModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="mpesa-section" style="margin: 0; padding: 0; border: none;">
                    <div class="mpesa-header">
                        <div class="mpesa-logo">M</div>
                        <div class="mpesa-title">
                            <h4>Pay Library Fines</h4>
                            <p>Use M-Pesa Paybill to clear your fines</p>
                        </div>
                    </div>
                    <div class="mpesa-details">
                        <div class="detail-row">
                            <span class="detail-label">Paybill:</span>
                            <span class="detail-value highlight">247247</span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Account:</span>
                            <span class="detail-value highlight">071634</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="modalBookTitle"><i class="fas fa-book"></i> Book</label>
                        <select id="modalBookTitle">
                            <?php
                            try {
                                $paymentBooksStmt2 = $pdo->prepare("
                                    SELECT
                                        b.isbn,
                                        b.title,
                                        COALESCE(SUM(f.amount), 0) AS total_unpaid
                                    FROM fines f
                                    JOIN loans l ON f.loan_id = l.id
                                    JOIN books b ON l.book_id = b.id
                                    WHERE l.user_id = ? AND f.status = 'unpaid'
                                    GROUP BY b.isbn, b.title
                                    ORDER BY b.title ASC
                                ");
                                $paymentBooksStmt2->execute([(int) $_SESSION['user_id']]);
                                $paymentBooks2 = $paymentBooksStmt2->fetchAll(PDO::FETCH_ASSOC);
                            } catch (Throwable $e) {
                                $paymentBooks2 = [];
                            }

                            if (empty($paymentBooks2)) {
                                echo '<option value="">No unpaid fines</option>';
                            } else {
                                foreach ($paymentBooks2 as $b) {
                                    $isbn = htmlspecialchars($b['isbn']);
                                    $title = htmlspecialchars($b['title']);
                                    $amt = number_format((float) ($b['total_unpaid'] ?? 0), 0);
                                    echo '<option value="' . $isbn . '" data-amount="' . htmlspecialchars($b['total_unpaid']) . '">' . $title . ' (KES ' . $amt . ')</option>';
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="modalAmount"><i class="fas fa-money-bill-wave"></i> Amount</label>
                        <input type="number" id="modalAmount" value="<?php echo htmlspecialchars((string) round((float) (($paymentBooks2[0]['total_unpaid'] ?? ($paymentBooks[0]['total_unpaid'] ?? 0))), 2)); ?>" min="0" step="0.01">
                    </div>
                    <div class="form-group">
                        <label for="modalPhone"><i class="fas fa-phone"></i> Phone Number (Optional)</label>
                        <input type="tel" id="modalPhone" placeholder="07XXXXXXXX" value="0712345678">
                    </div>
                    <div class="payment-note" style="background: var(--black-lighter); padding: 1rem; border-radius: var(--border-radius-sm); margin: 1rem 0; border-left: 4px solid var(--gold-primary);">
                        <p style="color: var(--silver);"><i class="fas fa-info-circle" style="color: var(--gold-primary);"></i> Payment will be automatically processed. No transaction code needed.</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('mpesaPaymentModal')">Cancel</button>
                <button class="mpesa-pay-btn" onclick="confirmModalPayment()"><i class="fas fa-check-circle"></i> Confirm Payment</button>
            </div>
        </div>
    </div>

    <!-- Borrow Book Modal -->
    <div class="modal" id="borrowModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-book"></i> Borrow Book</h3>
                <button class="modal-close" onclick="closeModal('borrowModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="borrow-help" style="background: rgba(212, 175, 55, 0.1); border: 1px solid var(--gold-primary); border-radius: 8px; padding: 1rem; margin-bottom: 1rem;">
                    <p style="color: var(--gold-dark); margin: 0; font-size: 0.9rem;">
                        <i class="fas fa-info-circle"></i> <strong>Tip:</strong> Check the "Available Books" section below to see books you can borrow right now, or select from the dropdown below.
                    </p>
                </div>
                <form id="borrowForm">
                    <div class="form-group">
                        <label for="studentBorrowIsbn">Book ISBN or Title</label>
                        <input type="text" id="studentBorrowIsbn" placeholder="e.g. 978-0-452-28423-4 or book title" required>
                        <select id="availableBooksSelect" style="margin-top: 0.5rem; width: 100%; padding: 0.5rem; border: 1px solid var(--gold-primary); border-radius: 4px; background: var(--black-lighter); color: var(--white);">
                            <option value="">-- Or select from available books --</option>
                            <?php
                            try {
                                $modalBooks = $pdo->query("SELECT id, title, isbn, available_copies FROM books ORDER BY title ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($modalBooks as $book) {
                                    $ac = (int) ($book['available_copies'] ?? 0);
                                    $suffix = $ac > 0 ? " — {$ac} avail" : ' — none avail';
                                    echo '<option value="' . htmlspecialchars($book['isbn']) . '">ID ' . (int)$book['id'] . ' · ' . htmlspecialchars($book['title']) . ' (ISBN: ' . htmlspecialchars($book['isbn']) . ')' . htmlspecialchars($suffix) . '</option>';
                                }
                            } catch (Throwable $e) {
                                // Ignore errors in modal
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="studentBorrowReason">Reason / Notes</label>
                        <textarea id="studentBorrowReason" rows="3" placeholder="Optional details"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('borrowModal')">Cancel</button>
                <button class="btn-submit" onclick="submitStudentBorrow()">Submit Request</button>
            </div>
        </div>
    </div>

    <!-- Help Modal -->
    <div class="modal" id="helpModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-question-circle"></i> Help & Support</h3>
                <button class="modal-close" onclick="closeModal('helpModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div style="padding: 1rem;">
                    <h4>Frequently Asked Questions</h4>
                    <ul style="list-style: none; padding: 0;">
                        <li style="margin: 1rem 0;">
                            <strong>How do I borrow books?</strong>
                            <p>Use the "Browse Books" section to search and request books.</p>
                        </li>
                        <li style="margin: 1rem 0;">
                            <strong>How do I pay fines?</strong>
                            <p>Use M-Pesa Paybill <strong>247247</strong>, Account <strong>071634</strong>. Payment is automatic.</p>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('helpModal')">Close</button>
                <button class="btn-submit gold" onclick="window.location.href='mailto:library@granvine.edu'">
                    <i class="fas fa-envelope"></i> Contact Librarian
                </button>
            </div>
        </div>
    </div>

    <script src="script.js"></script>
    <script>
        function clearStudentActivity() {
            fetch('clear_activity.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ scope: 'student' })
            }).then(r => r.json()).then(d => {
                if (d.success) window.location.reload();
            });
        }
    </script>
</body>
</html>