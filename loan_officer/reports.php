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

// Get user info
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user_data = $stmt->fetch();
$user_fullname = $user_data['full_name'] ?? 'Loan Officer';
$user_role_display = 'Loan Officer';

// Get report type
$report_type = isset($_GET['type']) ? $_GET['type'] : 'dashboard';
$start_date = isset($_GET['start_date']) && $_GET['start_date'] ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) && $_GET['end_date'] ? $_GET['end_date'] : date('Y-m-d');
$year = isset($_GET['year']) ? $_GET['year'] : date('Y');

// ============ LOAN OFFICER REPORTS ============

// 1. Loan Applications Summary
$loan_summary_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_applications,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'under_review' THEN 1 ELSE 0 END) as under_review,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'defaulted' THEN 1 ELSE 0 END) as defaulted,
        SUM(requested_amount) as total_requested,
        SUM(approved_amount) as total_approved
    FROM loans
    WHERE application_date BETWEEN :start_date AND :end_date
");
$loan_summary_stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
$loan_summary = $loan_summary_stmt->fetch();

// 2. Monthly Loan Applications (for chart)
$monthly_loans_stmt = $conn->prepare("
    SELECT 
        DATE_FORMAT(application_date, '%Y-%m') as month,
        COUNT(*) as applications,
        SUM(requested_amount) as total_amount
    FROM loans
    WHERE YEAR(application_date) = :year
    GROUP BY DATE_FORMAT(application_date, '%Y-%m')
    ORDER BY month ASC
");
$monthly_loans_stmt->execute([':year' => $year]);
$monthly_loans = $monthly_loans_stmt->fetchAll();

// Prepare monthly data for chart
$months = [];
$applications_data = [];
$amounts_data = [];

for ($i = 1; $i <= 12; $i++) {
    $month_key = sprintf("%04d-%02d", $year, $i);
    $months[] = date('M', mktime(0, 0, 0, $i, 1));
    
    $found = false;
    foreach ($monthly_loans as $ml) {
        if ($ml['month'] == $month_key) {
            $applications_data[] = (int)$ml['applications'];
            $amounts_data[] = (float)$ml['total_amount'];
            $found = true;
            break;
        }
    }
    if (!$found) {
        $applications_data[] = 0;
        $amounts_data[] = 0;
    }
}

// 3. Loans by Type
$loans_by_type_stmt = $conn->prepare("
    SELECT 
        lt.name as loan_type,
        COUNT(l.id) as count,
        SUM(l.approved_amount) as total_amount,
        AVG(l.interest_rate) as avg_rate
    FROM loans l
    JOIN loan_types lt ON l.loan_type_id = lt.id
    WHERE l.status IN ('approved', 'active', 'completed')
    GROUP BY lt.id, lt.name
    ORDER BY total_amount DESC
");
$loans_by_type_stmt->execute();
$loans_by_type = $loans_by_type_stmt->fetchAll();

// 4. Top Borrowers
$top_borrowers_stmt = $conn->prepare("
    SELECT 
        m.member_number,
        m.first_name,
        m.last_name,
        m.phone,
        COUNT(l.id) as loan_count,
        SUM(l.approved_amount) as total_borrowed,
        (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_paid
    FROM loans l
    JOIN members m ON l.member_id = m.id
    WHERE l.status IN ('approved', 'active', 'completed')
    GROUP BY l.member_id, m.member_number, m.first_name, m.last_name, m.phone
    ORDER BY total_borrowed DESC
    LIMIT 10
");
$top_borrowers_stmt->execute();
$top_borrowers = $top_borrowers_stmt->fetchAll();

// 5. Payment Collection Summary
$payment_summary_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_payments,
        SUM(amount) as total_collected,
        SUM(penalty_amount) as total_penalties,
        AVG(amount) as avg_payment,
        DATE_FORMAT(payment_date, '%Y-%m') as month
    FROM loan_payments
    WHERE payment_date BETWEEN :start_date AND :end_date
    GROUP BY DATE_FORMAT(payment_date, '%Y-%m')
    ORDER BY month ASC
");
$payment_summary_stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
$payment_summary = $payment_summary_stmt->fetchAll();

// 6. Collection Rate by Month
$collection_rate_stmt = $conn->prepare("
    SELECT 
        DATE_FORMAT(l.application_date, '%Y-%m') as month,
        SUM(l.approved_amount) as disbursed,
        COALESCE(SUM(lp.amount), 0) as collected,
        CASE 
            WHEN SUM(l.approved_amount) > 0 
            THEN (COALESCE(SUM(lp.amount), 0) / SUM(l.approved_amount)) * 100 
            ELSE 0 
        END as collection_rate
    FROM loans l
    LEFT JOIN loan_payments lp ON l.id = lp.loan_id
    WHERE YEAR(l.application_date) = :year AND l.status IN ('active', 'completed')
    GROUP BY DATE_FORMAT(l.application_date, '%Y-%m')
    ORDER BY month ASC
");
$collection_rate_stmt->execute([':year' => $year]);
$collection_rates = $collection_rate_stmt->fetchAll();

// 7. Pending Applications (for quick review)
$pending_apps_stmt = $conn->prepare("
    SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, lt.name as loan_type_name
    FROM loans l
    JOIN members m ON l.member_id = m.id
    JOIN loan_types lt ON l.loan_type_id = lt.id
    WHERE l.status = 'pending'
    ORDER BY l.created_at ASC
    LIMIT 10
");
$pending_apps_stmt->execute();
$pending_apps = $pending_apps_stmt->fetchAll();

// 8. Recent Activities
$recent_activities_stmt = $conn->prepare("
    SELECT al.*, u.full_name, u.role
    FROM activity_logs al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE al.action IN ('create_loan_application', 'approve_loan', 'reject_loan', 'record_payment')
    ORDER BY al.timestamp DESC
    LIMIT 20
");
$recent_activities_stmt->execute();
$recent_activities = $recent_activities_stmt->fetchAll();

// 9. Loan Officer Performance (if multiple officers)
$officer_performance_stmt = $conn->prepare("
    SELECT 
        u.full_name as officer_name,
        COUNT(l.id) as applications_processed,
        SUM(CASE WHEN l.status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN l.status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(l.approved_amount) as total_disbursed
    FROM loans l
    JOIN users u ON l.created_by = u.id
    WHERE u.role = 'loan_officer'
    GROUP BY u.id, u.full_name
    ORDER BY applications_processed DESC
");
$officer_performance_stmt->execute();
$officer_performance = $officer_performance_stmt->fetchAll();

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Reports | SACCOS MS';
?>

<main class="lg:ml-[280px] w-full lg:w-[calc(100%-280px)] min-h-screen overflow-y-auto">
<header class="sticky top-0 lg:fixed lg:right-0 lg:w-[calc(100%-280px)] h-16 bg-white border-b flex justify-between items-center px-6 z-40">
<div class="flex items-center flex-1">
<h1 class="text-xl font-bold">Reports & Analytics</h1>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-3 pl-4 border-l">
<div class="hidden sm:block text-right">
<p class="font-medium"><?php echo htmlspecialchars($user_fullname); ?></p>
<p class="text-sm text-gray-500"><?php echo $user_role_display; ?></p>
</div>
<img alt="Profile" class="w-10 h-10 rounded-full border-2" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
</div>
</div>
</header>

<div class="lg:mt-16 p-6 space-y-6">
<!-- Date Filter Bar -->
<div class="bg-white rounded-xl shadow-sm p-4">
<form method="GET" action="" class="flex flex-wrap gap-4 items-end">
<input type="hidden" name="type" value="<?php echo $report_type; ?>">
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Start Date</label>
<input type="date" name="start_date" value="<?php echo $start_date; ?>" 
       class="px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">End Date</label>
<input type="date" name="end_date" value="<?php echo $end_date; ?>" 
       class="px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Year</label>
<select name="year" class="px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
<?php for($y = date('Y'); $y >= date('Y')-5; $y--): ?>
<option value="<?php echo $y; ?>" <?php echo $year == $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
<?php endfor; ?>
</select>
</div>
<div>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Apply Filters</button>
</div>
<div>
<button type="button" onclick="exportReport()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 flex items-center gap-2">
<span class="material-symbols-outlined text-sm">download</span>
Export Report
</button>
</div>
</form>
</div>

<!-- Report Tabs -->
<div class="border-b border-gray-200">
<nav class="flex gap-6">
<a href="?type=dashboard&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
   class="py-3 px-1 <?php echo $report_type == 'dashboard' ? 'text-blue-600 border-b-2 border-blue-600 font-medium' : 'text-gray-500 hover:text-gray-700'; ?>">
   Dashboard
</a>
<a href="?type=loans&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
   class="py-3 px-1 <?php echo $report_type == 'loans' ? 'text-blue-600 border-b-2 border-blue-600 font-medium' : 'text-gray-500 hover:text-gray-700'; ?>">
   Loans Report
</a>
<a href="?type=payments&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
   class="py-3 px-1 <?php echo $report_type == 'payments' ? 'text-blue-600 border-b-2 border-blue-600 font-medium' : 'text-gray-500 hover:text-gray-700'; ?>">
   Payments Report
</a>
<a href="?type=borrowers&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
   class="py-3 px-1 <?php echo $report_type == 'borrowers' ? 'text-blue-600 border-b-2 border-blue-600 font-medium' : 'text-gray-500 hover:text-gray-700'; ?>">
   Top Borrowers
</a>
<a href="?type=pending&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
   class="py-3 px-1 <?php echo $report_type == 'pending' ? 'text-blue-600 border-b-2 border-blue-600 font-medium' : 'text-gray-500 hover:text-gray-700'; ?>">
   Pending Applications
</a>
<a href="?type=activity&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
   class="py-3 px-1 <?php echo $report_type == 'activity' ? 'text-blue-600 border-b-2 border-blue-600 font-medium' : 'text-gray-500 hover:text-gray-700'; ?>">
   Activity Log
</a>
</nav>
</div>

<?php if ($report_type == 'dashboard'): ?>
<!-- DASHBOARD REPORT -->
<div class="space-y-6">
    <!-- Key Metrics Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-6 rounded-xl shadow-sm border-l-4 border-blue-500">
            <p class="text-sm text-gray-500 mb-2">Total Applications</p>
            <h2 class="text-2xl font-bold"><?php echo number_format($loan_summary['total_applications'] ?? 0); ?></h2>
            <p class="text-xs text-gray-500 mt-1">Period: <?php echo date('d M Y', strtotime($start_date)); ?> - <?php echo date('d M Y', strtotime($end_date)); ?></p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border-l-4 border-green-500">
            <p class="text-sm text-gray-500 mb-2">Approved Loans</p>
            <h2 class="text-2xl font-bold"><?php echo number_format($loan_summary['approved'] ?? 0); ?></h2>
            <p class="text-xs text-green-600 mt-1">Tsh <?php echo number_format(($loan_summary['total_approved'] ?? 0) / 1000000, 1); ?>M</p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border-l-4 border-yellow-500">
            <p class="text-sm text-gray-500 mb-2">Pending Review</p>
            <h2 class="text-2xl font-bold"><?php echo number_format($loan_summary['pending'] ?? 0); ?></h2>
            <p class="text-xs text-yellow-600 mt-1">+ <?php echo number_format($loan_summary['under_review'] ?? 0); ?> under review</p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border-l-4 border-purple-500">
            <p class="text-sm text-gray-500 mb-2">Active Loans</p>
            <h2 class="text-2xl font-bold"><?php echo number_format($loan_summary['active'] ?? 0); ?></h2>
            <p class="text-xs text-purple-600 mt-1"><?php echo number_format($loan_summary['completed'] ?? 0); ?> completed</p>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Monthly Applications Chart -->
        <div class="bg-white rounded-xl shadow-sm p-6">
            <h3 class="font-bold text-lg mb-4">Monthly Loan Applications (<?php echo $year; ?>)</h3>
            <canvas id="monthlyChart" height="250"></canvas>
        </div>
        
        <!-- Loans by Type Chart -->
        <div class="bg-white rounded-xl shadow-sm p-6">
            <h3 class="font-bold text-lg mb-4">Loan Distribution by Type</h3>
            <canvas id="loansByTypeChart" height="250"></canvas>
        </div>
    </div>

    <!-- Payment Collection Summary -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="p-4 border-b">
            <h3 class="font-bold text-lg">Payment Collection Summary (<?php echo date('M Y', strtotime($start_date)); ?> - <?php echo date('M Y', strtotime($end_date)); ?>)</h3>
        </div>
        <div class="p-4">
            <?php 
            $total_collected = array_sum(array_column($payment_summary, 'total_collected'));
            $total_penalties = array_sum(array_column($payment_summary, 'total_penalties'));
            $total_payments = array_sum(array_column($payment_summary, 'total_payments'));
            ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                <div class="text-center p-3 bg-green-50 rounded-lg">
                    <p class="text-sm text-gray-600">Total Collected</p>
                    <p class="text-xl font-bold text-green-600">Tsh <?php echo number_format($total_collected, 0); ?></p>
                </div>
                <div class="text-center p-3 bg-red-50 rounded-lg">
                    <p class="text-sm text-gray-600">Penalties Collected</p>
                    <p class="text-xl font-bold text-red-600">Tsh <?php echo number_format($total_penalties, 0); ?></p>
                </div>
                <div class="text-center p-3 bg-blue-50 rounded-lg">
                    <p class="text-sm text-gray-600">Total Transactions</p>
                    <p class="text-xl font-bold text-blue-600"><?php echo number_format($total_payments); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Pending Applications -->
    <?php if (!empty($pending_apps)): ?>
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="p-4 border-b flex justify-between items-center">
            <h3 class="font-bold text-lg">Pending Applications (Need Review)</h3>
            <a href="?type=pending" class="text-blue-600 text-sm hover:underline">View All</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50">
                    <tr class="text-sm text-gray-600">
                        <th class="px-4 py-3">Loan No</th>
                        <th class="px-4 py-3">Member</th>
                        <th class="px-4 py-3">Loan Type</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3 text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($pending_apps as $app): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-mono text-sm"><?php echo htmlspecialchars($app['loan_number']); ?></td>
                        <td class="px-4 py-3">
                            <div>
                                <p class="font-medium"><?php echo htmlspecialchars($app['member_name']); ?></p>
                                <p class="text-xs text-gray-500"><?php echo htmlspecialchars($app['member_number']); ?></p>
                            </div>
                        </td>
                        <td class="px-4 py-3"><?php echo htmlspecialchars($app['loan_type_name']); ?></td>
                        <td class="px-4 py-3 text-right font-medium">Tsh <?php echo number_format($app['requested_amount'], 0); ?></td>
                        <td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($app['application_date'])); ?></td>
                        <td class="px-4 py-3 text-center">
                            <a href="applications.php?view=<?php echo $app['id']; ?>" class="text-blue-600 hover:text-blue-800">Review</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($report_type == 'loans'): ?>
<!-- LOANS REPORT -->
<div class="space-y-6">
    <!-- Loan Statistics Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-6 rounded-xl shadow-sm">
            <p class="text-sm text-gray-500">Total Requested</p>
            <p class="text-2xl font-bold">Tsh <?php echo number_format(($loan_summary['total_requested'] ?? 0) / 1000000, 1); ?>M</p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm">
            <p class="text-sm text-gray-500">Total Approved</p>
            <p class="text-2xl font-bold text-green-600">Tsh <?php echo number_format(($loan_summary['total_approved'] ?? 0) / 1000000, 1); ?>M</p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm">
            <p class="text-sm text-gray-500">Approval Rate</p>
            <p class="text-2xl font-bold text-blue-600">
                <?php 
                $approval_rate = ($loan_summary['total_applications'] ?? 0) > 0 ? 
                    (($loan_summary['approved'] ?? 0) / ($loan_summary['total_applications'] ?? 0)) * 100 : 0;
                echo number_format($approval_rate, 1); ?>%
            </p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm">
            <p class="text-sm text-gray-500">Rejection Rate</p>
            <p class="text-2xl font-bold text-red-600">
                <?php 
                $rejection_rate = ($loan_summary['total_applications'] ?? 0) > 0 ? 
                    (($loan_summary['rejected'] ?? 0) / ($loan_summary['total_applications'] ?? 0)) * 100 : 0;
                echo number_format($rejection_rate, 1); ?>%
            </p>
        </div>
    </div>

    <!-- Loans by Type Table -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="p-4 border-b">
            <h3 class="font-bold text-lg">Loans Distribution by Type</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50">
                    <tr class="text-sm text-gray-600">
                        <th class="px-4 py-3">Loan Type</th>
                        <th class="px-4 py-3 text-right">Number of Loans</th>
                        <th class="px-4 py-3 text-right">Total Amount</th>
                        <th class="px-4 py-3 text-right">Average Interest Rate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($loans_by_type as $type): ?>
                    <tr>
                        <td class="px-4 py-3 font-medium"><?php echo htmlspecialchars($type['loan_type']); ?></td>
                        <td class="px-4 py-3 text-right"><?php echo number_format($type['count']); ?></td>
                        <td class="px-4 py-3 text-right">Tsh <?php echo number_format($type['total_amount'], 0); ?></td>
                        <td class="px-4 py-3 text-right"><?php echo number_format($type['avg_rate'], 1); ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($report_type == 'payments'): ?>
<!-- PAYMENTS REPORT -->
<div class="space-y-6">
    <!-- Payment Statistics -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white p-6 rounded-xl shadow-sm">
            <p class="text-sm text-gray-500">Total Collection</p>
            <p class="text-2xl font-bold text-green-600">Tsh <?php echo number_format($total_collected ?? 0, 0); ?></p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm">
            <p class="text-sm text-gray-500">Penalties Collected</p>
            <p class="text-2xl font-bold text-red-600">Tsh <?php echo number_format($total_penalties ?? 0, 0); ?></p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm">
            <p class="text-sm text-gray-500">Average Payment</p>
            <p class="text-2xl font-bold text-blue-600">Tsh <?php echo number_format(($total_collected / max(1, $total_payments)), 0); ?></p>
        </div>
    </div>

    <!-- Collection Rate Chart -->
    <div class="bg-white rounded-xl shadow-sm p-6">
        <h3 class="font-bold text-lg mb-4">Monthly Collection Rate (<?php echo $year; ?>)</h3>
        <canvas id="collectionRateChart" height="250"></canvas>
    </div>

    <!-- Monthly Payment Summary Table -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="p-4 border-b">
            <h3 class="font-bold text-lg">Monthly Payment Summary</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-gray-50">
                    <tr class="text-sm text-gray-600">
                        <th class="px-4 py-3">Month</th>
                        <th class="px-4 py-3 text-right">Payments</th>
                        <th class="px-4 py-3 text-right">Amount Collected</th>
                        <th class="px-4 py-3 text-right">Penalties</th>
                        <th class="px-4 py-3 text-right">Average Payment</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($payment_summary as $payment): ?>
                    <tr>
                        <td class="px-4 py-3 font-medium"><?php echo date('F Y', strtotime($payment['month'] . '-01')); ?></td>
                        <td class="px-4 py-3 text-right"><?php echo number_format($payment['total_payments']); ?></td>
                        <td class="px-4 py-3 text-right text-green-600">Tsh <?php echo number_format($payment['total_collected'], 0); ?></td>
                        <td class="px-4 py-3 text-right text-red-600">Tsh <?php echo number_format($payment['total_penalties'], 0); ?></td>
                        <td class="px-4 py-3 text-right">Tsh <?php echo number_format($payment['avg_payment'], 0); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($report_type == 'borrowers'): ?>
<!-- TOP BORROWERS REPORT -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
    <div class="p-4 border-b">
        <h3 class="font-bold text-lg">Top 10 Borrowers</h3>
        <p class="text-sm text-gray-500">Members with highest loan amounts</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-gray-50">
                <tr class="text-sm text-gray-600">
                    <th class="px-4 py-3">Rank</th>
                    <th class="px-4 py-3">Member</th>
                    <th class="px-4 py-3">Member Number</th>
                    <th class="px-4 py-3">Phone</th>
                    <th class="px-4 py-3 text-right">Loan Count</th>
                    <th class="px-4 py-3 text-right">Total Borrowed</th>
                    <th class="px-4 py-3 text-right">Total Paid</th>
                    <th class="px-4 py-3 text-right">Outstanding</th>
                 </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php $rank = 1; ?>
                <?php foreach ($top_borrowers as $borrower): 
                    $outstanding = $borrower['total_borrowed'] - $borrower['total_paid'];
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-bold">#<?php echo $rank++; ?></td>
                    <td class="px-4 py-3 font-medium"><?php echo htmlspecialchars($borrower['first_name'] . ' ' . $borrower['last_name']); ?></td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($borrower['member_number']); ?></td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($borrower['phone']); ?></td>
                    <td class="px-4 py-3 text-right"><?php echo number_format($borrower['loan_count']); ?></td>
                    <td class="px-4 py-3 text-right">Tsh <?php echo number_format($borrower['total_borrowed'], 0); ?></td>
                    <td class="px-4 py-3 text-right text-green-600">Tsh <?php echo number_format($borrower['total_paid'], 0); ?></td>
                    <td class="px-4 py-3 text-right font-bold <?php echo $outstanding > 0 ? 'text-red-600' : 'text-green-600'; ?>">Tsh <?php echo number_format($outstanding, 0); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if ($report_type == 'pending'): ?>
<!-- PENDING APPLICATIONS REPORT -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
    <div class="p-4 border-b">
        <h3 class="font-bold text-lg">Pending Loan Applications</h3>
        <p class="text-sm text-gray-500">Applications awaiting review</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-gray-50">
                <tr class="text-sm text-gray-600">
                    <th class="px-4 py-3">Loan No</th>
                    <th class="px-4 py-3">Member</th>
                    <th class="px-4 py-3">Loan Type</th>
                    <th class="px-4 py-3 text-right">Amount</th>
                    <th class="px-4 py-3">Application Date</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-center">Action</th>
                 </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php 
                $pending_all_stmt = $conn->prepare("
                    SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, lt.name as loan_type_name
                    FROM loans l
                    JOIN members m ON l.member_id = m.id
                    JOIN loan_types lt ON l.loan_type_id = lt.id
                    WHERE l.status IN ('pending', 'under_review')
                    ORDER BY l.created_at ASC
                ");
                $pending_all_stmt->execute();
                $pending_all = $pending_all_stmt->fetchAll();
                ?>
                <?php foreach ($pending_all as $app): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-mono text-sm"><?php echo htmlspecialchars($app['loan_number']); ?></td>
                    <td class="px-4 py-3">
                        <div>
                            <p class="font-medium"><?php echo htmlspecialchars($app['member_name']); ?></p>
                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($app['member_number']); ?></p>
                        </div>
                    </td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($app['loan_type_name']); ?></td>
                    <td class="px-4 py-3 text-right font-medium">Tsh <?php echo number_format($app['requested_amount'], 0); ?></td>
                    <td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($app['application_date'])); ?></td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded text-xs font-bold <?php echo $app['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-blue-100 text-blue-700'; ?>">
                            <?php echo strtoupper(str_replace('_', ' ', $app['status'])); ?>
                        </span>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <a href="applications.php?view=<?php echo $app['id']; ?>" class="text-blue-600 hover:text-blue-800">Review</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if ($report_type == 'activity'): ?>
<!-- ACTIVITY LOG REPORT -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
    <div class="p-4 border-b">
        <h3 class="font-bold text-lg">Recent Activity Log</h3>
        <p class="text-sm text-gray-500">Latest system activities and transactions</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-gray-50">
                <tr class="text-sm text-gray-600">
                    <th class="px-4 py-3">Timestamp</th>
                    <th class="px-4 py-3">User</th>
                    <th class="px-4 py-3">Role</th>
                    <th class="px-4 py-3">Action</th>
                    <th class="px-4 py-3">Details</th>
                 </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($recent_activities as $activity): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 text-sm"><?php echo date('d/m/Y H:i:s', strtotime($activity['timestamp'])); ?></td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($activity['full_name'] ?? 'System'); ?></td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded text-xs bg-gray-100"><?php echo ucfirst($activity['role'] ?? 'System'); ?></span>
                     </td>
                    <td class="px-4 py-3">
                        <?php
                        $action_icon = '';
                        switch($activity['action']) {
                            case 'create_loan_application': $action_icon = '📝'; break;
                            case 'approve_loan': $action_icon = '✅'; break;
                            case 'reject_loan': $action_icon = '❌'; break;
                            case 'record_payment': $action_icon = '💰'; break;
                            default: $action_icon = '📋';
                        }
                        echo $action_icon . ' ' . ucfirst(str_replace('_', ' ', $activity['action']));
                        ?>
                     </td>
                    <td class="px-4 py-3 text-sm text-gray-600"><?php echo htmlspecialchars($activity['details'] ?? '-'); ?> </td>
                 </tr>
                <?php endforeach; ?>
            </tbody>
         </table>
    </div>
</div>
<?php endif; ?>
</div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Monthly Applications Chart
const monthlyCtx = document.getElementById('monthlyChart');
if (monthlyCtx) {
    new Chart(monthlyCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($months); ?>,
            datasets: [{
                label: 'Number of Applications',
                data: <?php echo json_encode($applications_data); ?>,
                backgroundColor: '#3b82f6',
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
}

// Loans by Type Chart
const loansByTypeCtx = document.getElementById('loansByTypeChart');
if (loansByTypeCtx) {
    const labels = <?php echo json_encode(array_column($loans_by_type, 'loan_type')); ?>;
    const data = <?php echo json_encode(array_column($loans_by_type, 'count')); ?>;
    new Chart(loansByTypeCtx, {
        type: 'doughnut',
        data: {
            labels: labels,
            datasets: [{
                data: data,
                backgroundColor: ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { position: 'bottom' } }
        }
    });
}

// Collection Rate Chart
const collectionRateCtx = document.getElementById('collectionRateChart');
if (collectionRateCtx) {
    const rateMonths = <?php echo json_encode(array_column($collection_rates, 'month')); ?>;
    const rates = <?php echo json_encode(array_column($collection_rates, 'collection_rate')); ?>;
    new Chart(collectionRateCtx, {
        type: 'line',
        data: {
            labels: rateMonths,
            datasets: [{
                label: 'Collection Rate (%)',
                data: rates,
                borderColor: '#10b981',
                backgroundColor: 'rgba(16, 185, 129, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { beginAtZero: true, max: 100, ticks: { callback: function(value) { return value + '%'; } } } }
        }
    });
}

// Export Report Function
function exportReport() {
    const reportType = '<?php echo $report_type; ?>';
    const startDate = '<?php echo $start_date; ?>';
    const endDate = '<?php echo $end_date; ?>';
    const year = '<?php echo $year; ?>';
    window.location.href = `export_report.php?type=${reportType}&start_date=${startDate}&end_date=${endDate}&year=${year}`;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>