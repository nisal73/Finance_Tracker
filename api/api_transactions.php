<?php
/**
 * Transactions API Endpoint
 * Handles CRUD operations for transactions
 */

session_start();
require_once 'db_connect.php';

// Check authentication
if (!isset($_SESSION['user_id'])) {
    sendResponse(['success' => false, 'message' => 'Not authenticated'], 401);
}

$userId = $_SESSION['user_id'];
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$input = json_decode(file_get_contents('php://input'), true);

switch ($action) {
    case 'list':
        listTransactions($conn, $userId);
        break;
    case 'add':
        addTransaction($conn, $userId, $input);
        break;
    case 'update':
        updateTransaction($conn, $userId, $input);
        break;
    case 'delete':
        deleteTransaction($conn, $userId, $input);
        break;
    case 'get_categories':
        getCategories($conn, $userId);
        break;
    case 'get_accounts':
        getAccounts($conn, $userId);
        break;
    default:
        sendResponse(['success' => false, 'message' => 'Invalid action']);
}

// =============================================
// LIST TRANSACTIONS
// =============================================
function listTransactions($conn, $userId) {
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
    $type = isset($_GET['type']) ? $_GET['type'] : '';
    $categoryId = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
    
    $query = "SELECT t.*, c.category_name, c.icon_name, a.account_name 
              FROM transactions t
              JOIN categories c ON t.category_id = c.category_id
              JOIN accounts a ON t.account_id = a.account_id
              WHERE t.user_id = ?";
    $params = [$userId];
    $types = 'i';
    
    if ($type && in_array($type, ['income', 'expense'])) {
        $query .= " AND t.transaction_type = ?";
        $params[] = $type;
        $types .= 's';
    }
    
    if ($categoryId > 0) {
        $query .= " AND t.category_id = ?";
        $params[] = $categoryId;
        $types .= 'i';
    }
    
    $query .= " ORDER BY t.transaction_date DESC, t.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= 'ii';
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        $transactions[] = [
            'transaction_id' => (int)$row['transaction_id'],
            'description' => $row['description'],
            'amount' => (float)$row['amount'],
            'type' => $row['transaction_type'],
            'date' => $row['transaction_date'],
            'category_id' => (int)$row['category_id'],
            'category_name' => $row['category_name'],
            'icon_name' => $row['icon_name'],
            'account_id' => (int)$row['account_id'],
            'account_name' => $row['account_name'],
            'notes' => $row['notes']
        ];
    }
    
    sendResponse(['success' => true, 'data' => $transactions]);
}

// =============================================
// ADD TRANSACTION
// =============================================
function addTransaction($conn, $userId, $input) {
    $accountId = (int)($input['account_id'] ?? 0);
    $categoryId = (int)($input['category_id'] ?? 0);
    $type = $input['type'] ?? '';
    $amount = (float)($input['amount'] ?? 0);
    $description = trim($input['description'] ?? '');
    $date = $input['date'] ?? date('Y-m-d');
    $notes = trim($input['notes'] ?? '');
    
    // Validation
    if ($accountId <= 0 || $categoryId <= 0 || empty($type) || $amount <= 0 || empty($description)) {
        sendResponse(['success' => false, 'message' => 'All required fields must be filled']);
    }
    
    if (!in_array($type, ['income', 'expense'])) {
        sendResponse(['success' => false, 'message' => 'Invalid transaction type']);
    }
    
    // Verify account belongs to user
    $checkAccount = "SELECT account_id FROM accounts WHERE account_id = ? AND user_id = ?";
    $stmt = $conn->prepare($checkAccount);
    $stmt->bind_param('ii', $accountId, $userId);
    $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        sendResponse(['success' => false, 'message' => 'Invalid account']);
    }
    
    // Insert transaction
    $query = "INSERT INTO transactions (user_id, account_id, category_id, transaction_type, amount, description, transaction_date, notes) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('iiisdsss', $userId, $accountId, $categoryId, $type, $amount, $description, $date, $notes);
    
    if ($stmt->execute()) {
        $transactionId = $stmt->insert_id;
        
        // Update account balance
        $balanceChange = $type === 'income' ? $amount : -$amount;
        $updateBalance = "UPDATE accounts SET current_balance = current_balance + ? WHERE account_id = ?";
        $stmt = $conn->prepare($updateBalance);
        $stmt->bind_param('di', $balanceChange, $accountId);
        $stmt->execute();
        
        // Check budget and create notification if needed
        if ($type === 'expense') {
            checkBudgetAlert($conn, $userId, $categoryId);
        }
        
        sendResponse([
            'success' => true, 
            'message' => 'Transaction added successfully',
            'transaction_id' => $transactionId
        ]);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to add transaction']);
    }
}

