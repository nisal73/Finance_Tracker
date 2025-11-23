/**
 * Financial Tracker v2 - Main Application JavaScript
 */

// =============================================
// CONFIGURATION
// =============================================
const API_BASE = './api/';
const VIEWS = ['home', 'stats', 'wallet', 'profile'];

// =============================================
// STATE
// =============================================
let currentView = 'home';
let userData = null;
let currentTransactionType = 'expense';
let statsData = null;
let editingAccountId = null;

// =============================================
// INITIALIZATION
// =============================================
document.addEventListener('DOMContentLoaded', () => {
    checkAuthStatus();
    setupEventListeners();
});

function setupEventListeners() {
    // Sidebar navigation
    document.querySelectorAll('.sidebar-nav .nav-item').forEach(item => {
        item.addEventListener('click', () => {
            const view = item.dataset.view;
            if (view) loadView(view);
        });
    });

    // Account type change for credit limit
    const accType = document.getElementById('acc-type');
    if (accType) {
        accType.addEventListener('change', (e) => {
            const creditGroup = document.querySelector('.credit-limit-group');
            creditGroup.style.display = e.target.value === 'credit' ? 'block' : 'none';
        });
    }

    // Close modals on outside click
    document.querySelectorAll('.modal').forEach(modal => {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal(modal.id);
        });
    });

    // Set default date for transaction
    const txnDate = document.getElementById('txn-date');
    if (txnDate) txnDate.value = new Date().toISOString().split('T')[0];
}

// =============================================
// AUTHENTICATION
// =============================================
async function checkAuthStatus() {
    try {
        const response = await fetch(`${API_BASE}api_auth.php?action=check`);
        const data = await response.json();
        
        if (data.success && data.logged_in) {
            userData = data.user;
            showApp();
            loadView('home');
            loadNotificationCount();
            checkDarkMode();
        } else {
            showAuth();
        }
    } catch (error) {
        console.error('Auth check failed:', error);
        showAuth();
    }
}

function showAuth() {
    document.getElementById('auth-container').style.display = 'flex';
    document.getElementById('app-container').style.display = 'none';
}

function showApp() {
    document.getElementById('auth-container').style.display = 'none';
    document.getElementById('app-container').style.display = 'flex';
    if (userData) {
        document.getElementById('user-name').textContent = userData.full_name;
    }
}

function showLogin() {
    document.getElementById('login-form').style.display = 'block';
    document.getElementById('register-form').style.display = 'none';
    document.getElementById('auth-error').textContent = '';
}

function showRegister() {
    document.getElementById('login-form').style.display = 'none';
    document.getElementById('register-form').style.display = 'block';
    document.getElementById('auth-error').textContent = '';
}

async function handleLogin() {
    const email = document.getElementById('login-email').value.trim();
    const password = document.getElementById('login-password').value;
    const errorEl = document.getElementById('auth-error');
    
    if (!email || !password) {
        errorEl.textContent = 'Please fill in all fields';
        return;
    }
    
    try {
        const response = await fetch(`${API_BASE}api_auth.php?action=login`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email, password })
        });
        const data = await response.json();
        
        if (data.success) {
            userData = data.user;
            showApp();
            loadView('home');
            loadNotificationCount();
            showToast('Welcome back!', 'success');
        } else {
            errorEl.textContent = data.message;
        }
    } catch (error) {
        errorEl.textContent = 'Login failed. Please try again.';
    }
}

async function handleRegister() {
    const fullName = document.getElementById('register-name').value.trim();
    const email = document.getElementById('register-email').value.trim();
    const password = document.getElementById('register-password').value;
    const confirmPassword = document.getElementById('register-confirm').value;
    const errorEl = document.getElementById('auth-error');
    
    if (!fullName || !email || !password || !confirmPassword) {
        errorEl.textContent = 'Please fill in all fields';
        return;
    }
    
    try {
        const response = await fetch(`${API_BASE}api_auth.php?action=register`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ full_name: fullName, email, password, confirm_password: confirmPassword })
        });
        const data = await response.json();
        
        if (data.success) {
            showToast('Registration successful! Please login.', 'success');
            showLogin();
        } else {
            errorEl.textContent = data.message;
        }
    } catch (error) {
        errorEl.textContent = 'Registration failed. Please try again.';
    }
}

