<?php
require_once __DIR__ . '/session_guard.php';
require_session(['admin', 'super_admin']);

require __DIR__ . '/config.php';

$adminName  = $_SESSION['user_name']  ?? 'Administrator';
$adminEmail = $_SESSION['user_email'] ?? 'admin@library.com';

// Counts for dynamic badges
try {
    $pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'pending'")->fetchColumn();
} catch (Throwable $e) {
    $pendingCount = 0;
}

// Daily/MTD counts (used by Command Overview cards)
try {
    $issuedTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE issue_date = CURDATE()")->fetchColumn();
    $returnedTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'returned' AND return_date = CURDATE()")->fetchColumn();
    $lostReportedTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM lost_books WHERE status = 'reported' AND reported_date >= CURDATE() AND reported_date < CURDATE() + INTERVAL 1 DAY")->fetchColumn();
    $finesCollectedMTD = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'confirmed' AND paid_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();

    // Financial snapshot metrics
    $paymentsTodayAmount = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'confirmed' AND paid_at >= CURDATE()")->fetchColumn();
    $paymentsTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'confirmed' AND paid_at >= CURDATE()")->fetchColumn();
    $paymentsMTDAmount = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'confirmed' AND paid_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();

    $unpaidFinesAmount = (float) $pdo->query("
        SELECT COALESCE(SUM(amount),0)
        FROM fines
        WHERE status IN ('unpaid','partially_paid')
    ")->fetchColumn();
    $paidFinesAmount = (float) $pdo->query("
        SELECT COALESCE(SUM(amount),0)
        FROM fines
        WHERE status IN ('paid','waived')
    ")->fetchColumn();

    $unpaidFinesCount = (int) $pdo->query("SELECT COUNT(*) FROM fines WHERE status IN ('unpaid','partially_paid')")->fetchColumn();
    $paidFinesCount = (int) $pdo->query("SELECT COUNT(*) FROM fines WHERE status IN ('paid','waived')")->fetchColumn();

    // Overdue books fines (associated with overdue loans)
    $overdueBooksFinesAmount = (float) $pdo->query("
        SELECT COALESCE(SUM(l.fine_amount), 0)
        FROM loans l
        WHERE l.status = 'overdue'
    ")->fetchColumn();

    $pendingFinesAmount = $unpaidFinesAmount;
    $totalFinesForPercent = max(0.0001, $unpaidFinesAmount + $paidFinesAmount);
    $finesClearedPercent = ($paidFinesAmount / $totalFinesForPercent) * 100.0;

    // Sidebar / "server health" style metrics (computed from DB)
    $activeUsersCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
    $overdueTotalCount = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'overdue'")->fetchColumn();
} catch (Throwable $e) {
    $issuedTodayCount = 0;
    $returnedTodayCount = 0;
    $lostReportedTodayCount = 0;
    $finesCollectedMTD = 0.0;

    $paymentsTodayAmount = 0.0;
    $paymentsTodayCount = 0;
    $paymentsMTDAmount = 0.0;
    $unpaidFinesAmount = 0.0;
    $paidFinesAmount = 0.0;
    $unpaidFinesCount = 0;
    $paidFinesCount = 0;
    $pendingFinesAmount = 0.0;
    $finesClearedPercent = 0.0;
    $activeUsersCount = 0;
    $overdueTotalCount = 0;
    $overdueBooksFinesAmount = 0.0;
}

// Get all staff members for display
try {
    $staffStmt = $pdo->query("SELECT name, email, role FROM users WHERE role IN ('staff', 'admin', 'super_admin') AND id != {$_SESSION['user_id']} ORDER BY role DESC, name");
    $staffMembers = $staffStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $staffMembers = [];
}

// Recent activity from activity_log (drives dynamic staff activity feed)
try {
    $adminSeenAt = (string) ($_SESSION['admin_activity_seen_at'] ?? '1970-01-01 00:00:00');
    $activityStmt = $pdo->prepare("
        SELECT a.action, a.details, a.created_at, u.name AS user_name, u.email AS user_email
        FROM activity_log a
        LEFT JOIN users u ON a.user_id = u.id
        WHERE a.created_at > ? AND a.created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
        ORDER BY a.created_at DESC
        LIMIT 10
    ");
    $activityStmt->execute([$adminSeenAt]);
    $recentActivities = $activityStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recentActivities = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Command Center · Aureum Library</title>
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- external admin CSS (gold/black/silver theme, orderly layout) -->
    <link rel="stylesheet" href="style1.css">
    <style>
        /* quick fix to inherit staff IDs from staff dashboard */
        .staff-id i, .staff-contact i { margin-right: 0.3rem; color: var(--gold); }
        .staff-details hr { border-color: #333; margin: 0.8rem 0; }
        .badge.silver { background: rgba(192,192,192,0.15); color: #C0C0C0; }
        .staff-info .staff-details h4 { margin-top: 0.8rem; }
        .notification-count { background: var(--gold); color: #000; }
        /* book cover adjustments */
        .book-cover img { width: 100%; height: 100%; object-fit: cover; }
        .fine-indicator { font-size: 0.7rem; color: #ffaa33; }
        .btn-waive { background: transparent; border: 1px solid #555; color: #ffaa33; }
    </style>
</head>
<body data-auto-refresh-seconds="15">
    <div class="dashboard-container">
        <!-- ===== SIDEBAR · ADMIN ELEVATED ===== 
             Gold / Black / Silver – Full authority, now including staff info from staff dashboard -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <i class="fas fa-crown"></i>
                    <h1>Granvine<span>Aureum</span></h1>
                    <p>Admin Suite</p>
                </div>
                <div class="admin-badge">
                    <i class="fas fa-shield-alt"></i> 
                    <span>Administrator access</span>
                </div>
                <div class="staff-info">
                    <div class="staff-details">
                        <!-- ADMIN (primary) -->
                        <h3><i class="fas fa-user-tie"></i> <?php echo htmlspecialchars($adminName); ?></h3>
                        <p><?php echo htmlspecialchars(ucfirst($_SESSION['user_role'] ?? 'admin')); ?></p>
                        <p class="staff-id"><i class="fas fa-id-card"></i> ID: ADM-202601</p>
                        <p class="staff-contact"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($adminEmail); ?></p>
                        <?php if (!empty($staffMembers)): ?>
                        <hr>
                        <h4><i class="fas fa-users"></i> Staff Members</h4>
                        <?php foreach ($staffMembers as $staff): ?>
                        <div class="staff-member">
                            <h5><i class="fas fa-user"></i> <?php echo htmlspecialchars($staff['name']); ?></h5>
                            <p><?php echo htmlspecialchars(ucfirst($staff['role'])); ?></p>
                            <p class="staff-contact"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($staff['email']); ?></p>
                            <?php if (next($staffMembers)): ?><hr><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <nav class="sidebar-nav">
                <ul>
                    <li class="active"><a href="#"><i class="fas fa-chart-pie"></i> <span>Admin Dashboard</span></a></li>
                    <li><a href="#"><i class="fas fa-book"></i> <span>Master Inventory</span></a></li>
                    <li><a href="#"><i class="fas fa-users-cog"></i> <span>Staff Management</span></a></li>
                    <li><a href="#"><i class="fas fa-exchange-alt"></i> <span>Global Transactions</span></a></li>
                    <li><a href="#pending-reservations"><i class="fas fa-clock"></i> <span>Pending Requests</span><span class="badge"><?php echo (int) $pendingCount; ?></span></a></li>
                    <li><a href="#"><i class="fas fa-flag"></i> <span>Audit & Reports</span></a></li>
                    <li><a href="#"><i class="fas fa-cog"></i> <span>System Config</span></a></li>
                    <li><a href="backend/manage_replacement_costs.php"><i class="fas fa-dollar-sign"></i> <span>Replacement Costs</span></a></li>
                    <li><a href="backend/report.php?section=fines"><i class="fas fa-receipt"></i> <span>Fines & Payments</span></a></li>
                    <li><a href="#"><i class="fas fa-bell"></i> <span>Global Alerts</span><span class="notification-count">12</span></a></li>
                </ul>
            </nav>

            <div class="system-stats">
                <h3><i class="fas fa-monitor-heart-rate"></i> Server Health</h3>
                <div class="stat-item">
                    <span>Active sessions</span>
                    <span class="stat-value"><?php echo (int) $activeUsersCount; ?></span>
                </div>
                <div class="stat-item">
                    <span>Books issued today</span>
                    <span class="stat-value"><?php echo (int) $issuedTodayCount; ?></span>
                </div>
                <div class="stat-item">
                    <span>Overdue total</span>
                    <span class="stat-value"><?php echo (int) $overdueTotalCount; ?></span>
                </div>
                <div class="stat-item">
                    <span>System core</span>
                    <span class="stat-value online">Online</span>
                </div>
                <div class="stat-item">
                    <span>Backup status</span>
                    <span class="stat-value" style="color: var(--gold);">Operational</span>
                </div>
            </div>

            <div class="sidebar-footer">
                <button class="logout-btn" onclick="window.location.href='logout.php'">
                    <i class="fas fa-sign-out-alt"></i> Secure Logout
                </button>
            </div>
        </aside>

        <!-- ===== MAIN CONTENT ===== -->
        <main class="main-content">
            <!-- TOP HEADER · ADMIN WELCOME with staff dashboard tone -->
            <header class="top-header">
                <div class="welcome-section">
                    <h2>👑 <span class="highlight">Administrator</span> <?php echo htmlspecialchars($adminName); ?></h2>
                    <p><i class="fas fa-calendar-alt" style="color: var(--gold);"></i> <span id="currentDate">Tuesday, February 11, 2026</span> • <span id="currentTime">14:22 PM</span></p>
                    <p style="color: var(--silver); margin-top: 0.2rem;"><i class="fas fa-chevron-circle-down"></i> Full system authority · Staff data integrated</p>
                </div>
                <div class="header-controls">
                    <div class="search-container admin-search">
                        <i class="fas fa-search"></i>
                        <input id="adminSearchInput" type="text" placeholder="🔍 Global search: members, books, staff, transactions...">
                        <button type="button" class="btn-search" onclick="handleAdminSearch()">Search</button>
                        <span class="search-shortcut">Ctrl+K</span>
                    </div>
                    <div class="header-actions">
                        <button class="btn-refresh" onclick="refreshAdminDashboard()">
                            <i class="fas fa-sync-alt"></i> Sync
                        </button>
                        <button class="btn-help" onclick="openAdminHelp()">
                            <i class="fas fa-question-circle"></i> Admin Guide
                        </button>
                    </div>
                </div>
            </header>

            <div id="adminSearchResults" style="margin: 1rem 1.5rem; padding: 1rem; background: rgba(255,255,255,0.04); border: 1px solid rgba(212,175,55,0.25); border-radius: 10px; display: none;"></div>

            <!-- ===== ADMIN QUICK STATS · merging staff dashboard numbers ===== -->
            <section class="quick-stats-section" id="command-overview">
                <div class="section-title-wrapper">
                    <h2 class="section-title"><i class="fas fa-crown" style="color: var(--gold);"></i> Command Overview</h2>
                    <span class="title-badge">live</span>
                </div>
                <div class="stats-grid">
                    <!-- command overview cards use live database metrics -->
                    <div class="stat-card" onclick="navigateTo('issued-today')">
                        <div class="stat-icon" style="background: rgba(212,175,55,0.12);">
                            <i class="fas fa-book-open" style="color: #D4AF37;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo (int) $issuedTodayCount; ?></h3>
                            <p>Issued Today</p>
                        </div>
                        <div class="stat-trend neutral"><i class="fas fa-minus"></i> Today</div>
                    </div>
                    <div class="stat-card" onclick="navigateTo('returned')">
                        <div class="stat-icon" style="background: rgba(192,192,192,0.12);">
                            <i class="fas fa-book" style="color: #C0C0C0;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo (int) $returnedTodayCount; ?></h3>
                            <p>Returned Today</p>
                        </div>
                        <div class="stat-trend neutral"><i class="fas fa-minus"></i> Today</div>
                    </div>
                    <div class="stat-card" onclick="navigateTo('lost')">
                        <div class="stat-icon" style="background: rgba(255,107,107,0.12);">
                            <i class="fas fa-exclamation-triangle" style="color: #ff6b6b;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo (int) $lostReportedTodayCount; ?></h3>
                            <p>Lost Reported</p>
                        </div>
                        <div class="stat-trend down"><i class="fas fa-arrow-down"></i> Today</div>
                    </div>
                    <div class="stat-card" onclick="navigateTo('pending')">
                        <div class="stat-icon" style="background: rgba(212,175,55,0.12);">
                            <i class="fas fa-clock" style="color: #D4AF37;"></i>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo (int) $pendingCount; ?></h3>
                            <p>Pending Requests</p>
                        </div>
                        <div class="stat-trend neutral"><i class="fas fa-minus"></i> Pending</div>
                    </div>
                
                    <div class="stat-card" onclick="navigateTo('fines')">
                        <div class="stat-icon" style="background: rgba(212,175,55,0.12);">
                            <i class="fas fa-coins" style="color: #D4AF37;"></i>
                        </div>
                        <div class="stat-details">
                            <h3>Ksh <?php echo htmlspecialchars(number_format((float) $finesCollectedMTD, 0)); ?></h3>
                            <p>Fines Collected</p>
                        </div>
                        <div class="stat-trend neutral"><i class="fas fa-minus"></i> MTD</div>
                    </div>
                
                    <div class="stat-card" onclick="navigateTo('payments')">
                        <div class="stat-icon" style="background: rgba(76,175,80,0.12);">
                            <i class="fas fa-money-bill-wave" style="color: #4CAF50;"></i>
                        </div>
                        <div class="stat-details">
                            <h3>Ksh <?php echo htmlspecialchars(number_format((float) $paymentsTodayAmount, 0)); ?></h3>
                            <p>Payments Today</p>
                        </div>
                        <div class="stat-trend neutral"><i class="fas fa-minus"></i> <?php echo (int) $paymentsTodayCount; ?> txns</div>
                    </div>
                </div>
            </section>

            <!-- ===== ADMIN SUPER ACTIONS · same but with staff dashboard naming ===== -->
            <section class="quick-actions-section">
                <div class="section-header">
                    <h2 class="section-title"><i class="fas fa-bolt" style="color: var(--gold);"></i> Administrator Super Actions</h2>
                    <button class="btn-view-all" onclick="window.location.href='#all-admin-actions'">
                        <i class="fas fa-grid-2"></i> All Admin Tools
                    </button>
                </div>
                <div class="actions-grid">
                    <div class="action-card" onclick="window.location.href='backend/report.php'">
                        <div class="action-icon" style="background: linear-gradient(145deg, rgba(212,175,55,0.2), rgba(212,175,55,0.1));">
                            <i class="fas fa-chart-pie" style="color: #D4AF37;"></i>
                        </div>
                        <div class="action-details">
                            <h3>View Reports</h3>
                            <p>System-wide analytics</p>
                        </div>
                        <div class="action-badge gold">ANALYTICS</div>
                    </div>
                    <div class="action-card" onclick="window.location.href='admin_database.php'">
                        <div class="action-icon" style="background: linear-gradient(145deg, rgba(76,175,80,0.2), rgba(76,175,80,0.1));">
                            <i class="fas fa-database" style="color: #4CAF50;"></i>
                        </div>
                        <div class="action-details">
                            <h3>Database Manager</h3>
                            <p>Inspect all tables and database contents</p>
                        </div>
                        <div class="action-badge gold">DATABASE</div>
                    </div>
                    <div class="action-card" onclick="openModal('manageMembersModal')">
                        <div class="action-icon" style="background: linear-gradient(145deg, rgba(192,192,192,0.2), rgba(192,192,192,0.1));">
                            <i class="fas fa-users-cog" style="color: #C0C0C0;"></i>
                        </div>
                        <div class="action-details">
                            <h3>Manage Members</h3>
                            <p>Add / suspend / remove</p>
                        </div>
                        <div class="action-badge silver">ADMIN</div>
                    </div>
                    <div class="action-card" onclick="openModal('announcementModal')">
                        <div class="action-icon" style="background: linear-gradient(145deg, rgba(212,175,55,0.2), rgba(212,175,55,0.1));">
                            <i class="fas fa-bullhorn" style="color: #D4AF37;"></i>
                        </div>
                        <div class="action-details">
                            <h3>Broadcast</h3>
                            <p>System announcement</p>
                        </div>
                        <div class="action-badge gold">ALL USERS</div>
                    </div>
                    <!-- (Removed fine/emergency quick actions to keep admin actions consistent) -->
                </div>
            </section>

            <!-- ===== DUAL COMMAND CENTER · with staff dashboard activity + overdue (using staff names/IDs) ===== -->
            <section class="content-section">
                <!-- LEFT: Staff activity (merged from staff dashboard) -->
                <div class="recent-activity admin-activity">
                    <div class="section-header">
                        <h2 class="section-title"><i class="fas fa-shield" style="color: var(--silver);"></i> Staff Activity Log</h2>
                        <button class="btn-view-all" onclick="clearAdminActivity()">
                            Refresh Activity <i class="fas fa-sync-alt"></i>
                        </button>
                    </div>
                    <div class="activity-list">
                        <?php if (!empty($recentActivities)): ?>
                            <?php foreach (array_slice($recentActivities, 0, 5) as $act): ?>
                                <?php
                                $action = (string) ($act['action'] ?? '');
                                $details = (string) ($act['details'] ?? '');
                                $userName = (string) ($act['user_name'] ?? 'System');

                                $badge = 'silver';
                                $actionLower = strtolower($action);
                                if (str_contains($actionLower, 'paid') || str_contains($actionLower, 'approve') || str_contains($actionLower, 'approved')) {
                                    $badge = 'gold';
                                } elseif (str_contains($actionLower, 'return')) {
                                    $badge = 'silver';
                                }
                                ?>
                                <div class="activity-item" onclick="viewStaffDetails('<?php echo htmlspecialchars($userName); ?>')">
                                    <div class="activity-icon <?php echo htmlspecialchars($badge); ?>"><i class="fas fa-history"></i></div>
                                    <div class="activity-details">
                                        <h4><?php echo htmlspecialchars($userName); ?></h4>
                                        <p><?php echo htmlspecialchars($action); ?> · <?php echo htmlspecialchars($details); ?></p>
                                    </div>
                                    <span class="badge <?php echo htmlspecialchars($badge); ?>"><?php echo htmlspecialchars(ucfirst($badge)); ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="activity-item">
                                <div class="activity-icon silver"><i class="fas fa-info-circle"></i></div>
                                <div class="activity-details">
                                    <h4>System</h4>
                                    <p>No recent activity yet.</p>
                                </div>
                                <span class="badge silver">Info</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- RIGHT: Pending reservations -->
                <div class="overdue-books admin-overdue" style="background: transparent;">
                    <div class="section-header">
                        <h2 class="section-title"><i class="fas fa-clock" style="color: var(--gold);"></i> Pending Requests</h2>
                        <button class="btn-view-all" onclick="window.location.href='#pending-reservations'">
                            Review <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                    <div class="overdue-list" id="pending-reservations">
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
                                    b.isbn AS book_isbn
                                FROM reservations r
                                JOIN users u ON u.id = r.user_id
                                JOIN books b ON b.id = r.book_id
                                WHERE r.status = 'pending'
                                ORDER BY r.created_at ASC
                                LIMIT 4
                            ");
                            $pendingStmt->execute();
                            $pendingRows = $pendingStmt->fetchAll(PDO::FETCH_ASSOC);
                        } catch (Throwable $e) {
                            $pendingRows = [];
                        }

                        if (empty($pendingRows)) {
                            echo '<div class="overdue-item" style="padding: 1rem;">
                                <div class="overdue-details">
                                    <h4>No pending requests</h4>
                                    <p style="color: var(--silver); margin-top:0.35rem;">All good right now.</p>
                                </div>
                            </div>';
                        } else {
                            foreach ($pendingRows as $r) {
                                echo '<div class="overdue-item">
                                    <div class="overdue-details">
                                        <h4>' . htmlspecialchars($r['book_title']) . '</h4>
                                        <p class="member">Student: ' . htmlspecialchars($r['student_name']) . ' · ' . htmlspecialchars($r['student_email']) . '</p>
                                        <p class="due-date"><i class="fas fa-calendar-alt"></i> Requested: ' . date('M d, Y H:i', strtotime($r['created_at'])) . '</p>
                                    </div>
                                    <div class="overdue-actions">
                                        <button class="btn-renew" onclick="event.stopPropagation(); approveReservationRequest(' . (int)$r['reservation_id'] . ')">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    </div>
                                </div>';
                            }
                        }
                        ?>
                    </div>
                </div>
            </section>

            <!-- ===== ADMIN INVENTORY & FINANCIAL PANELS (keep existing but align numbers) ===== -->
            <div class="dashboard-grid">
                <!-- top circulating (can include staff book examples) -->
                <div class="card full-width" onclick="navigateTo('full-inventory')">
                    <div class="card-header">
                        <h3><i class="fas fa-trophy" style="color: var(--gold);"></i> Top Circulating · Admin View</h3>
                    </div>
                    <div class="card-content">
                        <div class="books-list admin-books">
                            <?php
                            $topBooks = [];
                            try {
                                $topStmt = $pdo->prepare("
                                    SELECT
                                        b.id,
                                        b.title,
                                        b.author,
                                        b.isbn,
                                        b.cover_url,
                                        b.available_copies,
                                        b.total_copies,
                                        COUNT(i.id) AS issues_count
                                    FROM issues i
                                    JOIN books b ON b.id = i.book_id
                                    WHERE b.status = 'active'
                                    GROUP BY b.id, b.title, b.author, b.isbn, b.cover_url, b.available_copies, b.total_copies
                                    ORDER BY issues_count DESC
                                    LIMIT 3
                                ");
                                $topStmt->execute();
                                $topBooks = $topStmt->fetchAll(PDO::FETCH_ASSOC);
                            } catch (Throwable $e) {
                                $topBooks = [];
                            }

                            if (empty($topBooks)) {
                                echo '<div style="padding:1rem; color: var(--silver);">No circulation data yet.</div>';
                            } else {
                                foreach ($topBooks as $b) {
                                    $coverUrl = $b['cover_url'] ?: 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?w=100&auto=format';
                                    $title = (string) $b['title'];
                                    $author = (string) $b['author'];
                                    $available = (int) ($b['available_copies'] ?? 0);
                                    $total = (int) ($b['total_copies'] ?? 0);
                                    $issuesCount = (int) ($b['issues_count'] ?? 0);

                                    $statusClass = $available > 0 ? 'good' : 'warning';
                                    $statusText = $available > 0
                                        ? ($available . ' copies available')
                                        : ($total . '/' . max(0, $total) . ' out');
                                    echo '<div class="book-item" onclick="event.stopPropagation(); openBookDetails(' . json_encode($title) . ')">';
                                    echo '<div class="book-cover"><img src="' . htmlspecialchars($coverUrl) . '" alt="' . htmlspecialchars($title) . '"></div>';
                                    echo '<div class="book-info">';
                                    echo '<h4>' . htmlspecialchars($title) . '</h4>';
                                    echo '<p class="author">' . htmlspecialchars($author) . '</p>';
                                    echo '<span class="status ' . $statusClass . '">' . htmlspecialchars($statusText) . '</span>';
                                    echo '</div>';
                                    echo '<span class="circulation-count">' . htmlspecialchars((string) $issuesCount) . ' issues</span>';
                                    echo '</div>';
                                }
                            }
                            ?>
                        </div>
                    </div>
                </div>
                <!-- financial snapshot (keep admin version) -->
                <div class="card" id="financial-snapshot" onclick="navigateTo('fines')">
                    <div class="card-header">
                        <h3><i class="fas fa-chart-line" style="color: var(--silver);"></i> Financial Snapshot</h3>
                    </div>
                    <div class="card-content">
                        <div class="financial-preview">
                            <div class="revenue-circle">
                                <i class="fas fa-coins" style="font-size: 2.8rem; color: var(--gold);"></i>
                            </div>
                            <div class="revenue-details">
                                    <h4 style="color: white; font-size: 2rem;">Ksh <?php echo htmlspecialchars(number_format((float) $paymentsMTDAmount, 0)); ?></h4>
                                    <p style="color: var(--silver);">Payments (MTD)</p>
                                    <p style="color: #4CAF50; font-size: 0.9rem;">
                                        <i class="fas fa-check-circle"></i> Cleared: <?php echo htmlspecialchars(number_format((float) $finesClearedPercent, 1)); ?>%
                                    </p>
                                    <p style="color: var(--silver); font-size:0.85rem; margin-top:0.25rem;">
                                        Today: Ksh <?php echo htmlspecialchars(number_format((float) $paymentsTodayAmount, 0)); ?>
                                    </p>
                            </div>
                        </div>
                        <div class="stats-summary">
                                <div class="stat-item"><i class="fas fa-receipt"></i><div><h4>Ksh <?php echo htmlspecialchars(number_format((float) $unpaidFinesAmount, 0)); ?></h4><p>Unpaid fines</p></div></div>
                                <div class="stat-item"><i class="fas fa-check-circle"></i><div><h4>Ksh <?php echo htmlspecialchars(number_format((float) $paidFinesAmount, 0)); ?></h4><p>Cleared</p></div></div>
                                <div class="stat-item"><i class="fas fa-clock"></i><div><h4>Ksh <?php echo htmlspecialchars(number_format((float) $pendingFinesAmount, 0)); ?></h4><p>Pending to clear</p></div></div>
                                <div class="stat-item"><i class="fas fa-hourglass-end" style="color: #ff6b6b;"></i><div><h4>Ksh <?php echo htmlspecialchars(number_format((float) $overdueBooksFinesAmount, 0)); ?></h4><p>Overdue fines</p></div></div>
                        </div>
                    </div>
                </div>
                <!-- system alerts (from admin) -->
                <div class="card" onclick="openModal('announcementModal')">
                    <div class="card-header">
                        <h3><i class="fas fa-bullhorn" style="color: var(--gold);"></i> System Alerts</h3>
                    </div>
                    <div class="card-content">
                        <div class="announcements">
                            <?php
                            $alerts = [];
                            try {
                                $annStmt = $pdo->prepare("
                                    SELECT id, title, body, priority, created_at, 'announcement' AS type
                                    FROM announcements
                                    ORDER BY created_at DESC
                                    LIMIT 3
                                ");
                                $annStmt->execute();
                                foreach ($annStmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
                                    $alerts[] = [
                                        'type' => 'announcement',
                                        'title' => (string) ($a['title'] ?? ''),
                                        'body' => (string) ($a['body'] ?? ''),
                                        'priority' => (string) ($a['priority'] ?? 'normal'),
                                        'created_at' => (string) ($a['created_at'] ?? ''),
                                    ];
                                }

                                $actStmt = $pdo->prepare("
                                    SELECT action, details, created_at
                                    FROM activity_log
                                    ORDER BY created_at DESC
                                    LIMIT 5
                                ");
                                $actStmt->execute();
                                foreach ($actStmt->fetchAll(PDO::FETCH_ASSOC) as $ac) {
                                    $action = (string) ($ac['action'] ?? '');
                                    // Only keep actions that match "admin notifications" expectations.
                                    $actionLower = strtolower($action);
                                    if (
                                        str_contains($actionLower, 'announcement') ||
                                        str_contains($actionLower, 'issue_loan') ||
                                        str_contains($actionLower, 'return_loan') ||
                                        str_contains($actionLower, 'mark_lost') ||
                                        str_contains($actionLower, 'book_issued') ||
                                        str_contains($actionLower, 'book_return_processed') ||
                                        str_contains($actionLower, 'book_marked_lost') ||
                                        str_contains($actionLower, 'lost_report_received') ||
                                        str_contains($actionLower, 'reservation_approved')
                                    ) {
                                        $alerts[] = [
                                            'type' => 'activity',
                                            'title' => 'Activity: ' . $action,
                                            'body' => (string) ($ac['details'] ?? ''),
                                            'priority' => 'normal',
                                            'created_at' => (string) ($ac['created_at'] ?? ''),
                                        ];
                                    }
                                }
                            } catch (Throwable $e) {
                                $alerts = [];
                            }

                            usort($alerts, function ($x, $y) {
                                return strtotime($y['created_at'] ?? '') <=> strtotime($x['created_at'] ?? '');
                            });

                            if (empty($alerts)) {
                                echo '<div style="padding:1rem;"><p style="color: var(--silver); margin:0;">No alerts right now.</p></div>';
                            } else {
                                $alertsToShow = array_slice($alerts, 0, 3);
                                foreach ($alertsToShow as $idx => $al) {
                                    $priority = (string) ($al['priority'] ?? 'normal');
                                    $iconClass = 'info';
                                    $icon = 'fa-info-circle';
                                    if ($priority === 'critical' || $priority === 'high') { $iconClass = 'urgent'; $icon = 'fa-exclamation-circle'; }
                                    $title = (string) ($al['title'] ?? '');
                                    $body = (string) ($al['body'] ?? '');
                                    $bodyShort = substr(trim($body), 0, 90);
                                    $posted = $al['created_at'] ? date('M d, Y H:i', strtotime($al['created_at'])) : '';

                                    echo '<div class="announcement" onclick="event.stopPropagation(); viewAlert(' . (int) $idx . ')">';
                                    echo '<div class="announcement-icon ' . htmlspecialchars($iconClass) . '"><i class="fas ' . htmlspecialchars($icon) . '"></i></div>';
                                    echo '<div class="announcement-content">';
                                    echo '<h5>' . htmlspecialchars($title) . '</h5>';
                                    echo '<p>' . htmlspecialchars($bodyShort) . '</p>';
                                    echo '<span class="announcement-date">' . htmlspecialchars($posted) . '</span>';
                                    echo '</div></div>';
                                }
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ===== FOOTER (updated with staff dashboard library name) ===== -->
            <footer class="dashboard-footer">
                <div class="footer-content">
                    <div class="footer-left">
                        <p><i class="fas fa-shield-alt" style="color: var(--gold);"></i> Granvine Aureum Library · Administrator Console</p>
                        <p>© 2026 Digital Library · All rights reserved · <span style="color: var(--gold);">v4.2.1</span></p>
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

    <!-- ========== MODALS (from admin, but enhanced with staff dashboard fields) ========== -->
    <!-- Issue Modal (admin override) -->
    <div class="modal" id="issueModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-crown" style="color: var(--gold);"></i> Issue Book · Admin Override</h3>
                <button class="modal-close" onclick="closeModal('issueModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="issueFormAdmin">
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Member Email</label>
                        <select id="adminMemberId">
                            <option value="">Select member email</option>
                            <?php 
                            try {
                                $allMembers = $pdo->query("SELECT email FROM users WHERE role IN ('student', 'staff', 'admin') ORDER BY email ASC")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($allMembers as $m): 
                            ?>
                                <option value="<?php echo htmlspecialchars($m['email']); ?>"><?php echo htmlspecialchars($m['email']); ?></option>
                            <?php 
                                endforeach;
                            } catch (Throwable $e) {} 
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-barcode"></i> Book ID / ISBN</label>
                        <select id="adminBookId">
                            <option value="">Select book ISBN</option>
                            <?php 
                            try {
                                $allBooks = $pdo->query("SELECT isbn, title FROM books ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($allBooks as $b): 
                            ?>
                                <option value="<?php echo htmlspecialchars($b['isbn']); ?>"><?php echo htmlspecialchars($b['title'] . ' (' . $b['isbn'] . ')'); ?></option>
                            <?php 
                                endforeach;
                            } catch (Throwable $e) {} 
                            ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-calendar"></i> Issue Date</label>
                            <input type="date" id="adminIssueDate">
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-calendar-check"></i> Due Date</label>
                            <input type="date" id="adminDueDate">
                        </div>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-tag"></i> Override reason</label>
                        <select id="overrideReason">
                            <option>Standard issue</option>
                            <option>Staff exception</option>
                            <option>Emergency loan</option>
                            <option>System recovery</option>
                        </select>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('issueModal')">Cancel</button>
                <button class="btn-submit gold" onclick="submitAdminIssue()"><i class="fas fa-check-circle"></i> Issue (Override)</button>
            </div>
        </div>
    </div>

    <!-- Return Modal (admin) with staff condition options -->
    <div class="modal" id="returnModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exchange-alt"></i> Process Return · Admin</h3>
                <button class="modal-close" onclick="closeModal('returnModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form>
                    <div class="form-group">
                        <label><i class="fas fa-barcode"></i> Book ID/ISBN</label>
                        <select id="adminReturnBookId">
                            <option value="">Select book ISBN</option>
                            <?php 
                            try {
                                $allBooksReturn = $pdo->query("SELECT isbn, title FROM books ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($allBooksReturn as $b): 
                            ?>
                                <option value="<?php echo htmlspecialchars($b['isbn']); ?>"><?php echo htmlspecialchars($b['title'] . ' (' . $b['isbn'] . ')'); ?></option>
                            <?php 
                                endforeach;
                            } catch (Throwable $e) {} 
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-calendar"></i> Return Date</label>
                        <input type="date" id="returnDate">
                    </div>
                    <div class="form-group">
                        <label>Condition (admin inspection)</label>
                        <div class="condition-options">
                            <label class="condition-option"><input type="radio" name="adminCondition" value="good" checked><span class="condition-label good"><i class="fas fa-check-circle"></i> Good</span></label>
                            <label class="condition-option"><input type="radio" name="adminCondition" value="damaged"><span class="condition-label damaged"><i class="fas fa-exclamation-triangle"></i> Damaged</span></label>
                            <label class="condition-option"><input type="radio" name="adminCondition" value="lost"><span class="condition-label lost"><i class="fas fa-times-circle"></i> Lost</span></label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-dollar-sign"></i> Fine amount (if any)</label>
                        <input type="number" id="adminFine" placeholder="0.00" step="0.01">
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-flag"></i> Waive fine</label>
                        <input type="checkbox" id="waiveFineCheck"> <span style="color: var(--silver);"> Apply waiver</span>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('returnModal')">Cancel</button>
                <button class="btn-submit silver" onclick="submitAdminReturn()"><i class="fas fa-check-circle"></i> Process Return</button>
            </div>
        </div>
    </div>

    <!-- Lost/Damaged Modal (with staff fields) -->
    <div class="modal" id="lostModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exclamation-triangle"></i> Mark Lost/Damaged</h3>
                <button class="modal-close" onclick="closeModal('lostModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form>
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Member Email (Optional)</label>
                        <select id="adminLostMemberId">
                            <option value="">-- Select member email (optional) --</option>
                            <?php 
                            try {
                                $allMembersLost = $pdo->query("SELECT email FROM users WHERE role IN ('student', 'staff', 'admin') ORDER BY email ASC")->fetchAll(PDO::FETCH_ASSOC);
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
                        <select id="adminLostBookId">
                            <option value="">Select book ISBN</option>
                            <?php 
                            try {
                                $allBooksLost = $pdo->query("SELECT isbn, title FROM books ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($allBooksLost as $b): 
                            ?>
                                <option value="<?php echo htmlspecialchars($b['isbn']); ?>"><?php echo htmlspecialchars($b['title'] . ' (' . $b['isbn'] . ')'); ?></option>
                            <?php 
                                endforeach;
                            } catch (Throwable $e) {} 
                            ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-calendar-times"></i> Date Reported Lost</label>
                            <input type="date" id="adminLostDate">
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-coins"></i> Replacement Cost (KES)</label>
                            <input type="number" id="adminReplacementCost" placeholder="0.00" step="0.01" min="0">
                        </div>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-file-alt"></i> Loss Details</label>
                        <textarea id="adminLostDetails" rows="2" placeholder="Describe how/where the book was lost..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('lostModal')">Cancel</button>
                <button class="btn-submit danger" onclick="submitAdminLost()"><i class="fas fa-exclamation-triangle"></i> Mark as Lost</button>
            </div>
        </div>
    </div>

    <!-- Announcement Modal (unchanged) -->
    <div class="modal" id="announcementModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-bullhorn"></i> Post System Announcement</h3>
                <button class="modal-close" onclick="closeModal('announcementModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form>
                    <div class="form-group"><label>Title</label><input type="text" placeholder="e.g., Scheduled maintenance"></div>
                    <div class="form-group"><label>Message</label><textarea rows="3" placeholder="Broadcast message..."></textarea></div>
                    <div class="form-group"><label>Target audience</label><select><option>All users + staff</option><option>Staff only</option></select></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('announcementModal')">Cancel</button>
                <button class="btn-submit gold" onclick="postAdminAnnouncement()"><i class="fas fa-paper-plane"></i> Broadcast</button>
            </div>
        </div>
    </div>

    <!-- Emergency Modal -->
    <div class="modal" id="emergencyModal">
        <div class="modal-content emergency">
            <div class="modal-header" style="border-bottom-color: var(--danger);">
                <h3 style="color: var(--danger);"><i class="fas fa-shield"></i> EMERGENCY OVERRIDE</h3>
                <button class="modal-close" onclick="closeModal('emergencyModal')">&times;</button>
            </div>
            <div class="modal-body">
                <p style="color:white;">Authenticate with admin PIN.</p>
                <div class="form-group"><label><i class="fas fa-lock"></i> Admin PIN</label><input type="password" placeholder="Enter code"></div>
                <div class="form-group"><label>Emergency action</label><select><option>System lockdown</option><option>Force logout all</option></select></div>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('emergencyModal')">Cancel</button>
                <button class="btn-submit" style="background: var(--danger);" onclick="triggerEmergency()"><i class="fas fa-exclamation-triangle"></i> Execute</button>
            </div>
        </div>
    </div>

    <!-- Manage Members Modal -->
    <div class="modal" id="manageMembersModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-users-cog" style="color: var(--gold);"></i> Manage Members</h3>
                <button class="modal-close" onclick="closeModal('manageMembersModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="addMemberForm" onsubmit="event.preventDefault(); addMember();">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Name</label>
                            <input type="text" id="memberName" required>
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" id="memberEmail" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Temporary Password</label>
                            <input type="password" id="memberPassword" required minlength="6">
                        </div>
                        <div class="form-group">
                            <label>Role</label>
                            <select id="memberRole">
                                <option value="student" selected>Student</option>
                                <option value="staff">Staff</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Status</label>
                            <select id="memberStatus">
                                <option value="active" selected>Active</option>
                                <option value="pending">Pending</option>
                                <option value="suspended">Suspended</option>
                            </select>
                        </div>
                        <div class="form-group" style="align-self:flex-end;">
                            <button type="submit" class="btn-submit gold">
                                <i class="fas fa-user-plus"></i> Add Member
                            </button>
                        </div>
                    </div>
                </form>

                <hr style="border:0; border-top:1px solid rgba(255,255,255,0.12); margin: 1.1rem 0;">

                <div style="max-height: 320px; overflow:auto; padding-right: 0.25rem;">
                    <h4 style="margin:0 0 0.75rem 0;">Existing Members</h4>
                    <?php
                    try {
                        $memberListStmt = $pdo->prepare("
                            SELECT id, name, email, role, status, created_at
                            FROM users
                            WHERE role IN ('staff','student')
                            ORDER BY status DESC, role DESC, created_at DESC
                            LIMIT 200
                        ");
                        $memberListStmt->execute();
                        $members = $memberListStmt->fetchAll(PDO::FETCH_ASSOC);
                    } catch (Throwable $e) {
                        $members = [];
                    }

                    if (empty($members)) {
                        echo '<p style="color: var(--silver); margin:0;">No members found.</p>';
                    } else {
                        echo '<div class="members-list" style="display:grid; gap:0.7rem;">';
                        foreach ($members as $m) {
                            $uid = (int) $m['id'];
                            $status = (string) ($m['status'] ?? 'active');
                            $statusLabel = $status === 'active' ? 'Active' : 'Suspended';
                            echo '<div class="member-row" style="display:flex; justify-content:space-between; gap: 1rem; align-items:center; padding:0.65rem; border:1px solid rgba(212,175,55,0.18); border-radius:10px; background: rgba(255,255,255,0.03);">';
                            echo '<div style="min-width:0;">';
                            echo '<div style="font-weight:700;">' . htmlspecialchars((string) $m['name']) . '</div>';
                            echo '<div style="color: var(--silver); font-size: 0.95rem;">' . htmlspecialchars((string) $m['email']) . '</div>';
                            echo '<div style="color: var(--silver); font-size: 0.9rem; margin-top:0.2rem;">Role: ' . htmlspecialchars((string) $m['role']) . ' · Status: <strong style="color:' . ($status === 'active' ? '#4CAF50' : '#ff4444') . ';">' . htmlspecialchars($statusLabel) . '</strong> · Joined: ' . htmlspecialchars((string) $m['created_at']) . '</div>';
                            echo '</div>';
                            echo '<div style="display:flex; gap:0.6rem; flex-wrap:wrap; justify-content:flex-end;">';
                            if ($status === 'active') {
                                echo '<button type="button" class="btn-submit silver" onclick="suspendMember(' . $uid . ')"><i class="fas fa-ban"></i> Suspend</button>';
                            } elseif ($status === 'pending') {
                                echo '<button type="button" class="btn-submit gold" style="background: linear-gradient(135deg, #4CAF50, #45a049); border-color: #4CAF50;" onclick="approveMember(' . $uid . ')"><i class="fas fa-user-check"></i> Approve</button>';
                            } else {
                                echo '<button type="button" class="btn-submit gold" style="background: linear-gradient(135deg, #4CAF50, #45a049); border-color: #4CAF50;" onclick="unsuspendMember(' . $uid . ')"><i class="fas fa-check-circle"></i> Unsuspend</button>';
                            }
                            echo '<button type="button" class="btn-submit danger" onclick="deleteMember(' . $uid . ')"><i class="fas fa-trash"></i> Remove</button>';
                            echo '</div>';
                            echo '</div>';
                        }
                        echo '</div>';
                    }
                    ?>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" onclick="closeModal('manageMembersModal')">Close</button>
            </div>
        </div>
    </div>

    <script>
        // --------------------------------------------------------------
        // ADMIN DASHBOARD · MERGED WITH STAFF DASHBOARD FUNCTIONALITY
        // --------------------------------------------------------------
        
        function updateDateTime() {
            const now = new Date();
            document.getElementById('currentDate').textContent = now.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
            document.getElementById('currentTime').textContent = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
        }
        updateDateTime(); setInterval(updateDateTime, 60000);

        function openModal(id) { const el = document.getElementById(id); if(el) { el.style.display = 'flex'; document.body.style.overflow = 'hidden'; } }
        function closeModal(id) { const el = document.getElementById(id); if(el) { el.style.display = 'none'; document.body.style.overflow = 'auto'; } }
        window.onclick = function(e) { if(e.target.classList.contains('modal')) { e.target.style.display = 'none'; document.body.style.overflow = 'auto'; } };

        // Navigate to detailed reports based on section
        function navigateTo(section) {
            const sectionMap = {
                'issued-today': 'issued',
                'returned': 'returned',
                'lost': 'lost',
                'pending': 'reservations',
                'fines': 'fines',
                'payments': 'payments',
                'full-inventory': 'inventory',
                'users': 'users',
                'activity': 'activity'
            };
            const reportSection = sectionMap[section] || 'all';
            window.location.href = 'backend/report.php?section=' + encodeURIComponent(reportSection);
        }

        function simulateScan(inputId) {
            const input = document.getElementById(inputId);
            if(input) { input.value = 'SCN-' + Math.floor(Math.random() * 10000); input.focus(); }
        }

        // Admin actions wired to backend
        function submitAdminIssue() {
            const mid = document.getElementById('adminMemberId')?.value.trim();
            const bid = document.getElementById('adminBookId')?.value.trim();
            const reason = document.getElementById('overrideReason')?.value || 'Standard issue';
            const issueDate = document.getElementById('adminIssueDate')?.value || '';
            const dueDate = document.getElementById('adminDueDate')?.value || '';

            if (!mid || !bid) {
                alert('Please enter both member email and book ISBN.');
                return;
            }

            const btn = event?.target;
            if (btn) { btn.disabled = true; }

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'issue_loan',
                    member_email: mid,
                    book_isbn: bid,
                    issue_date: issueDate,
                    due_date: dueDate,
                    reason
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert(`✅ Book issued successfully.\nMember: ${mid}\nBook ISBN: ${bid}`);
                    closeModal('issueModal');
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    alert('Issue failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => {
                alert('Issue failed: network/server error.');
            }).finally(() => {
                if (btn) { btn.disabled = false; }
            });
        }
        function submitAdminReturn() {
            const bid = document.getElementById('adminReturnBookId')?.value.trim();
            const returnDate = document.getElementById('returnDate')?.value || '';
            const fine = document.getElementById('adminFine')?.value || '0';
            const waive = document.getElementById('waiveFineCheck')?.checked ? '1' : '0';
            let condition = 'good';
            const radios = document.getElementsByName('adminCondition');
            for (let r of radios) { if (r.checked) { condition = r.value; break; } }

            if (!bid) {
                alert('Please enter the book ISBN.');
                return;
            }

            const btn = event?.target;
            if (btn) { btn.disabled = true; }

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'return_loan',
                    book_isbn: bid,
                    return_date: returnDate,
                    condition,
                    fine,
                    waive
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert(`✓ Book return processed.\nBook ISBN: ${bid}`);
                    closeModal('returnModal');
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    alert('Return failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => {
                alert('Return failed: network/server error.');
            }).finally(() => {
                if (btn) { btn.disabled = false; }
            });
        }
        function submitAdminLost() {
            const bid = document.getElementById('adminLostBookId')?.value.trim();
            const memberEmail = document.getElementById('adminLostMemberId')?.value?.trim() || '';
            const cost = parseFloat(document.getElementById('adminReplacementCost')?.value || '0');
            const lostDate = document.getElementById('adminLostDate')?.value;
            const lossDetails = document.getElementById('adminLostDetails')?.value?.trim() || '';

            if (!bid) {
                alert('❌ Please select the Book ISBN. This is required.');
                return;
            }

            const costDisplay = cost.toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            
            let confirmMsg = `⚠️ CONFIRM MARK BOOK AS LOST\n\n` +
                `📚 Book ISBN: ${bid}\n`;
            
            if (memberEmail) {
                confirmMsg += `👤 Member: ${memberEmail}\n`;
            } else {
                confirmMsg += `👤 Member: (Not specified)\n`;
            }
            
            confirmMsg += `💰 Replacement Cost: KES ${costDisplay}\n` +
                `📅 Date: ${lostDate}\n\n` +
                `This will create a fine record and log the action.\n\n` +
                `Proceed?`;

            if (!confirm(confirmMsg)) {
                return;
            }

            console.log('📖 Admin Marking Book Lost:', { bid, memberEmail, cost, lostDate, lossDetails });
            
            const btn = event?.target;
            if (btn) { btn.disabled = true; }

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'mark_lost',
                    book_isbn: bid,
                    member_email: memberEmail,
                    replacement_cost: cost.toFixed(2),
                    reported_date: lostDate,
                    loss_details: lossDetails,
                    staff_authority: '1'
                })
            }).then(r => {
                if (!r.ok) throw new Error(`HTTP error! status: ${r.status}`);
                return r.json();
            }).then(data => {
                console.log('✅ Server Response:', data);
                if (data.success) {
                    let successMsg = `✅ BOOK MARKED AS LOST\n\n` +
                        `📚 Book ISBN: ${bid}\n`;
                    
                    if (memberEmail) {
                        successMsg += `👤 Member: ${memberEmail}\n`;
                    }
                    
                    successMsg += `💰 Cost: KES ${costDisplay}\n` +
                        `📝 Status: ${data.message || 'Fine Created & Recorded'}\n\n` +
                        `✓ Action is permanently logged in system.`;
                    
                    alert(successMsg);
                    closeModal('lostModal');
                    document.querySelector('#lostModal form').reset();
                    setTimeout(() => window.location.reload(), 1000);
                } else {
                    console.error('❌ Error:', data.message);
                    alert('❌ Mark lost failed:\n\n' + (data.message || 'Unknown error'));
                }
            }).catch(err => {
                console.error('❌ Network Error:', err);
                alert('❌ Mark lost failed:\n\nNetwork or server error.\n\nDetails: ' + err.message);
            }).finally(() => {
                if (btn) { btn.disabled = false; }
            });
        }
        function postAdminAnnouncement() {
            const titleEl = document.querySelector('#announcementModal input[type="text"]');
            const bodyEl  = document.querySelector('#announcementModal textarea');
            const audienceEl = document.querySelector('#announcementModal select');
            const title = titleEl?.value.trim() || '';
            const body  = bodyEl?.value.trim() || '';
            const rawAudience = audienceEl?.value || 'all';
            // Backend expects: 'all' or 'staff' (students visibility is handled on dashboards)
            let audience = 'all';
            if (rawAudience === 'Staff only' || rawAudience === 'staff') {
                audience = 'staff';
            } else if (rawAudience === 'All users + staff' || rawAudience === 'all') {
                audience = 'all';
            }

            if (!title || !body) {
                alert('Please enter both title and message.');
                return;
            }

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'announcement',
                    title,
                    body,
                    audience,
                    priority: 'normal'
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert('📢 System announcement broadcasted.');
                    closeModal('announcementModal');
                    if (titleEl) titleEl.value = '';
                    if (bodyEl) bodyEl.value = '';
                } else {
                    alert('Announcement failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => {
                alert('Announcement failed: network/server error.');
            });
        }
        function triggerEmergency() {
            const pin = document.querySelector('#emergencyModal input[type=\"password\"]')?.value || '';
            const action = document.querySelector('#emergencyModal select')?.value || 'System lockdown';

            if (!pin) {
                alert('Please enter admin PIN.');
                return;
            }

            if (!confirm(`🚨 EMERGENCY: ${action}\nThis will affect all users. Proceed?`)) {
                return;
            }

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'emergency',
                    emergency_action: action
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert('🚨 EMERGENCY protocol activated and logged.');
                    closeModal('emergencyModal');
                } else {
                    alert('Emergency action failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => {
                alert('Emergency action failed: network/server error.');
            });
        }
        function refreshAdminDashboard() { 
            document.querySelector('.btn-refresh').classList.add('spinning');
            setTimeout(() => { document.querySelector('.btn-refresh').classList.remove('spinning'); alert('🔄 Dashboard synchronized.'); }, 800); 
        }
        function clearAdminActivity() {
            fetch('clear_activity.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ scope: 'admin' })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    window.location.reload();
                }
            });
        }
        function openAdminHelp() { alert('📘 Admin Guide · v4.2.1'); }
        function handleAdminSearch() {
            const q = document.getElementById('adminSearchInput')?.value?.toString()?.trim() || '';
            const resultsEl = document.getElementById('adminSearchResults');
            if (!resultsEl) return;

            if (!q) {
                resultsEl.style.display = 'block';
                resultsEl.innerHTML = '<span style="color: var(--silver);">Enter a search term.</span>';
                return;
            }

            resultsEl.style.display = 'block';
            resultsEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Searching...';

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

                    resultsEl.innerHTML = `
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
                })
                .catch(err => {
                    console.error('Admin search failed:', err);
                    resultsEl.innerHTML = '<span style="color: #ff4444;">Search failed.</span>';
                });
        }
        function addMember() {
            const name = document.getElementById('memberName')?.value?.trim() || '';
            const email = document.getElementById('memberEmail')?.value?.trim() || '';
            const password = document.getElementById('memberPassword')?.value || '';
            const role = document.getElementById('memberRole')?.value || 'student';
            const status = document.getElementById('memberStatus')?.value || 'active';

            if (!name || !email || !password) {
                alert('Please fill name, email, and password.');
                return;
            }

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'add_member',
                    name,
                    email,
                    password,
                    role,
                    status
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert('Member added successfully.');
                    window.location.reload();
                } else {
                    alert('Add member failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => alert('Add member failed: network/server error.'));
        }

        function suspendMember(userId) {
            if (!userId) return;
            if (!confirm('⚠️ SUSPEND MEMBER?\n\nThis member will be UNABLE to log in until you approve them.\n\nThis action is logged and tracked.\n\nContinue?')) return;

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'set_member_status',
                    user_id: userId,
                    status: 'suspended'
                })
            })
            .then(r => {
                if (!r.ok) throw new Error(`HTTP error! status: ${r.status}`);
                return r.json();
            })
            .then(data => {
                if (data.success) {
                    console.log('✓ Member suspended:', data);
                    alert('✅ SUSPENDED\n\n' + (data.message || 'Member suspended. They cannot log in until approved.') + '\n\nEmail: ' + data.user_email);
                    window.location.reload();
                } else {
                    console.error('Suspension error:', data);
                    alert('❌ Suspension failed:\n\n' + (data.message || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error('Suspension error:', err);
                alert('❌ Suspension failed:\n\n' + err.message);
            });
        }

        function unsuspendMember(userId) {
            if (!userId) return;
            if (!confirm('✅ UNSUSPEND MEMBER?\n\nThis member will now be able to log in again.\n\nThis action is logged and tracked.\n\nContinue?')) return;

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'set_member_status',
                    user_id: userId,
                    status: 'active'
                })
            })
            .then(r => {
                if (!r.ok) throw new Error(`HTTP error! status: ${r.status}`);
                return r.json();
            })
            .then(data => {
                if (data.success) {
                    console.log('✓ Member unsuspended:', data);
                    alert('✅ UNSUSPENDED\n\n' + (data.message || 'Member unsuspended and can now log in.') + '\n\nEmail: ' + data.user_email);
                    window.location.reload();
                } else {
                    console.error('Unsuspend error:', data);
                    alert('❌ Unsuspend failed:\n\n' + (data.message || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error('Unsuspend error:', err);
                alert('❌ Unsuspend failed:\n\n' + err.message);
            });
        }

        function approveMember(userId) {
            if (!userId) return;
            if (!confirm('✅ APPROVE MEMBER?\n\nApproving this member will allow them to log in and use the library.\n\nContinue?')) return;

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'set_member_status',
                    user_id: userId,
                    status: 'active'
                })
            })
            .then(r => {
                if (!r.ok) throw new Error(`HTTP error! status: ${r.status}`);
                return r.json();
            })
            .then(data => {
                if (data.success) {
                    console.log('✓ Member approved:', data);
                    alert('✅ MEMBER APPROVED\n\n' + (data.message || 'Member is now active and may log in.') + '\n\nEmail: ' + data.user_email);
                    window.location.reload();
                } else {
                    console.error('Approve error:', data);
                    alert('❌ Approval failed:\n\n' + (data.message || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error('Approve error:', err);
                alert('❌ Approval failed:\n\n' + err.message);
            });
        }

        function toggleMemberStatus(userId, currentStatus) {
            if (!userId) return;
            const newStatus = currentStatus === 'active' ? 'suspended' : 'active';
            if (!confirm('Set member status to ' + newStatus + '?')) return;

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'set_member_status',
                    user_id: userId,
                    status: newStatus
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert('Status updated.');
                    window.location.reload();
                } else {
                    alert('Update failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => alert('Update failed: network/server error.'));
        }

        function deleteMember(userId) {
            if (!userId) return;
            if (!confirm('Remove this member account? This cannot be undone.')) return;

            fetch('admin_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'delete_member',
                    user_id: userId
                })
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    alert('Member removed.');
                    window.location.reload();
                } else {
                    alert('Remove failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(() => alert('Remove failed: network/server error.'));
        }
        function navigateTo(section) {
            const map = {
                'pending': '#pending-reservations',
                'fines': '#financial-snapshot',
                'issued-today': '#command-overview',
                'returned': '#command-overview',
                'lost': '#command-overview'
            };

            const sel = map[section] || null;
            if (sel) {
                const el = document.querySelector(sel);
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    return;
                }
            }

            alert(`📌 Navigating to: ${section}`);
        }
        function viewStaffDetails(name) { alert(`👤 Staff profile: ${name}`); }
        function openPatronProfile(patron) { alert(`👤 Patron record: ${patron}`); }
        function openBookDetails(book) { alert(`📖 Book details: ${book}`); }
        function sendAdminReminder(name) { alert(`📧 Reminder sent to ${name}`); }
        function adminForceRenew(book) { alert(`🔄 Renewal FORCED for "${book}"`); }
        function waiveFine(patron) { alert(`💰 Fine waived for ${patron}`); }
        function approveReservationRequest(reservationId) {
            if (!reservationId) return;
            if (!confirm('Approve this pending request and issue the book?')) return;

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
        function viewAlert(id) { alert(`🔔 Alert #${id}`); }

        // Prefill dates (staff style)
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            const twoDays = new Date(Date.now() + 2*86400000).toISOString().split('T')[0];
            if(document.getElementById('adminIssueDate')) document.getElementById('adminIssueDate').value = today;
            if(document.getElementById('adminDueDate')) document.getElementById('adminDueDate').value = twoDays;
            if(document.getElementById('adminLostDate')) document.getElementById('adminLostDate').value = today;
            if(document.getElementById('returnDate')) document.getElementById('returnDate').value = today;
        });

        // Quick action card scale effect (from staff)
        document.querySelectorAll('.action-card').forEach(card => {
            card.addEventListener('click', function() { this.style.transform = 'scale(0.98)'; setTimeout(() => this.style.transform = 'scale(1)', 150); });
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
                window.location.reload();
            }
        }

        setInterval(handleIdleLogout, sessionManager.timeoutCheckMs);
        setInterval(handleAutoRefresh, sessionManager.refreshIntervalMs);
    </script>
</body>
</html>