// =============================================
// UPDATE TRANSACTION
// =============================================
function updateTransaction($conn, $userId, $input) {
    $transactionId = (int)($input['transaction_id'] ?? 0);
    $accountId = (int)($input['account_id'] ?? 0);
    $categoryId = (int)($input['category_id'] ?? 0);
    $type = $input['type'] ?? '';
    $amount = (float)($input['amount'] ?? 0);
    $description = trim($input['description'] ?? '');
    $date = $input['date'] ?? date('Y-m-d');
    $notes = trim($input['notes'] ?? '');
    
    // Get original transaction
    $origQuery = "SELECT * FROM transactions WHERE transaction_id = ? AND user_id = ?";
    $stmt = $conn->prepare($origQuery);
    $stmt->bind_param('ii', $transactionId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        sendResponse(['success' => false, 'message' => 'Transaction not found']);
    }
    
    $original = $result->fetch_assoc();
    
    // Reverse original balance change
    $origChange = $original['transaction_type'] === 'income' ? -$original['amount'] : $original['amount'];
    $revert = "UPDATE accounts SET current_balance = current_balance + ? WHERE account_id = ?";
    $stmt = $conn->prepare($revert);
    $stmt->bind_param('di', $origChange, $original['account_id']);
    $stmt->execute();
    
    // Update transaction
    $updateQuery = "UPDATE transactions SET account_id = ?, category_id = ?, transaction_type = ?, 
                    amount = ?, description = ?, transaction_date = ?, notes = ? 
                    WHERE transaction_id = ? AND user_id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param('iisdssii', $accountId, $categoryId, $type, $amount, $description, $date, $notes, $transactionId, $userId);
    
    if ($stmt->execute()) {
        // Apply new balance change
        $newChange = $type === 'income' ? $amount : -$amount;
        $apply = "UPDATE accounts SET current_balance = current_balance + ? WHERE account_id = ?";
        $stmt = $conn->prepare($apply);
        $stmt->bind_param('di', $newChange, $accountId);
        $stmt->execute();
        
        sendResponse(['success' => true, 'message' => 'Transaction updated successfully']);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to update transaction']);
    }
}

// =============================================
// DELETE TRANSACTION
// =============================================
function deleteTransaction($conn, $userId, $input) {
    $transactionId = (int)($input['transaction_id'] ?? 0);
    
    // Get transaction details
    $getQuery = "SELECT * FROM transactions WHERE transaction_id = ? AND user_id = ?";
    $stmt = $conn->prepare($getQuery);
    $stmt->bind_param('ii', $transactionId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        sendResponse(['success' => false, 'message' => 'Transaction not found']);
    }
    
    $transaction = $result->fetch_assoc();
    
    // Delete transaction
    $deleteQuery = "DELETE FROM transactions WHERE transaction_id = ? AND user_id = ?";
    $stmt = $conn->prepare($deleteQuery);
    $stmt->bind_param('ii', $transactionId, $userId);
    
    if ($stmt->execute()) {
        // Reverse balance change
        $balanceChange = $transaction['transaction_type'] === 'income' ? -$transaction['amount'] : $transaction['amount'];
        $updateBalance = "UPDATE accounts SET current_balance = current_balance + ? WHERE account_id = ?";
        $stmt = $conn->prepare($updateBalance);
        $stmt->bind_param('di', $balanceChange, $transaction['account_id']);
        $stmt->execute();
        
        sendResponse(['success' => true, 'message' => 'Transaction deleted successfully']);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to delete transaction']);
    }
}

// =============================================
// GET CATEGORIES
// =============================================
function getCategories($conn, $userId) {
    $type = isset($_GET['type']) ? $_GET['type'] : '';
    
    $query = "SELECT category_id, category_name, category_type, budget_limit, icon_name 
              FROM categories WHERE user_id = ? AND is_active = 1";
    $params = [$userId];
    $types = 'i';
    
    if ($type && in_array($type, ['income', 'expense'])) {
        $query .= " AND category_type = ?";
        $params[] = $type;
        $types .= 's';
    }
    
    $query .= " ORDER BY category_name ASC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $categories = [];
    while ($row = $result->fetch_assoc()) {
        $categories[] = $row;
    }
    
    sendResponse(['success' => true, 'data' => $categories]);
}

// =============================================
// GET ACCOUNTS
// =============================================
function getAccounts($conn, $userId) {
    $query = "SELECT account_id, account_name, account_type, current_balance, icon_name 
              FROM accounts WHERE user_id = ? AND is_active = 1 
              ORDER BY account_name ASC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $accounts = [];
    while ($row = $result->fetch_assoc()) {
        $accounts[] = $row;
    }
    
    sendResponse(['success' => true, 'data' => $accounts]);
}

// =============================================
// CHECK BUDGET ALERT
// =============================================
function checkBudgetAlert($conn, $userId, $categoryId) {
    $query = "SELECT c.category_name, c.budget_limit, 
              COALESCE(SUM(t.amount), 0) as spent
              FROM categories c
              LEFT JOIN transactions t ON c.category_id = t.category_id 
                AND t.transaction_type = 'expense'
                AND MONTH(t.transaction_date) = MONTH(CURDATE())
                AND YEAR(t.transaction_date) = YEAR(CURDATE())
              WHERE c.category_id = ? AND c.user_id = ? AND c.budget_limit IS NOT NULL
              GROUP BY c.category_id";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ii', $categoryId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $percentage = ($row['spent'] / $row['budget_limit']) * 100;
        
        if ($percentage >= 80 && $percentage < 100) {
            createNotification($conn, $userId, 'Budget Alert', 
                "You've used " . round($percentage) . "% of your {$row['category_name']} budget", 'warning');
        } elseif ($percentage >= 100) {
            createNotification($conn, $userId, 'Budget Exceeded', 
                "You've exceeded your {$row['category_name']} budget!", 'alert');
        }
    }
}

function createNotification($conn, $userId, $title, $message, $type) {
    $query = "INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('isss', $userId, $title, $message, $type);
    $stmt->execute();
}

$conn->close();
?>