async function handleLogout() {
    try {
        await fetch(`${API_BASE}api_auth.php?action=logout`);
        userData = null;
        showAuth();
        showToast('Logged out successfully');
    } catch (error) {
        console.error('Logout failed:', error);
    }
}

// =============================================
// VIEW MANAGEMENT
// =============================================
async function loadView(viewName) {
    const mainContent = document.getElementById('main-content');
    currentView = viewName;
    
    // Update sidebar navigation
    document.querySelectorAll('.sidebar-nav .nav-item').forEach(item => {
        item.classList.toggle('active', item.dataset.view === viewName);
    });
    
    // Show loading
    mainContent.innerHTML = '<div class="loading"></div>';
    
    // Load template
    const template = document.getElementById(`${viewName}-template`);
    if (!template) {
        mainContent.innerHTML = '<p>View not found</p>';
        return;
    }
    
    const content = template.content.cloneNode(true);
    mainContent.innerHTML = '';
    mainContent.appendChild(content);
    
    // Load data
    switch (viewName) {
        case 'home': await loadDashboardData(); break;
        case 'stats': await loadStatsData(); break;
        case 'wallet': await loadWalletData(); break;
        case 'profile': await loadProfileData(); break;
    }
}

function navigateView(direction) {
    const currentIndex = VIEWS.indexOf(currentView);
    let newIndex;
    
    if (direction === 'next') {
        newIndex = (currentIndex + 1) % VIEWS.length;
    } else {
        newIndex = (currentIndex - 1 + VIEWS.length) % VIEWS.length;
    }
    
    loadView(VIEWS[newIndex]);
}

// =============================================
// DASHBOARD
// =============================================
async function loadDashboardData() {
    try {
        const response = await fetch(`${API_BASE}api_dashboard.php`);
        const result = await response.json();
        
        if (!result.success) {
            if (result.message === 'Not authenticated') {
                showAuth();
                return;
            }
            throw new Error(result.error);
        }
        
        const data = result.data;
        
        if (data.user) {
            userData = data.user;
            document.getElementById('user-name').textContent = data.user.full_name;
        }
        
        document.getElementById('total-balance').textContent = formatCurrency(data.total_balance);
        document.getElementById('monthly-income').textContent = formatCurrency(data.monthly_income);
        document.getElementById('monthly-expenses').textContent = formatCurrency(data.monthly_expenses);
        
        renderSpendingProgress(data.spending_progress);
        renderTransactions(data.recent_transactions, 'recent-transactions');
        
        // Update notification badge
        updateNotificationBadge(data.unread_notifications);
        
    } catch (error) {
        console.error('Dashboard error:', error);
    }
}

function renderSpendingProgress(spending) {
    const container = document.getElementById('spending-list');
    if (!container || !spending) return;
    
    if (spending.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-chart-pie"></i><p>No spending data yet</p></div>';
        return;
    }
    
    container.innerHTML = spending.map(item => `
        <div class="spending-item">
            <div class="spending-header">
                <span class="spending-name">
                    <span class="dot"></span>
                    ${item.category_name}
                </span>
                <span class="spending-amount">Rs. ${formatNumber(item.spent_amount)} / Rs. ${formatNumber(item.budget_limit)}</span>
            </div>
            <div class="progress-bar">
                <div class="progress-fill" style="width: ${Math.min(item.percentage, 100)}%"></div>
            </div>
            <div class="progress-percent">${item.percentage}% used</div>
        </div>
    `).join('');
}

function renderTransactions(transactions, containerId) {
    const container = document.getElementById(containerId);
    if (!container) return;
    
    if (!transactions || transactions.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-receipt"></i><p>No transactions yet</p></div>';
        return;
    }
    
    container.innerHTML = transactions.map(txn => `
        <div class="transaction-item">
            <div class="transaction-icon ${txn.type}">
                <i class="fas ${getCategoryIcon(txn.icon_name)}"></i>
            </div>
            <div class="transaction-info">
                <div class="transaction-title">${txn.description}</div>
                <div class="transaction-date">${formatDate(txn.date)}</div>
            </div>
            <div class="transaction-amount ${txn.type}">
                ${txn.type === 'income' ? '+' : '-'}Rs. ${formatNumber(txn.amount)}
            </div>
        </div>
    `).join('');
}

