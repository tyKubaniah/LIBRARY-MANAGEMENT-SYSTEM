// ===== DASHBOARD INITIALIZATION =====
document.addEventListener('DOMContentLoaded', function() {
    updateDateTime();
    setupEventListeners();
    initializeForms();
});

// ===== DATE/TIME FUNCTIONS =====
function updateDateTime() {
    const dateElement = document.getElementById('currentDate');
    const timeElement = document.getElementById('currentTime');
    
    const now = new Date();
    const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
    
    if (dateElement) {
        dateElement.textContent = now.toLocaleDateString('en-US', options);
    }
    
    if (timeElement) {
        const timeOptions = { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true };
        timeElement.textContent = now.toLocaleTimeString('en-US', timeOptions);
    }
}

// Update every minute
setInterval(updateDateTime, 60000);

// ===== MODAL FUNCTIONS =====
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        
        // Add animation class
        modal.classList.add('modal-show');
    }
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'none';
        document.body.style.overflow = 'auto';
        
        // Remove animation class
        modal.classList.remove('modal-show');
    }
}

function closeAllModals() {
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => {
        modal.style.display = 'none';
    });
    document.body.style.overflow = 'auto';
}

// ===== EVENT LISTENERS =====
function setupEventListeners() {
    // Refresh button
    const refreshBtn = document.querySelector('.btn-refresh');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', handleRefresh);
    }
    
    // Help button
    const helpBtn = document.querySelector('.btn-help');
    if (helpBtn) {
        helpBtn.addEventListener('click', showHelp);
    }
    
    // Logout button
    const logoutBtn = document.querySelector('.logout-btn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', handleLogout);
    }
    
    // Quick action buttons
    const quickActionBtn = document.querySelector('.quick-action-btn');
    if (quickActionBtn) {
        quickActionBtn.addEventListener('click', () => openModal('issueModal'));
    }
    
    // Reminder buttons
    const reminderBtns = document.querySelectorAll('.btn-send-reminder');
    reminderBtns.forEach(btn => {
        btn.addEventListener('click', handleSendReminder);
    });
    
    // Renew buttons
    const renewBtns = document.querySelectorAll('.btn-renew');
    renewBtns.forEach(btn => {
        btn.addEventListener('click', handleRenew);
    });
    
    // Action cards
    const actionCards = document.querySelectorAll('.action-card');
    actionCards.forEach(card => {
        card.addEventListener('click', function(e) {
            // Don't trigger if clicking on a button inside
            if (e.target.tagName === 'BUTTON' || e.target.closest('button')) return;
            
            // Add scale effect
            this.style.transform = 'scale(0.98)';
            setTimeout(() => {
                this.style.transform = 'scale(1)';
            }, 150);
        });
    });
    
    // Scan buttons
    const scanBtns = document.querySelectorAll('.btn-scan');
    scanBtns.forEach(btn => {
        btn.addEventListener('click', handleScan);
    });
    
    // Search input
    const searchInput = document.querySelector('.search-container input');
    if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                handleSearch(this.value);
            }
        });
    }
    
    // Close modal when clicking outside
    window.addEventListener('click', function(event) {
        if (event.target.classList.contains('modal')) {
            closeAllModals();
        }
    });
    
    // Keyboard shortcuts
    document.addEventListener('keydown', handleKeyboardShortcuts);
}

// ===== FORM INITIALIZATION =====
function initializeForms() {
    // Set default dates for forms
    const today = new Date().toISOString().split('T')[0];
    const twoWeeksLater = new Date();
    twoWeeksLater.setDate(twoWeeksLater.getDate() + 14);
    const dueDate = twoWeeksLater.toISOString().split('T')[0];
    
    const issueDateField = document.getElementById('issueDate');
    const dueDateField = document.getElementById('dueDate');
    const returnDateField = document.getElementById('returnDate');
    const lostDateField = document.getElementById('lostDate');
    
    if (issueDateField) issueDateField.value = today;
    if (dueDateField) dueDateField.value = dueDate;
    if (returnDateField) returnDateField.value = today;
    if (lostDateField) lostDateField.value = today;
}

// ===== REFRESH FUNCTION =====
function handleRefresh() {
    const btn = document.querySelector('.btn-refresh');
    btn.classList.add('spinning');
    
    showLoading(btn);
    
    setTimeout(() => {
        btn.classList.remove('spinning');
        hideLoading(btn);
        showSuccess('Dashboard data refreshed successfully!');
        
        // Simulate data update
        updateDashboardStats();
    }, 1500);
}

// ===== HELP FUNCTION =====
function showHelp() {
    showInfo('Staff Dashboard Help:\n\n• Click on Quick Actions to perform tasks\n• Use search to find books/members\n• Overdue books are marked in red\n• Click refresh to update data');
}

