<?php
/**
 * User Preferences API Endpoint
 * Handles user settings and preferences
 */

session_start();
require_once 'db_connect.php';

// Check authentication
if (!isset($_SESSION['user_id'])) {
    sendResponse(['success' => false, 'message' => 'Not authenticated'], 401);
}

$userId = $_SESSION['user_id'];
$action = isset($_GET['action']) ? $_GET['action'] : 'get';
$input = json_decode(file_get_contents('php://input'), true);

switch ($action) {
    case 'get':
        getPreferences($conn, $userId);
        break;
    case 'update':
        updatePreferences($conn, $userId, $input);
        break;
    case 'toggle_theme':
        toggleTheme($conn, $userId);
        break;
    case 'toggle_notifications':
        toggleNotifications($conn, $userId, $input);
        break;
    default:
        sendResponse(['success' => false, 'message' => 'Invalid action']);
}

// =============================================
// GET PREFERENCES
// =============================================
function getPreferences($conn, $userId) {
    $query = "SELECT p.*, u.full_name, u.email, u.phone, u.address, u.avatar_initials, 
              u.member_since, u.notifications_enabled, u.dark_mode_enabled
              FROM users u
              LEFT JOIN user_preferences p ON u.user_id = p.user_id
              WHERE u.user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $data = $result->fetch_assoc();
    
    // Get counts
    $txnCount = "SELECT COUNT(*) as count FROM transactions WHERE user_id = ?";
    $stmt = $conn->prepare($txnCount);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $data['transaction_count'] = (int)$stmt->get_result()->fetch_assoc()['count'];
    
    $catCount = "SELECT COUNT(*) as count FROM categories WHERE user_id = ? AND is_active = 1";
    $stmt = $conn->prepare($catCount);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $data['category_count'] = (int)$stmt->get_result()->fetch_assoc()['count'];
    
    $accCount = "SELECT COUNT(*) as count FROM accounts WHERE user_id = ? AND is_active = 1";
    $stmt = $conn->prepare($accCount);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $data['account_count'] = (int)$stmt->get_result()->fetch_assoc()['count'];
    
    sendResponse(['success' => true, 'data' => $data]);
}

// =============================================
// UPDATE PREFERENCES
// =============================================
function updatePreferences($conn, $userId, $input) {
    $currency = $input['currency'] ?? 'Rs.';
    $language = $input['language'] ?? 'en';
    $dateFormat = $input['date_format'] ?? 'M d, Y';
    $notificationsEmail = isset($input['notifications_email']) ? (int)$input['notifications_email'] : 1;
    $notificationsPush = isset($input['notifications_push']) ? (int)$input['notifications_push'] : 1;
    $notificationsBudget = isset($input['notifications_budget_alerts']) ? (int)$input['notifications_budget_alerts'] : 1;
    
    // Check if preferences exist
    $checkQuery = "SELECT preference_id FROM user_preferences WHERE user_id = ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows > 0) {
        $query = "UPDATE user_preferences SET currency = ?, language = ?, date_format = ?,
                  notifications_email = ?, notifications_push = ?, notifications_budget_alerts = ?
                  WHERE user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('sssiii', $currency, $language, $dateFormat, $notificationsEmail, $notificationsPush, $notificationsBudget, $userId);
    } else {
        $query = "INSERT INTO user_preferences (user_id, currency, language, date_format, 
                  notifications_email, notifications_push, notifications_budget_alerts)
                  VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('isssiii', $userId, $currency, $language, $dateFormat, $notificationsEmail, $notificationsPush, $notificationsBudget);
    }
    
    if ($stmt->execute()) {
        sendResponse(['success' => true, 'message' => 'Preferences updated']);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to update preferences']);
    }
}

// =============================================
// TOGGLE THEME
// =============================================
function toggleTheme($conn, $userId) {
    // Get current theme
    $getQuery = "SELECT dark_mode_enabled FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($getQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $current = $result->fetch_assoc()['dark_mode_enabled'];
    
    $newTheme = $current ? 0 : 1;
    
    $updateQuery = "UPDATE users SET dark_mode_enabled = ? WHERE user_id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param('ii', $newTheme, $userId);
    
    if ($stmt->execute()) {
        // Also update preferences table
        $prefQuery = "UPDATE user_preferences SET theme = ? WHERE user_id = ?";
        $theme = $newTheme ? 'dark' : 'light';
        $stmt = $conn->prepare($prefQuery);
        $stmt->bind_param('si', $theme, $userId);
        $stmt->execute();
        
        sendResponse([
            'success' => true, 
            'message' => 'Theme toggled',
            'dark_mode' => (bool)$newTheme
        ]);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to toggle theme']);
    }
}

// =============================================
// TOGGLE NOTIFICATIONS
// =============================================
function toggleNotifications($conn, $userId, $input) {
    // Get current status
    $getQuery = "SELECT notifications_enabled FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($getQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $current = $result->fetch_assoc()['notifications_enabled'];
    
    $newStatus = $current ? 0 : 1;
    
    $updateQuery = "UPDATE users SET notifications_enabled = ? WHERE user_id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param('ii', $newStatus, $userId);
    
    if ($stmt->execute()) {
        sendResponse([
            'success' => true, 
            'message' => 'Notifications toggled',
            'notifications_enabled' => (bool)$newStatus
        ]);
    } else {
        sendResponse(['success' => false, 'message' => 'Failed to toggle notifications']);
    }
}

$conn->close();
?>