// =============================================
// STATISTICS
// =============================================
async function loadStatsData() {
    try {
        const response = await fetch(`${API_BASE}api_stats.php`);
        const result = await response.json();
        
        if (!result.success) throw new Error(result.error);
        
        statsData = result.data;
        
        document.getElementById('stats-income').textContent = formatCurrency(statsData.monthly_income);
        document.getElementById('stats-expenses').textContent = formatCurrency(statsData.monthly_expenses);
        document.getElementById('stats-savings').textContent = formatCurrency(statsData.savings);
        document.getElementById('stats-avg-daily').textContent = formatCurrency(statsData.avg_daily_spending);
        
        const incomeChange = document.getElementById('income-change');
        incomeChange.textContent = `${statsData.income_change >= 0 ? '+' : ''}${statsData.income_change}% from last month`;
        incomeChange.className = `stat-change ${statsData.income_change >= 0 ? 'positive' : 'negative'}`;
        
        const expenseChange = document.getElementById('expense-change');
        expenseChange.textContent = `${statsData.expense_change >= 0 ? '+' : ''}${statsData.expense_change}% from last month`;
        expenseChange.className = `stat-change ${statsData.expense_change >= 0 ? 'negative' : 'positive'}`;
        
        document.getElementById('savings-percent').textContent = `${statsData.savings_percentage}% saved`;
        
        renderPieChart(statsData.all_category_spending || statsData.top_spending);
        renderTopSpending(statsData.top_spending);
        
    } catch (error) {
        console.error('Stats error:', error);
    }
}

function switchStatsTab(tab) {
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.tab === tab);
    });
    
    document.getElementById('category-chart').style.display = tab === 'category' ? 'block' : 'none';
    document.getElementById('trend-chart').style.display = tab === 'trend' ? 'block' : 'none';
    
    if (tab === 'trend' && statsData) {
        renderLineChart(statsData.monthly_trend);
    }
}

function renderPieChart(spending) {
    const container = document.getElementById('pie-chart');
    if (!container || !spending || spending.length === 0) {
        container.innerHTML = '<div class="empty-state"><p>No data available</p></div>';
        return;
    }
    
    const colors = ['#D97706', '#F59E0B', '#FBBF24', '#FCD34D', '#FDE68A', '#FEF3C7'];
    const total = spending.reduce((sum, item) => sum + (item.total_spent || 0), 0);
    
    if (total === 0) {
        container.innerHTML = '<div class="empty-state"><p>No spending data</p></div>';
        return;
    }
    
    const size = 200, cx = size/2, cy = size/2, radius = 80;
    let cumulative = 0;
    
    let svg = `<svg width="${size}" height="${size}" viewBox="0 0 ${size} ${size}">`;
    
    spending.forEach((item, i) => {
        const percent = (item.total_spent || 0) / total;
        if (percent === 0) return;
        
        const startAngle = cumulative * 360;
        cumulative += percent;
        const endAngle = cumulative * 360;
        
        const startRad = (startAngle - 90) * Math.PI / 180;
        const endRad = (endAngle - 90) * Math.PI / 180;
        
        const x1 = cx + radius * Math.cos(startRad);
        const y1 = cy + radius * Math.sin(startRad);
        const x2 = cx + radius * Math.cos(endRad);
        const y2 = cy + radius * Math.sin(endRad);
        
        const largeArc = percent > 0.5 ? 1 : 0;
        
        svg += `<path d="M ${cx} ${cy} L ${x1} ${y1} A ${radius} ${radius} 0 ${largeArc} 1 ${x2} ${y2} Z" 
                      fill="${colors[i % colors.length]}" stroke="white" stroke-width="2"/>`;
    });
    
    svg += '</svg>';
    container.innerHTML = svg;
}

