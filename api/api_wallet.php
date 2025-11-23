<?php
/**
 * Wallet API Endpoint
 * Financial Tracker Application
 */

session_start();
require_once 'db_connect.php';

// Check authentication
if (!isset($_SESSION['user_id'])) {
    sendResponse(['success' => false, 'message' => 'Not authenticated'], 401);
}

$userId = $_SESSION['user_id'];

$response = ['success' => true, 'data' => []];

try {
    // 1. GET ALL ACCOUNTS
    $accountsQuery = "SELECT 
                        account_id,
                        account_name,
                        account_type,
                        current_balance,
                        credit_limit,
                        icon_name,
                        color_code
                      FROM accounts 
                      WHERE user_id = ? AND is_active = 1
                      ORDER BY 
                        CASE account_type 
                          WHEN 'cash' THEN 1 
                          WHEN 'bank' THEN 2 
                          WHEN 'credit' THEN 3 
                        END";
    $stmt = $conn->prepare($accountsQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $accountsResult = $stmt->get_result();
    
    $accounts = [];
    $totalNetWorth = 0;
    
    while ($row = $accountsResult->fetch_assoc()) {
        $balance = (float)$row['current_balance'];
        $accountType = $row['account_type'];
        
        if ($accountType === 'credit') {
            $totalNetWorth -= $balance;
        } else {
            $totalNetWorth += $balance;
        }
        
        $accounts[] = [
            'account_id' => (int)$row['account_id'],
            'account_name' => $row['account_name'],
            'account_type' => $accountType,
            'current_balance' => $balance,
            'credit_limit' => $row['credit_limit'] ? (float)$row['credit_limit'] : null,
            'icon_name' => $row['icon_name'],
            'color_code' => $row['color_code'],
            'is_credit' => $accountType === 'credit'
        ];
    }
    
    $response['data']['accounts'] = $accounts;
    $response['data']['total_net_worth'] = $totalNetWorth;
    $response['data']['account_count'] = count($accounts);
    $stmt->close();

    // 2. GET RECENT ACTIVITY (Last 10 transactions)
    $activityQuery = "SELECT 
                        t.transaction_id,
                        t.description,
                        t.amount,
                        t.transaction_type,
                        t.transaction_date,
                        c.category_name,
                        c.icon_name,
                        a.account_name
                      FROM transactions t
                      JOIN categories c ON t.category_id = c.category_id
                      JOIN accounts a ON t.account_id = a.account_id
                      WHERE t.user_id = ?
                      ORDER BY t.transaction_date DESC, t.created_at DESC
                      LIMIT 10";
    $stmt = $conn->prepare($activityQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $activityResult = $stmt->get_result();
    
    $recentActivity = [];
    while ($row = $activityResult->fetch_assoc()) {
        $recentActivity[] = [
            'transaction_id' => (int)$row['transaction_id'],
            'description' => $row['description'],
            'amount' => (float)$row['amount'],
            'type' => $row['transaction_type'],
            'date' => $row['transaction_date'],
            'category_name' => $row['category_name'],
            'icon_name' => $row['icon_name'],
            'account_name' => $row['account_name']
        ];
    }
    $response['data']['recent_activity'] = $recentActivity;
    $stmt->close();

} catch (Exception $e) {
    $response = ['success' => false, 'error' => 'Error fetching wallet data: ' . $e->getMessage()];
}

$conn->close();
sendResponse($response);
?>