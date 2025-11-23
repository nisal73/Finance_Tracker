-- =============================================
-- DATABASE UPDATE FOR FINANCIAL TRACKER v2
-- Run this AFTER the initial database setup
-- =============================================

USE finance_tracker;

-- =============================================
-- ADD NOTIFICATIONS TABLE
-- =============================================
CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(100) NOT NULL,
    message VARCHAR(255) NOT NULL,
    type ENUM('info', 'warning', 'success', 'alert') DEFAULT 'info',
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_user_notifications (user_id),
    INDEX idx_unread (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =============================================
-- ADD USER SESSIONS TABLE
-- =============================================
CREATE TABLE IF NOT EXISTS user_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    user_id INT NOT NULL,
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_user_sessions (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =============================================
-- ADD USER PREFERENCES TABLE
-- =============================================
CREATE TABLE IF NOT EXISTS user_preferences (
    preference_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    theme ENUM('light', 'dark') DEFAULT 'light',
    currency VARCHAR(10) DEFAULT 'Rs.',
    language VARCHAR(10) DEFAULT 'en',
    date_format VARCHAR(20) DEFAULT 'M d, Y',
    notifications_email TINYINT(1) DEFAULT 1,
    notifications_push TINYINT(1) DEFAULT 1,
    notifications_budget_alerts TINYINT(1) DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =============================================
-- UPDATE USERS TABLE - Add phone and address
-- =============================================
ALTER TABLE users 
ADD COLUMN IF NOT EXISTS phone VARCHAR(20) DEFAULT NULL AFTER email,
ADD COLUMN IF NOT EXISTS address VARCHAR(255) DEFAULT NULL AFTER phone,
ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL AFTER avatar_initials;

-- =============================================
-- INSERT SAMPLE NOTIFICATIONS
-- =============================================
INSERT INTO notifications (user_id, title, message, type, is_read, created_at) VALUES
(1, 'Budget Alert', 'You have used 85% of your Shopping budget', 'warning', 0, NOW()),
(1, 'Payment Received', 'Monthly salary of Rs. 450,000 credited', 'success', 0, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(1, 'Bill Reminder', 'Credit card payment due in 5 days', 'alert', 0, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(1, 'Savings Goal', 'You are on track to meet your savings goal!', 'info', 1, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(1, 'New Feature', 'Check out the new statistics dashboard', 'info', 1, DATE_SUB(NOW(), INTERVAL 5 DAY));

-- =============================================
-- INSERT DEFAULT USER PREFERENCES
-- =============================================
INSERT INTO user_preferences (user_id, theme, currency, notifications_email, notifications_push, notifications_budget_alerts)
VALUES (1, 'light', 'Rs.', 1, 1, 1)
ON DUPLICATE KEY UPDATE user_id = user_id;

-- =============================================
-- UPDATE USER WITH ADDITIONAL INFO
-- =============================================
UPDATE users SET 
    phone = '+94 77 123 4567',
    address = '123 Main Street, Colombo, Sri Lanka'
WHERE user_id = 1;