function renderLineChart(trendData) {
    const container = document.getElementById('line-chart');
    if (!container || !trendData || trendData.length === 0) {
        container.innerHTML = '<div class="empty-state"><p>No trend data available</p></div>';
        return;
    }
    
    const width = 500, height = 250, padding = 50;
    const chartWidth = width - padding * 2;
    const chartHeight = height - padding * 2;
    
    const maxValue = Math.max(...trendData.flatMap(d => [d.income, d.expenses])) || 1;
    const xStep = chartWidth / (trendData.length - 1 || 1);
    
    const getY = (val) => padding + chartHeight - (val / maxValue) * chartHeight;
    
    let incomePath = `M ${padding} ${getY(trendData[0].income)}`;
    let expensePath = `M ${padding} ${getY(trendData[0].expenses)}`;
    
    trendData.forEach((d, i) => {
        const x = padding + i * xStep;
        incomePath += ` L ${x} ${getY(d.income)}`;
        expensePath += ` L ${x} ${getY(d.expenses)}`;
    });
    
    let svg = `<svg width="${width}" height="${height}" viewBox="0 0 ${width} ${height}">`;
    
    // Grid lines
    for (let i = 0; i <= 4; i++) {
        const y = padding + (chartHeight / 4) * i;
        svg += `<line x1="${padding}" y1="${y}" x2="${width-padding}" y2="${y}" stroke="#E2E8F0" stroke-dasharray="4"/>`;
    }
    
    // Lines
    svg += `<path d="${incomePath}" fill="none" stroke="#FBBF24" stroke-width="3"/>`;
    svg += `<path d="${expensePath}" fill="none" stroke="#EF4444" stroke-width="3"/>`;
    
    // Points and labels
    trendData.forEach((d, i) => {
        const x = padding + i * xStep;
        svg += `<circle cx="${x}" cy="${getY(d.income)}" r="5" fill="#FBBF24"/>`;
        svg += `<circle cx="${x}" cy="${getY(d.expenses)}" r="5" fill="#EF4444"/>`;
        svg += `<text x="${x}" y="${height - 15}" text-anchor="middle" font-size="12" fill="#64748B">${d.month}</text>`;
    });
    
    svg += '</svg>';
    svg += `<div class="chart-legend">
        <div class="legend-item"><div class="legend-dot income"></div>Income</div>
        <div class="legend-item"><div class="legend-dot expense"></div>Expenses</div>
    </div>`;
    
    container.innerHTML = svg;
}

function renderTopSpending(spending) {
    const container = document.getElementById('top-spending-list');
    if (!container) return;
    
    if (!spending || spending.length === 0) {
        container.innerHTML = '<div class="empty-state"><p>No spending data</p></div>';
        return;
    }
    
    container.innerHTML = spending.map(item => `
        <div class="top-spending-item">
            <div class="spending-rank">#${item.rank}</div>
            <div class="spending-details">
                <div class="spending-cat-name">${item.category_name}</div>
                <div class="spending-percent">${item.percentage}% of total</div>
            </div>
            <div class="spending-total">Rs. ${formatNumber(item.total_spent)}</div>
        </div>
    `).join('');
}

// =============================================
// WALLET
// =============================================
async function loadWalletData() {
    try {
        const response = await fetch(`${API_BASE}api_wallet.php`);
        const result = await response.json();
        
        if (!result.success) throw new Error(result.error);
        
        const data = result.data;
        
        document.getElementById('net-worth').textContent = formatCurrency(data.total_net_worth);
        renderAccounts(data.accounts);
        renderTransactions(data.recent_activity, 'wallet-activity');
        
    } catch (error) {
        console.error('Wallet error:', error);
    }
}

function renderAccounts(accounts) {
    const container = document.getElementById('accounts-list');
    if (!container) return;
    
    if (!accounts || accounts.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-wallet"></i><p>No accounts yet</p></div>';
        return;
    }
    
    const typeLabels = { cash: 'Cash', bank: 'Bank', credit: 'Credit' };
    
    container.innerHTML = accounts.map(acc => `
        <div class="account-card ${acc.account_type}">
            <div class="account-icon">
                <i class="fas ${getCategoryIcon(acc.icon_name)}"></i>
            </div>
            <div class="account-info">
                <div class="account-name">${acc.account_name}</div>
                <div class="account-type">${typeLabels[acc.account_type]}</div>
            </div>
            <div class="account-balance">
                Rs. ${formatNumber(acc.current_balance)}
                ${acc.is_credit ? '<small>Due</small>' : ''}
            </div>
        </div>
    `).join('');
}

// =============================================
// PROFILE
// =============================================
async function loadProfileData() {
    try {
        const response = await fetch(`${API_BASE}api_preferences.php?action=get`);
        const result = await response.json();
        
        if (!result.success) throw new Error(result.error);
        
        const data = result.data;
        
        document.getElementById('profile-name').textContent = data.full_name || 'User';
        document.getElementById('profile-email').textContent = data.email || '';
        document.getElementById('profile-avatar').textContent = data.avatar_initials || 'U';
        
        if (data.member_since) {
            const date = new Date(data.member_since);
            document.getElementById('profile-member').textContent = 
                `Member since ${date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' })}`;
        }
        
        document.getElementById('total-transactions').textContent = data.transaction_count || 0;
        document.getElementById('total-categories').textContent = data.category_count || 0;
        document.getElementById('total-accounts').textContent = data.account_count || 0;
        
        document.getElementById('notifications-toggle').checked = data.notifications_enabled == 1;
        document.getElementById('darkmode-toggle').checked = data.dark_mode_enabled == 1;
        
        // Store for edit profile
        userData = { ...userData, ...data };
        
    } catch (error) {
        console.error('Profile error:', error);
    }
}

