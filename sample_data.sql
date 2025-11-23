-- =============================================
-- SAMPLE DATA FOR FINANCIAL TRACKER
-- =============================================

USE finance_tracker;

-- =============================================
-- INSERT USER
-- Password: 'password123' (hashed with password_hash())
-- =============================================
INSERT INTO users (user_id, full_name, email, password_hash, avatar_initials, member_since, notifications_enabled, dark_mode_enabled)
VALUES (1, 'Maithripala Sirisena', 'maithririsena@gmail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'MS', '2024-10-01', 1, 0);

-- =============================================
-- INSERT ACCOUNTS
-- =============================================
INSERT INTO accounts (account_id, user_id, account_name, account_type, current_balance, credit_limit, icon_name, color_code)
VALUES 
(1, 1, 'Main Wallet', 'cash', 854732.00, NULL, 'wallet', '#F97316'),
(2, 1, 'Savings Account', 'bank', 1542000.00, NULL, 'building', '#D97706'),
(3, 1, 'Credit Card', 'credit', 125000.00, 500000.00, 'credit-card', '#78716C');

-- =============================================
-- INSERT CATEGORIES
-- =============================================
INSERT INTO categories (category_id, user_id, category_name, category_type, budget_limit, icon_name, color_code)
VALUES 
-- Expense Categories
(1, 1, 'Food & Dining', 'expense', 60000.00, 'utensils', '#F97316'),
(2, 1, 'Shopping', 'expense', 80000.00, 'shopping-cart', '#F97316'),
(3, 1, 'Transport', 'expense', 30000.00, 'car', '#F97316'),
(4, 1, 'Entertainment', 'expense', 40000.00, 'film', '#F97316'),
(5, 1, 'Housing', 'expense', 150000.00, 'home', '#F97316'),
(6, 1, 'Utilities', 'expense', 20000.00, 'zap', '#F97316'),
(7, 1, 'Travel', 'expense', 100000.00, 'plane', '#F97316'),
-- Income Categories
(8, 1, 'Salary', 'income', NULL, 'briefcase', '#22C55E'),
(9, 1, 'Freelance', 'income', NULL, 'laptop', '#22C55E'),
(10, 1, 'Investments', 'income', NULL, 'trending-up', '#22C55E');

-- =============================================
-- INSERT TRANSACTIONS (October 2025)
-- =============================================
INSERT INTO transactions (user_id, account_id, category_id, transaction_type, amount, description, transaction_date)
VALUES 
-- Income Transactions
(1, 1, 8, 'income', 450000.00, 'Monthly Salary', '2025-10-10'),
(1, 1, 9, 'income', 25000.00, 'Freelance Project', '2025-09-28'),

-- Expense Transactions - Shopping (Total: 68,000)
(1, 1, 2, 'expense', 12750.00, 'Grocery Shopping', '2025-10-12'),
(1, 1, 2, 'expense', 25000.00, 'Electronics Store', '2025-10-08'),
(1, 1, 2, 'expense', 18500.00, 'Clothing Purchase', '2025-10-05'),
(1, 1, 2, 'expense', 11750.00, 'Home Supplies', '2025-10-03'),

-- Expense Transactions - Food & Dining (Total: 38,500)
(1, 1, 1, 'expense', 1230.00, 'Coffee Shop', '2025-10-11'),
(1, 1, 1, 'expense', 8500.00, 'Restaurant Dinner', '2025-10-09'),
(1, 1, 1, 'expense', 15000.00, 'Family Lunch', '2025-10-06'),
(1, 1, 1, 'expense', 6500.00, 'Bakery', '2025-10-04'),
(1, 1, 1, 'expense', 7270.00, 'Cafe Meeting', '2025-10-02'),

-- Expense Transactions - Entertainment (Total: 22,000)
(1, 1, 4, 'expense', 8000.00, 'Movie Night', '2025-10-07'),
(1, 1, 4, 'expense', 14000.00, 'Concert Tickets', '2025-10-01'),

-- Expense Transactions - Transport (Total: 14,500)
(1, 1, 3, 'expense', 2850.00, 'Uber Ride', '2025-10-11'),
(1, 1, 3, 'expense', 5000.00, 'Fuel', '2025-10-08'),
(1, 1, 3, 'expense', 3500.00, 'Bus Pass', '2025-10-03'),
(1, 1, 3, 'expense', 3150.00, 'Taxi', '2025-10-01'),

-- Expense Transactions - Housing
(1, 1, 5, 'expense', 120000.00, 'Rent Payment', '2025-10-01'),

-- Expense Transactions - Travel (Previous Month)
(1, 1, 7, 'expense', 45000.00, 'Flight Booking', '2025-09-25'),

-- Additional Previous Month Transactions for Monthly Trend
(1, 1, 8, 'income', 400000.00, 'Monthly Salary', '2025-09-10'),
(1, 1, 2, 'expense', 55000.00, 'Shopping', '2025-09-15'),
(1, 1, 1, 'expense', 32000.00, 'Food & Dining', '2025-09-18'),
(1, 1, 5, 'expense', 120000.00, 'Rent Payment', '2025-09-01'),
(1, 1, 3, 'expense', 12000.00, 'Transport', '2025-09-20'),
(1, 1, 4, 'expense', 18000.00, 'Entertainment', '2025-09-22'),

-- August 2025 Transactions
(1, 1, 8, 'income', 400000.00, 'Monthly Salary', '2025-08-10'),
(1, 1, 2, 'expense', 60000.00, 'Shopping', '2025-08-15'),
(1, 1, 1, 'expense', 35000.00, 'Food & Dining', '2025-08-18'),
(1, 1, 5, 'expense', 120000.00, 'Rent Payment', '2025-08-01'),

-- July 2025 Transactions
(1, 1, 8, 'income', 380000.00, 'Monthly Salary', '2025-07-10'),
(1, 1, 5, 'expense', 120000.00, 'Rent Payment', '2025-07-01'),
(1, 1, 2, 'expense', 45000.00, 'Shopping', '2025-07-20');