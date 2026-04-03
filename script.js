// Student dashboard main script
// (moved here from original student script so student dashboard uses this file)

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

// Auto-refresh dashboard data every 10s when the user is active.
const sessionManager = {
    lastInteraction: Date.now(),
    idleLimitMs: 1800000, // 30 minutes
    refreshIntervalMs: 10000,
    timeoutCheckMs: 1000,
};

function resetSessionTimer() {
    sessionManager.lastInteraction = Date.now();
}

function attachSessionActivityListeners() {
    ['click', 'keydown', 'mousemove', 'scroll', 'touchstart'].forEach(eventName => {
        window.addEventListener(eventName, resetSessionTimer, { passive: true });
    });
    document.addEventListener('visibilitychange', resetSessionTimer);
}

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

attachSessionActivityListeners();
setInterval(handleIdleLogout, sessionManager.timeoutCheckMs);
setInterval(handleAutoRefresh, sessionManager.refreshIntervalMs);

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
    
    // Logout button (form already goes to logout.php; this is just UI feedback)
    const logoutBtn = document.querySelector('.logout-btn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            // allow default navigation
        });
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

    // Student action buttons (return/pay) on student dashboard
    const studentReturnButtons = document.querySelectorAll('.btn-return-student');
    studentReturnButtons.forEach(btn => {
        // Avoid double-binding when the HTML already uses inline `onclick="handleStudentReturn(...)"`.
        if (btn.getAttribute('onclick')) return;
        btn.addEventListener('click', handleStudentReturn);
    });

    const studentRenewButtons = document.querySelectorAll('.btn-renew-student');
    studentRenewButtons.forEach(btn => {
        // Avoid double-binding when the HTML already uses inline `onclick="handleStudentRenew(...)"`.
        if (btn.getAttribute('onclick')) return;
        btn.addEventListener('click', handleStudentRenew);
    });

    const studentPayButtons = document.querySelectorAll('.btn-pay-student');
    studentPayButtons.forEach(btn => {
        // Avoid double-handling when the HTML already uses inline `onclick`.
        if (btn.getAttribute('onclick')) return;
        btn.addEventListener('click', () => openModal('mpesaPaymentModal'));
    });

    const studentBorrowButton = document.querySelector('.btn-borrow-student');
    if (studentBorrowButton) {
        studentBorrowButton.addEventListener('click', () => openModal('borrowModal'));
    }

    // Borrow available buttons - use event delegation
    document.body.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-borrow-available');
        if (btn) {
            // Avoid double-handling when the HTML already uses inline `onclick="handleBorrowAvailable(this)"`.
            if (btn.getAttribute('onclick')) return;
            e.preventDefault();
            handleBorrowAvailable(btn, e);
        }
    });

    // Available books dropdown
    const availableBooksSelect = document.getElementById('availableBooksSelect');
    if (availableBooksSelect) {
        availableBooksSelect.addEventListener('change', function() {
            const isbnInput = document.getElementById('studentBorrowIsbn');
            if (isbnInput) {
                isbnInput.value = this.value;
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
    if (!btn) return;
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
    
    if (confirm(`Renew "${bookTitle}" for another 2 days?`)) {
        showLoading(e.currentTarget);
        
        setTimeout(() => {
            hideLoading(e.currentTarget);
            showSuccess(`✓ "${bookTitle}" renewed successfully!`);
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
    const btn = e.currentTarget;
    const isbn = btn?.dataset?.isbn;

    if (!isbn) {
        showError('Could not determine the book ISBN to reserve.');
        return;
    }

    showLoading(btn);

    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'borrow_book',
            book_isbn: isbn,
            reason: 'Reserved from recommendation'
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        hideLoading(btn);
        if (data.success) {
            showSuccess(data.message || 'Reservation request sent to staff.');
            setTimeout(() => window.location.reload(), 800);
        } else {
            showError(data.message || 'Reservation request failed.');
        }
    }).catch(err => {
        hideLoading(btn);
        console.error('Reserve failure:', err);
        showError(err?.message || 'Reservation request failed.');
    });
}

function handleRenewAll() {
    (async function() {
        const eligibleBooks = Array.from(document.querySelectorAll('.book-card:not(.overdue)'));
        
        if (eligibleBooks.length === 0) {
            showInfo('No books eligible for renewal.');
            return;
        }
        
        if (!confirm(`Renew ${eligibleBooks.length} eligible books?`)) return;
        
        const btn = document.querySelector('.renew-all-btn');
        showLoading(btn);
        
        let renewedCount = 0;
        try {
            for (const card of eligibleBooks) {
                const isbn = card?.querySelector('.isbn')?.textContent?.replace('ISBN:', '').trim();
                if (!isbn) continue;
                
                const response = await fetch('student_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        action: 'renew_loan',
                        book_isbn: isbn,
                        days: '2'
                    })
                });
                
                if (!response.ok) {
                    const text = await response.text().catch(() => '');
                    throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
                }
                
                const data = await response.json();
                if (!data.success) {
                    throw new Error(data.message || `Renewal failed for ISBN ${isbn}`);
                }
                
                renewedCount++;
            }
            
            hideLoading(btn);
            showSuccess(`✓ Renewed ${renewedCount} book(s) successfully.`);
            setTimeout(() => window.location.reload(), 1000);
        } catch (err) {
            hideLoading(btn);
            showError(err?.message || 'Renewal failed. Please try again.');
        }
    })();
}

// ===== SEARCH FUNCTION =====
function handleSearch(query) {
    const q = (query ?? '').toString().trim();
    if (!q) {
        showInfo('Please enter a search term.');
        return;
    }

    showInfo(`Searching for "${q}"...`);

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    const grid = document.querySelector('.available-books-section .books-grid');
    if (!grid) return;

    fetch(`search_books.php?q=${encodeURIComponent(q)}`)
        .then(r => r.json())
        .then(data => {
            if (!data?.success) {
                throw new Error(data?.message || 'Search failed');
            }

            const books = Array.isArray(data.books) ? data.books : [];
            if (books.length === 0) {
                grid.innerHTML = `
                    <div class="no-books-message">
                        <i class="fas fa-search"></i>
                        <h3>No books found</h3>
                        <p>Try searching by ISBN or author name.</p>
                    </div>
                `;
                return;
            }

            const fallbackCover = 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?auto=format&fit=crop&w=200&q=80';
            grid.innerHTML = books.map(book => {
                const isbn = book.isbn ?? '';
                const title = escapeHtml(book.title ?? '');
                const author = escapeHtml(book.author ?? '');
                const category = escapeHtml(book.category ?? '');
                const coverUrl = book.cover_url ? escapeHtml(book.cover_url) : fallbackCover;
                const availableCopies = (book.available_copies ?? 0);

                return `
                    <div class="book-card available">
                        <div class="book-cover-large">
                            <img src="${coverUrl}" alt="${title}">
                        </div>
                        <div class="book-details">
                            <h4>${title}</h4>
                            <p class="author">${author}</p>
                            <p class="isbn">ISBN: ${escapeHtml(isbn)}</p>
                            ${category ? `<span class="book-genre-tag">${category}</span>` : ''}
                            <div class="book-meta">
                                <div class="meta-item">
                                    <i class="fas fa-check-circle" style="color: var(--success);"></i>
                                    <span style="color: var(--success);">${availableCopies} copies available</span>
                                </div>
                            </div>
                            <div class="book-actions-student">
                                <button class="btn-student btn-borrow-available"
                                    data-isbn="${escapeHtml(isbn)}"
                                    onclick="handleBorrowAvailable(this)">
                                    <i class="fas fa-book-medical"></i> Borrow Now
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        })
        .catch(err => {
            console.error('Search failure:', err);
            showError(err?.message || 'Search failed');
        });
}

// ===== PAYMENT FUNCTIONS =====
function initializePaymentHandlers() {
    const bookSelect = document.getElementById('paymentBookTitle');
    if (bookSelect) {
        bookSelect.addEventListener('change', updatePaymentAmount);
    }
    
    const modalBookSelect = document.getElementById('modalBookTitle');
    if (modalBookSelect) {
        modalBookSelect.addEventListener('change', updateModalAmount);
    }
}

function updatePaymentAmount() {
    const select = document.getElementById('paymentBookTitle');
    const amountField = document.getElementById('paymentAmount');
    
    if (!select || !amountField) return;
    
    const opt = select.options[select.selectedIndex];
    const amt = opt?.dataset?.amount;
    if (amt !== undefined && amt !== null && amt !== '') {
        amountField.value = amt;
    }
}

function updateModalAmount() {
    const select = document.getElementById('modalBookTitle');
    const amountField = document.getElementById('modalAmount');
    
    if (!select || !amountField) return;
    
    const opt = select.options[select.selectedIndex];
    const amt = opt?.dataset?.amount;
    if (amt !== undefined && amt !== null && amt !== '') {
        amountField.value = amt;
    }
}

function processStudentPayment() {
    const bookSelect = document.getElementById('paymentBookTitle');
    const amount = document.getElementById('paymentAmount')?.value;
    const phone = document.getElementById('paymentPhone')?.value;
    
    const bookTitle = bookSelect ? bookSelect.options[bookSelect.selectedIndex].text : 'Selected Book';
    const bookIsbn = bookSelect ? bookSelect.value : '';
    
    if (confirm(`Confirm payment of KES ${amount} for "${bookTitle}"?\n\nPaybill: 247247\nAccount: 071634`)) {
        const btn = document.querySelector('.mpesa-pay-btn');
        showLoading(btn);
        
        // Send to backend
        fetch('student_actions.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'record_payment',
                book_isbn: bookIsbn,
                book_title: bookTitle,
                amount: amount || '0',
                phone: phone || ''
            })
        }).then(response => {
            if (!response.ok) {
                return response.text().then(text => {
                    throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
                });
            }
            return response.json();
        }).then(data => {
            if (!data?.success) {
                throw new Error(data?.message || 'Payment could not be recorded.');
            }
            setTimeout(() => {
                hideLoading(btn);
                showSuccess(`✓ Payment of KES ${amount} processed successfully! Your fine has been cleared.`);
                addToPaymentHistory(bookTitle, amount);
                closeModal('mpesaPaymentModal');
                setTimeout(() => window.location.reload(), 800);
            }, 800);
        }).catch(() => {
            hideLoading(btn);
            showError('Payment could not be recorded. Please try again.');
        });
    }
}

function confirmModalPayment() {
    const amount = document.getElementById('modalAmount')?.value;
    const phone = document.getElementById('modalPhone')?.value;
    
    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'record_payment',
            book_isbn: document.getElementById('modalBookTitle')?.value || '',
            book_title: document.getElementById('modalBookTitle')?.options?.[document.getElementById('modalBookTitle')?.selectedIndex]?.text || 'Selected Book',
            amount: amount || '0',
            phone: phone || ''
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        if (!data?.success) {
            throw new Error(data?.message || 'Payment could not be recorded.');
        }
        showSuccess(`✓ Payment of KES ${amount} confirmed successfully!`);
        closeModal('mpesaPaymentModal');
        setTimeout(() => window.location.reload(), 800);
    }).catch(() => {
        showError('Payment could not be recorded. Please try again.');
    });
}

// Set selected book for payment modal + payment form
function setPaymentBookSelection(bookIsbn) {
    const paymentSelect = document.getElementById('paymentBookTitle');
    const modalSelect = document.getElementById('modalBookTitle');
    const paymentAmount = document.getElementById('paymentAmount');
    const modalAmount = document.getElementById('modalAmount');

    const setSel = (sel, amtField) => {
        if (!sel || !amtField) return;
        const target = bookIsbn ? String(bookIsbn) : '';
        const found = Array.from(sel.options).some(o => o.value === target);
        if (!found) return;
        sel.value = target;
        const opt = sel.options[sel.selectedIndex];
        const amt = opt?.dataset?.amount;
        if (amt !== undefined && amt !== null && amt !== '') {
            amtField.value = amt;
        }
    };

    setSel(paymentSelect, paymentAmount);
    setSel(modalSelect, modalAmount);
}

function cancelReservation(reservationId) {
    if (!reservationId) return;
    if (!confirm('Cancel this reservation request?')) return;

    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'cancel_reservation',
            reservation_id: reservationId
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        if (data.success) {
            showSuccess(data.message || 'Reservation cancelled.');
            setTimeout(() => window.location.reload(), 700);
        } else {
            showError(data.message || 'Cancellation failed.');
        }
    }).catch(err => {
        console.error('Cancellation failure:', err);
        showError(err?.message || 'Cancellation failed.');
    });
}

function handleStudentReturn(event) {
    const card = event.currentTarget.closest('.book-card');
    const isbn = card?.querySelector('.isbn')?.textContent.replace('ISBN:', '').trim();
    
    let fine = 0;
    const fineBadge = card?.querySelector('.fine-badge');
    if (fineBadge) {
        // Examples: "Fine: KES 350 (4 days)" or "Fine: KES 1,500"
        const match = fineBadge.textContent.match(/KES\s*([\d,\.]+)/i);
        if (match && match[1]) {
            fine = parseFloat(match[1].replace(/,/g, '')) || 0;
        } else {
            fine = parseFloat(fineBadge.textContent.replace(/[^\d.]/g, '')) || 0;
        }
    }

    if (!isbn) {
        showError('Could not identify book ISBN to return.');
        return;
    }

    if (!confirm(`Return book ${isbn}?`)) return;

    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'return_book',
            book_isbn: isbn,
            condition: 'good',
            fine: String(fine)
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        if (data.success) {
            showSuccess(data.message || 'Book returned successfully.');
            // Refresh the page to update stats and remove returned book
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            showError(data.message || 'Return failed.');
        }
    }).catch(err => {
        console.error('Return failure:', err);
        const msg = err.message || 'Unknown error';
        if (msg.includes('Unauthorized')) {
            showError('Unauthorized or session invalid. Please log in again.');
        } else {
            showError(`Server error while returning: ${msg}. Please refresh and retry.`);
        }
    });
}

function handleStudentRenew(event) {
    const card = event.currentTarget.closest('.book-card');
    const isbn = card?.querySelector('.isbn')?.textContent.replace('ISBN:', '').trim();
    if (!isbn) {
        showError('Could not identify book ISBN to renew.');
        return;
    }

    if (!confirm(`Renew book ${isbn} for 2 days?`)) return;

    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'renew_loan',
            book_isbn: isbn,
            days: '2'
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        if (data.success) {
            showSuccess(data.message || 'Book renewed successfully.');
            setTimeout(() => window.location.reload(), 1000);
        } else {
            showError(data.message || 'Renewal request failed.');
        }
    }).catch(err => {
        console.error('Renewal failure:', err);
        const msg = err.message || 'Unknown error';
        if (msg.includes('Unauthorized')) {
            showError('Unauthorized or session invalid. Please log in again.');
        } else {
            showError(`Server error while requesting renewal: ${msg}. Please refresh and retry.`);
        }
    });
}

function submitStudentBorrow() {
    const isbnInput = document.getElementById('studentBorrowIsbn');
    const select = document.getElementById('availableBooksSelect');
    const reason = document.getElementById('studentBorrowReason')?.value.trim();

    // If user selected from dropdown, use that ISBN
    let isbn = isbnInput?.value.trim();
    if (select && select.value) {
        isbn = select.value;
        // Also update the input field
        if (isbnInput) isbnInput.value = isbn;
    }

    if (!isbn) {
        showError('Please enter ISBN or select a book from the dropdown.');
        return;
    }

    const submitBtn = document.querySelector('#borrowModal .btn-submit');
    showLoading(submitBtn);

    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'borrow_book',
            book_isbn: isbn,
            reason: reason || 'Student initiated borrow'
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        hideLoading(submitBtn);
        if (data.success) {
            showSuccess(data.message || 'Book borrowed successfully.');
            closeModal('borrowModal');
            document.getElementById('borrowForm')?.reset();
            // Refresh the page to update available books and stats
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            showError(data.message || 'Borrow failed.');
        }
    }).catch(err => {
        hideLoading(submitBtn);
        console.error('Borrow failure:', err);

        const msg = err.message || 'Unknown error';
        if (msg.includes('Unauthorized')) {
            showError('Unauthorized or session invalid. Please log in again.');
        } else if (msg.includes('Book not found')) {
            showError('Book not found. Please check the ISBN and try again.');
        } else if (msg.includes('not available') || msg.includes('no copies')) {
            showError('That book is currently unavailable. Please check the "Available Books" section below for books you can borrow right now.');
        } else if (msg.includes('outstanding fines')) {
            showError('You have outstanding fines. Please pay your fines before borrowing new books.');
        } else {
            showError(`Borrow failed: ${msg}`);
        }
    });
}

function borrowBook(button) {
    const isbn = button.getAttribute('data-isbn');
    if (!isbn) {
        showError('Could not identify book ISBN.');
        return;
    }

    showLoading(button);

    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'borrow_book',
            book_isbn: isbn,
            reason: 'Borrowed from available books section'
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        hideLoading(button);
        if (data.success) {
            showSuccess(data.message || 'Book borrowed successfully.');
            // Refresh the page to update available books
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            showError(data.message || 'Borrow failed.');
        }
    }).catch(err => {
        hideLoading(button);
        console.error('Borrow failure:', err);
        const msg = err.message || 'Unknown error';
        if (msg.includes('Unauthorized')) {
            showError('Unauthorized or session invalid. Please log in again.');
        } else if (msg.includes('Book not found')) {
            showError('Book not found. Please refresh the page and try again.');
        } else if (msg.includes('not available') || msg.includes('no copies')) {
            showError('That book is no longer available. Please refresh the page to see current available books.');
        } else if (msg.includes('outstanding fines')) {
            showError('You have outstanding fines. Please pay your fines before borrowing new books.');
        } else {
            showError(`Borrow failed: ${msg}`);
        }
    });
}

function handleBorrowAvailableFromHTML(isbn) {
    if (!isbn) {
        showError('Could not identify book ISBN.');
        return;
    }

    // Find the button element to show loading
    const btn = document.querySelector(`.btn-borrow-available[data-isbn="${isbn}"]`);
    if (btn) showLoading(btn);

    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'borrow_book',
            book_isbn: isbn,
            reason: 'Borrowed from available books section'
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        if (btn) hideLoading(btn);
        if (data.success) {
            showSuccess(data.message || 'Book borrowed successfully.');
            // Refresh the page to update available books
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            showError(data.message || 'Borrow failed.');
        }
    }).catch(err => {
        if (btn) hideLoading(btn);
        console.error('Borrow failure:', err);
        const msg = err.message || 'Unknown error';
        if (msg.includes('Unauthorized')) {
            showError('Unauthorized or session invalid. Please log in again.');
        } else if (msg.includes('Book not found')) {
            showError('Book not found. Please refresh the page and try again.');
        } else if (msg.includes('not available') || msg.includes('no copies')) {
            showError('That book is no longer available. Please refresh the page to see current available books.');
        } else if (msg.includes('outstanding fines')) {
            showError('You have outstanding fines. Please pay your fines before borrowing new books.');
        } else {
            showError(`Borrow failed: ${msg}`);
        }
    });
}

function handleBorrowAvailable(element, event) {
    const btn = element || event?.currentTarget || this;
    const isbn = btn?.dataset?.isbn;
    if (!isbn) {
        showError('Could not identify book ISBN.');
        return;
    }

    showLoading(btn);

    fetch('student_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'borrow_book',
            book_isbn: isbn,
            reason: 'Borrowed from available books section'
        })
    }).then(response => {
        if (!response.ok) {
            return response.text().then(text => {
                throw new Error(`HTTP ${response.status} ${response.statusText}: ${text}`);
            });
        }
        return response.json();
    }).then(data => {
        hideLoading(btn);
        if (data.success) {
            showSuccess(data.message || 'Book borrowed successfully.');
            // Refresh the page to update available books
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            showError(data.message || 'Borrow failed.');
        }
    }).catch(err => {
        hideLoading(btn);
        console.error('Borrow failure:', err);
        const msg = err.message || 'Unknown error';
        if (msg.includes('Unauthorized')) {
            showError('Unauthorized or session invalid. Please log in again.');
        } else if (msg.includes('Book not found')) {
            showError('Book not found. Please refresh the page and try again.');
        } else if (msg.includes('not available') || msg.includes('no copies')) {
            showError('That book is no longer available. Please refresh the page to see current available books.');
        } else if (msg.includes('outstanding fines')) {
            showError('You have outstanding fines. Please pay your fines before borrowing new books.');
        } else {
            showError(`Borrow failed: ${msg}`);
        }
    });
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
    }, 10);
    
    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

// ===== KEYBOARD SHORTCUTS =====
function handleKeyboardShortcuts(event) {
    if ((event.ctrlKey || event.metaKey) && event.key === 'k') {
        event.preventDefault();
        const searchInput = document.querySelector('.search-container input');
        if (searchInput) searchInput.focus();
    }
    
    if (event.key === 'Escape') {
        closeAllModals();
    }
}