// =============================================
// MODALS & FORMS
// =============================================
function openModal(modalId) {
    document.getElementById(modalId).classList.add('active');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('active');
}

// Add Transaction
async function openAddTransaction() {
    currentTransactionType = 'expense';
    document.querySelectorAll('.type-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.type === 'expense');
    });
    
    document.getElementById('txn-amount').value = '';
    document.getElementById('txn-description').value = '';
    document.getElementById('txn-notes').value = '';
    document.getElementById('txn-date').value = new Date().toISOString().split('T')[0];
    
    await loadTransactionCategories('expense');
    await loadTransactionAccounts();
    
    openModal('transaction-modal');
}

function setTransactionType(type) {
    currentTransactionType = type;
    document.querySelectorAll('.type-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.type === type);
    });
    loadTransactionCategories(type);
}

async function loadTransactionCategories(type) {
    try {
        const response = await fetch(`${API_BASE}api_transactions.php?action=get_categories&type=${type}`);
        const result = await response.json();
        
        const select = document.getElementById('txn-category');
        select.innerHTML = result.data.map(cat => 
            `<option value="${cat.category_id}">${cat.category_name}</option>`
        ).join('');
    } catch (error) {
        console.error('Load categories error:', error);
    }
}

async function loadTransactionAccounts() {
    try {
        const response = await fetch(`${API_BASE}api_transactions.php?action=get_accounts`);
        const result = await response.json();
        
        const select = document.getElementById('txn-account');
        select.innerHTML = result.data.map(acc => 
            `<option value="${acc.account_id}">${acc.account_name}</option>`
        ).join('');
    } catch (error) {
        console.error('Load accounts error:', error);
    }
}

async function saveTransaction() {
    const amount = parseFloat(document.getElementById('txn-amount').value);
    const description = document.getElementById('txn-description').value.trim();
    const categoryId = document.getElementById('txn-category').value;
    const accountId = document.getElementById('txn-account').value;
    const date = document.getElementById('txn-date').value;
    const notes = document.getElementById('txn-notes').value.trim();
    
    if (!amount || amount <= 0 || !description) {
        showToast('Please fill in all required fields', 'error');
        return;
    }
    
    try {
        const response = await fetch(`${API_BASE}api_transactions.php?action=add`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                type: currentTransactionType,
                amount, description,
                category_id: categoryId,
                account_id: accountId,
                date, notes
            })
        });
        
        const result = await response.json();
        
        if (result.success) {
            closeModal('transaction-modal');
            showToast('Transaction added successfully', 'success');
            loadView(currentView);
        } else {
            showToast(result.message, 'error');
        }
    } catch (error) {
        showToast('Failed to save transaction', 'error');
    }
}

// Add Account
function openAddAccount() {
    editingAccountId = null;
    document.getElementById('account-modal-title').textContent = 'Add Account';
    document.getElementById('acc-name').value = '';
    document.getElementById('acc-type').value = 'cash';
    document.getElementById('acc-balance').value = '';
    document.getElementById('acc-credit-limit').value = '';
    document.querySelector('.credit-limit-group').style.display = 'none';
    openModal('account-modal');
}

async function saveAccount() {
    const name = document.getElementById('acc-name').value.trim();
    const type = document.getElementById('acc-type').value;
    const balance = parseFloat(document.getElementById('acc-balance').value) || 0;
    const creditLimit = parseFloat(document.getElementById('acc-credit-limit').value) || null;
    
    if (!name) {
        showToast('Please enter account name', 'error');
        return;
    }
    
    try {
        const response = await fetch(`${API_BASE}api_accounts.php?action=add`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                account_name: name,
                account_type: type,
                initial_balance: balance,
                credit_limit: type === 'credit' ? creditLimit : null
            })
        });
        
        const result = await response.json();
        
        if (result.success) {
            closeModal('account-modal');
            showToast('Account created successfully', 'success');
            loadView('wallet');
        } else {
            showToast(result.message, 'error');
        }
    } catch (error) {
        showToast('Failed to create account', 'error');
    }
}

