<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has loan_officer role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'loan_officer') {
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
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Get parameters
$report_type = isset($_GET['type']) ? $_GET['type'] : 'loans';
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

// Get loan officer name
$officer_stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
$officer_stmt->execute([$_SESSION['user_id']]);
$officer_name = $officer_stmt->fetchColumn() ?? 'Loan Officer';

// ============ COLLECT DATA BASED ON REPORT TYPE ============
$report_title = '';
$report_data = [];
$summary_stats = [];

if ($report_type == 'loans') {
    $report_title = 'Loans Report';
    
    // Get loan applications data
    $loans_stmt = $conn->prepare("
        SELECT 
            l.loan_number,
            CONCAT(m.first_name, ' ', m.last_name) as member_name,
            m.member_number,
            m.phone,
            lt.name as loan_type,
            l.requested_amount,
            l.approved_amount,
            l.interest_rate,
            l.repayment_period,
            l.monthly_installment,
            l.total_payable,
            l.application_date,
            l.approval_date,
            l.disbursement_date,
            l.status,
            (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_paid,
            (SELECT COUNT(*) FROM loan_payments WHERE loan_id = l.id) as payment_count
        FROM loans l
        JOIN members m ON l.member_id = m.id
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.application_date BETWEEN :start_date AND :end_date
        ORDER BY l.application_date DESC
    ");
    $loans_stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
    $loans = $loans_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Summary statistics
    $summary_stats = [
        'total_applications' => count($loans),
        'total_requested' => array_sum(array_column($loans, 'requested_amount')),
        'total_approved' => array_sum(array_filter(array_column($loans, 'approved_amount'), function($v) { return $v !== null; })),
        'pending_count' => count(array_filter($loans, function($l) { return $l['status'] == 'pending'; })),
        'approved_count' => count(array_filter($loans, function($l) { return $l['status'] == 'approved'; })),
        'active_count' => count(array_filter($loans, function($l) { return $l['status'] == 'active'; })),
        'completed_count' => count(array_filter($loans, function($l) { return $l['status'] == 'completed'; })),
        'rejected_count' => count(array_filter($loans, function($l) { return $l['status'] == 'rejected'; }))
    ];
    
    $report_data = $loans;
    
} elseif ($report_type == 'payments') {
    $report_title = 'Payments Collection Report';
    
    // Get payment data
    $payments_stmt = $conn->prepare("
        SELECT 
            lp.payment_number,
            lp.amount,
            lp.principal_amount,
            lp.interest_amount,
            lp.penalty_amount,
            lp.payment_date,
            lp.payment_method,
            lp.transaction_reference,
            lp.receipt_number,
            l.loan_number,
            CONCAT(m.first_name, ' ', m.last_name) as member_name,
            m.member_number,
            m.phone
        FROM loan_payments lp
        JOIN loans l ON lp.loan_id = l.id
        JOIN members m ON l.member_id = m.id
        WHERE lp.payment_date BETWEEN :start_date AND :end_date
        ORDER BY lp.payment_date DESC
    ");
    $payments_stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
    $payments = $payments_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Summary statistics
    $summary_stats = [
        'total_payments' => count($payments),
        'total_collected' => array_sum(array_column($payments, 'amount')),
        'total_principal' => array_sum(array_column($payments, 'principal_amount')),
        'total_interest' => array_sum(array_column($payments, 'interest_amount')),
        'total_penalties' => array_sum(array_column($payments, 'penalty_amount')),
        'avg_payment' => count($payments) > 0 ? array_sum(array_column($payments, 'amount')) / count($payments) : 0
    ];
    
    $report_data = $payments;
    
} elseif ($report_type == 'borrowers') {
    $report_title = 'Top Borrowers Report';
    
    // Get top borrowers
    $borrowers_stmt = $conn->prepare("
        SELECT 
            m.member_number,
            m.first_name,
            m.last_name,
            m.phone,
            m.email,
            COUNT(l.id) as loan_count,
            SUM(l.approved_amount) as total_borrowed,
            (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_paid,
            MAX(l.application_date) as last_loan_date
        FROM loans l
        JOIN members m ON l.member_id = m.id
        WHERE l.status IN ('approved', 'active', 'completed')
        GROUP BY l.member_id, m.member_number, m.first_name, m.last_name, m.phone, m.email
        ORDER BY total_borrowed DESC
        LIMIT 50
    ");
    $borrowers_stmt->execute();
    $borrowers = $borrowers_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $summary_stats = [
        'total_borrowers' => count($borrowers),
        'total_loans' => array_sum(array_column($borrowers, 'loan_count')),
        'total_amount' => array_sum(array_column($borrowers, 'total_borrowed')),
        'total_repaid' => array_sum(array_column($borrowers, 'total_paid'))
    ];
    
    $report_data = $borrowers;
    
} elseif ($report_type == 'pending') {
    $report_title = 'Pending Applications Report';
    
    // Get pending applications
    $pending_stmt = $conn->prepare("
        SELECT 
            l.loan_number,
            CONCAT(m.first_name, ' ', m.last_name) as member_name,
            m.member_number,
            m.phone,
            lt.name as loan_type,
            l.requested_amount,
            l.interest_rate,
            l.repayment_period,
            l.application_date,
            l.created_at,
            l.loan_officer_notes
        FROM loans l
        JOIN members m ON l.member_id = m.id
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.status IN ('pending', 'under_review')
        ORDER BY l.application_date ASC
    ");
    $pending_stmt->execute();
    $pending_apps = $pending_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $summary_stats = [
        'total_pending' => count(array_filter($pending_apps, function($a) { return $a['status'] == 'pending'; })),
        'total_under_review' => count(array_filter($pending_apps, function($a) { return $a['status'] == 'under_review'; })),
        'total_amount' => array_sum(array_column($pending_apps, 'requested_amount'))
    ];
    
    $report_data = $pending_apps;
    
} elseif ($report_type == 'activity') {
    $report_title = 'Activity Log Report';
    
    // Get activity logs
    $activity_stmt = $conn->prepare("
        SELECT 
            al.*,
            u.full_name,
            u.role
        FROM activity_logs al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE DATE(al.timestamp) BETWEEN :start_date AND :end_date
        ORDER BY al.timestamp DESC
        LIMIT 500
    ");
    $activity_stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
    $activities = $activity_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Action summary
    $action_summary = [];
    foreach ($activities as $activity) {
        $action = $activity['action'];
        if (!isset($action_summary[$action])) {
            $action_summary[$action] = 0;
        }
        $action_summary[$action]++;
    }
    
    $summary_stats = [
        'total_activities' => count($activities),
        'unique_users' => count(array_unique(array_column($activities, 'user_id'))),
        'action_summary' => $action_summary
    ];
    
    $report_data = $activities;
    
} elseif ($report_type == 'dashboard') {
    $report_title = 'Dashboard Summary Report';
    
    // Get various dashboard stats
    $stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans");
    $total_loans = $stats_stmt->fetchColumn();
    
    $stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'pending'");
    $pending = $stats_stmt->fetchColumn();
    
    $stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'active'");
    $active = $stats_stmt->fetchColumn();
    
    $stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'completed'");
    $completed = $stats_stmt->fetchColumn();
    
    $stats_stmt = $conn->query("SELECT COALESCE(SUM(amount), 0) as total FROM loan_payments WHERE payment_date BETWEEN '$start_date' AND '$end_date'");
    $collected = $stats_stmt->fetchColumn();
    
    $summary_stats = [
        'total_loans' => $total_loans,
        'pending_loans' => $pending,
        'active_loans' => $active,
        'completed_loans' => $completed,
        'amount_collected' => $collected,
        'report_period' => "$start_date to $end_date"
    ];
    
    $report_data = [];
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
    fputcsv($output, ['Generated by: ' . $officer_name]);
    fputcsv($output, ['Generated on: ' . date('Y-m-d H:i:s')]);
    fputcsv($output, ['Report Period: ' . $start_date . ' to ' . $end_date]);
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
    if ($report_type == 'loans' && !empty($report_data)) {
        fputcsv($output, ['LOANS DETAILS']);
        fputcsv($output, [
            'Loan Number', 'Member Name', 'Member Number', 'Phone', 'Loan Type',
            'Requested Amount', 'Approved Amount', 'Interest Rate', 'Period (Months)',
            'Monthly Installment', 'Total Payable', 'Application Date', 'Approval Date',
            'Disbursement Date', 'Status', 'Total Paid', 'Payment Count'
        ]);
        
        foreach ($report_data as $loan) {
            fputcsv($output, [
                $loan['loan_number'],
                $loan['member_name'],
                $loan['member_number'],
                $loan['phone'],
                $loan['loan_type'],
                number_format($loan['requested_amount'], 2),
                $loan['approved_amount'] ? number_format($loan['approved_amount'], 2) : 'N/A',
                $loan['interest_rate'] . '%',
                $loan['repayment_period'],
                number_format($loan['monthly_installment'], 2),
                number_format($loan['total_payable'], 2),
                $loan['application_date'],
                $loan['approval_date'] ?? 'N/A',
                $loan['disbursement_date'] ?? 'N/A',
                ucfirst(str_replace('_', ' ', $loan['status'])),
                number_format($loan['total_paid'], 2),
                $loan['payment_count']
            ]);
        }
        
    } elseif ($report_type == 'payments' && !empty($report_data)) {
        fputcsv($output, ['PAYMENTS DETAILS']);
        fputcsv($output, [
            'Payment No', 'Loan Number', 'Member Name', 'Member Number', 'Phone',
            'Amount', 'Principal', 'Interest', 'Penalty', 'Payment Date', 'Method', 'Reference', 'Receipt No'
        ]);
        
        foreach ($report_data as $payment) {
            fputcsv($output, [
                $payment['payment_number'],
                $payment['loan_number'],
                $payment['member_name'],
                $payment['member_number'],
                $payment['phone'],
                number_format($payment['amount'], 2),
                number_format($payment['principal_amount'] ?? 0, 2),
                number_format($payment['interest_amount'] ?? 0, 2),
                number_format($payment['penalty_amount'] ?? 0, 2),
                $payment['payment_date'],
                ucfirst(str_replace('_', ' ', $payment['payment_method'])),
                $payment['transaction_reference'] ?? 'N/A',
                $payment['receipt_number'] ?? 'N/A'
            ]);
        }
        
    } elseif ($report_type == 'borrowers' && !empty($report_data)) {
        fputcsv($output, ['TOP BORROWERS']);
        fputcsv($output, [
            'Rank', 'Member Number', 'Full Name', 'Phone', 'Email',
            'Loan Count', 'Total Borrowed', 'Total Paid', 'Outstanding', 'Last Loan Date'
        ]);
        
        $rank = 1;
        foreach ($report_data as $borrower) {
            $outstanding = $borrower['total_borrowed'] - $borrower['total_paid'];
            fputcsv($output, [
                $rank++,
                $borrower['member_number'],
                $borrower['first_name'] . ' ' . $borrower['last_name'],
                $borrower['phone'],
                $borrower['email'] ?? 'N/A',
                $borrower['loan_count'],
                number_format($borrower['total_borrowed'], 2),
                number_format($borrower['total_paid'], 2),
                number_format($outstanding, 2),
                $borrower['last_loan_date'] ?? 'N/A'
            ]);
        }
        
    } elseif ($report_type == 'pending' && !empty($report_data)) {
        fputcsv($output, ['PENDING APPLICATIONS']);
        fputcsv($output, [
            'Loan Number', 'Member Name', 'Member Number', 'Phone', 'Loan Type',
            'Requested Amount', 'Interest Rate', 'Period', 'Application Date', 'Status', 'Officer Notes'
        ]);
        
        foreach ($report_data as $app) {
            fputcsv($output, [
                $app['loan_number'],
                $app['member_name'],
                $app['member_number'],
                $app['phone'],
                $app['loan_type'],
                number_format($app['requested_amount'], 2),
                $app['interest_rate'] . '%',
                $app['repayment_period'] . ' months',
                $app['application_date'],
                ucfirst(str_replace('_', ' ', $app['status'])),
                $app['loan_officer_notes'] ?? 'N/A'
            ]);
        }
        
    } elseif ($report_type == 'activity' && !empty($report_data)) {
        fputcsv($output, ['ACTIVITY LOG']);
        fputcsv($output, ['Timestamp', 'User', 'Role', 'Action', 'IP Address', 'Details']);
        
        foreach ($report_data as $activity) {
            fputcsv($output, [
                $activity['timestamp'],
                $activity['full_name'] ?? 'System',
                ucfirst($activity['role'] ?? 'System'),
                $activity['action'],
                $activity['ip_address'] ?? '-',
                $activity['details'] ?? '-'
            ]);
        }
    }
    
    fclose($output);
    exit();
    
} elseif ($format === 'pdf' || $format === 'html') {
    // HTML Export (can be printed as PDF)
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
                color: #333;
            }
            .header {
                text-align: center;
                margin-bottom: 30px;
                padding-bottom: 20px;
                border-bottom: 2px solid #2c694e;
            }
            .org-name {
                font-size: 24px;
                font-weight: bold;
                color: #2c694e;
            }
            .report-title {
                font-size: 20px;
                margin-top: 10px;
                color: #555;
            }
            .report-meta {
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
                font-size: 20px;
                font-weight: bold;
                margin-top: 5px;
                color: #2c694e;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 15px;
                margin-bottom: 30px;
                font-size: 12px;
            }
            th, td {
                border: 1px solid #ddd;
                padding: 10px;
                text-align: left;
            }
            th {
                background-color: #2c694e;
                color: white;
                font-weight: bold;
            }
            tr:nth-child(even) {
                background-color: #f9f9f9;
            }
            .footer {
                text-align: center;
                margin-top: 50px;
                padding-top: 20px;
                border-top: 1px solid #ddd;
                font-size: 11px;
                color: #666;
            }
            @media print {
                body {
                    margin: 20px;
                }
                .no-print {
                    display: none;
                }
                .summary-card {
                    break-inside: avoid;
                }
                tr {
                    break-inside: avoid;
                }
            }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="org-name"><?php echo htmlspecialchars($org_name); ?></div>
            <div class="report-title"><?php echo $report_title; ?></div>
            <div class="report-meta">
                Generated by: <?php echo htmlspecialchars($officer_name); ?><br>
                Generated on: <?php echo date('Y-m-d H:i:s'); ?><br>
                Report Period: <?php echo $start_date; ?> to <?php echo $end_date; ?>
            </div>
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
        
        <?php if ($report_type == 'loans' && !empty($report_data)): ?>
        <h3>Loans Details</h3>
        <table>
            <thead>
                <tr><th>Loan No</th><th>Member</th><th>Loan Type</th><th>Amount</th><th>Status</th><th>Date</th></tr>
            </thead>
            <tbody>
                <?php foreach ($report_data as $loan): ?>
                <tr>
                    <td><?php echo htmlspecialchars($loan['loan_number']); ?></td>
                    <td><?php echo htmlspecialchars($loan['member_name']); ?></td>
                    <td><?php echo htmlspecialchars($loan['loan_type']); ?></td>
                    <td><?php echo number_format($loan['requested_amount'], 0); ?></td>
                    <td><?php echo ucfirst(str_replace('_', ' ', $loan['status'])); ?></td>
                    <td><?php echo $loan['application_date']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        
        <?php if ($report_type == 'payments' && !empty($report_data)): ?>
        <h3>Payments Details</h3>
        <table>
            <thead>
                <tr><th>Payment No</th><th>Loan No</th><th>Member</th><th>Amount</th><th>Date</th><th>Method</th></tr>
            </thead>
            <tbody>
                <?php foreach ($report_data as $payment): ?>
                <tr>
                    <td><?php echo htmlspecialchars($payment['payment_number']); ?></td>
                    <td><?php echo htmlspecialchars($payment['loan_number']); ?></td>
                    <td><?php echo htmlspecialchars($payment['member_name']); ?></td>
                    <td><?php echo number_format($payment['amount'], 0); ?></td>
                    <td><?php echo $payment['payment_date']; ?></td>
                    <td><?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        
        <?php if ($report_type == 'borrowers' && !empty($report_data)): ?>
        <h3>Top Borrowers</h3>
        <table>
            <thead>
                <tr><th>Rank</th><th>Member</th><th>Member No</th><th>Loan Count</th><th>Total Borrowed</th><th>Total Paid</th><th>Outstanding</th></tr>
            </thead>
            <tbody>
                <?php $rank = 1; foreach ($report_data as $borrower): 
                    $outstanding = $borrower['total_borrowed'] - $borrower['total_paid'];
                ?>
                <tr>
                    <td><?php echo $rank++; ?></td>
                    <td><?php echo htmlspecialchars($borrower['first_name'] . ' ' . $borrower['last_name']); ?></td>
                    <td><?php echo htmlspecialchars($borrower['member_number']); ?></td>
                    <td><?php echo $borrower['loan_count']; ?></td>
                    <td><?php echo number_format($borrower['total_borrowed'], 0); ?></td>
                    <td><?php echo number_format($borrower['total_paid'], 0); ?></td>
                    <td><?php echo number_format($outstanding, 0); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        
        <?php if ($report_type == 'pending' && !empty($report_data)): ?>
        <h3>Pending Applications</h3>
        <table>
            <thead>
                <tr><th>Loan No</th><th>Member</th><th>Loan Type</th><th>Amount</th><th>Date</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php foreach ($report_data as $app): ?>
                <tr>
                    <td><?php echo htmlspecialchars($app['loan_number']); ?></td>
                    <td><?php echo htmlspecialchars($app['member_name']); ?></td>
                    <td><?php echo htmlspecialchars($app['loan_type']); ?></td>
                    <td><?php echo number_format($app['requested_amount'], 0); ?></td>
                    <td><?php echo $app['application_date']; ?></td>
                    <td><?php echo ucfirst(str_replace('_', ' ', $app['status'])); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        
        <?php if ($report_type == 'activity' && !empty($report_data)): ?>
        <h3>Activity Log</h3>
        <table>
            <thead>
                <tr><th>Timestamp</th><th>User</th><th>Action</th><th>Details</th></tr>
            </thead>
            <tbody>
                <?php foreach ($report_data as $activity): ?>
                <tr>
                    <td><?php echo $activity['timestamp']; ?></td>
                    <td><?php echo htmlspecialchars($activity['full_name'] ?? 'System'); ?></td>
                    <td><?php echo $activity['action']; ?></td>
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
            // Auto-print if parameter is set
            if (window.location.search.indexOf('auto_print=1') > -1) {
                window.onload = function() { window.print(); }
            }
        </script>
    </body>
    </html>
    <?php
    exit();
}
?>