<?php
/**
 * Dashboard API Endpoint
 * Financial Tracker Application
 */

session_start();
require_once 'db_connect.php';

// Check authentication
if (!isset($_SESSION['user_id'])) {
    sendResponse(['success' => false, 'message' => 'Not authenticated'], 401);
}

$userId = $_SESSION['user_id'];

// Get current month and year
$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$currentYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

$response = [
    'success' => true,
    'data' => []
];

try {
    // 1. GET USER INFO
    $userQuery = "SELECT user_id, full_name, email, avatar_initials, member_since, 
                  notifications_enabled, dark_mode_enabled
                  FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($userQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $userResult = $stmt->get_result();
    $response['data']['user'] = $userResult->fetch_assoc();
    $stmt->close();

    // 2. GET TOTAL BALANCE (Main Wallet / Cash accounts)
    $balanceQuery = "SELECT COALESCE(SUM(current_balance), 0) as total FROM accounts 
                     WHERE user_id = ? AND account_type = 'cash' AND is_active = 1";
    $stmt = $conn->prepare($balanceQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $balanceResult = $stmt->get_result();
    $totalBalance = (float)$balanceResult->fetch_assoc()['total'];
    $response['data']['total_balance'] = $totalBalance;
    $stmt->close();

    // 3. GET MONTHLY INCOME
    $incomeQuery = "SELECT COALESCE(SUM(amount), 0) as total_income 
                    FROM transactions 
                    WHERE user_id = ? 
                    AND transaction_type = 'income'
                    AND MONTH(transaction_date) = ?
                    AND YEAR(transaction_date) = ?";
    $stmt = $conn->prepare($incomeQuery);
    $stmt->bind_param('iii', $userId, $currentMonth, $currentYear);
    $stmt->execute();
    $incomeResult = $stmt->get_result();
    $response['data']['monthly_income'] = (float)$incomeResult->fetch_assoc()['total_income'];
    $stmt->close();

    // 4. GET MONTHLY EXPENSES
    $expenseQuery = "SELECT COALESCE(SUM(amount), 0) as total_expenses 
                     FROM transactions 
                     WHERE user_id = ? 
                     AND transaction_type = 'expense'
                     AND MONTH(transaction_date) = ?
                     AND YEAR(transaction_date) = ?";
    $stmt = $conn->prepare($expenseQuery);
    $stmt->bind_param('iii', $userId, $currentMonth, $currentYear);
    $stmt->execute();
    $expenseResult = $stmt->get_result();
    $response['data']['monthly_expenses'] = (float)$expenseResult->fetch_assoc()['total_expenses'];
    $stmt->close();

    // 5. GET SPENDING BY CATEGORY WITH BUDGET PROGRESS
    $spendingQuery = "SELECT 
                        c.category_id,
                        c.category_name,
                        c.budget_limit,
                        c.icon_name,
                        COALESCE(SUM(t.amount), 0) as spent_amount
                      FROM categories c
                      LEFT JOIN transactions t ON c.category_id = t.category_id 
                        AND t.transaction_type = 'expense'
                        AND MONTH(t.transaction_date) = ?
                        AND YEAR(t.transaction_date) = ?
                      WHERE c.user_id = ? 
                        AND c.category_type = 'expense'
                        AND c.budget_limit IS NOT NULL
                        AND c.is_active = 1
                      GROUP BY c.category_id
                      ORDER BY spent_amount DESC";
    $stmt = $conn->prepare($spendingQuery);
    $stmt->bind_param('iii', $currentMonth, $currentYear, $userId);
    $stmt->execute();
    $spendingResult = $stmt->get_result();
    
    $spendingProgress = [];
    while ($row = $spendingResult->fetch_assoc()) {
        $budgetLimit = (float)$row['budget_limit'];
        $spentAmount = (float)$row['spent_amount'];
        $percentage = $budgetLimit > 0 ? round(($spentAmount / $budgetLimit) * 100) : 0;
        
        $spendingProgress[] = [
            'category_id' => (int)$row['category_id'],
            'category_name' => $row['category_name'],
            'icon_name' => $row['icon_name'],
            'budget_limit' => $budgetLimit,
            'spent_amount' => $spentAmount,
            'percentage' => $percentage
        ];
    }
    $response['data']['spending_progress'] = $spendingProgress;
    $stmt->close();

    // 6. GET RECENT TRANSACTIONS (5 Latest)
    $recentQuery = "SELECT 
                      t.transaction_id,
                      t.description,
                      t.amount,
                      t.transaction_type,
                      t.transaction_date,
                      c.category_name,
                      c.icon_name
                    FROM transactions t
                    JOIN categories c ON t.category_id = c.category_id
                    WHERE t.user_id = ?
                    ORDER BY t.transaction_date DESC, t.created_at DESC
                    LIMIT 5";
    $stmt = $conn->prepare($recentQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $recentResult = $stmt->get_result();
    
    $recentTransactions = [];
    while ($row = $recentResult->fetch_assoc()) {
        $recentTransactions[] = [
            'transaction_id' => (int)$row['transaction_id'],
            'description' => $row['description'],
            'amount' => (float)$row['amount'],
            'type' => $row['transaction_type'],
            'date' => $row['transaction_date'],
            'category_name' => $row['category_name'],
            'icon_name' => $row['icon_name']
        ];
    }
    $response['data']['recent_transactions'] = $recentTransactions;
    $stmt->close();

    // 7. GET UNREAD NOTIFICATIONS COUNT
    $notifQuery = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
    $stmt = $conn->prepare($notifQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $response['data']['unread_notifications'] = (int)$stmt->get_result()->fetch_assoc()['count'];
    $stmt->close();

} catch (Exception $e) {
    $response = [
        'success' => false,
        'error' => 'Error fetching dashboard data: ' . $e->getMessage()
    ];
}

$conn->close();
sendResponse($response);
?>