// Add Money
async function openAddMoney() {
    try {
        const response = await fetch(`${API_BASE}api_transactions.php?action=get_accounts`);
        const result = await response.json();
        
        const select = document.getElementById('addmoney-account');
        select.innerHTML = result.data.map(acc => 
            `<option value="${acc.account_id}">${acc.account_name}</option>`
        ).join('');
        
        document.getElementById('addmoney-amount').value = '';
        document.getElementById('addmoney-description').value = '';
        openModal('addmoney-modal');
    } catch (error) {
        showToast('Failed to load accounts', 'error');
    }
}

async function addMoneyToAccount() {
    const accountId = document.getElementById('addmoney-account').value;
    const amount = parseFloat(document.getElementById('addmoney-amount').value);
    const description = document.getElementById('addmoney-description').value.trim() || 'Money Added';
    
    if (!amount || amount <= 0) {
        showToast('Please enter a valid amount', 'error');
        return;
    }
    
    try {
        const response = await fetch(`${API_BASE}api_accounts.php?action=add_money`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ account_id: accountId, amount, description })
        });
        
        const result = await response.json();
        
        if (result.success) {
            closeModal('addmoney-modal');
            showToast('Money added successfully', 'success');
            loadView('wallet');
        } else {
            showToast(result.message, 'error');
        }
    } catch (error) {
        showToast('Failed to add money', 'error');
    }
}

// Manage Accounts
async function openManageAccounts() {
    try {
        const response = await fetch(`${API_BASE}api_accounts.php?action=list`);
        const result = await response.json();
        
        const container = document.getElementById('manage-accounts-list');
        container.innerHTML = result.data.map(acc => `
            <div class="account-manage-item">
                <div class="acc-info">
                    <div class="acc-icon"><i class="fas ${getCategoryIcon(acc.icon_name)}"></i></div>
                    <div>
                        <div style="font-weight:500">${acc.account_name}</div>
                        <div style="font-size:13px;color:var(--text-light)">Rs. ${formatNumber(acc.current_balance)}</div>
                    </div>
                </div>
                <div class="acc-actions">
                    <button class="delete-acc" onclick="deleteAccount(${acc.account_id})"><i class="fas fa-trash"></i></button>
                </div>
            </div>
        `).join('');
        
        openModal('manage-accounts-modal');
    } catch (error) {
        showToast('Failed to load accounts', 'error');
    }
}

async function deleteAccount(accountId) {
    if (!confirm('Are you sure you want to delete this account?')) return;
    
    try {
        const response = await fetch(`${API_BASE}api_accounts.php?action=delete`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ account_id: accountId })
        });
        
        const result = await response.json();
        
        if (result.success) {
            showToast(result.message, 'success');
            openManageAccounts();
            loadView('wallet');
        } else {
            showToast(result.message, 'error');
        }
    } catch (error) {
        showToast('Failed to delete account', 'error');
    }
}

// =============================================
// NOTIFICATIONS
// =============================================
async function loadNotificationCount() {
    try {
        const response = await fetch(`${API_BASE}api_notifications.php?action=unread_count`);
        const result = await response.json();
        updateNotificationBadge(result.unread_count || 0);
    } catch (error) {
        console.error('Notification count error:', error);
    }
}

function updateNotificationBadge(count) {
    const badge = document.getElementById('notif-badge');
    if (badge) {
        badge.textContent = count > 9 ? '9+' : count;
        badge.style.display = count > 0 ? 'flex' : 'none';
    }
}

async function openNotifications() {
    try {
        const response = await fetch(`${API_BASE}api_notifications.php?action=list`);
        const result = await response.json();
        
        const container = document.getElementById('notifications-list');
        
        if (!result.data || result.data.length === 0) {
            container.innerHTML = '<div class="empty-state"><i class="fas fa-bell-slash"></i><p>No notifications</p></div>';
        } else {
            container.innerHTML = result.data.map(notif => `
                <div class="notification-item ${notif.is_read ? '' : 'unread'}" onclick="markNotificationRead(${notif.notification_id})">
                    <div class="notif-icon ${notif.type}">
                        <i class="fas ${getNotifIcon(notif.type)}"></i>
                    </div>
                    <div class="notif-content">
                        <div class="notif-title">${notif.title}</div>
                        <div class="notif-message">${notif.message}</div>
                        <div class="notif-time">${notif.time_ago}</div>
                    </div>
                </div>
            `).join('');
        }
        
        openModal('notification-modal');
    } catch (error) {
        showToast('Failed to load notifications', 'error');
    }
}

