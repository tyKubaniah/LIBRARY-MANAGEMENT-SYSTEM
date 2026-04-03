// ===== DASHBOARD INITIALIZATION =====
document.addEventListener('DOMContentLoaded', function() {
    updateDateTime();
    setupEventListeners();
    initializePaymentHandlers();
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
    }
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'none';
        document.body.style.overflow = 'auto';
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
    
    // Logout button
    const logoutBtn = document.querySelector('.logout-btn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', handleLogout);
    }
    
    // Renew buttons
    const renewBtns = document.querySelectorAll('.btn-renew-student');
    renewBtns.forEach(btn => {
        btn.addEventListener('click', handleRenew);
    });
    
    // Return buttons
    const returnBtns = document.querySelectorAll('.btn-return-student');
    returnBtns.forEach(btn => {
        btn.addEventListener('click', handleReturn);
    });
    
    // Reserve buttons
    const reserveBtns = document.querySelectorAll('.btn-reserve');
    reserveBtns.forEach(btn => {
        btn.addEventListener('click', handleReserve);
    });
    
    // Renew all button
    const renewAllBtn = document.querySelector('.renew-all-btn');
    if (renewAllBtn) {
        renewAllBtn.addEventListener('click', handleRenewAll);
    }
    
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

// ===== REFRESH FUNCTION =====
function handleRefresh() {
    const btn = document.querySelector('.btn-refresh');
    btn.classList.add('spinning');
    
    setTimeout(() => {
        btn.classList.remove('spinning');
        showSuccess('Dashboard data refreshed!');
    }, 1000);
}

// ===== BOOK ACTION FUNCTIONS =====
function handleRenew(e) {
    e.stopPropagation();
    const bookCard = e.currentTarget.closest('.book-card');
    if (!bookCard) return;
    
    const bookTitle = bookCard.querySelector('h4').textContent;
    
    if (confirm(`Renew "${bookTitle}" for another 14 days?`)) {
        showLoading(e.currentTarget);
        
        setTimeout(() => {
            hideLoading(e.currentTarget);
            showSuccess(`✓ "${bookTitle}" renewed successfully! Due: March 28, 2026`);
        }, 1500);
    }
}

function handleReturn(e) {
    e.stopPropagation();
    const bookCard = e.currentTarget.closest('.book-card');
    if (!bookCard) return;
    
    const bookTitle = bookCard.querySelector('h4').textContent;
    
    if (confirm(`Confirm return of "${bookTitle}"?`)) {
        showLoading(e.currentTarget);
        
        setTimeout(() => {
            hideLoading(e.currentTarget);
            showSuccess(`✓ "${bookTitle}" returned successfully!`);
            
            // Remove book card with animation
            bookCard.style.opacity = '0';
            bookCard.style.transform = 'scale(0.9)';
            setTimeout(() => {
                bookCard.remove();
            }, 300);
        }, 1500);
    }
}

function handleReserve(e) {
    e.stopPropagation();
    const bookCard = e.currentTarget.closest('.recommendation-card');
    if (!bookCard) return;
    
    const bookTitle = bookCard.querySelector('h5').textContent;
    
    showLoading(e.currentTarget);
    
    setTimeout(() => {
        hideLoading(e.currentTarget);
        showSuccess(`✓ "${bookTitle}" added to your reservations!`);
        
        e.currentTarget.innerHTML = '<i class="fas fa-check"></i> Reserved';
        e.currentTarget.style.background = 'var(--success)';
        e.currentTarget.style.borderColor = 'var(--success)';
        e.currentTarget.style.color = 'white';
        e.currentTarget.disabled = true;
    }, 1000);
}

function handleRenewAll() {
    const eligibleBooks = document.querySelectorAll('.book-card:not(.overdue)');
    
    if (eligibleBooks.length === 0) {
        showInfo('No books eligible for renewal.');
        return;
    }
    
    if (confirm(`Renew ${eligibleBooks.length} eligible books?`)) {
        const btn = document.querySelector('.renew-all-btn');
        showLoading(btn);
        
        setTimeout(() => {
            hideLoading(btn);
            showSuccess(`✓ ${eligibleBooks.length} books renewed successfully!`);
        }, 2000);
    }
}

// ===== SEARCH FUNCTION =====
function handleSearch(query) {
    if (!query.trim()) {
        showInfo('Please enter a search term.');
        return;
    }
    
    showInfo(`Searching for "${query}"...`);
}

