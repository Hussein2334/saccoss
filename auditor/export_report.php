<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has auditor role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'auditor') {
    header("Location: login.php");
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
    
    // Get parameters
    $report_type = isset($_GET['type']) ? $_GET['type'] : 'dashboard';
    $start_date = isset($_GET['start_date']) && $_GET['start_date'] ? $_GET['start_date'] : date('Y-m-01');
    $end_date = isset($_GET['end_date']) && $_GET['end_date'] ? $_GET['end_date'] : date('Y-m-d');
    $year = isset($_GET['year']) ? $_GET['year'] : date('Y');
    $format = isset($_GET['format']) ? $_GET['format'] : 'csv';
    
    // Get organization settings
    $settings_query = "SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('org_name', 'org_email', 'org_phone', 'org_address', 'currency')";
    $settings_stmt = $conn->prepare($settings_query);
    $settings_stmt->execute();
    $settings = [];
    while ($row = $settings_stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    
    $org_name = $settings['org_name'] ?? 'SACCOS Management System';
    $currency = $settings['currency'] ?? 'TZS';
    
    // ============ COLLECT DATA BASED ON REPORT TYPE ============
    $report_title = '';
    $report_data = [];
    $summary_stats = [];
    
    if ($report_type == 'dashboard') {
        $report_title = 'Financial Dashboard Report';
        
        // Member stats
        $member_stmt = $conn->prepare("SELECT 
                                        COUNT(*) as total_members,
                                        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_members,
                                        SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) as male_members,
                                        SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) as female_members
                                        FROM members");
        $member_stmt->execute();
        $member_stats = $member_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Savings stats
        $savings_stmt = $conn->prepare("SELECT 
                                        SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE 0 END) as total_deposits,
                                        SUM(CASE WHEN deposit_type = 'withdrawal' THEN amount ELSE 0 END) as total_withdrawals,
                                        (SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE 0 END) - SUM(CASE WHEN deposit_type = 'withdrawal' THEN amount ELSE 0 END)) as net_savings
                                        FROM savings
                                        WHERE deposit_date BETWEEN :start_date AND :end_date");
        $savings_stmt->bindValue(':start_date', $start_date);
        $savings_stmt->bindValue(':end_date', $end_date);
        $savings_stmt->execute();
        $savings_stats = $savings_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Shares stats
        $shares_stmt = $conn->prepare("SELECT SUM(total_amount) as total_share_capital, SUM(number_of_shares) as total_shares FROM shares");
        $shares_stmt->execute();
        $shares_stats = $shares_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Loans stats
        $loans_stmt = $conn->prepare("SELECT 
                                        COUNT(*) as total_loans,
                                        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_loans,
                                        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_loans,
                                        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_loans,
                                        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_loans,
                                        SUM(CASE WHEN status = 'defaulted' THEN 1 ELSE 0 END) as defaulted_loans,
                                        SUM(approved_amount) as total_approved,
                                        COALESCE(SUM(approved_amount - (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = loans.id)), 0) as total_outstanding
                                        FROM loans");
        $loans_stmt->execute();
        $loans_stats = $loans_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Monthly trends
        $monthly_stmt = $conn->prepare("SELECT 
                                        DATE_FORMAT(deposit_date, '%Y-%m') as month,
                                        SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE 0 END) as deposits
                                        FROM savings
                                        WHERE DATE_FORMAT(deposit_date, '%Y') = :year
                                        GROUP BY DATE_FORMAT(deposit_date, '%Y-%m')
                                        ORDER BY month ASC");
        $monthly_stmt->bindValue(':year', $year);
        $monthly_stmt->execute();
        $monthly_trends = $monthly_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $summary_stats = [
            'total_members' => $member_stats['total_members'] ?? 0,
            'active_members' => $member_stats['active_members'] ?? 0,
            'net_savings' => $savings_stats['net_savings'] ?? 0,
            'share_capital' => $shares_stats['total_share_capital'] ?? 0,
            'total_loans' => $loans_stats['total_loans'] ?? 0,
            'active_loans' => $loans_stats['active_loans'] ?? 0,
            'total_outstanding' => $loans_stats['total_outstanding'] ?? 0,
            'collection_rate' => ($loans_stats['total_approved'] > 0) ? 
                                (($loans_stats['total_approved'] - $loans_stats['total_outstanding']) / $loans_stats['total_approved']) * 100 : 0
        ];
        
        $report_data = [
            'summary' => $summary_stats,
            'monthly_trends' => $monthly_trends,
            'period' => ['start_date' => $start_date, 'end_date' => $end_date, 'year' => $year]
        ];
        
    } elseif ($report_type == 'members') {
        $report_title = 'Membership Report';
        
        // Member list with details
        $member_list_stmt = $conn->prepare("SELECT 
                                            member_number, first_name, last_name, gender, phone, email, 
                                            region, district, occupation, membership_date, status
                                            FROM members 
                                            ORDER BY created_at DESC");
        $member_list_stmt->execute();
        $member_list = $member_list_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Member statistics by region
        $region_stats_stmt = $conn->prepare("SELECT 
                                            region, COUNT(*) as member_count 
                                            FROM members 
                                            WHERE region IS NOT NULL 
                                            GROUP BY region 
                                            ORDER BY member_count DESC");
        $region_stats_stmt->execute();
        $region_stats = $region_stats_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $summary_stats = [
            'total_members' => count($member_list),
            'male_count' => count(array_filter($member_list, function($m) { return $m['gender'] == 'male'; })),
            'female_count' => count(array_filter($member_list, function($m) { return $m['gender'] == 'female'; })),
            'active_count' => count(array_filter($member_list, function($m) { return $m['status'] == 'active'; })),
            'region_count' => count($region_stats)
        ];
        
        $report_data = [
            'summary' => $summary_stats,
            'members' => $member_list,
            'region_stats' => $region_stats
        ];
        
    } elseif ($report_type == 'savings') {
        $report_title = 'Savings Report';
        
        // Savings transactions
        $savings_stmt = $conn->prepare("SELECT 
                                        s.receipt_number, s.amount, s.deposit_date, s.deposit_type, 
                                        s.payment_method, s.transaction_reference,
                                        m.member_number, m.first_name, m.last_name, m.phone
                                        FROM savings s
                                        JOIN members m ON s.member_id = m.id
                                        WHERE s.deposit_date BETWEEN :start_date AND :end_date
                                        ORDER BY s.deposit_date DESC");
        $savings_stmt->bindValue(':start_date', $start_date);
        $savings_stmt->bindValue(':end_date', $end_date);
        $savings_stmt->execute();
        $savings_transactions = $savings_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Member savings balances
        $member_balances_stmt = $conn->prepare("SELECT 
                                                m.member_number, m.first_name, m.last_name,
                                                COALESCE(SUM(CASE WHEN s.deposit_type = 'deposit' THEN s.amount ELSE 0 END), 0) as total_deposits,
                                                COALESCE(SUM(CASE WHEN s.deposit_type = 'withdrawal' THEN s.amount ELSE 0 END), 0) as total_withdrawals
                                                FROM members m
                                                LEFT JOIN savings s ON m.id = s.member_id
                                                GROUP BY m.id, m.member_number, m.first_name, m.last_name
                                                HAVING total_deposits > 0 OR total_withdrawals > 0
                                                ORDER BY total_deposits DESC");
        $member_balances_stmt->execute();
        $member_balances = $member_balances_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $summary_stats = [
            'total_deposits' => array_sum(array_column($savings_transactions, 'amount')),
            'deposit_count' => count(array_filter($savings_transactions, function($t) { return $t['deposit_type'] == 'deposit'; })),
            'withdrawal_count' => count(array_filter($savings_transactions, function($t) { return $t['deposit_type'] == 'withdrawal'; })),
            'unique_depositors' => count(array_unique(array_column($savings_transactions, 'member_number')))
        ];
        
        $report_data = [
            'summary' => $summary_stats,
            'transactions' => $savings_transactions,
            'member_balances' => $member_balances,
            'period' => ['start_date' => $start_date, 'end_date' => $end_date]
        ];
        
    } elseif ($report_type == 'loans') {
        $report_title = 'Loans Portfolio Report';
        
        // Loan details
        $loans_stmt = $conn->prepare("SELECT 
                                        l.loan_number, l.requested_amount, l.approved_amount, 
                                        l.interest_rate, l.repayment_period, l.monthly_installment,
                                        l.application_date, l.disbursement_date, l.status,
                                        m.member_number, m.first_name, m.last_name, m.phone,
                                        lt.name as loan_type_name,
                                        (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_paid
                                        FROM loans l
                                        JOIN members m ON l.member_id = m.id
                                        JOIN loan_types lt ON l.loan_type_id = lt.id
                                        ORDER BY l.created_at DESC");
        $loans_stmt->execute();
        $loans_list = $loans_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Loan payments
        $payments_stmt = $conn->prepare("SELECT 
                                        lp.payment_number, lp.amount, lp.principal_amount, lp.interest_amount,
                                        lp.penalty_amount, lp.payment_date, lp.payment_method,
                                        l.loan_number, m.member_number, m.first_name, m.last_name
                                        FROM loan_payments lp
                                        JOIN loans l ON lp.loan_id = l.id
                                        JOIN members m ON l.member_id = m.id
                                        WHERE lp.payment_date BETWEEN :start_date AND :end_date
                                        ORDER BY lp.payment_date DESC");
        $payments_stmt->bindValue(':start_date', $start_date);
        $payments_stmt->bindValue(':end_date', $end_date);
        $payments_stmt->execute();
        $loan_payments = $payments_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Loans by type
        $loans_by_type_stmt = $conn->prepare("SELECT 
                                                lt.name as loan_type,
                                                COUNT(l.id) as count,
                                                SUM(l.approved_amount) as total_amount
                                                FROM loans l
                                                JOIN loan_types lt ON l.loan_type_id = lt.id
                                                GROUP BY lt.id, lt.name");
        $loans_by_type_stmt->execute();
        $loans_by_type = $loans_by_type_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $summary_stats = [
            'total_loans' => count($loans_list),
            'active_loans' => count(array_filter($loans_list, function($l) { return $l['status'] == 'active'; })),
            'completed_loans' => count(array_filter($loans_list, function($l) { return $l['status'] == 'completed'; })),
            'defaulted_loans' => count(array_filter($loans_list, function($l) { return $l['status'] == 'defaulted'; })),
            'total_disbursed' => array_sum(array_column($loans_list, 'approved_amount')),
            'total_collected' => array_sum(array_column($loan_payments, 'amount')),
            'total_penalties' => array_sum(array_column($loan_payments, 'penalty_amount'))
        ];
        
        $report_data = [
            'summary' => $summary_stats,
            'loans' => $loans_list,
            'payments' => $loan_payments,
            'loans_by_type' => $loans_by_type,
            'period' => ['start_date' => $start_date, 'end_date' => $end_date]
        ];
        
    } elseif ($report_type == 'audit') {
        $report_title = 'Audit Trail Report';
        
        $audit_stmt = $conn->prepare("SELECT 
                                        al.*,
                                        u.username,
                                        u.full_name,
                                        u.role
                                        FROM activity_logs al
                                        LEFT JOIN users u ON al.user_id = u.id
                                        WHERE DATE(al.timestamp) BETWEEN :start_date AND :end_date
                                        ORDER BY al.timestamp DESC");
        $audit_stmt->bindValue(':start_date', $start_date);
        $audit_stmt->bindValue(':end_date', $end_date);
        $audit_stmt->execute();
        $audit_logs = $audit_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Action summary
        $action_summary = [];
        foreach ($audit_logs as $log) {
            $action = $log['action'];
            if (!isset($action_summary[$action])) {
                $action_summary[$action] = 0;
            }
            $action_summary[$action]++;
        }
        
        $summary_stats = [
            'total_activities' => count($audit_logs),
            'unique_users' => count(array_unique(array_column($audit_logs, 'user_id'))),
            'action_summary' => $action_summary,
            'period' => ['start_date' => $start_date, 'end_date' => $end_date]
        ];
        
        $report_data = [
            'summary' => $summary_stats,
            'activities' => $audit_logs
        ];
    }
    
    // ============ EXPORT BASED ON FORMAT ============
    if ($format === 'csv') {
        // CSV Export
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $report_type . '_report_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Header with organization info
        fputcsv($output, [$org_name]);
        fputcsv($output, [$report_title]);
        fputcsv($output, ['Generated on: ' . date('Y-m-d H:i:s')]);
        fputcsv($output, []);
        
        // Summary section
        fputcsv($output, ['SUMMARY STATISTICS']);
        foreach ($summary_stats as $key => $value) {
            if (is_array($value)) {
                fputcsv($output, [ucfirst(str_replace('_', ' ', $key)) . ':', json_encode($value)]);
            } else {
                fputcsv($output, [ucfirst(str_replace('_', ' ', $key)) . ':', is_numeric($value) ? number_format($value, 2) : $value]);
            }
        }
        fputcsv($output, []);
        
        // Data section based on report type
        if ($report_type == 'dashboard' && !empty($report_data['monthly_trends'])) {
            fputcsv($output, ['MONTHLY TRENDS']);
            fputcsv($output, ['Month', 'Deposits']);
            foreach ($report_data['monthly_trends'] as $trend) {
                fputcsv($output, [$trend['month'], number_format($trend['deposits'], 2)]);
            }
            
        } elseif ($report_type == 'members' && !empty($report_data['members'])) {
            fputcsv($output, ['MEMBER LIST']);
            fputcsv($output, ['Member Number', 'Full Name', 'Gender', 'Phone', 'Email', 'Region', 'District', 'Occupation', 'Membership Date', 'Status']);
            foreach ($report_data['members'] as $member) {
                fputcsv($output, [
                    $member['member_number'],
                    $member['first_name'] . ' ' . $member['last_name'],
                    ucfirst($member['gender']),
                    $member['phone'],
                    $member['email'],
                    $member['region'],
                    $member['district'],
                    $member['occupation'],
                    $member['membership_date'],
                    ucfirst($member['status'])
                ]);
            }
            
            // Region statistics
            if (!empty($report_data['region_stats'])) {
                fputcsv($output, []);
                fputcsv($output, ['REGION STATISTICS']);
                fputcsv($output, ['Region', 'Member Count']);
                foreach ($report_data['region_stats'] as $region) {
                    fputcsv($output, [$region['region'], $region['member_count']]);
                }
            }
            
        } elseif ($report_type == 'savings' && !empty($report_data['transactions'])) {
            fputcsv($output, ['SAVINGS TRANSACTIONS']);
            fputcsv($output, ['Receipt No', 'Member', 'Phone', 'Amount', 'Date', 'Type', 'Payment Method', 'Reference']);
            foreach ($report_data['transactions'] as $transaction) {
                fputcsv($output, [
                    $transaction['receipt_number'],
                    $transaction['first_name'] . ' ' . $transaction['last_name'],
                    $transaction['phone'],
                    number_format($transaction['amount'], 2),
                    $transaction['deposit_date'],
                    ucfirst($transaction['deposit_type']),
                    ucfirst(str_replace('_', ' ', $transaction['payment_method'])),
                    $transaction['transaction_reference']
                ]);
            }
            
            // Member balances
            if (!empty($report_data['member_balances'])) {
                fputcsv($output, []);
                fputcsv($output, ['MEMBER SAVINGS BALANCES']);
                fputcsv($output, ['Member Number', 'Full Name', 'Total Deposits', 'Total Withdrawals', 'Net Balance']);
                foreach ($report_data['member_balances'] as $balance) {
                    $net = $balance['total_deposits'] - $balance['total_withdrawals'];
                    fputcsv($output, [
                        $balance['member_number'],
                        $balance['first_name'] . ' ' . $balance['last_name'],
                        number_format($balance['total_deposits'], 2),
                        number_format($balance['total_withdrawals'], 2),
                        number_format($net, 2)
                    ]);
                }
            }
            
        } elseif ($report_type == 'loans') {
            // Loans list
            if (!empty($report_data['loans'])) {
                fputcsv($output, ['LOANS PORTFOLIO']);
                fputcsv($output, ['Loan Number', 'Member', 'Phone', 'Loan Type', 'Approved Amount', 'Interest Rate', 'Period', 'Status', 'Total Paid', 'Outstanding']);
                foreach ($report_data['loans'] as $loan) {
                    $outstanding = ($loan['approved_amount'] ?? $loan['requested_amount']) - $loan['total_paid'];
                    fputcsv($output, [
                        $loan['loan_number'],
                        $loan['first_name'] . ' ' . $loan['last_name'],
                        $loan['phone'],
                        $loan['loan_type_name'],
                        number_format($loan['approved_amount'] ?? $loan['requested_amount'], 2),
                        $loan['interest_rate'] . '%',
                        $loan['repayment_period'] . ' months',
                        ucfirst(str_replace('_', ' ', $loan['status'])),
                        number_format($loan['total_paid'], 2),
                        number_format($outstanding, 2)
                    ]);
                }
            }
            
            // Loan payments
            if (!empty($report_data['payments'])) {
                fputcsv($output, []);
                fputcsv($output, ['LOAN PAYMENTS']);
                fputcsv($output, ['Payment No', 'Loan No', 'Member', 'Amount', 'Principal', 'Interest', 'Penalty', 'Date', 'Method']);
                foreach ($report_data['payments'] as $payment) {
                    fputcsv($output, [
                        $payment['payment_number'],
                        $payment['loan_number'],
                        $payment['first_name'] . ' ' . $payment['last_name'],
                        number_format($payment['amount'], 2),
                        number_format($payment['principal_amount'] ?? 0, 2),
                        number_format($payment['interest_amount'] ?? 0, 2),
                        number_format($payment['penalty_amount'] ?? 0, 2),
                        $payment['payment_date'],
                        ucfirst(str_replace('_', ' ', $payment['payment_method']))
                    ]);
                }
            }
            
            // Loans by type
            if (!empty($report_data['loans_by_type'])) {
                fputcsv($output, []);
                fputcsv($output, ['LOANS DISTRIBUTION BY TYPE']);
                fputcsv($output, ['Loan Type', 'Count', 'Total Amount']);
                foreach ($report_data['loans_by_type'] as $type) {
                    fputcsv($output, [
                        $type['loan_type'],
                        $type['count'],
                        number_format($type['total_amount'], 2)
                    ]);
                }
            }
            
        } elseif ($report_type == 'audit' && !empty($report_data['activities'])) {
            fputcsv($output, ['AUDIT TRAIL']);
            fputcsv($output, ['Timestamp', 'User', 'Role', 'Action', 'IP Address', 'Details']);
            foreach ($report_data['activities'] as $activity) {
                fputcsv($output, [
                    $activity['timestamp'],
                    $activity['username'] ?? 'System',
                    ucfirst($activity['role'] ?? 'System'),
                    $activity['action'],
                    $activity['ip_address'] ?? '-',
                    $activity['details'] ?? '-'
                ]);
            }
        }
        
        fclose($output);
        exit();
        
    } elseif ($format === 'pdf') {
        // For PDF, we'll use a simpler approach - generate HTML and convert
        // Since pure PHP PDF generation requires external libraries, we'll output HTML for printing
        header('Content-Type: text/html');
        header('Content-Disposition: inline; filename="' . $report_type . '_report_' . date('Y-m-d') . '.html"');
        
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <title><?php echo $report_title; ?></title>
            <style>
                body {
                    font-family: Arial, sans-serif;
                    margin: 40px;
                    line-height: 1.6;
                }
                .header {
                    text-align: center;
                    margin-bottom: 30px;
                    padding-bottom: 20px;
                    border-bottom: 2px solid #333;
                }
                .org-name {
                    font-size: 24px;
                    font-weight: bold;
                }
                .report-title {
                    font-size: 20px;
                    margin-top: 10px;
                    color: #2c694e;
                }
                .date-generated {
                    font-size: 12px;
                    color: #666;
                    margin-top: 10px;
                }
                .summary-section {
                    margin-bottom: 30px;
                }
                .summary-grid {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                    gap: 15px;
                    margin-top: 15px;
                }
                .summary-card {
                    background: #f5f5f5;
                    padding: 15px;
                    border-radius: 8px;
                    text-align: center;
                }
                .summary-label {
                    font-size: 12px;
                    color: #666;
                    text-transform: uppercase;
                }
                .summary-value {
                    font-size: 24px;
                    font-weight: bold;
                    margin-top: 5px;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 15px;
                    margin-bottom: 30px;
                }
                th, td {
                    border: 1px solid #ddd;
                    padding: 10px;
                    text-align: left;
                }
                th {
                    background-color: #2c694e;
                    color: white;
                }
                .footer {
                    text-align: center;
                    margin-top: 50px;
                    padding-top: 20px;
                    border-top: 1px solid #ddd;
                    font-size: 12px;
                    color: #666;
                }
                @media print {
                    body {
                        margin: 20px;
                    }
                    .no-print {
                        display: none;
                    }
                }
            </style>
        </head>
        <body>
            <div class="header">
                <div class="org-name"><?php echo htmlspecialchars($org_name); ?></div>
                <div class="report-title"><?php echo $report_title; ?></div>
                <div class="date-generated">Generated on: <?php echo date('Y-m-d H:i:s'); ?></div>
                <?php if (isset($report_data['period'])): ?>
                <div class="date-generated">Period: <?php echo $report_data['period']['start_date'] ?? $start_date; ?> to <?php echo $report_data['period']['end_date'] ?? $end_date; ?></div>
                <?php endif; ?>
            </div>
            
            <div class="summary-section">
                <h3>Summary Statistics</h3>
                <div class="summary-grid">
                    <?php foreach ($summary_stats as $key => $value): ?>
                        <?php if (!is_array($value)): ?>
                        <div class="summary-card">
                            <div class="summary-label"><?php echo ucfirst(str_replace('_', ' ', $key)); ?></div>
                            <div class="summary-value"><?php echo is_numeric($value) ? number_format($value, 0) : htmlspecialchars($value); ?></div>
                        </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <?php if ($report_type == 'members' && !empty($report_data['members'])): ?>
            <h3>Member List</h3>
            <table>
                <thead>
                    <tr><th>Member No</th><th>Full Name</th><th>Gender</th><th>Phone</th><th>Region</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($report_data['members'] as $member): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($member['member_number']); ?></td>
                        <td><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></td>
                        <td><?php echo ucfirst($member['gender']); ?></td>
                        <td><?php echo htmlspecialchars($member['phone']); ?></td>
                        <td><?php echo htmlspecialchars($member['region']); ?></td>
                        <td><?php echo ucfirst($member['status']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            
            <?php if ($report_type == 'savings' && !empty($report_data['transactions'])): ?>
            <h3>Savings Transactions</h3>
            <table>
                <thead>
                    <tr><th>Receipt No</th><th>Member</th><th>Amount</th><th>Date</th><th>Type</th><th>Method</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($report_data['transactions'] as $transaction): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($transaction['receipt_number']); ?></td>
                        <td><?php echo htmlspecialchars($transaction['first_name'] . ' ' . $transaction['last_name']); ?></td>
                        <td><?php echo number_format($transaction['amount'], 2); ?></td>
                        <td><?php echo $transaction['deposit_date']; ?></td>
                        <td><?php echo ucfirst($transaction['deposit_type']); ?></td>
                        <td><?php echo ucfirst(str_replace('_', ' ', $transaction['payment_method'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            
            <?php if ($report_type == 'loans' && !empty($report_data['loans'])): ?>
            <h3>Loans Portfolio</h3>
            <table>
                <thead>
                    <tr><th>Loan No</th><th>Member</th><th>Loan Type</th><th>Amount</th><th>Status</th><th>Outstanding</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($report_data['loans'] as $loan): ?>
                    <?php $outstanding = ($loan['approved_amount'] ?? $loan['requested_amount']) - $loan['total_paid']; ?>
                    <tr>
                        <td><?php echo htmlspecialchars($loan['loan_number']); ?></td>
                        <td><?php echo htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($loan['loan_type_name']); ?></td>
                        <td><?php echo number_format($loan['approved_amount'] ?? $loan['requested_amount'], 2); ?></td>
                        <td><?php echo ucfirst(str_replace('_', ' ', $loan['status'])); ?></td>
                        <td><?php echo number_format($outstanding, 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            
            <?php if ($report_type == 'audit' && !empty($report_data['activities'])): ?>
            <h3>Audit Trail</h3>
            <table>
                <thead>
                    <tr><th>Timestamp</th><th>User</th><th>Action</th><th>IP Address</th><th>Details</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($report_data['activities'] as $activity): ?>
                    <tr>
                        <td><?php echo $activity['timestamp']; ?></td>
                        <td><?php echo htmlspecialchars($activity['username'] ?? 'System'); ?></td>
                        <td><?php echo $activity['action']; ?></td>
                        <td><?php echo htmlspecialchars($activity['ip_address'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($activity['details'] ?? '-'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            
            <div class="footer">
                <p>This is a system-generated report. For any inquiries, please contact <?php echo $settings['org_email'] ?? 'support@saccos.co.tz'; ?></p>
                <button class="no-print" onclick="window.print()" style="margin-top: 20px; padding: 10px 20px; background: #2c694e; color: white; border: none; border-radius: 5px; cursor: pointer;">Print / Save as PDF</button>
            </div>
            
            <script>
                // Auto-print for PDF generation
                if (window.location.search.indexOf('auto_print=1') > -1) {
                    window.onload = function() { window.print(); }
                }
            </script>
        </body>
        </html>
        <?php
        exit();
    }
    
} catch (PDOException $e) {
    error_log("Export error: " . $e->getMessage());
    header('Content-Type: text/plain');
    echo "Error generating report: " . $e->getMessage();
    exit();
}
?>