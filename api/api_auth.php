<?php
/**
 * Authentication API Endpoint
 * Handles Login, Register, Logout, Session Check
 */

session_start();
require_once 'db_connect.php';

$action = isset($_GET['action']) ? $_GET['action'] : '';
$response = ['success' => false, 'message' => ''];

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);

switch ($action) {
    case 'login':
        handleLogin($conn, $input);
        break;
    case 'register':
        handleRegister($conn, $input);
        break;
    case 'logout':
        handleLogout($conn);
        break;
    case 'check':
        checkSession($conn);
        break;
    case 'update_profile':
        updateProfile($conn, $input);
        break;
    case 'change_password':
        changePassword($conn, $input);
        break;
    default:
        sendResponse(['success' => false, 'message' => 'Invalid action']);
}

// =============================================
// LOGIN HANDLER
// =============================================
function handleLogin($conn, $input) {
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        sendResponse(['success' => false, 'message' => 'Email and password are required']);
    }
    
    // Find user by email
    $query = "SELECT user_id, full_name, email, password_hash, avatar_initials 
              FROM users WHERE email = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        sendResponse(['success' => false, 'message' => 'Invalid email or password']);
    }
    
    $user = $result->fetch_assoc();
    
    // Verify password
    if (!password_verify($password, $user['password_hash'])) {
        sendResponse(['success' => false, 'message' => 'Invalid email or password']);
    }
    
    // Create session
    $_SESSION['user_id'] = $user['user_id'];
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['logged_in'] = true;
    
    // Store session in database
    $sessionId = session_id();
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    $sessionQuery = "INSERT INTO user_sessions (session_id, user_id, ip_address, user_agent) 
                     VALUES (?, ?, ?, ?) 
                     ON DUPLICATE KEY UPDATE last_activity = NOW()";
    $stmt = $conn->prepare($sessionQuery);
    $stmt->bind_param('siss', $sessionId, $user['user_id'], $ipAddress, $userAgent);
    $stmt->execute();
    
    sendResponse([
        'success' => true,
        'message' => 'Login successful',
        'user' => [
            'user_id' => $user['user_id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'avatar_initials' => $user['avatar_initials']
        ]
    ]);
}

// =============================================
// REGISTER HANDLER
// =============================================
function handleRegister($conn, $input) {
    $fullName = trim($input['full_name'] ?? '');
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $confirmPassword = $input['confirm_password'] ?? '';
    
    // Validation
    if (empty($fullName) || empty($email) || empty($password)) {
        sendResponse(['success' => false, 'message' => 'All fields are required']);
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendResponse(['success' => false, 'message' => 'Invalid email format']);
    }
    
    if (strlen($password) < 6) {
        sendResponse(['success' => false, 'message' => 'Password must be at least 6 characters']);
    }
    
    if ($password !== $confirmPassword) {
        sendResponse(['success' => false, 'message' => 'Passwords do not match']);
    }
    
    // Check if email exists
    $checkQuery = "SELECT user_id FROM users WHERE email = ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        sendResponse(['success' => false, 'message' => 'Email already registered']);
    }
    
    // Create avatar initials
    $nameParts = explode(' ', $fullName);
    $initials = strtoupper(substr($nameParts[0], 0, 1));
    if (count($nameParts) > 1) {
        $initials .= strtoupper(substr(end($nameParts), 0, 1));
    }
    
    // Hash password
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    
    // Insert user
    $insertQuery = "INSERT INTO users (full_name, email, password_hash, avatar_initials, member_since) 
                    VALUES (?, ?, ?, ?, CURDATE())";
    $stmt = $conn->prepare($insertQuery);
    $stmt->bind_param('ssss', $fullName, $email, $passwordHash, $initials);
    
    if ($stmt->execute()) {
        $userId = $stmt->insert_id;
        
        // Create default categories for new user
        createDefaultCategories($conn, $userId);
        
        // Create default account
        createDefaultAccount($conn, $userId);
        
        // Create default preferences
        $prefQuery = "INSERT INTO user_preferences (user_id) VALUES (?)";
        $stmt = $conn->prepare($prefQuery);
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        
        // Welcome notification
        $notifQuery = "INSERT INTO notifications (user_id, title, message, type) 
                       VALUES (?, 'Welcome!', 'Welcome to Finance Tracker. Start by adding your accounts and transactions.', 'info')";
        $stmt = $conn->prepare($notifQuery);
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        
        sendResponse(['success' => true, 'message' => 'Registration successful. Please login.']);
    } else {
        sendResponse(['success' => false, 'message' => 'Registration failed. Please try again.']);
    }
}