// ===== SEARCH FUNCTION =====
function handleSearch(query) {
    if (!query.trim()) {
        showInfo('Please enter a search term.');
        return;
    }
    
    showLoading(document.querySelector('.search-container'));
    
    setTimeout(() => {
        hideLoading(document.querySelector('.search-container'));
        showSuccess(`Searching for "${query}"...`);
        
        // In a real app, you would redirect to search results
        console.log('Searching for:', query);
    }, 1000);
}

// ===== REMINDER FUNCTION =====
function handleSendReminder(e) {
    e.stopPropagation();
    const overdueItem = e.currentTarget.closest('.overdue-item');
    if (!overdueItem) return;
    
    const bookTitle = overdueItem.querySelector('h4').textContent;
    const memberName = overdueItem.querySelector('.member').textContent;
    
    showLoading(e.currentTarget);
    
    setTimeout(() => {
        hideLoading(e.currentTarget);
        showSuccess(`✓ Reminder sent to ${memberName} for "${bookTitle}"`);
    }, 1000);
}

// ===== RENEW FUNCTION =====
function handleRenew(e) {
    e.stopPropagation();
    const overdueItem = e.currentTarget.closest('.overdue-item');
    if (!overdueItem) return;
    
    const bookTitle = overdueItem.querySelector('h4').textContent;
    const memberName = overdueItem.querySelector('.member').textContent;
    
    if (confirm(`Renew "${bookTitle}" for ${memberName}?`)) {
        showLoading(e.currentTarget);
        
        setTimeout(() => {
            hideLoading(e.currentTarget);
            showSuccess(`✓ "${bookTitle}" renewed successfully for 14 days`);
        }, 1500);
    }
}

// ===== SCAN FUNCTION =====
function handleScan(e) {
    e.stopPropagation();
    const btn = e.currentTarget;
    const input = btn.previousElementSibling;
    
    showLoading(btn);
    
    setTimeout(() => {
        hideLoading(btn);
        
        // Generate random barcode
        const scannedCode = 'BC' + Math.floor(Math.random() * 1000000).toString().padStart(6, '0');
        input.value = scannedCode;
        
        showSuccess(`✓ Scanned: ${scannedCode}`);
        input.focus();
    }, 800);
}

// ===== FORM SUBMISSION HANDLERS =====
function submitIssue() {
    const memberId = document.getElementById('memberId')?.value;
    const bookId = document.getElementById('bookId')?.value;
    const issueDate = document.getElementById('issueDate')?.value;
    const dueDate = document.getElementById('dueDate')?.value;
    
    if (!memberId || !bookId) {
        showError('Please enter Member ID and Book ID');
        return;
    }
    
    const submitBtn = document.querySelector('#issueModal .btn-submit');
    showLoading(submitBtn);
    
    fetch('admin_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'issue_loan',
            member_email: memberId,
            book_isbn: bookId,
            issue_date: issueDate,
            due_date: dueDate,
            reason: 'Student issued via dashboard'
        })
    })
    .then(res => res.json())
    .then(res => {
        hideLoading(submitBtn);
        if (res.success) {
            showSuccess(`✓ Book issued successfully!\nMember: ${memberId}\nBook: ${bookId}\nDue: ${dueDate}`);
            closeModal('issueModal');
            document.getElementById('issueForm')?.reset();
            initializeForms();
            updateDashboardStats();
        } else {
            showError(res.message || 'Failed to issue book.');
        }
    }).catch(err => {
        hideLoading(submitBtn);
        showError('Server error while issuing book.');
        console.error(err);
    });
}

function submitReturn() {
    const bookId = document.getElementById('returnBookId')?.value;
    const condition = document.querySelector('input[name="condition"]:checked')?.value;
    const fineAmount = document.getElementById('fineAmount')?.value;
    
    if (!bookId) {
        showError('Please enter the Book ID');
        return;
    }
    
    const submitBtn = document.querySelector('#returnModal .btn-submit');
    showLoading(submitBtn);
    
    const returnDate = new Date().toISOString().split('T')[0];

    fetch('admin_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'return_loan',
            book_isbn: bookId,
            return_date: returnDate,
            condition: condition || 'good',
            fine: fineAmount || 0,
            waive: '0'
        })
    })
    .then(res => res.json())
    .then(res => {
        hideLoading(submitBtn);
        if (res.success) {
            let message = `✓ Book return processed successfully!\nBook: ${bookId}\nCondition: ${condition}`;
            if (fineAmount && parseFloat(fineAmount) > 0) {
                message += `\nFine: KES ${fineAmount}`;
            }
            showSuccess(message);
            closeModal('returnModal');
            document.getElementById('returnForm')?.reset();
            updateDashboardStats();
        } else {
            showError(res.message || 'Failed to process return.');
        }
    }).catch(err => {
        hideLoading(submitBtn);
        showError('Server error while processing return.');
        console.error(err);
    });
}