function getNotifIcon(type) {
    const icons = { info: 'fa-info', warning: 'fa-exclamation', success: 'fa-check', alert: 'fa-bell' };
    return icons[type] || 'fa-bell';
}

async function markNotificationRead(notifId) {
    try {
        await fetch(`${API_BASE}api_notifications.php?action=mark_read`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ notification_id: notifId })
        });
        loadNotificationCount();
    } catch (error) {
        console.error('Mark read error:', error);
    }
}

async function markAllNotificationsRead() {
    try {
        await fetch(`${API_BASE}api_notifications.php?action=mark_all_read`, { method: 'POST' });
        loadNotificationCount();
        closeModal('notification-modal');
        showToast('All notifications marked as read', 'success');
    } catch (error) {
        showToast('Failed to mark notifications', 'error');
    }
}

// =============================================
// PROFILE SETTINGS
// =============================================
function openEditProfile() {
    if (userData) {
        document.getElementById('edit-fullname').value = userData.full_name || '';
        document.getElementById('edit-email').value = userData.email || '';
        document.getElementById('edit-phone').value = userData.phone || '';
        document.getElementById('edit-address').value = userData.address || '';
    }
    openModal('edit-profile-modal');
}

async function saveProfile() {
    const fullName = document.getElementById('edit-fullname').value.trim();
    const email = document.getElementById('edit-email').value.trim();
    const phone = document.getElementById('edit-phone').value.trim();
    const address = document.getElementById('edit-address').value.trim();
    
    if (!fullName || !email) {
        showToast('Name and email are required', 'error');
        return;
    }
    
    try {
        const response = await fetch(`${API_BASE}api_auth.php?action=update_profile`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ full_name: fullName, email, phone, address })
        });
        
        const result = await response.json();
        
        if (result.success) {
            closeModal('edit-profile-modal');
            showToast('Profile updated successfully', 'success');
            loadView('profile');
            document.getElementById('user-name').textContent = fullName;
        } else {
            showToast(result.message, 'error');
        }
    } catch (error) {
        showToast('Failed to update profile', 'error');
    }
}

async function toggleNotifications() {
    try {
        const response = await fetch(`${API_BASE}api_preferences.php?action=toggle_notifications`, { method: 'POST' });
        const result = await response.json();
        showToast(result.notifications_enabled ? 'Notifications enabled' : 'Notifications disabled', 'success');
    } catch (error) {
        showToast('Failed to toggle notifications', 'error');
    }
}

async function toggleDarkMode() {
    try {
        const response = await fetch(`${API_BASE}api_preferences.php?action=toggle_theme`, { method: 'POST' });
        const result = await response.json();
        
        if (result.dark_mode) {
            document.body.classList.add('dark-mode');
        } else {
            document.body.classList.remove('dark-mode');
        }
        
        showToast(result.dark_mode ? 'Dark mode enabled' : 'Light mode enabled', 'success');
    } catch (error) {
        showToast('Failed to toggle theme', 'error');
    }
}

function checkDarkMode() {
    if (userData && userData.dark_mode_enabled == 1) {
        document.body.classList.add('dark-mode');
    }
}

// Settings modals
function openPersonalInfo() {
    openEditProfile();
}

function openAppSettings() {
    document.getElementById('settings-modal-title').textContent = 'App Settings';
    document.getElementById('settings-modal-body').innerHTML = `
        <div class="form-group">
            <label>Currency</label>
            <select id="setting-currency">
                <option value="Rs.">Sri Lankan Rupee (Rs.)</option>
                <option value="$">US Dollar ($)</option>
                <option value="€">Euro (€)</option>
            </select>
        </div>
        <div class="form-group">
            <label>Date Format</label>
            <select id="setting-date-format">
                <option value="M d, Y">Oct 12, 2025</option>
                <option value="d/m/Y">12/10/2025</option>
                <option value="Y-m-d">2025-10-12</option>
            </select>
        </div>
        <p style="color:var(--text-light);font-size:13px;margin-top:20px;">More settings coming soon...</p>
    `;
    openModal('settings-modal');
}

