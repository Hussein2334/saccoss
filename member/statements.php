<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has member role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'member') {
    header("Location: ../login.php");
    exit();
}

// Database connection
$host = 'localhost';
$dbname = 'saccos_db';
$user = 'root';
$pass = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get user info with member details
    $stmt = $conn->prepare("SELECT u.*, m.id as member_id, m.member_number, m.first_name, m.last_name, m.phone, m.email,
                            m.gender, m.date_of_birth, m.national_id, m.region, m.district, m.ward, m.village,
                            m.occupation, m.membership_date, m.status as member_status, m.passport_photo
                            FROM users u 
                            LEFT JOIN members m ON u.member_id = m.id 
                            WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch();
    
    $user_fullname = $user_data['full_name'] ?? $_SESSION['user_name'] ?? 'Member';
    $user_role_display = 'Member';
    $member_id = $user_data['member_id'] ?? null;
    $member_number = $user_data['member_number'] ?? '';
    $member_name = $user_data['first_name'] . ' ' . $user_data['last_name'];
    $member_email = $user_data['email'] ?? '';
    $member_phone = $user_data['phone'] ?? '';
    $membership_date = $user_data['membership_date'] ?? date('Y-m-d');
    
    if (!$member_id) {
        $_SESSION['swal_error'] = 'Member profile not found. Please contact support.';
        header("Location: profile.php");
        exit();
    }
    
    // Get system settings
    $settings_stmt = $conn->query("SELECT setting_key, setting_value FROM settings");
    $settings = [];
    while ($row = $settings_stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    $org_name = $settings['org_name'] ?? 'SACCOS';
    $org_email = $settings['org_email'] ?? 'info@saccos.co.tz';
    $org_phone = $settings['org_phone'] ?? '+255XXXXXXXXX';
    $org_address = $settings['org_address'] ?? 'Dar es Salaam, Tanzania';
    $currency = $settings['currency'] ?? 'TZS';
    $share_price = $settings['share_price'] ?? 1000;
    
    // Get filter parameters
    $statement_type = isset($_GET['type']) ? $_GET['type'] : 'all';
    $date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
    $date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
    $format = isset($_GET['format']) ? $_GET['format'] : 'html';
    
    // Validate dates
    if ($date_from > $date_to) {
        $temp = $date_from;
        $date_from = $date_to;
        $date_to = $temp;
    }
    
    // Get savings summary for the period
    $savings_stmt = $conn->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN deposit_type = 'deposit' AND deposit_date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) as period_deposits,
            COALESCE(SUM(CASE WHEN deposit_type = 'withdrawal' AND deposit_date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) as period_withdrawals,
            COALESCE(SUM(CASE WHEN deposit_type = 'deposit' AND deposit_date <= ? THEN amount ELSE 0 END), 0) as total_deposits,
            COALESCE(SUM(CASE WHEN deposit_type = 'withdrawal' AND deposit_date <= ? THEN amount ELSE 0 END), 0) as total_withdrawals,
            COALESCE(SUM(CASE WHEN deposit_type = 'deposit' AND deposit_date <= ? THEN amount ELSE -amount END), 0) as closing_balance
        FROM savings 
        WHERE member_id = ?
    ");
    $savings_stmt->execute([$date_from, $date_to, $date_from, $date_to, $date_to, $date_to, $date_to, $member_id]);
    $savings_summary = $savings_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get detailed savings transactions
    $savings_transactions = [];
    if ($statement_type == 'all' || $statement_type == 'savings') {
        $trans_stmt = $conn->prepare("
            SELECT 'Savings' as statement_type, receipt_number as reference, amount, deposit_date as transaction_date, 
                   deposit_type as transaction_type, payment_method, transaction_reference, notes, recorded_by,
                   NULL as loan_number, NULL as loan_type, NULL as status
            FROM savings 
            WHERE member_id = ? AND deposit_date BETWEEN ? AND ?
            ORDER BY deposit_date DESC, created_at DESC
        ");
        $trans_stmt->execute([$member_id, $date_from, $date_to]);
        $savings_transactions = $trans_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get loan transactions for the period
    $loan_transactions = [];
    if ($statement_type == 'all' || $statement_type == 'loans') {
        // Loan applications
        $loan_app_stmt = $conn->prepare("
            SELECT 'Loan Application' as statement_type, loan_number as reference, requested_amount as amount, 
                   application_date as transaction_date, 'application' as transaction_type, 
                   NULL as payment_method, NULL as transaction_reference, loan_purpose as notes,
                   NULL as recorded_by, loan_number, lt.name as loan_type, status
            FROM loans l
            JOIN loan_types lt ON l.loan_type_id = lt.id
            WHERE l.member_id = ? AND l.application_date BETWEEN ? AND ?
        ");
        $loan_app_stmt->execute([$member_id, $date_from, $date_to]);
        $loan_apps = $loan_app_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Loan payments
        $loan_pay_stmt = $conn->prepare("
            SELECT 'Loan Payment' as statement_type, lp.payment_number as reference, lp.amount, 
                   lp.payment_date as transaction_date, 'payment' as transaction_type, 
                   lp.payment_method, lp.transaction_reference, lp.notes,
                   lp.recorded_by, l.loan_number, lt.name as loan_type, l.status
            FROM loan_payments lp
            JOIN loans l ON lp.loan_id = l.id
            JOIN loan_types lt ON l.loan_type_id = lt.id
            WHERE l.member_id = ? AND lp.payment_date BETWEEN ? AND ?
            ORDER BY lp.payment_date DESC
        ");
        $loan_pay_stmt->execute([$member_id, $date_from, $date_to]);
        $loan_payments = $loan_pay_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $loan_transactions = array_merge($loan_apps, $loan_payments);
        usort($loan_transactions, function($a, $b) {
            return strtotime($b['transaction_date']) - strtotime($a['transaction_date']);
        });
    }
    
    // Get share transactions for the period
    $share_transactions = [];
    if ($statement_type == 'all' || $statement_type == 'shares') {
        $share_stmt = $conn->prepare("
            SELECT 'Share Purchase' as statement_type, share_number as reference, total_amount as amount, 
                   purchase_date as transaction_date, 'purchase' as transaction_type, 
                   NULL as payment_method, transaction_reference, NULL as notes,
                   recorded_by, NULL as loan_number, NULL as loan_type, payment_status as status
            FROM shares 
            WHERE member_id = ? AND purchase_date BETWEEN ? AND ?
            ORDER BY purchase_date DESC
        ");
        $share_stmt->execute([$member_id, $date_from, $date_to]);
        $share_transactions = $share_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Merge all transactions
    $all_transactions = array_merge($savings_transactions, $loan_transactions, $share_transactions);
    usort($all_transactions, function($a, $b) {
        return strtotime($b['transaction_date']) - strtotime($a['transaction_date']);
    });
    
    // Get current balances
    // Savings balance
    $savings_balance = $savings_summary['closing_balance'] ?? 0;
    
    // Shares total
    $shares_stmt = $conn->prepare("
        SELECT COALESCE(SUM(total_amount), 0) as shares_total,
               COALESCE(SUM(number_of_shares), 0) as shares_units
        FROM shares 
        WHERE member_id = ? AND payment_status = 'paid'
    ");
    $shares_stmt->execute([$member_id]);
    $shares_data = $shares_stmt->fetch(PDO::FETCH_ASSOC);
    $shares_total = $shares_data['shares_total'] ?? 0;
    $shares_units = $shares_data['shares_units'] ?? 0;
    
    // Active loans summary
    $loans_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as active_loans,
            COALESCE(SUM(approved_amount), 0) as total_borrowed,
            COALESCE((SELECT SUM(amount) FROM loan_payments lp WHERE lp.loan_id = l.id), 0) as total_repaid
        FROM loans l
        WHERE l.member_id = ? AND l.status IN ('active', 'approved')
    ");
    $loans_stmt->execute([$member_id]);
    $loans_data = $loans_stmt->fetch(PDO::FETCH_ASSOC);
    $outstanding_loans = ($loans_data['total_borrowed'] ?? 0) - ($loans_data['total_repaid'] ?? 0);
    
    // Calculate totals for the period
    $total_deposits_period = $savings_summary['period_deposits'] ?? 0;
    $total_withdrawals_period = $savings_summary['period_withdrawals'] ?? 0;
    $total_loan_applications = array_sum(array_column($loan_apps ?? [], 'amount'));
    $total_loan_payments = array_sum(array_column($loan_payments ?? [], 'amount'));
    $total_share_purchases = array_sum(array_column($share_transactions, 'amount'));
    
    // Generate PDF if format is PDF (using HTML/CSS for print)
    if ($format === 'pdf' || $format === 'print') {
        // Set up for printing - will use browser print functionality
        $print_mode = true;
    } else {
        $print_mode = false;
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $all_transactions = [];
    $savings_balance = 0;
    $shares_total = 0;
    $shares_units = 0;
    $outstanding_loans = 0;
}

$page_title = 'Financial Statements | SACCOS MS';

// For PDF/Print mode, use a simplified layout
if ($print_mode) {
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Financial Statement - <?php echo htmlspecialchars($member_number); ?></title>
        <meta charset="utf-8">
        <style>
            body {
                font-family: Arial, sans-serif;
                margin: 20px;
                font-size: 12px;
            }
            .header {
                text-align: center;
                margin-bottom: 30px;
                border-bottom: 2px solid #2c694e;
                padding-bottom: 10px;
            }
            .header h1 {
                color: #2c694e;
                margin: 0;
            }
            .member-info {
                margin-bottom: 20px;
                padding: 10px;
                background: #f5f5f5;
            }
            .statement-period {
                text-align: center;
                margin: 20px 0;
                font-weight: bold;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 20px;
            }
            th, td {
                border: 1px solid #ddd;
                padding: 8px;
                text-align: left;
            }
            th {
                background-color: #2c694e;
                color: white;
            }
            .summary-box {
                margin: 20px 0;
                padding: 10px;
                background: #e8f5e9;
            }
            .footer {
                margin-top: 30px;
                text-align: center;
                font-size: 10px;
                color: #666;
                border-top: 1px solid #ddd;
                padding-top: 10px;
            }
            .text-right {
                text-align: right;
            }
            .total-row {
                font-weight: bold;
                background-color: #f0f0f0;
            }
            @media print {
                body {
                    margin: 0;
                    padding: 10px;
                }
                .no-print {
                    display: none;
                }
            }
        </style>
    </head>
    <body>
        <div class="header">
            <h1><?php echo htmlspecialchars($org_name); ?></h1>
            <p><?php echo htmlspecialchars($org_address); ?><br>Tel: <?php echo htmlspecialchars($org_phone); ?> | Email: <?php echo htmlspecialchars($org_email); ?></p>
            <h3>Member Financial Statement</h3>
        </div>
        
        <div class="member-info">
            <table style="border: none; width: 100%;">
                <tr style="border: none;">
                    <td style="border: none;"><strong>Member Name:</strong> <?php echo htmlspecialchars($member_name); ?></td>
                    <td style="border: none;"><strong>Member Number:</strong> <?php echo htmlspecialchars($member_number); ?></td>
                </tr>
                <tr style="border: none;">
                    <td style="border: none;"><strong>Phone:</strong> <?php echo htmlspecialchars($member_phone); ?></td>
                    <td style="border: none;"><strong>Membership Date:</strong> <?php echo date('d M Y', strtotime($membership_date)); ?></td>
                </tr>
            </table>
        </div>
        
        <div class="statement-period">
            Statement Period: <?php echo date('d M Y', strtotime($date_from)); ?> to <?php echo date('d M Y', strtotime($date_to)); ?>
        </div>
        
        <!-- Summary -->
        <div class="summary-box">
            <h3>Account Summary as at <?php echo date('d M Y', strtotime($date_to)); ?></h3>
            <table style="width: 50%;">
                <tr><td>Total Savings Balance:</td><td class="text-right"><strong>TZS <?php echo number_format($savings_balance, 0); ?></strong></td></tr>
                <tr><td>Total Share Value:</td><td class="text-right"><strong>TZS <?php echo number_format($shares_total, 0); ?></strong></td></tr>
                <tr><td>Total Share Units:</td><td class="text-right"><strong><?php echo number_format($shares_units, 0); ?></strong></td></tr>
                <tr><td>Outstanding Loan Balance:</td><td class="text-right"><strong>TZS <?php echo number_format($outstanding_loans, 0); ?></strong></td></tr>
                <tr style="background-color: #d4edda;">
                    <td><strong>Total Net Assets:</strong></td>
                    <td class="text-right"><strong>TZS <?php echo number_format($savings_balance + $shares_total - $outstanding_loans, 0); ?></strong></td>
                </tr>
            </table>
        </div>
        
        <!-- Period Summary -->
        <h3>Period Summary (<?php echo date('d M Y', strtotime($date_from)); ?> - <?php echo date('d M Y', strtotime($date_to)); ?>)</h3>
        <table>
            <tr>
                <th>Category</th>
                <th class="text-right">Amount (TZS)</th>
            </tr>
            <tr><td>Total Savings Deposits</td><td class="text-right"><?php echo number_format($total_deposits_period, 0); ?></td></tr>
            <tr><td>Total Savings Withdrawals</td><td class="text-right"><?php echo number_format($total_withdrawals_period, 0); ?></td></tr>
            <tr><td>Net Savings Change</td><td class="text-right"><?php echo number_format($total_deposits_period - $total_withdrawals_period, 0); ?></td></tr>
            <tr><td>Total Loan Applications</td><td class="text-right"><?php echo number_format($total_loan_applications, 0); ?></td></tr>
            <tr><td>Total Loan Payments</td><td class="text-right"><?php echo number_format($total_loan_payments, 0); ?></td></tr>
            <tr><td>Total Share Purchases</td><td class="text-right"><?php echo number_format($total_share_purchases, 0); ?></td></tr>
        </table>
        
        <!-- Transaction Details -->
        <h3>Transaction Details</h3>
        <?php if (empty($all_transactions)): ?>
        <p>No transactions found for the selected period.</p>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Reference</th>
                    <th>Description</th>
                    <th class="text-right">Amount (TZS)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($all_transactions as $transaction): ?>
                <tr>
                    <td><?php echo date('d M Y', strtotime($transaction['transaction_date'])); ?></td>
                    <td><?php echo htmlspecialchars($transaction['statement_type']); ?></td>
                    <td><?php echo htmlspecialchars($transaction['reference']); ?></td>
                    <td>
                        <?php 
                        if ($transaction['statement_type'] == 'Savings') {
                            echo ucfirst($transaction['transaction_type']);
                            if (!empty($transaction['notes'])) echo ' - ' . htmlspecialchars(substr($transaction['notes'], 0, 50));
                        } elseif ($transaction['statement_type'] == 'Loan Application') {
                            echo 'Loan Application - ' . htmlspecialchars($transaction['loan_type'] ?? '');
                            echo ' (Status: ' . $transaction['status'] . ')';
                        } elseif ($transaction['statement_type'] == 'Loan Payment') {
                            echo 'Loan Payment - ' . htmlspecialchars($transaction['loan_type'] ?? '');
                        } elseif ($transaction['statement_type'] == 'Share Purchase') {
                            echo 'Share Purchase - ' . number_format($transaction['amount'] / $share_price, 0) . ' shares';
                        }
                        ?>
                    </td>
                    <td class="text-right">
                        <?php 
                        if ($transaction['statement_type'] == 'Savings') {
                            if ($transaction['transaction_type'] == 'deposit') {
                                echo '<span style="color:green;">+ ' . number_format($transaction['amount'], 0) . '</span>';
                            } else {
                                echo '<span style="color:red;">- ' . number_format($transaction['amount'], 0) . '</span>';
                            }
                        } else {
                            echo number_format($transaction['amount'], 0);
                        }
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        
        <div class="footer">
            <p>This is a computer-generated statement. No signature is required.<br>
            Generated on: <?php echo date('d M Y, h:i A'); ?></p>
        </div>
        
        <div class="no-print" style="text-align: center; margin-top: 20px;">
            <button onclick="window.print();" style="padding: 10px 20px; background: #2c694e; color: white; border: none; border-radius: 5px; cursor: pointer;">Print Statement</button>
            <button onclick="window.close();" style="padding: 10px 20px; background: #666; color: white; border: none; border-radius: 5px; cursor: pointer; margin-left: 10px;">Close</button>
        </div>
    </body>
    </html>
    <?php
    exit();
}

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<!-- SweetAlert Messages -->
<?php if (isset($_SESSION['swal_success'])): ?>
<script>
Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', timer: 2000, showConfirmButton: false });
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<?php if (isset($_SESSION['swal_error'])): ?>
<script>
Swal.fire({ icon: 'error', title: 'Error!', text: '<?php echo addslashes($_SESSION['swal_error']); ?>' });
</script>
<?php unset($_SESSION['swal_error']); endif; ?>

<main class="lg:ml-[280px] min-h-screen p-4 md:p-6 lg:p-8 bg-background">
    <!-- Page Header -->
    <div class="mb-6">
        <h1 class="text-2xl md:text-3xl font-bold text-on-surface">Financial Statements</h1>
        <p class="text-on-surface-variant mt-1">View, print, and download your financial statements and transaction history.</p>
    </div>

    <!-- Current Balances Summary -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <div class="bg-gradient-to-r from-secondary to-secondary/80 rounded-2xl p-5 text-white shadow-sm">
            <p class="text-sm opacity-80">Savings Balance</p>
            <p class="text-2xl font-bold">TZS <?php echo number_format($savings_balance, 0); ?></p>
            <p class="text-xs opacity-70 mt-2">As of <?php echo date('d M Y'); ?></p>
        </div>
        <div class="bg-gradient-to-r from-blue-600 to-blue-500 rounded-2xl p-5 text-white shadow-sm">
            <p class="text-sm opacity-80">Share Value</p>
            <p class="text-2xl font-bold">TZS <?php echo number_format($shares_total, 0); ?></p>
            <p class="text-xs opacity-70 mt-2"><?php echo number_format($shares_units, 0); ?> units</p>
        </div>
        <div class="bg-gradient-to-r from-orange-500 to-orange-400 rounded-2xl p-5 text-white shadow-sm">
            <p class="text-sm opacity-80">Outstanding Loans</p>
            <p class="text-2xl font-bold">TZS <?php echo number_format($outstanding_loans, 0); ?></p>
            <p class="text-xs opacity-70 mt-2"><?php echo $loans_data['active_loans'] ?? 0; ?> active loan(s)</p>
        </div>
        <div class="bg-gradient-to-r from-purple-600 to-purple-500 rounded-2xl p-5 text-white shadow-sm">
            <p class="text-sm opacity-80">Net Assets</p>
            <p class="text-2xl font-bold">TZS <?php echo number_format($savings_balance + $shares_total - $outstanding_loans, 0); ?></p>
            <p class="text-xs opacity-70 mt-2">Savings + Shares - Loans</p>
        </div>
    </div>

    <!-- Statement Filter Form -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h2 class="font-bold text-on-surface text-lg flex items-center gap-2">
                <span class="material-symbols-outlined text-secondary">filter_alt</span>
                Generate Statement
            </h2>
        </div>
        
        <form method="GET" action="" class="p-6" id="statementForm">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-5">
                <!-- Statement Type -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Statement Type</label>
                    <select name="type" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                        <option value="all" <?php echo $statement_type == 'all' ? 'selected' : ''; ?>>All Transactions</option>
                        <option value="savings" <?php echo $statement_type == 'savings' ? 'selected' : ''; ?>>Savings Only</option>
                        <option value="loans" <?php echo $statement_type == 'loans' ? 'selected' : ''; ?>>Loans Only</option>
                        <option value="shares" <?php echo $statement_type == 'shares' ? 'selected' : ''; ?>>Shares Only</option>
                    </select>
                </div>
                
                <!-- Date From -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Date From</label>
                    <input type="date" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>" 
                           class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                </div>
                
                <!-- Date To -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Date To</label>
                    <input type="date" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>" 
                           class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                </div>
                
                <!-- Quick Date Buttons -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Quick Select</label>
                    <div class="flex gap-2">
                        <button type="button" onclick="setQuickDate('month')" class="px-3 py-2 text-sm border rounded-lg hover:bg-gray-50">This Month</button>
                        <button type="button" onclick="setQuickDate('year')" class="px-3 py-2 text-sm border rounded-lg hover:bg-gray-50">This Year</button>
                    </div>
                </div>
            </div>
            
            <div class="flex justify-end gap-3 mt-6 pt-4 border-t">
                <button type="submit" name="format" value="html" class="px-4 py-2 bg-secondary text-white rounded-lg hover:bg-secondary/90 transition-colors">
                    Generate Statement
                </button>
                <button type="submit" name="format" value="print" class="px-4 py-2 border border-secondary text-secondary rounded-lg hover:bg-secondary/10 transition-colors">
                    <span class="material-symbols-outlined text-sm align-middle">print</span> Print / PDF
                </button>
            </div>
        </form>
    </div>

    <!-- Period Summary -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h3 class="font-bold text-on-surface text-lg">Period Summary</h3>
            <p class="text-sm text-gray-500 mt-1"><?php echo date('d M Y', strtotime($date_from)); ?> - <?php echo date('d M Y', strtotime($date_to)); ?></p>
        </div>
        <div class="p-6">
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="text-center p-3 bg-green-50 rounded-lg">
                    <p class="text-sm text-gray-600">Savings Deposits</p>
                    <p class="text-xl font-bold text-green-600">TZS <?php echo number_format($total_deposits_period, 0); ?></p>
                </div>
                <div class="text-center p-3 bg-red-50 rounded-lg">
                    <p class="text-sm text-gray-600">Savings Withdrawals</p>
                    <p class="text-xl font-bold text-red-600">TZS <?php echo number_format($total_withdrawals_period, 0); ?></p>
                </div>
                <div class="text-center p-3 bg-blue-50 rounded-lg">
                    <p class="text-sm text-gray-600">Loan Applications</p>
                    <p class="text-xl font-bold text-blue-600">TZS <?php echo number_format($total_loan_applications, 0); ?></p>
                </div>
                <div class="text-center p-3 bg-purple-50 rounded-lg">
                    <p class="text-sm text-gray-600">Loan Payments</p>
                    <p class="text-xl font-bold text-purple-600">TZS <?php echo number_format($total_loan_payments, 0); ?></p>
                </div>
            </div>
            <div class="mt-4 p-3 bg-gray-50 rounded-lg text-center">
                <p class="text-sm">Net Savings Change: 
                    <strong class="<?php echo ($total_deposits_period - $total_withdrawals_period) >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                        TZS <?php echo number_format($total_deposits_period - $total_withdrawals_period, 0); ?>
                    </strong>
                    | Share Purchases: <strong>TZS <?php echo number_format($total_share_purchases, 0); ?></strong>
                </p>
            </div>
        </div>
    </div>

    <!-- Transactions Table -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-bold text-on-surface text-lg">Transaction History</h3>
            <div class="text-sm text-gray-500">
                <?php echo count($all_transactions); ?> transaction(s) found
            </div>
        </div>
        
        <?php if (empty($all_transactions)): ?>
        <div class="p-8 text-center text-gray-500">
            <span class="material-symbols-outlined text-5xl mb-3">inbox</span>
            <p>No transactions found for the selected period and criteria.</p>
            <p class="text-sm mt-2">Try adjusting your date range or statement type.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr class="text-left text-sm text-gray-600">
                        <th class="px-5 py-3 font-medium">Date</th>
                        <th class="px-5 py-3 font-medium">Type</th>
                        <th class="px-5 py-3 font-medium">Reference</th>
                        <th class="px-5 py-3 font-medium">Description</th>
                        <th class="px-5 py-3 font-medium text-right">Amount (TZS)</th>
                        <th class="px-5 py-3 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php 
                    $running_balance_savings = $savings_balance;
                    foreach ($all_transactions as $transaction): 
                        $status_color = '';
                        $status_text = '';
                        if (isset($transaction['status'])) {
                            switch($transaction['status']) {
                                case 'paid': $status_color = 'bg-green-100 text-green-700'; $status_text = 'Paid'; break;
                                case 'pending': $status_color = 'bg-yellow-100 text-yellow-700'; $status_text = 'Pending'; break;
                                case 'active': $status_color = 'bg-blue-100 text-blue-700'; $status_text = 'Active'; break;
                                case 'completed': $status_color = 'bg-gray-100 text-gray-700'; $status_text = 'Completed'; break;
                                default: $status_color = 'bg-gray-100 text-gray-700'; $status_text = ucfirst($transaction['status']);
                            }
                        }
                    ?>
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-5 py-3 text-sm"><?php echo date('d M Y', strtotime($transaction['transaction_date'])); ?> </td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium
                                <?php echo $transaction['statement_type'] == 'Savings' ? 'bg-green-100 text-green-700' : 
                                    ($transaction['statement_type'] == 'Loan Application' ? 'bg-blue-100 text-blue-700' : 
                                    ($transaction['statement_type'] == 'Loan Payment' ? 'bg-purple-100 text-purple-700' : 'bg-orange-100 text-orange-700')); ?>">
                                <?php echo $transaction['statement_type']; ?>
                            </span>
                        </td>
                        <td class="px-5 py-3 font-mono text-sm"><?php echo htmlspecialchars($transaction['reference']); ?></td>
                        <td class="px-5 py-3 text-sm max-w-[300px]">
                            <?php 
                            if ($transaction['statement_type'] == 'Savings') {
                                echo ucfirst($transaction['transaction_type']);
                                if (!empty($transaction['notes'])) echo '<br><span class="text-xs text-gray-400">' . htmlspecialchars(substr($transaction['notes'], 0, 50)) . '</span>';
                            } elseif ($transaction['statement_type'] == 'Loan Application') {
                                echo 'Loan Application - ' . htmlspecialchars($transaction['loan_type'] ?? '');
                                if (!empty($transaction['notes'])) echo '<br><span class="text-xs text-gray-400">' . htmlspecialchars(substr($transaction['notes'], 0, 50)) . '</span>';
                            } elseif ($transaction['statement_type'] == 'Loan Payment') {
                                echo 'Loan Payment - ' . htmlspecialchars($transaction['loan_type'] ?? '');
                                if (!empty($transaction['notes'])) echo '<br><span class="text-xs text-gray-400">' . htmlspecialchars(substr($transaction['notes'], 0, 50)) . '</span>';
                            } elseif ($transaction['statement_type'] == 'Share Purchase') {
                                $units = $transaction['amount'] / $share_price;
                                echo 'Purchase of ' . number_format($units, 0) . ' shares';
                            }
                            ?>
                        </td>
                        <td class="px-5 py-3 text-right font-medium">
                            <?php if ($transaction['statement_type'] == 'Savings'): ?>
                                <?php if ($transaction['transaction_type'] == 'deposit'): ?>
                                    <span class="text-green-600">+ TZS <?php echo number_format($transaction['amount'], 0); ?></span>
                                <?php else: ?>
                                    <span class="text-red-600">- TZS <?php echo number_format($transaction['amount'], 0); ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span>TZS <?php echo number_format($transaction['amount'], 0); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3">
                            <?php if (isset($status_text)): ?>
                            <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $status_color; ?>">
                                <?php echo $status_text; ?>
                            </span>
                            <?php else: ?>
                            <span class="text-gray-400">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="bg-gray-50 font-medium">
                    <tr>
                        <td colspan="4" class="px-5 py-3 text-right">Total Transactions:</td>
                        <td class="px-5 py-3 text-right font-bold">TZS <?php echo number_format(array_sum(array_column($all_transactions, 'amount')), 0); ?></td>
                        <td class="px-5 py-3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Export & Download Section -->
    <div class="mt-6 flex flex-wrap gap-3 justify-between items-center">
        <div class="text-sm text-gray-500">
            <span class="material-symbols-outlined text-sm align-middle">info</span>
            For official statements, please visit any SACCOS branch.
        </div>
        <div class="flex gap-2">
            <button onclick="copyTableToClipboard()" class="px-4 py-2 border rounded-lg text-gray-600 hover:bg-gray-50 transition-colors flex items-center gap-2">
                <span class="material-symbols-outlined text-sm">content_copy</span>
                Copy to Clipboard
            </button>
            <button onclick="exportToCSV()" class="px-4 py-2 border rounded-lg text-gray-600 hover:bg-gray-50 transition-colors flex items-center gap-2">
                <span class="material-symbols-outlined text-sm">table_view</span>
                Export CSV
            </button>
        </div>
    </div>
</main>

<script>
// Quick date selection
function setQuickDate(period) {
    const today = new Date();
    let fromDate, toDate;
    
    toDate = today;
    
    if (period === 'month') {
        fromDate = new Date(today.getFullYear(), today.getMonth(), 1);
    } else if (period === 'year') {
        fromDate = new Date(today.getFullYear(), 0, 1);
    }
    
    if (fromDate) {
        document.querySelector('input[name="date_from"]').value = formatDateForInput(fromDate);
        document.querySelector('input[name="date_to"]').value = formatDateForInput(toDate);
    }
}

function formatDateForInput(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

// Export to CSV
function exportToCSV() {
    const table = document.querySelector('table');
    if (!table) {
        Swal.fire({ icon: 'info', title: 'No Data', text: 'No transactions to export.' });
        return;
    }
    
    let csv = [];
    // Get headers
    const headers = [];
    table.querySelectorAll('thead th').forEach(th => {
        headers.push(th.innerText.trim());
    });
    csv.push(headers.join(','));
    
    // Get data rows
    table.querySelectorAll('tbody tr').forEach(tr => {
        const row = [];
        tr.querySelectorAll('td').forEach(td => {
            let text = td.innerText.trim();
            // Remove currency symbol and commas for amount column
            text = text.replace(/[TZS,]/g, '').trim();
            // Wrap in quotes if contains comma
            if (text.includes(',')) text = `"${text}"`;
            row.push(text);
        });
        csv.push(row.join(','));
    });
    
    // Download CSV
    const blob = new Blob([csv.join('\n')], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `statement_<?php echo $member_number; ?>_${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
    
    Swal.fire({ icon: 'success', title: 'Exported!', text: 'CSV file has been downloaded.', timer: 2000, showConfirmButton: false });
}

// Copy table to clipboard
function copyTableToClipboard() {
    const table = document.querySelector('table');
    if (!table) {
        Swal.fire({ icon: 'info', title: 'No Data', text: 'No transactions to copy.' });
        return;
    }
    
    let text = '';
    // Get headers
    table.querySelectorAll('thead th').forEach(th => {
        text += th.innerText.trim() + '\t';
    });
    text += '\n';
    
    // Get data rows
    table.querySelectorAll('tbody tr').forEach(tr => {
        tr.querySelectorAll('td').forEach(td => {
            text += td.innerText.trim().replace(/\n/g, ' ') + '\t';
        });
        text += '\n';
    });
    
    navigator.clipboard.writeText(text).then(() => {
        Swal.fire({ icon: 'success', title: 'Copied!', text: 'Table copied to clipboard.', timer: 1500, showConfirmButton: false });
    }).catch(() => {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Failed to copy table.' });
    });
}

// Form validation
document.getElementById('statementForm')?.addEventListener('submit', function(e) {
    const dateFrom = document.querySelector('input[name="date_from"]').value;
    const dateTo = document.querySelector('input[name="date_to"]').value;
    
    if (dateFrom && dateTo && dateFrom > dateTo) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Invalid Date Range',
            text: 'Start date cannot be after end date.'
        });
    }
});
</script>

<style>
/* Table styling for better readability */
table {
    font-size: 13px;
}

th {
    white-space: nowrap;
}

td {
    vertical-align: middle;
}

/* Status badges */
.badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
</style>

<?php include 'includes/footer.php'; ?>