// ===== PAYMENT FUNCTIONS (UPDATED - Transaction Code removed) =====
function initializePaymentHandlers() {
    // Book selection change in main form
    const bookSelect = document.getElementById('paymentBookTitle');
    if (bookSelect) {
        bookSelect.addEventListener('change', updatePaymentAmount);
    }
    
    // Book selection change in modal
    const modalBookSelect = document.getElementById('modalBookTitle');
    if (modalBookSelect) {
        modalBookSelect.addEventListener('change', updateModalAmount);
    }
}

function updatePaymentAmount() {
    const select = document.getElementById('paymentBookTitle');
    const amountField = document.getElementById('paymentAmount');
    
    if (!select || !amountField) return;
    
    amountField.value = select.value.includes('Gatsby') ? 350 : 200;
}

function updateModalAmount() {
    const select = document.getElementById('modalBookTitle');
    const amountField = document.getElementById('modalAmount');
    
    if (!select || !amountField) return;
    
    amountField.value = select.value.includes('Gatsby') ? 350 : 200;
}

function processStudentPayment() {
    const bookSelect = document.getElementById('paymentBookTitle');
    const amount = document.getElementById('paymentAmount')?.value;
    const phone = document.getElementById('paymentPhone')?.value;
    
    const bookTitle = bookSelect ? bookSelect.options[bookSelect.selectedIndex].text : 'Selected Book';
    
    if (confirm(`Confirm payment of KES ${amount} for "${bookTitle}"?\n\nPaybill: 247247\nAccount: 071634`)) {
        showLoading(document.querySelector('.mpesa-pay-btn'));
        
        setTimeout(() => {
            hideLoading(document.querySelector('.mpesa-pay-btn'));
            showSuccess(`✓ Payment of KES ${amount} processed successfully!\nYour fine has been cleared.`);
            
            // Add to payment history
            addToPaymentHistory(bookTitle, amount);
        }, 2000);
    }
}

function confirmModalPayment() {
    const amount = document.getElementById('modalAmount')?.value;
    const phone = document.getElementById('modalPhone')?.value;
    
    showSuccess(`✓ Payment of KES ${amount} confirmed successfully!`);
    closeModal('mpesaPaymentModal');
}

function addToPaymentHistory(bookTitle, amount) {
    const tableBody = document.querySelector('.history-table tbody');
    if (!tableBody) return;
    
    const today = new Date();
    const dateStr = today.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    
    const newRow = document.createElement('tr');
    newRow.innerHTML = `
        <td>${dateStr}</td>
        <td>${bookTitle}</td>
        <td>KES ${amount}</td>
        <td><span class="status-badge status-paid">Paid</span></td>
    `;
    
    tableBody.insertBefore(newRow, tableBody.firstChild);
    
    // Remove last row if too many
    if (tableBody.children.length > 5) {
        tableBody.removeChild(tableBody.lastChild);
    }
}

// ===== LOADING & NOTIFICATION FUNCTIONS =====
function showLoading(element) {
    if (!element) return;
    
    element.dataset.originalText = element.innerHTML;
    element.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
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
        <span>${message}</span>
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
    }, 3000);
}

// ===== LOGOUT FUNCTION =====
function handleLogout() {
    if (confirm('Are you sure you want to logout?')) {
        const logoutBtn = document.querySelector('.logout-btn');
        showLoading(logoutBtn);
        
        setTimeout(() => {
            window.location.href = 'login.html';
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
    
    // Ctrl + P - Open payment modal
    if (e.ctrlKey && e.key === 'p') {
        e.preventDefault();
        openModal('mpesaPaymentModal');
    }
    
    // Ctrl + H - Open help modal
    if (e.ctrlKey && e.key === 'h') {
        e.preventDefault();
        openModal('helpModal');
    }
}

// ===== FINE CALCULATION =====
function calculateTotalFine() {
    const fineElements = document.querySelectorAll('.fine-badge');
    let total = 0;
    
    fineElements.forEach(el => {
        const match = el.textContent.match(/\d+/);
        if (match) {
            total += parseInt(match[0]);
        }
    });
    
    const totalFineElement = document.querySelector('.fine-amount-large');
    if (totalFineElement) {
        totalFineElement.textContent = `KES ${total}`;
    }
    
    return total;
}

// Calculate total fine on load
calculateTotalFine();

// Add toast notification styles dynamically
const style = document.createElement('style');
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
`;

document.head.appendChild(style);