function submitLost() {
    const bookId = document.getElementById('lostBookId')?.value;
    const replacementCost = document.getElementById('replacementCost')?.value;
    const lossDetails = document.getElementById('lossDetails')?.value;
    
    if (!bookId) {
        showError('Please enter the Book ID');
        return;
    }
    
    if (confirm('⚠️ Are you sure you want to mark this book as lost? This action cannot be undone.')) {
        const submitBtn = document.querySelector('#lostModal .btn-submit');
        showLoading(submitBtn);

        fetch('admin_actions.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'mark_lost',
                book_isbn: bookId,
                replacement_cost: replacementCost || 0
            })
        })
        .then(res => res.json())
        .then(res => {
            hideLoading(submitBtn);
            if (res.success) {
                let message = `✓ Book marked as lost successfully!\nBook: ${bookId}`;
                if (replacementCost && parseFloat(replacementCost) > 0) {
                    message += `\nReplacement Cost: KES ${replacementCost}`;
                }
                showSuccess(message);
                closeModal('lostModal');
                document.getElementById('lostForm')?.reset();
                updateDashboardStats();
            } else {
                showError(res.message || 'Failed to mark book as lost.');
            }
        }).catch(err => {
            hideLoading(submitBtn);
            showError('Server error while marking as lost.');
            console.error(err);
        });
    }
}

// ===== DASHBOARD STATS UPDATE =====
function updateDashboardStats() {
    // Simulate updating stats with random values
    const statValues = document.querySelectorAll('.stat-details h3');
    const trends = document.querySelectorAll('.stat-trend');
    
    if (statValues.length >= 4) {
        // Update Books Issued
        statValues[0].textContent = Math.floor(Math.random() * 100 + 250);
        
        // Update Books Returned
        statValues[1].textContent = Math.floor(Math.random() * 50 + 130);
        
        // Update Lost Books
        statValues[2].textContent = Math.floor(Math.random() * 5 + 3);
        
        // Update Pending Requests
        statValues[3].textContent = Math.floor(Math.random() * 30 + 70);
    }
    
    // Update trends randomly
    trends.forEach(trend => {
        const random = Math.random();
        if (random < 0.33) {
            trend.className = 'stat-trend up';
            trend.innerHTML = '<i class="fas fa-arrow-up"></i> ' + Math.floor(Math.random() * 15 + 5) + '%';
        } else if (random < 0.66) {
            trend.className = 'stat-trend down';
            trend.innerHTML = '<i class="fas fa-arrow-down"></i> ' + Math.floor(Math.random() * 10 + 2);
        } else {
            trend.className = 'stat-trend neutral';
            trend.innerHTML = '<i class="fas fa-minus"></i> No change';
        }
    });
    
    // Update system stats
    const systemStatValues = document.querySelectorAll('.system-stats .stat-value:not(.online)');
    if (systemStatValues.length >= 3) {
        systemStatValues[0].textContent = Math.floor(Math.random() * 500 + 1000).toLocaleString();
        systemStatValues[1].textContent = Math.floor(Math.random() * 30 + 30);
        systemStatValues[2].textContent = Math.floor(Math.random() * 20 + 15);
    }
}

// ===== LOADING & NOTIFICATION FUNCTIONS =====
function showLoading(element) {
    if (!element) return;
    
    // Save original content
    if (!element.dataset.originalText) {
        if (element.tagName === 'BUTTON' || element.classList.contains('btn-refresh') || element.classList.contains('btn-help')) {
            element.dataset.originalText = element.innerHTML;
            element.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
        } else if (element.classList.contains('search-container')) {
            element.dataset.originalText = element.innerHTML;
            element.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Searching...';
        } else {
            element.dataset.originalText = element.innerHTML;
            element.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        }
    }
    
    element.disabled = true;
}

function hideLoading(element) {
    if (!element || !element.dataset.originalText) return;
    
    element.innerHTML = element.dataset.originalText;
    element.disabled = false;
    delete element.dataset.originalText;
}

function showSuccess(message) {
    createToast(message, 'success');
}

function showError(message) {
    createToast(message, 'error');
}

function showInfo(message) {
    createToast(message, 'info');
}

function createToast(message, type) {
    // Remove existing toasts
    const existingToasts = document.querySelectorAll('.toast-notification');
    existingToasts.forEach(toast => toast.remove());
    
    const toast = document.createElement('div');
    toast.className = `toast-notification ${type}`;
    
    let icon = 'fa-check-circle';
    if (type === 'error') icon = 'fa-exclamation-circle';
    if (type === 'info') icon = 'fa-info-circle';
    
    toast.innerHTML = `
        <i class="fas ${icon}"></i>
        <span>${message.replace(/\n/g, '<br>')}</span>
    `;
    
    document.body.appendChild(toast);
    
    setTimeout(() => {
        toast.classList.add('show');
    }, 100);
    
    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => {
            toast.remove();
        }, 300);
    }, 4000);
}

