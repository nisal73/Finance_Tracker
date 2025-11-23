<?php
/**
 * Notifications API Endpoint
 * Handles fetching, marking read, and creating notifications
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
        getNotifications($conn, $userId);
        break;
    case 'unread_count':
        getUnreadCount($conn, $userId);
        break;
    case 'mark_read':
        markAsRead($conn, $userId, $input);
        break;
    case 'mark_all_read':
        markAllAsRead($conn, $userId);
        break;
    case 'delete':
        deleteNotification($conn, $userId, $input);
        break;
    default:
        sendResponse(['success' => false, 'message' => 'Invalid action']);
}

// =============================================
// GET ALL NOTIFICATIONS
// =============================================
function getNotifications($conn, $userId) {
    $query = "SELECT notification_id, title, message, type, is_read, created_at 
              FROM notifications 
              WHERE user_id = ? 
              ORDER BY created_at DESC 
              LIMIT 20";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $notifications = [];
    while ($row = $result->fetch_assoc()) {
        $row['is_read'] = (bool)$row['is_read'];
        $row['time_ago'] = timeAgo($row['created_at']);
        $notifications[] = $row;
    }
    
    sendResponse([
        'success' => true,
        'data' => $notifications
    ]);
}

// =============================================
// GET UNREAD COUNT
// =============================================
function getUnreadCount($conn, $userId) {
    $query = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $count = $result->fetch_assoc()['count'];
    
    sendResponse([
        'success' => true,
        'unread_count' => (int)$count
    ]);
}

// =============================================
// MARK AS READ
// =============================================
function markAsRead($conn, $userId, $input) {
    $notificationId = $input['notification_id'] ?? 0;
    
    $query = "UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ii', $notificationId, $userId);
    $stmt->execute();
    
    sendResponse(['success' => true, 'message' => 'Notification marked as read']);
}

// =============================================
// MARK ALL AS READ
// =============================================
function markAllAsRead($conn, $userId) {
    $query = "UPDATE notifications SET is_read = 1 WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    
    sendResponse(['success' => true, 'message' => 'All notifications marked as read']);
}

// =============================================
// DELETE NOTIFICATION
// =============================================
function deleteNotification($conn, $userId, $input) {
    $notificationId = $input['notification_id'] ?? 0;
    
    $query = "DELETE FROM notifications WHERE notification_id = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ii', $notificationId, $userId);
    $stmt->execute();
    
    sendResponse(['success' => true, 'message' => 'Notification deleted']);
}

// =============================================
// HELPER: TIME AGO
// =============================================
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $diff = time() - $time;
    
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
    if ($diff < 604800) return floor($diff / 86400) . ' days ago';
    return date('M d, Y', $time);
}

$conn->close();
?>