function openSecuritySettings() {
    document.getElementById('settings-modal-title').textContent = 'Security & Privacy';
    document.getElementById('settings-modal-body').innerHTML = `
        <div class="settings-item" onclick="closeModal('settings-modal');openModal('password-modal');" style="cursor:pointer;">
            <div class="settings-info">
                <i class="fas fa-key"></i>
                <div>
                    <span class="settings-label">Change Password</span>
                    <span class="settings-desc">Update your password</span>
                </div>
            </div>
            <i class="fas fa-chevron-right"></i>
        </div>
        <div class="settings-item">
            <div class="settings-info">
                <i class="fas fa-shield-alt"></i>
                <div>
                    <span class="settings-label">Two-Factor Authentication</span>
                    <span class="settings-desc">Coming soon</span>
                </div>
            </div>
        </div>
        <div class="settings-item">
            <div class="settings-info">
                <i class="fas fa-download"></i>
                <div>
                    <span class="settings-label">Export Data</span>
                    <span class="settings-desc">Download your financial data</span>
                </div>
            </div>
        </div>
    `;
    openModal('settings-modal');
}

function openHelpSupport() {
    document.getElementById('settings-modal-title').textContent = 'Help & Support';
    document.getElementById('settings-modal-body').innerHTML = `
        <div class="settings-item">
            <div class="settings-info">
                <i class="fas fa-book"></i>
                <div>
                    <span class="settings-label">User Guide</span>
                    <span class="settings-desc">Learn how to use Finance Tracker</span>
                </div>
            </div>
        </div>
        <div class="settings-item">
            <div class="settings-info">
                <i class="fas fa-question-circle"></i>
                <div>
                    <span class="settings-label">FAQ</span>
                    <span class="settings-desc">Frequently asked questions</span>
                </div>
            </div>
        </div>
        <div class="settings-item">
            <div class="settings-info">
                <i class="fas fa-envelope"></i>
                <div>
                    <span class="settings-label">Contact Support</span>
                    <span class="settings-desc">support@financetracker.com</span>
                </div>
            </div>
        </div>
        <div style="text-align:center;margin-top:24px;color:var(--text-light);">
            <p>Finance Tracker v2.0</p>
            <p style="font-size:12px;">© 2025 All rights reserved</p>
        </div>
    `;
    openModal('settings-modal');
}

async function changePassword() {
    const current = document.getElementById('current-password').value;
    const newPass = document.getElementById('new-password').value;
    const confirm = document.getElementById('confirm-new-password').value;
    
    if (!current || !newPass || !confirm) {
        showToast('All fields are required', 'error');
        return;
    }
    
    if (newPass !== confirm) {
        showToast('New passwords do not match', 'error');
        return;
    }
    
    try {
        const response = await fetch(`${API_BASE}api_auth.php?action=change_password`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ current_password: current, new_password: newPass, confirm_password: confirm })
        });
        
        const result = await response.json();
        
        if (result.success) {
            closeModal('password-modal');
            document.getElementById('current-password').value = '';
            document.getElementById('new-password').value = '';
            document.getElementById('confirm-new-password').value = '';
            showToast('Password changed successfully', 'success');
        } else {
            showToast(result.message, 'error');
        }
    } catch (error) {
        showToast('Failed to change password', 'error');
    }
}

// =============================================
// UTILITY FUNCTIONS
// =============================================
function formatCurrency(amount) {
    return 'Rs. ' + formatNumber(amount);
}

function formatNumber(num) {
    return Math.abs(num).toLocaleString('en-IN');
}

function formatDate(dateStr) {
    const date = new Date(dateStr);
    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function getCategoryIcon(iconName) {
    const icons = {
        'utensils': 'fa-utensils', 'shopping-cart': 'fa-shopping-cart', 'car': 'fa-car',
        'film': 'fa-film', 'home': 'fa-home', 'zap': 'fa-bolt', 'plane': 'fa-plane',
        'briefcase': 'fa-briefcase', 'laptop': 'fa-laptop', 'trending-up': 'fa-chart-line',
        'wallet': 'fa-wallet', 'building': 'fa-building', 'credit-card': 'fa-credit-card'
    };
    return icons[iconName] || 'fa-tag';
}

function showToast(message, type = '') {
    const toast = document.getElementById('toast');
    toast.textContent = message;
    toast.className = `toast ${type} show`;
    setTimeout(() => toast.classList.remove('show'), 3000);
}