// ===== LOGOUT FUNCTION =====
function handleLogout() {
    if (confirm('Are you sure you want to logout?')) {
        const logoutBtn = document.querySelector('.logout-btn');
        showLoading(logoutBtn);
        
        setTimeout(() => {
            showSuccess('Logging out...');
            
            setTimeout(() => {
                window.location.href = 'login.html';
            }, 1000);
        }, 1000);
    }
}

// ===== KEYBOARD SHORTCUTS =====
function handleKeyboardShortcuts(e) {
    // Ctrl + R - Refresh
    if (e.ctrlKey && e.key === 'r') {
        e.preventDefault();
        handleRefresh();
    }
    
    // Ctrl + F - Focus search
    if (e.ctrlKey && e.key === 'f') {
        e.preventDefault();
        const searchInput = document.querySelector('.search-container input');
        if (searchInput) {
            searchInput.focus();
        }
    }
    
    // Esc - Close modals
    if (e.key === 'Escape') {
        closeAllModals();
    }
    
    // Ctrl + I - Open issue modal
    if (e.ctrlKey && e.key === 'i') {
        e.preventDefault();
        openModal('issueModal');
    }
    
    // Ctrl + R - Open return modal (if not already used for refresh)
    if (e.ctrlKey && e.shiftKey && e.key === 'R') {
        e.preventDefault();
        openModal('returnModal');
    }
    
    // Ctrl + L - Open lost modal
    if (e.ctrlKey && e.key === 'l') {
        e.preventDefault();
        openModal('lostModal');
    }
    
    // Ctrl + H - Show help
    if (e.ctrlKey && e.key === 'h') {
        e.preventDefault();
        showHelp();
    }
}

// ===== PRINT FUNCTION =====
function printReport() {
    showInfo('Preparing report for printing...');
    
    setTimeout(() => {
        window.print();
    }, 1000);
}

// ===== EXPORT DATA =====
function exportData(format = 'csv') {
    showLoading(document.querySelector('.btn-view-all'));
    
    setTimeout(() => {
        hideLoading(document.querySelector('.btn-view-all'));
        showSuccess(`✓ Data exported as ${format.toUpperCase()} successfully!`);
    }, 1500);
}

// ===== NOTIFICATION COUNT UPDATE =====
function updateNotificationCount(count) {
    const notificationBadge = document.querySelector('.notification-count');
    if (notificationBadge) {
        notificationBadge.textContent = count;
        
        // Add pulse animation
        notificationBadge.style.animation = 'none';
        notificationBadge.offsetHeight; // Trigger reflow
        notificationBadge.style.animation = 'pulse 2s infinite';
    }
}

// ===== AUTO-REFRESH (optional) =====
let autoRefreshInterval;

function startAutoRefresh(interval = 300000) { // 5 minutes default
    stopAutoRefresh();
    autoRefreshInterval = setInterval(() => {
        handleRefresh();
    }, interval);
}

function stopAutoRefresh() {
    if (autoRefreshInterval) {
        clearInterval(autoRefreshInterval);
    }
}

// ===== ADD TOAST STYLES (if not in CSS) =====
function addToastStyles() {
    // Check if styles already exist
    if (document.querySelector('#toast-styles')) return;
    
    const style = document.createElement('style');
    style.id = 'toast-styles';
    style.textContent = `
        .toast-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 1rem 1.5rem;
            border-radius: 8px;
            color: white;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 0.8rem;
            z-index: 3000;
            transform: translateX(400px);
            transition: transform 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            max-width: 350px;
            border: 2px solid var(--gold-primary);
        }
        
        .toast-notification.show {
            transform: translateX(0);
        }
        
        .toast-notification.success {
            background: var(--success);
        }
        
        .toast-notification.error {
            background: var(--danger);
        }
        
        .toast-notification.info {
            background: var(--info);
        }
        
        .toast-notification i {
            font-size: 1.2rem;
        }
        
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        .spinning {
            animation: spin 1s linear infinite;
        }
    `;
    
    document.head.appendChild(style);
}

// Call this to ensure toast styles are added
addToastStyles();

// ===== EXPORT FUNCTIONS FOR GLOBAL USE =====
// Make functions available globally for onclick handlers
window.openModal = openModal;
window.closeModal = closeModal;
window.submitIssue = submitIssue;
window.submitReturn = submitReturn;
window.submitLost = submitLost;
window.handleRefresh = handleRefresh;
window.showHelp = showHelp;
window.printReport = printReport;
window.exportData = exportData;
window.startAutoRefresh = startAutoRefresh;
window.stopAutoRefresh = stopAutoRefresh;