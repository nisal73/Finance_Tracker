<?php
/**
 * Statistics API Endpoint
 * Financial Tracker Application
 */

session_start();
require_once 'db_connect.php';

// Check authentication
if (!isset($_SESSION['user_id'])) {
    sendResponse(['success' => false, 'message' => 'Not authenticated'], 401);
}

$userId = $_SESSION['user_id'];

// Get current and previous month
$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$currentYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Calculate previous month
$prevMonth = $currentMonth - 1;
$prevYear = $currentYear;
if ($prevMonth < 1) {
    $prevMonth = 12;
    $prevYear--;
}

$response = ['success' => true, 'data' => []];

try {
    // 1. GET CURRENT MONTH INCOME
    $incomeQuery = "SELECT COALESCE(SUM(amount), 0) as total 
                    FROM transactions 
                    WHERE user_id = ? AND transaction_type = 'income'
                    AND MONTH(transaction_date) = ? AND YEAR(transaction_date) = ?";
    $stmt = $conn->prepare($incomeQuery);
    $stmt->bind_param('iii', $userId, $currentMonth, $currentYear);
    $stmt->execute();
    $currentIncome = (float)$stmt->get_result()->fetch_assoc()['total'];
    $response['data']['monthly_income'] = $currentIncome;
    $stmt->close();

    // 2. GET PREVIOUS MONTH INCOME
    $stmt = $conn->prepare($incomeQuery);
    $stmt->bind_param('iii', $userId, $prevMonth, $prevYear);
    $stmt->execute();
    $prevIncome = (float)$stmt->get_result()->fetch_assoc()['total'];
    $incomeChange = $prevIncome > 0 ? round((($currentIncome - $prevIncome) / $prevIncome) * 100) : 0;
    $response['data']['income_change'] = $incomeChange;
    $stmt->close();

    // 3. GET CURRENT MONTH EXPENSES
    $expenseQuery = "SELECT COALESCE(SUM(amount), 0) as total 
                     FROM transactions 
                     WHERE user_id = ? AND transaction_type = 'expense'
                     AND MONTH(transaction_date) = ? AND YEAR(transaction_date) = ?";
    $stmt = $conn->prepare($expenseQuery);
    $stmt->bind_param('iii', $userId, $currentMonth, $currentYear);
    $stmt->execute();
    $currentExpenses = (float)$stmt->get_result()->fetch_assoc()['total'];
    $response['data']['monthly_expenses'] = $currentExpenses;
    $stmt->close();

    // 4. GET PREVIOUS MONTH EXPENSES
    $stmt = $conn->prepare($expenseQuery);
    $stmt->bind_param('iii', $userId, $prevMonth, $prevYear);
    $stmt->execute();
    $prevExpenses = (float)$stmt->get_result()->fetch_assoc()['total'];
    $expenseChange = $prevExpenses > 0 ? round((($currentExpenses - $prevExpenses) / $prevExpenses) * 100) : 0;
    $response['data']['expense_change'] = $expenseChange;
    $stmt->close();

    // 5. CALCULATE SAVINGS
    $savings = $currentIncome - $currentExpenses;
    $savingsPercentage = $currentIncome > 0 ? round(($savings / $currentIncome) * 100) : 0;
    $response['data']['savings'] = $savings;
    $response['data']['savings_percentage'] = $savingsPercentage;

    // 6. CALCULATE AVERAGE DAILY SPENDING
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
    $currentDay = ($currentMonth == date('m') && $currentYear == date('Y')) ? (int)date('d') : $daysInMonth;
    $avgDailySpending = $currentDay > 0 ? round($currentExpenses / $currentDay) : 0;
    $response['data']['avg_daily_spending'] = $avgDailySpending;

    // 7. GET TOP SPENDING CATEGORIES
    $topSpendingQuery = "SELECT 
                           c.category_id,
                           c.category_name,
                           c.icon_name,
                           SUM(t.amount) as total_spent
                         FROM transactions t
                         JOIN categories c ON t.category_id = c.category_id
                         WHERE t.user_id = ? 
                           AND t.transaction_type = 'expense'
                           AND MONTH(t.transaction_date) = ?
                           AND YEAR(t.transaction_date) = ?
                         GROUP BY c.category_id
                         ORDER BY total_spent DESC
                         LIMIT 4";
    $stmt = $conn->prepare($topSpendingQuery);
    $stmt->bind_param('iii', $userId, $currentMonth, $currentYear);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $topSpending = [];
    $totalSpent = 0;
    $tempData = [];
    
    while ($row = $result->fetch_assoc()) {
        $amount = (float)$row['total_spent'];
        $totalSpent += $amount;
        $tempData[] = [
            'category_id' => (int)$row['category_id'],
            'category_name' => $row['category_name'],
            'icon_name' => $row['icon_name'],
            'total_spent' => $amount
        ];
    }
    
    $rank = 1;
    foreach ($tempData as $item) {
        $percentage = $totalSpent > 0 ? round(($item['total_spent'] / $totalSpent) * 100, 1) : 0;
        $topSpending[] = array_merge($item, ['rank' => $rank++, 'percentage' => $percentage]);
    }
    $response['data']['top_spending'] = $topSpending;
    $response['data']['total_category_spending'] = $totalSpent;
    $stmt->close();

    // 8. GET MONTHLY TREND (Last 6 months)
    $trendQuery = "SELECT 
                     MONTH(transaction_date) as month,
                     YEAR(transaction_date) as year,
                     transaction_type,
                     SUM(amount) as total
                   FROM transactions
                   WHERE user_id = ?
                     AND transaction_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                   GROUP BY YEAR(transaction_date), MONTH(transaction_date), transaction_type
                   ORDER BY year ASC, month ASC";
    $stmt = $conn->prepare($trendQuery);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $trendData = [];
    while ($row = $result->fetch_assoc()) {
        $key = $row['year'] . '-' . str_pad($row['month'], 2, '0', STR_PAD_LEFT);
        if (!isset($trendData[$key])) {
            $monthName = date('M', mktime(0, 0, 0, $row['month'], 1));
            $trendData[$key] = ['month' => $monthName, 'year' => $row['year'], 'income' => 0, 'expenses' => 0];
        }
        if ($row['transaction_type'] === 'income') {
            $trendData[$key]['income'] = (float)$row['total'];
        } else {
            $trendData[$key]['expenses'] = (float)$row['total'];
        }
    }
    $response['data']['monthly_trend'] = array_values($trendData);
    $stmt->close();

    // 9. GET ALL CATEGORY SPENDING FOR PIE CHART
    $allCatQuery = "SELECT 
                      c.category_name,
                      c.icon_name,
                      SUM(t.amount) as total_spent
                    FROM transactions t
                    JOIN categories c ON t.category_id = c.category_id
                    WHERE t.user_id = ? 
                      AND t.transaction_type = 'expense'
                      AND MONTH(t.transaction_date) = ?
                      AND YEAR(t.transaction_date) = ?
                    GROUP BY c.category_id
                    ORDER BY total_spent DESC";
    $stmt = $conn->prepare($allCatQuery);
    $stmt->bind_param('iii', $userId, $currentMonth, $currentYear);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $allCategories = [];
    while ($row = $result->fetch_assoc()) {
        $allCategories[] = [
            'category_name' => $row['category_name'],
            'icon_name' => $row['icon_name'],
            'total_spent' => (float)$row['total_spent']
        ];
    }
    $response['data']['all_category_spending'] = $allCategories;
    $stmt->close();

} catch (Exception $e) {
    $response = ['success' => false, 'error' => 'Error fetching statistics: ' . $e->getMessage()];
}

$conn->close();
sendResponse($response);
?>