// =============================================
// CREATE DEFAULT CATEGORIES FOR NEW USER
// =============================================
function createDefaultCategories($conn, $userId) {
    $categories = [
        ['Food & Dining', 'expense', 60000, 'utensils'],
        ['Shopping', 'expense', 80000, 'shopping-cart'],
        ['Transport', 'expense', 30000, 'car'],
        ['Entertainment', 'expense', 40000, 'film'],
        ['Housing', 'expense', 150000, 'home'],
        ['Utilities', 'expense', 20000, 'zap'],
        ['Travel', 'expense', 100000, 'plane'],
        ['Salary', 'income', NULL, 'briefcase'],
        ['Freelance', 'income', NULL, 'laptop'],
        ['Investments', 'income', NULL, 'trending-up']
    ];
    
    $query = "INSERT INTO categories (user_id, category_name, category_type, budget_limit, icon_name) 
              VALUES (?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    
    foreach ($categories as $cat) {
        $stmt->bind_param('issds', $userId, $cat[0], $cat[1], $cat[2], $cat[3]);
        $stmt->execute();
    }
}

// =============================================
// CREATE DEFAULT ACCOUNT FOR NEW USER
// =============================================
function createDefaultAccount($conn, $userId) {
    $query = "INSERT INTO accounts (user_id, account_name, account_type, current_balance, icon_name) 
              VALUES (?, 'Main Wallet', 'cash', 0, 'wallet')";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
}

// =============================================
// LOGOUT HANDLER
// =============================================
function handleLogout($conn) {
    if (isset($_SESSION['user_id'])) {
        // Remove session from database
        $sessionId = session_id();
        $query = "DELETE FROM user_sessions WHERE session_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('s', $sessionId);
        $stmt->execute();
    }
    
    // Destroy session
    session_unset();
    session_destroy();
    
    sendResponse(['success' => true, 'message' => 'Logged out successfully']);
}

// =============================================
// CHECK SESSION
// =============================================
function checkSession($conn) {
    if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
        $userId = $_SESSION['user_id'];
        
        // Get fresh user data
        $query = "SELECT user_id, full_name, email, avatar_initials, member_since 
                  FROM users WHERE user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            sendResponse([
                'success' => true,
                'logged_in' => true,
                'user' => $user
            ]);
        }
    }
    
    sendResponse(['success' => true, 'logged_in' => false]);
}

// =============================================
// UPDATE PROFILE
// =============================================
function updateProfile($conn, $input) {
    if (!isset($_SESSION['user_id'])) {
        sendResponse(['success' => false, 'message' => 'Not authenticated']);
    }
    
    $userId = $_SESSION['user_id'];
    $fullName = trim($input['full_name'] ?? '');
    $email = trim($input['email'] ?? '');
    $phone = trim($input['phone'] ?? '');
    $address = trim($input['address'] ?? '');
    
    if (empty($fullName) || empty($email)) {
        sendResponse(['success' => false, 'message' => 'Name and email are required']);
    }
    
    // Check if email is taken by another user
    $checkQuery = "SELECT user_id FROM users WHERE email = ? AND user_id != ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param('si', $email, $userId);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        sendResponse(['success' => false, 'message' => 'Email already in use']);
    }
    
    // Update initials
    $nameParts = explode(' ', $fullName);
    $initials = strtoupper(substr($nameParts[0], 0, 1));
    if (count($nameParts) > 1) {
        $initials .= strtoupper(substr(end($nameParts), 0, 1));
    }
    
    $updateQuery = "UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, avatar_initials = ? 
                    WHERE user_id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param('sssssi', $fullName, $email, $phone, $address, $initials, $userId);
    
    if ($stmt->execute()) {
        $_SESSION['user_name'] = $fullName;
        $_SESSION['user_email'] = $email;
        sendResponse(['success' => true, 'message' => 'Profile updated successfully']);
    } else {
        sendResponse(['success' => false, 'message' => 'Update failed']);
    }
}

// =============================================
// CHANGE PASSWORD
// =============================================
function changePassword($conn, $input) {
    if (!isset($_SESSION['user_id'])) {
        sendResponse(['success' => false, 'message' => 'Not authenticated']);
    }
    
    $userId = $_SESSION['user_id'];
    $currentPassword = $input['current_password'] ?? '';
    $newPassword = $input['new_password'] ?? '';
    $confirmPassword = $input['confirm_password'] ?? '';
    
    if (empty($currentPassword) || empty($newPassword)) {
        sendResponse(['success' => false, 'message' => 'All fields are required']);
    }
    
    if ($newPassword !== $confirmPassword) {
        sendResponse(['success' => false, 'message' => 'New passwords do not match']);
    }
    
    if (strlen($newPassword) < 6) {
        sendResponse(['success' => false, 'message' => 'Password must be at least 6 characters']);
    }
    
    // Verify current password
    $query = "SELECT password_hash FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if (!password_verify($currentPassword, $user['password_hash'])) {
        sendResponse(['success' => false, 'message' => 'Current password is incorrect']);
    }
    
    // Update password
    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $updateQuery = "UPDATE users SET password_hash = ? WHERE user_id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param('si', $newHash, $userId);
    
    if ($stmt->execute()) {
        sendResponse(['success' => true, 'message' => 'Password changed successfully']);
    } else {
        sendResponse(['success' => false, 'message' => 'Password change failed']);
    }
}

$conn->close();
?>