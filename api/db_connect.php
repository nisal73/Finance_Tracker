<?php
/**
 * Database Connection File
 * Financial Tracker Application
 * 
 * This file establishes a connection to the MySQL database
 * using MySQLi (Object-Oriented approach)
 */

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');  // Default XAMPP/WAMP password is empty
define('DB_NAME', 'finance_tracker');

// Set headers for JSON API responses
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Create database connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    $response = [
        'success' => false,
        'error' => 'Database connection failed: ' . $conn->connect_error
    ];
    echo json_encode($response);
    exit();
}

// Set charset to handle special characters
$conn->set_charset('utf8mb4');

/**
 * Helper function to send JSON response
 * @param array $data - Response data
 * @param int $statusCode - HTTP status code
 */
function sendResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

/**
 * Helper function to format currency
 * @param float $amount - Amount to format
 * @return string - Formatted amount
 */
function formatCurrency($amount) {
    return 'Rs. ' . number_format($amount, 0);
}
?>