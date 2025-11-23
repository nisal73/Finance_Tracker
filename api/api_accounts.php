<?php
/**
 * Accounts API Endpoint
 * Handles CRUD operations for accounts and money transfers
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
        listAccounts($conn, $userId);
        break;
    case 'add':
        addAccount($conn, $userId, $input);
        break;
    case 'update':
        updateAccount($conn, $userId, $input);
        break;
    case 'delete':
        deleteAccount($conn, $userId, $input);
        break;
    case 'add_money':
        addMoney($conn, $userId, $input);
        break;
    case 'transfer':
        transferMoney($conn, $userId, $input);
        break;
    default:
        sendResponse(['success' => false, 'message' => 'Invalid action']);
}

// =============================================
// LIST ACCOUNTS
// =============================================
function listAccounts($conn, $userId) {
    $query = "SELECT account_id, account_name, account_type, current_balance, 
              credit_limit, icon_name, color_code, is_active
              FROM accounts WHERE user_id = ? 
              ORDER BY is_active DESC, account_name ASC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $accounts = [];
    while ($row = $result->fetch_assoc()) {
        $row['current_balance'] = (float)$row['current_balance'];
        $row['credit_limit'] = $row['credit_limit'] ? (float)$row['credit_limit'] : null;
        $row['is_active'] = (bool)$row['is_active'];
        $accounts[] = $row;
    }
    
    sendResponse(['success' => true, 'data' => $accounts]);
}

// =============================================
// ADD ACCOUNT
// =============================================
function addAccount($conn, $userId, $input) {
    $accountName = trim($input['account_name'] ?? '');
    $accountType = $input['account_type'] ?? 'cash';
    $initialBalance = (float)($input['initial_balance'] ?? 0);
    $creditLimit = isset($input['credit_limit']) ? (float)$input['credit_limit'] : null;
    $iconName = $input['icon_name'] ?? 'wallet';
    $colorCode = $input['color_code'] ?? '#F97316';
    
    if (empty($accountName)) {
        sendResponse(['success' => false, 'message' => 'Account name is required']);
    }
    
    if (!in_array($accountType, ['cash', 'bank', 'credit'])) {
        sendResponse(['success' => false, 'message' => 'Invalid account type']);
    }
    
    // Check for duplicate name
    $checkQuery = "SELECT account_id FROM accounts WHERE user_id = ? AND account_name = ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param('is', $userId, $accountName);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        sendResponse(['success' => false, 'message' => 'Account name already exists']);
    }
    
    $query = "INSERT INTO accounts (user_id, account_name, account_type, current_balance, credit_limit, icon_name, color_code) 
              VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('issddss', $userId, $accountName, $accountType, $initialBalance, $creditLimit, $iconName, $colorCode);
    
    if ($stmt->execute()) {
        sendResponse([
            'success' => true, 
            'message' => 'Account created successfully',
            'account_id' => $stmt->insert_id
        ]);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to create account']);
    }
}

// =============================================
// UPDATE ACCOUNT
// =============================================
function updateAccount($conn, $userId, $input) {
    $accountId = (int)($input['account_id'] ?? 0);
    $accountName = trim($input['account_name'] ?? '');
    $accountType = $input['account_type'] ?? '';
    $creditLimit = isset($input['credit_limit']) ? (float)$input['credit_limit'] : null;
    $iconName = $input['icon_name'] ?? '';
    $colorCode = $input['color_code'] ?? '';
    $isActive = isset($input['is_active']) ? (int)$input['is_active'] : 1;
    
    // Verify ownership
    $checkQuery = "SELECT account_id FROM accounts WHERE account_id = ? AND user_id = ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param('ii', $accountId, $userId);
    $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        sendResponse(['success' => false, 'message' => 'Account not found']);
    }
    
    $query = "UPDATE accounts SET account_name = ?, account_type = ?, credit_limit = ?, 
              icon_name = ?, color_code = ?, is_active = ? 
              WHERE account_id = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ssdssiii', $accountName, $accountType, $creditLimit, $iconName, $colorCode, $isActive, $accountId, $userId);
    
    if ($stmt->execute()) {
        sendResponse(['success' => true, 'message' => 'Account updated successfully']);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to update account']);
    }
}

// =============================================
// DELETE ACCOUNT
// =============================================
function deleteAccount($conn, $userId, $input) {
    $accountId = (int)($input['account_id'] ?? 0);
    
    // Check for transactions
    $checkTxn = "SELECT COUNT(*) as count FROM transactions WHERE account_id = ?";
    $stmt = $conn->prepare($checkTxn);
    $stmt->bind_param('i', $accountId);
    $stmt->execute();
    $count = $stmt->get_result()->fetch_assoc()['count'];
    
    if ($count > 0) {
        // Soft delete - just deactivate
        $query = "UPDATE accounts SET is_active = 0 WHERE account_id = ? AND user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('ii', $accountId, $userId);
        $stmt->execute();
        sendResponse(['success' => true, 'message' => 'Account deactivated (has transactions)']);
    } else {
        // Hard delete
        $query = "DELETE FROM accounts WHERE account_id = ? AND user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('ii', $accountId, $userId);
        $stmt->execute();
        sendResponse(['success' => true, 'message' => 'Account deleted successfully']);
    }
}

// =============================================
// ADD MONEY TO ACCOUNT
// =============================================
function addMoney($conn, $userId, $input) {
    $accountId = (int)($input['account_id'] ?? 0);
    $amount = (float)($input['amount'] ?? 0);
    $description = trim($input['description'] ?? 'Money Added');
    $categoryId = (int)($input['category_id'] ?? 0);
    
    if ($accountId <= 0 || $amount <= 0) {
        sendResponse(['success' => false, 'message' => 'Invalid account or amount']);
    }
    
    // Verify ownership
    $checkQuery = "SELECT account_id FROM accounts WHERE account_id = ? AND user_id = ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param('ii', $accountId, $userId);
    $stmt->execute();
    if ($stmt->get_result()->num_rows === 0) {
        sendResponse(['success' => false, 'message' => 'Account not found']);
    }
    
    // If no category provided, get first income category
    if ($categoryId <= 0) {
        $catQuery = "SELECT category_id FROM categories WHERE user_id = ? AND category_type = 'income' LIMIT 1";
        $stmt = $conn->prepare($catQuery);
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $categoryId = $row['category_id'];
        } else {
            sendResponse(['success' => false, 'message' => 'No income category found']);
        }
    }
    
    // Create transaction
    $txnQuery = "INSERT INTO transactions (user_id, account_id, category_id, transaction_type, amount, description, transaction_date) 
                 VALUES (?, ?, ?, 'income', ?, ?, CURDATE())";
    $stmt = $conn->prepare($txnQuery);
    $stmt->bind_param('iiids', $userId, $accountId, $categoryId, $amount, $description);
    
    if ($stmt->execute()) {
        // Update balance
        $updateQuery = "UPDATE accounts SET current_balance = current_balance + ? WHERE account_id = ?";
        $stmt = $conn->prepare($updateQuery);
        $stmt->bind_param('di', $amount, $accountId);
        $stmt->execute();
        
        sendResponse(['success' => true, 'message' => 'Money added successfully']);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to add money']);
    }
}

// =============================================
// TRANSFER MONEY BETWEEN ACCOUNTS
// =============================================
function transferMoney($conn, $userId, $input) {
    $fromAccountId = (int)($input['from_account_id'] ?? 0);
    $toAccountId = (int)($input['to_account_id'] ?? 0);
    $amount = (float)($input['amount'] ?? 0);
    
    if ($fromAccountId <= 0 || $toAccountId <= 0 || $amount <= 0) {
        sendResponse(['success' => false, 'message' => 'Invalid transfer details']);
    }
    
    if ($fromAccountId === $toAccountId) {
        sendResponse(['success' => false, 'message' => 'Cannot transfer to same account']);
    }
    
    // Verify both accounts belong to user
    $checkQuery = "SELECT account_id, current_balance, account_name FROM accounts WHERE account_id IN (?, ?) AND user_id = ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param('iii', $fromAccountId, $toAccountId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows !== 2) {
        sendResponse(['success' => false, 'message' => 'Invalid accounts']);
    }
    
    $accounts = [];
    while ($row = $result->fetch_assoc()) {
        $accounts[$row['account_id']] = $row;
    }
    
    // Check sufficient balance
    if ($accounts[$fromAccountId]['current_balance'] < $amount) {
        sendResponse(['success' => false, 'message' => 'Insufficient balance']);
    }
    
    // Perform transfer
    $conn->begin_transaction();
    
    try {
        // Deduct from source
        $deductQuery = "UPDATE accounts SET current_balance = current_balance - ? WHERE account_id = ?";
        $stmt = $conn->prepare($deductQuery);
        $stmt->bind_param('di', $amount, $fromAccountId);
        $stmt->execute();
        
        // Add to destination
        $addQuery = "UPDATE accounts SET current_balance = current_balance + ? WHERE account_id = ?";
        $stmt = $conn->prepare($addQuery);
        $stmt->bind_param('di', $amount, $toAccountId);
        $stmt->execute();
        
        $conn->commit();
        sendResponse(['success' => true, 'message' => 'Transfer successful']);
    } catch (Exception $e) {
        $conn->rollback();
        sendResponse(['success' => false, 'message' => 'Transfer failed']);
    }
}

$conn->close();
?>