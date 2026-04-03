<?php
require_once __DIR__ . '/session_guard.php';
require_session(['staff', 'admin', 'super_admin']);

$staffName  = $_SESSION['user_name']  ?? 'Staff Member';
$staffEmail = $_SESSION['user_email'] ?? 'staff@library.com';

require __DIR__ . '/config.php';

try {
    $staffSeenAt = (string) ($_SESSION['staff_activity_seen_at'] ?? '1970-01-01 00:00:00');
    $activityStmt = $pdo->prepare("
        SELECT a.action, a.details, a.created_at, u.name as user_name
        FROM activity_log a
        LEFT JOIN users u ON a.user_id = u.id
        WHERE a.created_at > ? AND a.created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
        ORDER BY a.created_at DESC
        LIMIT 10
    ");
    $activityStmt->execute([$staffSeenAt]);
    $staffActivities = $activityStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $staffActivities = [];
}

try {
    $issuedTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE issue_date = CURDATE()")->fetchColumn();
    $returnedTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE status='returned' AND return_date = CURDATE()")->fetchColumn();
    $lostTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM lost_books WHERE status='reported' AND reported_date >= CURDATE() AND reported_date < CURDATE() + INTERVAL 1 DAY")->fetchColumn();
    $pendingRequestCount = (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE status='pending'")->fetchColumn();
    $activeMembersCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='student' AND status='active'")->fetchColumn();
    $overdueCount = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE status='overdue'")->fetchColumn();
    
    // Daily transactions (payments)
    $paymentsTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE status='confirmed' AND paid_at >= CURDATE()")->fetchColumn();
    $paymentsTodayAmount = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='confirmed' AND paid_at >= CURDATE()")->fetchColumn();
} catch (Throwable $e) {
    $issuedTodayCount = 0;
    $returnedTodayCount = 0;
    $lostTodayCount = 0;
    $pendingRequestCount = 0;
    $activeMembersCount = 0;
    $overdueCount = 0;
    $paymentsTodayCount = 0;
    $paymentsTodayAmount = 0.0;
}

try {
    $allMembersForIssue = $pdo->query("
        SELECT id, name, email, role
        FROM users
        WHERE email IS NOT NULL AND TRIM(email) <> ''
        ORDER BY
            CASE role
                WHEN 'student' THEN 1
                WHEN 'staff' THEN 2
                WHEN 'admin' THEN 3
                WHEN 'super_admin' THEN 4
                ELSE 5
            END,
            name ASC,
            email ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    $booksForSelect = $pdo->query("SELECT id, isbn, title, available_copies FROM books ORDER BY id ASC, title ASC")->fetchAll(PDO::FETCH_ASSOC);
    $replacementCosts = $pdo->query("SELECT id, book_category, base_cost FROM replacement_costs WHERE status='active' ORDER BY book_category ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $allMembersForIssue = [];
    $booksForSelect = [];
    $replacementCosts = [];
}

try {
    $overdueStmt = $pdo->query("
        SELECT l.id, l.due_date, l.fine_amount, u.name AS student_name, u.email AS student_email, b.title, b.cover_url,
               GREATEST(DATEDIFF(CURDATE(), l.due_date),0) AS overdue_days
        FROM loans l
        JOIN users u ON u.id=l.user_id
        JOIN books b ON b.id=l.book_id
        WHERE l.status='overdue'
        ORDER BY l.due_date ASC
        LIMIT 8
    ");
    $overdueBooks = $overdueStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $overdueBooks = [];
}

try {
    // Get total overdue fines amount
    $totalOverdueFinesStmt = $pdo->query("
        SELECT 
            COALESCE(SUM(CASE WHEN f.status IN ('unpaid', 'partially_paid') THEN f.amount ELSE 0 END), 0) as unpaid_amount,
            COALESCE(SUM(CASE WHEN f.status = 'paid' THEN f.amount ELSE 0 END), 0) as paid_amount,
            COUNT(CASE WHEN f.status IN ('unpaid', 'partially_paid') THEN 1 END) as unpaid_count,
            COUNT(CASE WHEN f.status = 'paid' THEN 1 END) as paid_count,
            COUNT(*) as total_count
        FROM fines f
        JOIN loans l ON l.id = f.loan_id
        WHERE l.status IN ('overdue', 'issued')
    ");
    $finesStats = $totalOverdueFinesStmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $finesStats = [
        'unpaid_amount' => 0,
        'paid_amount' => 0,
        'unpaid_count' => 0,
        'paid_count' => 0,
        'total_count' => 0
    ];
}

try {
    $staffAnnouncements = $pdo->query("
        SELECT title, body, priority, created_at
        FROM announcements
        WHERE audience IN ('all','staff')
        ORDER BY created_at DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $staffAnnouncements = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Library Staff Dashboard - Digital Library System</title>
    <link rel="stylesheet" href="style5.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
</head>
<body data-auto-refresh-seconds="15">
    <div class="dashboard-container">
        <!-- Note Sidebar Navigation -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <i class="fas fa-book-reader"></i>
                    <h1>Granvine Aureum<span>Library</span></h1>
                    <p>Staff Portal</p>
                </div>
                <div class="staff-info">
                    <div class="staff-details">
                        <h3><?php echo htmlspecialchars($staffName); ?></h3>
                        <p>Librarian</p>
                        <p class="staff-id">ID: LIB202602</p>
                         <p class="staff-contact"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($staffEmail); ?></p>
                    </div>
                </div>
            <nav class="sidebar-nav">
                <ul>
                    <li class="active"><a href="#"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    <li><a href="backend/report.php?section=books"><i class="fas fa-book"></i> Manage Books</a></li>
                    <li><a href="backend/report.php?section=users"><i class="fas fa-users"></i> Manage Members</a></li>
                    <li><a href="backend/report.php?section=all"><i class="fas fa-exchange-alt"></i> Transactions</a></li>
                    <li><a href="backend/report.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                    <li><a href="#" onclick="openStaffHelp(); return false;"><i class="fas fa-cog"></i> Settings</a></li>
                    <li><a href="backend/report.php?section=activity"><i class="fas fa-bell"></i> Notifications</a></li>
                </ul>
            </nav>
            
            <div class="system-stats">
                <h3><i class="fas fa-chart-line"></i> System Overview</h3>
                <div class="stat-item">
                    <span>Active Members</span>
                    <span class="stat-value"><?php echo (int) $activeMembersCount; ?></span>
                </div>
                <div class="stat-item">
                    <span>Books Issued Today</span>
                    <span class="stat-value"><?php echo (int) $issuedTodayCount; ?></span>
                </div>
                <div class="stat-item">
                    <span>Overdue Books</span>
                    <span class="stat-value"><?php echo (int) $overdueCount; ?></span>
                </div>
                <div class="stat-item">
                    <span>System Status</span>
                    <span class="stat-value online">Online</span>
                </div>
            </div>
            
            <div class="sidebar-footer">
                <button class="logout-btn" onclick="window.location.href='logout.php'">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </aside>
        
        <!-- Note Content Area -->
        <main class="main-content">
            <!-- Note Top Header -->
            <header class="top-header">
                <div class="welcome-section">
                    <h2>Welcome back, <span class="highlight"><?php echo htmlspecialchars($staffName); ?></span>!</h2>
                    <p>Today is <span id="currentDate">Monday, January 30, 2026</span> • <span id="currentTime">10:45 AM</span></p>
                </div>
                
                <div class="header-controls">
                    <div class="search-container">
                        <i class="fas fa-search"></i>
                        <input id="staffSearchInput" type="text" placeholder="Search books, members, transactions...">
                        <button type="button" class="btn-search" onclick="handleStaffSearch()">Search</button>
                    </div>
                    <div class="header-actions">
                        <button class="btn-refresh">
                            <i class="fas fa-sync-alt"></i>
                        </button>
                        <button class="btn-help" onclick="openStaffHelp()">
                            <i class="fas fa-question-circle"></i> Help
                        </button>
                    </div>
                </div>
            </header>

            <div id="staffSearchResults" style="margin: 1rem 1.5rem; padding: 1rem; background: rgba(255,255,255,0.04); border: 1px solid rgba(212,175,55,0.25); border-radius: 10px; display: none;"></div>
            
            <!-- Note Stats Section -->
            <section class="quick-stats-section">
                <h2 class="section-title">Library Overview</h2>
                <div class="stats-grid">
                    <div class="stat-card" onclick="staffNavigateTo('issued')">
                        <div class="stat-icon" style="background: rgba(212, 175, 55, 0.1);">
                            <i class="fas fa-book-open" style="color: #D4AF37;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo (int) $issuedTodayCount; ?></h3>
                            <p>Books Issued Today</p>
                        </div>
                        <div class="stat-trend neutral">
                            <i class="fas fa-minus"></i> Today
                        </div>
                    </div>
                    
                    <div class="stat-card" onclick="staffNavigateTo('returned')">
                        <div class="stat-icon" style="background: rgba(192, 192, 192, 0.1);">
                            <i class="fas fa-book" style="color: #C0C0C0;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo (int) $returnedTodayCount; ?></h3>
                            <p>Books Returned Today</p>
                        </div>
                        <div class="stat-trend neutral">
                            <i class="fas fa-minus"></i> Today
                        </div>
                    </div>
                    
                    <div class="stat-card" onclick="openMarkLostModal()" title="Report a lost book">
                        <div class="stat-icon" style="background: rgba(255, 107, 107, 0.1);">
                            <i class="fas fa-exclamation-triangle" style="color: #ff6b6b;"></i>
                        </div>
                        <div class="stat-details">
                            <h3 id="lostTodayCountValue"><?php echo (int) $lostTodayCount; ?></h3>
                            <p>Lost Books Reported</p>
                        </div>
                        <div class="stat-trend down">
                            <i class="fas fa-arrow-down"></i> Today
                        </div>
                    </div>
                    
                    <div class="stat-card" onclick="staffNavigateTo('reservations')">
                        <div class="stat-icon" style="background: rgba(212, 175, 55, 0.1);">
                            <i class="fas fa-clock" style="color: #D4AF37;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo (int) $pendingRequestCount; ?></h3>
                            <p>Pending Requests</p>
                        </div>
                        <div class="stat-trend neutral">
                            <i class="fas fa-minus"></i> Live
                        </div>
                    </div>
                    
                    <div class="stat-card" onclick="staffNavigateTo('payments')">
                        <div class="stat-icon" style="background: rgba(76, 175, 80, 0.1);">
                            <i class="fas fa-money-bill-wave" style="color: #4CAF50;"></i>
                        </div>
                        <div class="stat-details">
                            <h3>Ksh <?php echo (int) $paymentsTodayAmount; ?></h3>
                            <p>Transactions Today</p>
                        </div>
                        <div class="stat-trend neutral">
                            <i class="fas fa-minus"></i> <?php echo (int) $paymentsTodayCount; ?> txns
                        </div>
                    </div>
                </div>
            </section>

            <!-- Pending Requests Section -->
            <section class="content-section" id="pendingRequestsSection">
                <div class="recent-activity">
                    <div class="section-header">
                        <h2 class="section-title">📥 Pending Requests</h2>
                    </div>
                    <div class="activity-list">
                        <?php
                        try {
                            $pendingStmt = $pdo->prepare("
                                SELECT
                                    r.id AS reservation_id,
                                    r.position,
                                    r.created_at,
                                    u.name AS student_name,
                                    u.email AS student_email,
                                    b.title AS book_title,
                                    b.isbn AS book_isbn,
                                    b.cover_url
                                FROM reservations r
                                JOIN users u ON u.id = r.user_id
                                JOIN books b ON b.id = r.book_id
                                WHERE r.status = 'pending'
                                ORDER BY r.created_at ASC
                                LIMIT 8
                            ");
                            $pendingStmt->execute();
                            $pendingReservations = $pendingStmt->fetchAll(PDO::FETCH_ASSOC);
                        } catch (Throwable $e) {
                            $pendingReservations = [];
                        }

                        if (empty($pendingReservations)) {
                            echo '<div class="activity-item"><p>No pending reservations right now.</p></div>';
                        } else {
                            foreach ($pendingReservations as $r) {
                                echo '<div class="activity-item">
                                    <div class="activity-icon gold"><i class="fas fa-clock"></i></div>
                                    <div class="activity-details">
                                        <h4>' . htmlspecialchars($r['book_title']) . '</h4>
                                        <p>Requested by ' . htmlspecialchars($r['student_name']) . ' (' . htmlspecialchars($r['student_email']) . ')</p>
                                        <p style="color: var(--silver); font-size: 0.9rem;">Position #' . (int)$r['position'] . ' · ' . date('M d, Y H:i', strtotime($r['created_at'])) . '</p>
                                    </div>
                                    <div class="activity-status">
                                        <button class="btn-submit gold" onclick="approveReservation(' . (int)$r['reservation_id'] . ')"><i class="fas fa-check-circle"></i> Issue</button>
                                    </div>
                                </div>';
                            }
                        }
                        ?>
                    </div>
                </div>
            </section>

            <!-- Recent Activity Section -->
            <section class="content-section">
                <div class="recent-activity">
                    <div class="section-header">
                        <h2 class="section-title">📋 Recent Activity Log</h2>
                        <button class="btn-view-all" type="button" onclick="clearStaffActivity()">
                            Refresh <i class="fas fa-sync-alt"></i>
                        </button>
                    </div>
                    <div class="activity-list" id="staffActivityList">
                        <?php if (!empty($staffActivities)): ?>
                            <?php foreach ($staffActivities as $act): ?>
                                <div class="activity-item">
                                    <div class="activity-icon"><i class="fas fa-history"></i></div>
                                    <div class="activity-details">
                                        <h4><?php echo htmlspecialchars($act['action']); ?> (<?php echo htmlspecialchars($act['user_name'] ?? 'Unknown'); ?>)</h4>
                                        <p><?php echo htmlspecialchars($act['details']); ?></p>
                                    </div>
                                    <div class="activity-status"><span class="badge silver"><?php echo date('M d, Y H:i', strtotime($act['created_at'])); ?></span></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="activity-item">
                                <p>No activity logs yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
            
            <!--Note Actions Section -->
            <section class="quick-actions-section">
                <div class="section-header">
                    <h2 class="section-title">Quick Actions</h2>
                    <button type="button" class="btn-view-all" onclick="window.location.href='backend/report.php'">
                        <i class="fas fa-ellipsis-h"></i> More Actions
                    </button>
                </div>
                
                <div class="actions-grid">
                    <div class="action-card" onclick="window.location.href='backend/report.php'">
                        <div class="action-icon" style="background: linear-gradient(135deg, rgba(212, 175, 55, 0.2), rgba(212, 175, 55, 0.1));">
                            <i class="fas fa-chart-pie" style="color: #D4AF37;"></i>
                        </div>
                        <div class="action-details">
                            <h3>View Reports</h3>
                            <p>Generate library reports</p>
                        </div>
                        <div class="action-badge gold">
                            <span>Analytics</span>
                        </div>
                    </div>
                    
                    <div class="action-card" onclick="window.location.href='signup.php'">
                        <div class="action-icon" style="background: linear-gradient(135deg, rgba(192, 192, 192, 0.2), rgba(192, 192, 192, 0.1));">
                            <i class="fas fa-user-plus" style="color: #C0C0C0;"></i>
                        </div>
                        <div class="action-details">
                            <h3>Add New Member</h3>
                            <p>Register new library members</p>
                        </div>
                        <div class="action-badge silver">
                            <span>New</span>
                        </div>
                    </div>
                    
                    <div class="action-card" onclick="document.getElementById('pendingRequestsSection').scrollIntoView({behavior:'smooth'})">
                        <div class="action-icon" style="background: linear-gradient(135deg, rgba(212, 175, 55, 0.2), rgba(212, 175, 55, 0.1));">
                            <i class="fas fa-bookmark" style="color: #D4AF37;"></i>
                        </div>
                        <div class="action-details">
                            <h3>Manage Reservations</h3>
                            <p>Handle book reservations</p>
                        </div>
                        <div class="action-badge silver">
                            <span><?php echo (int) $pendingRequestCount; ?> pending</span>
                        </div>
                    </div>
                    
                    <div class="action-card" onclick="openMarkLostModal()">
                        <div class="action-icon" style="background: linear-gradient(135deg, rgba(255, 107, 107, 0.2), rgba(255, 107, 107, 0.1));">
                            <i class="fas fa-exclamation-triangle" style="color: #ff6b6b;"></i>
                        </div>
                        <div class="action-details">
                            <h3>Mark Lost Book</h3>
                            <p>Report lost or damaged books</p>
                        </div>
                        <div class="action-badge urgent">
                            <span id="lostTodayActionCount"><?php echo (int) $lostTodayCount; ?> today</span>
                        </div>
                    </div>
                </div>
            </section>
            
            <!-- Overdue Fines Section -->
            <section class="overdue-fines-section" style="background: linear-gradient(135deg, rgba(255, 193, 7, 0.08), rgba(255, 152, 0, 0.08)); border: 1px solid rgba(255, 193, 7, 0.3); border-radius: 8px; padding: 2rem; margin: 2rem 0; box-shadow: 0 2px 10px rgba(255, 193, 7, 0.15);">
                <div class="section-header">
                    <div style="display: flex; align-items: center; gap: 1.5rem; justify-content: space-between; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 1rem; flex: 1;">
                            <i class="fas fa-exclamation-circle" style="color: #ffc107; font-size: 2rem;"></i>
                            <div>
                                <h2 class="section-title" style="margin: 0;">Overdue Fines Tracking</h2>
                                <p style="margin: 0.3rem 0 0 0; font-size: 0.9rem; color: #666;">Total pending fines collection from overdue books</p>
                            </div>
                        </div>
                        <button class="btn-submit gold" onclick="window.location.href='backend/report.php?section=fines'" style="padding: 0.8rem 1.5rem; font-size: 0.95rem;">
                            <i class="fas fa-chart-line"></i> View All Fines Report
                        </button>
                    </div>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-top: 1.5rem;">
                    <!-- Unpaid Fines Card -->
                    <div style="background: white; border-radius: 8px; padding: 1.5rem; border-left: 4px solid #f44336; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                        <div style="color: #666; font-size: 0.9rem; margin-bottom: 0.5rem;"><i class="fas fa-hourglass-end" style="color: #f44336; margin-right: 0.5rem;"></i> Unpaid Fines</div>
                        <div style="font-size: 2rem; color: #f44336; font-weight: bold;">KES <?php echo number_format((float)$finesStats['unpaid_amount'], 2); ?></div>
                        <div style="font-size: 0.85rem; color: #999; margin-top: 0.5rem;"><?php echo (int)$finesStats['unpaid_count']; ?> records pending</div>
                    </div>
                    
                    <!-- Paid Fines Card -->
                    <div style="background: white; border-radius: 8px; padding: 1.5rem; border-left: 4px solid #4CAF50; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                        <div style="color: #666; font-size: 0.9rem; margin-bottom: 0.5rem;"><i class="fas fa-check-circle" style="color: #4CAF50; margin-right: 0.5rem;"></i> Paid Fines</div>
                        <div style="font-size: 2rem; color: #4CAF50; font-weight: bold;">KES <?php echo number_format((float)$finesStats['paid_amount'], 2); ?></div>
                        <div style="font-size: 0.85rem; color: #999; margin-top: 0.5rem;"><?php echo (int)$finesStats['paid_count']; ?> records collected</div>
                    </div>
                    
                    <!-- Total Fines Card -->
                    <div style="background: white; border-radius: 8px; padding: 1.5rem; border-left: 4px solid #2196F3; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                        <div style="color: #666; font-size: 0.9rem; margin-bottom: 0.5rem;"><i class="fas fa-sum" style="color: #2196F3; margin-right: 0.5rem;"></i> Total Fines</div>
                        <div style="font-size: 2rem; color: #2196F3; font-weight: bold;">KES <?php echo number_format((float)($finesStats['unpaid_amount'] + $finesStats['paid_amount']), 2); ?></div>
                        <div style="font-size: 0.85rem; color: #999; margin-top: 0.5rem;"><?php echo (int)$finesStats['total_count']; ?> total records</div>
                    </div>
                </div>
            </section>
            

            
            <!-- Overdue Books & Announcements -->
            <section class="content-section">
                <div class="overdue-books">
                    <div class="section-header">
                        <h2 class="section-title">Overdue Books</h2>
                        <button class="btn-view-all" type="button" onclick="window.location.reload()">
                            Refresh <i class="fas fa-sync-alt"></i>
                        </button>
                    </div>
                    <div class="overdue-list">
                        <?php if (empty($overdueBooks)): ?>
                            <div class="overdue-item"><div class="overdue-details"><h4>No overdue books</h4></div></div>
                        <?php else: ?>
                            <?php foreach ($overdueBooks as $row): ?>
                                <div class="overdue-item">
                                    <div class="book-cover">
                                        <img src="<?php echo htmlspecialchars($row['cover_url'] ?: 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?auto=format&fit=crop&w=100&q=80'); ?>" alt="<?php echo htmlspecialchars($row['title']); ?>">
                                        <div class="overdue-badge"><?php echo (int)$row['overdue_days']; ?> days</div>
                                    </div>
                                    <div class="overdue-details">
                                        <h4><?php echo htmlspecialchars($row['title']); ?></h4>
                                        <p class="member"><?php echo htmlspecialchars($row['student_name']); ?></p>
                                        <p class="due-date"><i class="fas fa-calendar-times"></i> Due: <?php echo htmlspecialchars($row['due_date']); ?></p>
                                    </div>
                                    <div class="overdue-actions">
                                        <button class="btn-send-reminder" type="button" onclick="sendOverdueReminder(<?php echo htmlspecialchars(json_encode(['student_name' => $row['student_name'], 'student_email' => $row['student_email'], 'title' => $row['title'], 'due_date' => $row['due_date'], 'loan_id' => $row['id']])); ?>)"><i class="fas fa-envelope"></i></button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="recent-activity">
                    <div class="section-header">
                        <h2 class="section-title">Announcements Area</h2>
                    </div>
                    <div class="activity-list">
                        <?php if (empty($staffAnnouncements)): ?>
                            <div class="activity-item"><p>No announcements yet.</p></div>
                        <?php else: ?>
                            <?php foreach ($staffAnnouncements as $ann): ?>
                                <div class="activity-item">
                                    <div class="activity-icon gold"><i class="fas fa-bullhorn"></i></div>
                                    <div class="activity-details">
                                        <h4><?php echo htmlspecialchars($ann['title']); ?></h4>
                                        <p><?php echo htmlspecialchars($ann['body']); ?></p>
                                    </div>
                                    <div class="activity-status"><span class="badge silver"><?php echo date('M d, Y H:i', strtotime($ann['created_at'])); ?></span></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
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
                            <a href="#"><i class="fas fa-file-alt"></i> Documentation</a>
                            <a href="#"><i class="fas fa-cog"></i> Settings</a>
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
    
    <script>
        // Update current date and time
        function updateDateTime() {
            const now = new Date();
            const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
            document.getElementById('currentDate').textContent = now.toLocaleDateString('en-US', options);
            
            const timeOptions = { hour: '2-digit', minute: '2-digit', hour12: true };
            document.getElementById('currentTime').textContent = now.toLocaleTimeString('en-US', timeOptions);
        }
        
        // Update time every minute
        updateDateTime();
        setInterval(updateDateTime, 60000);
        
        function scrollToQuickIssue() {
            const el = document.getElementById('quickIssueSection');
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            const memberSel = document.getElementById('qa_memberId');
            if (memberSel) {
                setTimeout(() => memberSel.focus(), 400);
            }
        }

        function closeModal(modalId) {
            const m = document.getElementById(modalId);
            if (m) {
                m.style.display = 'none';
                document.body.style.overflow = 'auto';
            }
        }

        // Navigate to detailed reports based on section
        function staffNavigateTo(section) {
            const sectionMap = {
                'issued': 'issued',
                'returned': 'returned',
                'lost': 'lost',
                'reservations': 'reservations',
                'fines': 'fines',
                'payments': 'payments',
                'users': 'users',
                'activity': 'activity'
            };
            const reportSection = sectionMap[section] || 'all';
            window.location.href = 'backend/report.php?section=' + encodeURIComponent(reportSection);
        }

        // Send overdue reminder to student
        function sendOverdueReminder(bookData) {
            if (!bookData || !bookData.student_email) {
                alert('Unable to send reminder - student information missing.');
                return;
            }

            if (!confirm(`Send reminder to ${bookData.student_name} about overdue book "${bookData.title}"?`)) {
                return;
            }

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'send_overdue_reminder',
                    student_email: bookData.student_email,
                    student_name: bookData.student_name,
                    book_title: bookData.title,
                    due_date: bookData.due_date,
                    loan_id: bookData.loan_id
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert(`✓ Reminder sent successfully to ${bookData.student_name}!\n\nThe student has been notified about the overdue book and the fine charges.`);
                } else {
                    alert('Reminder failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => {
                alert('Reminder failed: network/server error.');
            });
        }

        function approveReservation(reservationId) {
            if (!reservationId) return;
            if (!confirm('Approve this reservation and issue the book?')) return;

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'approve_reservation',
                    reservation_id: reservationId
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert('Reservation approved and book issued.');
                    window.location.reload();
                } else {
                    alert('Approval failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => {
                alert('Approval failed: network/server error.');
            });
        }

        function handleStaffSearch() {
            const input = document.getElementById('staffSearchInput');
            const q = input?.value?.toString().trim() || '';
            if (!q) {
                alert('Please enter a search term.');
                return;
            }

            const resultsEl = document.getElementById('staffSearchResults');
            if (resultsEl) {
                resultsEl.style.display = 'block';
                resultsEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Searching...';
            }

            fetch('staff_search.php?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    if (!data?.success) {
                        throw new Error(data?.message || 'Search failed');
                    }

                    const members = Array.isArray(data.members) ? data.members : [];
                    const books = Array.isArray(data.books) ? data.books : [];
                    const tx = Array.isArray(data.transactions) ? data.transactions : [];

                    const escapeHtml = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));

                    let html = `
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                            <div>
                                <h3 style="margin:0 0 0.5rem 0;">Members</h3>
                                ${members.length ? members.map(m => `<div><strong>${escapeHtml(m.name)}</strong> · ${escapeHtml(m.email)} · <span style="color: var(--silver);">${escapeHtml(m.role)}</span></div>`).join('') : '<div style="color: var(--silver);">No members found.</div>'}
                            </div>
                            <div>
                                <h3 style="margin:0 0 0.5rem 0;">Books</h3>
                                ${books.length ? books.map(b => `<div><strong>${escapeHtml(b.title)}</strong> · ISBN ${escapeHtml(b.isbn)} · <span style="color: var(--silver);">${escapeHtml(b.available_copies)} copies</span></div>`).join('') : '<div style="color: var(--silver);">No books found.</div>'}
                            </div>
                        </div>
                        <div style="margin-top:1rem;">
                            <h3 style="margin:0 0 0.5rem 0;">Transactions</h3>
                            ${tx.length ? tx.map(t => `<div><strong>${escapeHtml(t.book_title)}</strong> · ${escapeHtml(t.student_name)} · status: <span style="color: var(--silver);">${escapeHtml(t.status)}</span> · due: ${escapeHtml(t.due_date)}</div>`).join('') : '<div style="color: var(--silver);">No transactions found.</div>'}
                        </div>
                    `;

                    if (resultsEl) resultsEl.innerHTML = html;
                })
                .catch(err => {
                    console.error('Staff search failed:', err);
                    if (resultsEl) resultsEl.innerHTML = '<span style="color: #ff4444;">Search failed.</span>';
                    alert(err?.message || 'Search failed');
                });
        }

        const staffSearchInput = document.getElementById('staffSearchInput');
        if (staffSearchInput) {
            staffSearchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    handleStaffSearch();
                }
            });
        }

        function openStaffHelp() {
            alert('Staff help:\n\n1) Use Search to find members, books, and transactions.\n2) Use Pending Requests to approve reservation requests.\n3) Under Quick Actions, use Issue book to select a member email and catalog title, then Issue book.\n4) Use Reports for fines, payments, and activity.');
        }

        function showStaffToast(message) {
            const old = document.querySelector('.staff-toast');
            if (old) old.remove();
            const el = document.createElement('div');
            el.className = 'staff-toast';
            el.style.cssText = 'position:fixed;right:16px;bottom:16px;background:#111;color:#fff;padding:10px 14px;border:1px solid #D4AF37;border-radius:8px;z-index:9999;';
            el.textContent = message;
            document.body.appendChild(el);
            setTimeout(() => el.remove(), 2500);
        }

        function refreshStaffActivity(silent = false) {
            fetch('staff_activity.php')
                .then(r => r.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message || 'Failed');
                    const list = document.getElementById('staffActivityList');
                    if (!list) return;
                    if (!Array.isArray(data.activities) || data.activities.length === 0) {
                        list.innerHTML = '<div class="activity-item"><p>No activity logs yet.</p></div>';
                        return;
                    }
                    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
                    list.innerHTML = data.activities.map(a => `
                        <div class="activity-item">
                            <div class="activity-icon"><i class="fas fa-history"></i></div>
                            <div class="activity-details">
                                <h4>${esc(a.action)} (${esc(a.user_name || 'Unknown')})</h4>
                                <p>${esc(a.details || '')}</p>
                            </div>
                            <div class="activity-status"><span class="badge silver">${esc(a.created_at_fmt || '')}</span></div>
                        </div>
                    `).join('');
                    if (!silent) showStaffToast('Recent activity refreshed.');
                })
                .catch(() => {
                    if (!silent) showStaffToast('Could not refresh activity right now.');
                });
        }

        function clearStaffActivity() {
            fetch('clear_activity.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ scope: 'staff' })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    window.location.reload();
                }
            });
        }
        
        // Form submission handlers wired to backend
        function submitIssue(btn) {
            const memberId = (document.getElementById('qa_memberId').value || '').trim();
            const bookId = (document.getElementById('qa_bookId').value || '').trim();
            const issueDate = document.getElementById('qa_issueDate').value;
            const dueDate   = document.getElementById('qa_dueDate').value;
            const notes     = (document.getElementById('qa_notes').value || '').trim();

            if (!memberId || !bookId) {
                alert('Please select both a member ID and a book ID.');
                return;
            }

            if (btn) btn.disabled = true;

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'issue_loan',
                    member_id: memberId,
                    book_id: bookId,
                    issue_date: issueDate,
                    due_date: dueDate,
                    reason: notes
                })
            }).then(r => {
                if (!r.ok) throw new Error(`HTTP error! status: ${r.status}`);
                return r.json();
            }).then(data => {
                if (data.success) {
                    alert('Book issued successfully.\n\nMember user ID: ' + memberId + '\nBook ID: ' + bookId + '\nDue: ' + dueDate);
                    const f = document.getElementById('issueQuickForm');
                    if (f) f.reset();
                    setDefaultQuickIssueDates();
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    alert('Issue failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(err => {
                alert('Issue failed: ' + err.message);
            }).finally(() => {
                if (btn) btn.disabled = false;
            });
        }

        function setDefaultQuickIssueDates() {
            const today = new Date();
            const todayString = today.toISOString().split('T')[0];
            const due = new Date(today);
            due.setDate(due.getDate() + 2);
            const dueString = due.toISOString().split('T')[0];
            const i = document.getElementById('qa_issueDate');
            const d = document.getElementById('qa_dueDate');
            if (i) i.value = todayString;
            if (d) d.value = dueString;
        }
        
        function submitReturn(btn) {
            const bookId = document.getElementById('returnBookId').value.trim();
            const returnDate = document.getElementById('returnDate').value;
            const fineAmount = document.getElementById('fineAmount').value || '0';
            const memberEmail = document.getElementById('returnMemberEmail')?.value?.trim() || '';
            let condition = 'good';
            const radios = document.getElementsByName('condition');
            for (let r of radios) {
                if (r.checked) { condition = r.value; break; }
            }
            
            if (!memberEmail || !bookId) {
                alert('Please select both Student Email and Book ISBN.');
                return;
            }
            
            if (btn) btn.disabled = true;
            
            const payload = {
                action: 'return_loan',
                book_isbn: bookId,
                member_email: memberEmail,
                return_date: returnDate,
                condition,
                fine: fineAmount,
                waive: '0'
            };
            console.log('Submitting return_loan:', payload);
            
            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(payload)
            }).then(r => {
                console.log('Response status:', r.status);
                return r.json();
            }).then(data => {
                console.log('Response data:', data);
                if (data.success) {
                    alert(`✓ Book return processed successfully!\nBook ISBN: ${bookId}`);
                    closeModal('returnModal');
                    document.getElementById('returnForm').reset();
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    alert('Return failed: ' + (data.message || 'Unknown error') + 
                          (data.debug ? '\nDebug: ' + JSON.stringify(data.debug) : ''));
                }
            }).catch(err => {
                console.error('Fetch error:', err);
                alert('Return failed: network/server error.\n' + err.message);
            }).finally(() => {
                if (btn) btn.disabled = false;
            });
        }
        
        // Quick action buttons
        document.querySelectorAll('.action-card').forEach(card => {
            card.addEventListener('click', function() {
                this.style.transform = 'scale(0.98)';
                setTimeout(() => {
                    this.style.transform = 'scale(1)';
                }, 150);
            });
        });
        
        // Scan button functionality
        document.querySelectorAll('.btn-scan').forEach(btn => {
            btn.addEventListener('click', function() {
                const input = this.previousElementSibling;
                input.value = 'SCANNED_' + Math.floor(Math.random() * 10000);
                input.focus();
            });
        });
        
        document.addEventListener('DOMContentLoaded', function() {
            setDefaultQuickIssueDates();
        });
        
        // Refresh button
        document.querySelector('.btn-refresh').addEventListener('click', function() {
            this.classList.add('spinning');
            refreshStaffActivity();
            setTimeout(() => {
                this.classList.remove('spinning');
                window.location.reload();
            }, 500);
        });

        const sessionManager = {
            lastInteraction: Date.now(),
            idleLimitMs: 1800000,
            refreshIntervalMs: 10000,
            timeoutCheckMs: 1000,
        };

        function resetSessionTimer() {
            sessionManager.lastInteraction = Date.now();
        }

        ['click', 'keydown', 'mousemove', 'scroll', 'touchstart'].forEach(eventName => {
            window.addEventListener(eventName, resetSessionTimer, { passive: true });
        });
        document.addEventListener('visibilitychange', resetSessionTimer);

        function handleIdleLogout() {
            const now = Date.now();
            if (now - sessionManager.lastInteraction >= sessionManager.idleLimitMs) {
                window.location.href = 'logout.php?timeout=1';
            }
        }

        function handleAutoRefresh() {
            const now = Date.now();
            const hasOpenModal = !!document.querySelector('.modal[style*="display: flex"]');
            if (document.visibilityState === 'visible' && !hasOpenModal && now - sessionManager.lastInteraction < sessionManager.idleLimitMs) {
                refreshStaffActivity(true);
            }
        }

        setInterval(handleIdleLogout, sessionManager.timeoutCheckMs);
        setInterval(handleAutoRefresh, sessionManager.refreshIntervalMs);

        function openMarkLostModal() {
            const modal = document.getElementById('markLostModal');
            if (modal) {
                // Set default date to today
                const today = new Date().toISOString().split('T')[0];
                document.getElementById('staffLostDate').value = today;
                modal.style.display = 'flex';
                document.body.style.overflow = 'hidden';
            }
        }
        
        function submitStaffLost(event) {
            const memberEmail = document.getElementById('staffLostMemberEmail')?.value?.trim() || '';
            const bookSelect = document.getElementById('staffLostBookId');
            const bookId = bookSelect.value;
            const selectedOption = bookSelect.options[bookSelect.selectedIndex];
            const bookIsbn = selectedOption.getAttribute('data-isbn');
            const reportedDate = document.getElementById('staffLostDate').value;
            const cost = parseFloat(document.getElementById('staffReplacementCost').value) || 0;
            const details = document.getElementById('staffLostDetails').value.trim();
            
            if (!bookId || !bookIsbn) {
                alert('Please select a book.');
                return;
            }
            if (!reportedDate) {
                alert('Please select the date reported lost.');
                return;
            }
            if (cost < 0) {
                alert('Replacement cost cannot be negative.');
                return;
            }
            
            const btn = event?.currentTarget || document.querySelector('#markLostModal .btn-submit.danger');
            if (btn) btn.disabled = true;
            
            const payload = {
                action: 'mark_lost',
                book_isbn: bookIsbn,
                reported_date: reportedDate,
                replacement_cost: cost,
                loss_details: details,
                staff_authority: '1'
            };
            if (memberEmail) {
                payload.member_email = memberEmail;
            }

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(payload)
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    const countEl = document.getElementById('lostTodayCountValue');
                    if (countEl) {
                        const current = parseInt(countEl.textContent || '0', 10);
                        countEl.textContent = Number.isNaN(current) ? 1 : current + 1;
                    }
                    const actionCountEl = document.getElementById('lostTodayActionCount');
                    if (actionCountEl) {
                        const currentAction = parseInt(actionCountEl.textContent || '0', 10);
                        actionCountEl.textContent = Number.isNaN(currentAction) ? '1 today' : `${currentAction + 1} today`;
                    }
                    alert('Book marked as lost successfully.');
                    closeModal('markLostModal');
                    document.getElementById('markLostForm').reset();
                } else {
                    alert('Failed to mark book as lost: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => {
                alert('Failed to mark book as lost: network/server error.');
            }).finally(() => {
                if (btn) btn.disabled = false;
            });
        }
    </script>
    
    <!-- Mark Lost Book Modal -->
    <div class="modal" id="markLostModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exclamation-triangle"></i> Mark Book as Lost</h3>
                <button class="modal-close" onclick="closeModal('markLostModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="markLostForm">
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Member Email (Optional)</label>
                        <select id="staffLostMemberEmail">
                            <option value="">-- Select member email (optional) --</option>
                            <?php 
                            try {
                                $allMembersLost = $pdo->query("SELECT email FROM users WHERE role IN ('student', 'staff', 'admin') AND email IS NOT NULL AND email <> '' ORDER BY email ASC")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($allMembersLost as $m): 
                            ?>
                                <option value="<?php echo htmlspecialchars($m['email']); ?>"><?php echo htmlspecialchars($m['email']); ?></option>
                            <?php 
                                endforeach;
                            } catch (Throwable $e) {} 
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-barcode"></i> Book ID/ISBN (Required)</label>
                        <select id="staffLostBookId" required>
                            <option value="">Select book ISBN</option>
                            <?php 
                            try {
                                $allBooksLost = $pdo->query("SELECT id, isbn, title, available_copies FROM books WHERE available_copies > 0 ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($allBooksLost as $b): 
                            ?>
                                <option value="<?php echo htmlspecialchars($b['id']); ?>" data-isbn="<?php echo htmlspecialchars($b['isbn']); ?>" data-title="<?php echo htmlspecialchars($b['title']); ?>"><?php echo htmlspecialchars($b['title'] . ' (ISBN: ' . $b['isbn'] . ', Available: ' . $b['available_copies'] . ')'); ?></option>
                            <?php 
                                endforeach;
                            } catch (Throwable $e) {} 
                            ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-calendar-times"></i> Date Reported Lost</label>
                            <input type="date" id="staffLostDate" required>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-coins"></i> Replacement Cost (KES)</label>
                            <input type="number" id="staffReplacementCost" placeholder="0.00" step="0.01" min="0" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-file-alt"></i> Loss Details</label>
                        <textarea id="staffLostDetails" rows="2" placeholder="Describe how/where the book was lost..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('markLostModal')">Cancel</button>
                <button class="btn-submit danger" onclick="submitStaffLost(event)"><i class="fas fa-exclamation-triangle"></i> Mark as Lost</button>
            </div>
        </div>
    </div>
</body>
</html>