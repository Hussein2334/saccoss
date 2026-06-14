<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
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

// Get report type from parameter
$report_type = isset($_GET['type']) ? $_GET['type'] : 'dashboard';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

// Export to Excel
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="report_' . $report_type . '_' . date('Y-m-d') . '.xls"');
    
    echo "<table border='1'>";
    echo "<tr><th colspan='10'>" . strtoupper(str_replace('_', ' ', $report_type)) . " REPORT</th></tr>";
    echo "<tr><th>Date Generated: " . date('Y-m-d H:i:s') . "</th></tr>";
    echo "<tr><th>Period: $start_date to $end_date</th></tr>";
    echo "<tr><td colspan='10'>&nbsp;</td></tr>";
    
    if ($report_type == 'members') {
        $stmt = $conn->prepare("SELECT member_number, first_name, last_name, email, phone, gender, status, membership_date FROM members ORDER BY created_at DESC");
        $stmt->execute();
        $data = $stmt->fetchAll();
        
        echo "<tr>";
        echo "<th>Member No.</th><th>Full Name</th><th>Email</th><th>Phone</th><th>Gender</th><th>Status</th><th>Membership Date</th>";
        echo "</tr>";
        
        foreach ($data as $row) {
            echo "<tr>";
            echo "<td>" . $row['member_number'] . "</td>";
            echo "<td>" . $row['first_name'] . " " . $row['last_name'] . "</td>";
            echo "<td>" . $row['email'] . "</td>";
            echo "<td>" . $row['phone'] . "</td>";
            echo "<td>" . $row['gender'] . "</td>";
            echo "<td>" . $row['status'] . "</td>";
            echo "<td>" . $row['membership_date'] . "</td>";
            echo "</tr>";
        }
    }
    elseif ($report_type == 'savings') {
        $stmt = $conn->prepare("SELECT s.receipt_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, s.deposit_type, s.amount, s.payment_method, s.deposit_date FROM savings s JOIN members m ON s.member_id = m.id WHERE s.deposit_date BETWEEN ? AND ? ORDER BY s.deposit_date DESC");
        $stmt->execute([$start_date, $end_date]);
        $data = $stmt->fetchAll();
        
        echo "<tr>";
        echo "<th>Receipt No.</th><th>Member</th><th>Type</th><th>Amount</th><th>Payment Method</th><th>Date</th>";
        echo "</tr>";
        
        foreach ($data as $row) {
            echo "<tr>";
            echo "<td>" . $row['receipt_number'] . "</td>";
            echo "<td>" . $row['member_name'] . "</td>";
            echo "<td>" . strtoupper($row['deposit_type']) . "</td>";
            echo "<td>" . number_format($row['amount'], 2) . "</td>";
            echo "<td>" . $row['payment_method'] . "</td>";
            echo "<td>" . $row['deposit_date'] . "</td>";
            echo "</tr>";
        }
    }
    elseif ($report_type == 'loans') {
        $stmt = $conn->prepare("SELECT l.loan_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, lt.name as loan_type, l.requested_amount, l.approved_amount, l.interest_rate, l.repayment_period, l.monthly_installment, l.status, l.application_date FROM loans l JOIN members m ON l.member_id = m.id JOIN loan_types lt ON l.loan_type_id = lt.id WHERE l.application_date BETWEEN ? AND ? ORDER BY l.application_date DESC");
        $stmt->execute([$start_date, $end_date]);
        $data = $stmt->fetchAll();
        
        echo "<tr>";
        echo "<th>Loan No.</th><th>Member</th><th>Type</th><th>Requested</th><th>Approved</th><th>Interest</th><th>Period</th><th>Monthly</th><th>Status</th><th>Date</th>";
        echo "</tr>";
        
        foreach ($data as $row) {
            echo "<tr>";
            echo "<td>" . $row['loan_number'] . "</td>";
            echo "<td>" . $row['member_name'] . "</td>";
            echo "<td>" . $row['loan_type'] . "</td>";
            echo "<td>" . number_format($row['requested_amount'], 2) . "</td>";
            echo "<td>" . number_format($row['approved_amount'] ?? $row['requested_amount'], 2) . "</td>";
            echo "<td>" . $row['interest_rate'] . "%</td>";
            echo "<td>" . $row['repayment_period'] . "</td>";
            echo "<td>" . number_format($row['monthly_installment'], 2) . "</td>";
            echo "<td>" . $row['status'] . "</td>";
            echo "<td>" . $row['application_date'] . "</td>";
            echo "</tr>";
        }
    }
    elseif ($report_type == 'shares') {
        $stmt = $conn->prepare("SELECT s.share_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, s.number_of_shares, s.share_value, s.total_amount, s.payment_status, s.purchase_date FROM shares s JOIN members m ON s.member_id = m.id WHERE s.purchase_date BETWEEN ? AND ? ORDER BY s.purchase_date DESC");
        $stmt->execute([$start_date, $end_date]);
        $data = $stmt->fetchAll();
        
        echo "<tr>";
        echo "<th>Share No.</th><th>Member</th><th>Shares</th><th>Value</th><th>Total</th><th>Status</th><th>Date</th>";
        echo "</tr>";
        
        foreach ($data as $row) {
            echo "<tr>";
            echo "<td>" . $row['share_number'] . "</td>";
            echo "<td>" . $row['member_name'] . "</td>";
            echo "<td>" . $row['number_of_shares'] . "</td>";
            echo "<td>" . number_format($row['share_value'], 2) . "</td>";
            echo "<td>" . number_format($row['total_amount'], 2) . "</td>";
            echo "<td>" . $row['payment_status'] . "</td>";
            echo "<td>" . $row['purchase_date'] . "</td>";
            echo "</tr>";
        }
    }
    
    echo "</table>";
    exit();
}

// Get data for dashboard
$stmt = $conn->query("SELECT COUNT(*) as total FROM members");
$total_members = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM members WHERE MONTH(membership_date) = MONTH(CURDATE()) AND YEAR(membership_date) = YEAR(CURDATE())");
$new_members_month = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE 0 END), 0) as total_deposits FROM savings");
$total_deposits = $stmt->fetch()['total_deposits'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(CASE WHEN deposit_type = 'withdrawal' THEN amount ELSE 0 END), 0) as total_withdrawals FROM savings");
$total_withdrawals = $stmt->fetch()['total_withdrawals'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(total_amount), 0) as total_shares FROM shares");
$total_shares = $stmt->fetch()['total_shares'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'pending'");
$pending_loans = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'active'");
$active_loans = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'completed'");
$completed_loans = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(requested_amount), 0) as total FROM loans WHERE status IN ('active', 'approved')");
$total_loans_amount = $stmt->fetch()['total'] ?? 0;

// Monthly savings data for chart
$monthly_data = [];
for ($i = 0; $i < 12; $i++) {
    $month = date('Y-m', strtotime("-$i months"));
    $month_name = date('M', strtotime("-$i months"));
    $stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM savings WHERE deposit_type = 'deposit' AND DATE_FORMAT(deposit_date, '%Y-%m') = ?");
    $stmt->execute([$month]);
    $monthly_data[$month_name] = $stmt->fetch()['total'] ?? 0;
}
$monthly_data = array_reverse($monthly_data);

// Loan distribution by type
$stmt = $conn->query("SELECT lt.name, COUNT(l.id) as count, COALESCE(SUM(l.requested_amount), 0) as total FROM loan_types lt LEFT JOIN loans l ON lt.id = l.loan_type_id GROUP BY lt.id");
$loan_distribution = $stmt->fetchAll();

// Recent transactions
$stmt = $conn->prepare("SELECT s.receipt_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, s.deposit_type, s.amount, s.created_at FROM savings s JOIN members m ON s.member_id = m.id ORDER BY s.created_at DESC LIMIT 10");
$stmt->execute();
$recent_transactions = $stmt->fetchAll();

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Reports | SACCOS MS';
?>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<!-- SweetAlert Messages -->
<?php if (isset($_SESSION['swal_success'])): ?>
<script>
Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', timer: 2000, showConfirmButton: false });
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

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
<!-- Report Navigation Tabs -->
<div class="border-b">
<nav class="flex gap-2">
<a href="?type=dashboard" class="px-4 py-2 text-sm font-medium <?php echo $report_type == 'dashboard' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">Dashboard</a>
<a href="?type=members" class="px-4 py-2 text-sm font-medium <?php echo $report_type == 'members' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">Members Report</a>
<a href="?type=savings" class="px-4 py-2 text-sm font-medium <?php echo $report_type == 'savings' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">Savings Report</a>
<a href="?type=loans" class="px-4 py-2 text-sm font-medium <?php echo $report_type == 'loans' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">Loans Report</a>
<a href="?type=shares" class="px-4 py-2 text-sm font-medium <?php echo $report_type == 'shares' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">Shares Report</a>
<a href="?type=financial" class="px-4 py-2 text-sm font-medium <?php echo $report_type == 'financial' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">Financial Statement</a>
</nav>
</div>

<!-- DASHBOARD VIEW -->
<?php if ($report_type == 'dashboard'): ?>
<!-- Statistics Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
<div class="bg-white p-6 rounded-xl border-l-4 border-blue-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Members</p>
<h2 class="text-2xl font-bold"><?php echo number_format($total_members); ?></h2>
<p class="text-xs text-green-600 mt-2">+<?php echo $new_members_month; ?> this month</p>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Savings</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_deposits - $total_withdrawals, 2); ?></h2>
<p class="text-xs text-gray-500 mt-2">Deposits: Tsh <?php echo number_format($total_deposits, 2); ?></p>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Shares</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_shares, 2); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-orange-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active Loans</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_loans_amount, 2); ?></h2>
<p class="text-xs text-gray-500 mt-2"><?php echo $active_loans; ?> active loans</p>
</div>
</div>

<!-- Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Monthly Savings Trend</h3>
<canvas id="savingsChart" height="250"></canvas>
</div>
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Loan Distribution by Type</h3>
<canvas id="loanChart" height="250"></canvas>
</div>
</div>

<!-- Loan Status Summary -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Loan Status Summary</h3>
<div class="grid grid-cols-2 md:grid-cols-4 gap-4">
<div class="text-center p-4 bg-yellow-50 rounded-lg">
<p class="text-2xl font-bold text-yellow-600"><?php echo $pending_loans; ?></p>
<p class="text-sm text-gray-600">Pending</p>
</div>
<div class="text-center p-4 bg-green-50 rounded-lg">
<p class="text-2xl font-bold text-green-600"><?php echo $active_loans; ?></p>
<p class="text-sm text-gray-600">Active</p>
</div>
<div class="text-center p-4 bg-blue-50 rounded-lg">
<p class="text-2xl font-bold text-blue-600"><?php echo $completed_loans; ?></p>
<p class="text-sm text-gray-600">Completed</p>
</div>
<div class="text-center p-4 bg-gray-50 rounded-lg">
<p class="text-2xl font-bold text-gray-600"><?php echo $total_members; ?></p>
<p class="text-sm text-gray-600">Total Members</p>
</div>
</div>
</div>

<!-- Recent Transactions -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Recent Transactions</h3>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">Receipt No.</th>
<th class="px-4 py-3 text-sm font-semibold">Member</th>
<th class="px-4 py-3 text-sm font-semibold">Type</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Amount</th>
<th class="px-4 py-3 text-sm font-semibold">Date</th>
</tr>
</thead>
<tbody>
<?php foreach ($recent_transactions as $trans): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($trans['receipt_number']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($trans['member_name']); ?></td>
<td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs font-bold <?php echo $trans['deposit_type'] == 'deposit' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo strtoupper($trans['deposit_type']); ?></span></td>
<td class="px-4 py-3 text-right font-semibold">Tsh <?php echo number_format($trans['amount'], 2); ?></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($trans['created_at'])); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>

<script>
// Savings Chart
const savingsCtx = document.getElementById('savingsChart').getContext('2d');
new Chart(savingsCtx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode(array_keys($monthly_data)); ?>,
        datasets: [{
            label: 'Savings Deposits (Tsh)',
            data: <?php echo json_encode(array_values($monthly_data)); ?>,
            borderColor: '#2c694e',
            backgroundColor: 'rgba(44, 105, 78, 0.1)',
            fill: true,
            tension: 0.4
        }]
    },
    options: { responsive: true, maintainAspectRatio: true }
});

// Loan Distribution Chart
const loanCtx = document.getElementById('loanChart').getContext('2d');
new Chart(loanCtx, {
    type: 'pie',
    data: {
        labels: <?php echo json_encode(array_column($loan_distribution, 'name')); ?>,
        datasets: [{
            data: <?php echo json_encode(array_column($loan_distribution, 'count')); ?>,
            backgroundColor: ['#2c694e', '#051125', '#3498db', '#f39c12', '#e74c3c']
        }]
    },
    options: { responsive: true, maintainAspectRatio: true }
});
</script>

<?php endif; ?>

<!-- MEMBERS REPORT VIEW -->
<?php if ($report_type == 'members'): ?>
<div class="bg-white rounded-xl shadow-sm p-6">
<div class="flex justify-between items-center mb-6">
<h3 class="font-bold text-lg">Members Report</h3>
<a href="?type=members&export=excel&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="bg-green-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-green-700">Export to Excel</a>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
<div class="bg-gray-50 p-4 rounded-lg">
<label class="block text-sm font-medium mb-1">Start Date</label>
<input type="date" id="start_date" value="<?php echo $start_date; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div class="bg-gray-50 p-4 rounded-lg">
<label class="block text-sm font-medium mb-1">End Date</label>
<input type="date" id="end_date" value="<?php echo $end_date; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div class="bg-gray-50 p-4 rounded-lg flex items-end">
<button onclick="applyFilter()" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">Apply Filter</button>
</div>
</div>

<?php
$stmt = $conn->prepare("SELECT member_number, first_name, last_name, email, phone, gender, status, membership_date FROM members WHERE membership_date BETWEEN ? AND ? ORDER BY membership_date DESC");
$stmt->execute([$start_date, $end_date]);
$members_data = $stmt->fetchAll();
?>

<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">Member No.</th>
<th class="px-4 py-3 text-sm font-semibold">Full Name</th>
<th class="px-4 py-3 text-sm font-semibold">Email</th>
<th class="px-4 py-3 text-sm font-semibold">Phone</th>
<th class="px-4 py-3 text-sm font-semibold">Gender</th>
<th class="px-4 py-3 text-sm font-semibold">Status</th>
<th class="px-4 py-3 text-sm font-semibold">Membership Date</th>
</tr>
</thead>
<tbody>
<?php foreach ($members_data as $member): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($member['member_number']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($member['email'] ?? '-'); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($member['phone']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo ucfirst($member['gender']); ?></td>
<td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs font-bold <?php echo $member['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo strtoupper($member['status']); ?></span></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($member['membership_date'])); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
<?php endif; ?>

<!-- SAVINGS REPORT VIEW -->
<?php if ($report_type == 'savings'): ?>
<div class="bg-white rounded-xl shadow-sm p-6">
<div class="flex justify-between items-center mb-6">
<h3 class="font-bold text-lg">Savings Report</h3>
<a href="?type=savings&export=excel&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="bg-green-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-green-700">Export to Excel</a>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
<div class="bg-gray-50 p-4 rounded-lg">
<label class="block text-sm font-medium mb-1">Start Date</label>
<input type="date" id="start_date" value="<?php echo $start_date; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div class="bg-gray-50 p-4 rounded-lg">
<label class="block text-sm font-medium mb-1">End Date</label>
<input type="date" id="end_date" value="<?php echo $end_date; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div class="bg-gray-50 p-4 rounded-lg flex items-end">
<button onclick="applyFilter()" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">Apply Filter</button>
</div>
</div>

<?php
$stmt = $conn->prepare("SELECT s.receipt_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, s.deposit_type, s.amount, s.payment_method, s.deposit_date FROM savings s JOIN members m ON s.member_id = m.id WHERE s.deposit_date BETWEEN ? AND ? ORDER BY s.deposit_date DESC");
$stmt->execute([$start_date, $end_date]);
$savings_data = $stmt->fetchAll();

$total_deposits_sum = 0;
$total_withdrawals_sum = 0;
foreach ($savings_data as $trans) {
    if ($trans['deposit_type'] == 'deposit') {
        $total_deposits_sum += $trans['amount'];
    } else {
        $total_withdrawals_sum += $trans['amount'];
    }
}
?>

<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
<div class="bg-green-50 p-4 rounded-lg text-center">
<p class="text-sm text-gray-600">Total Deposits</p>
<p class="text-2xl font-bold text-green-600">Tsh <?php echo number_format($total_deposits_sum, 2); ?></p>
</div>
<div class="bg-red-50 p-4 rounded-lg text-center">
<p class="text-sm text-gray-600">Total Withdrawals</p>
<p class="text-2xl font-bold text-red-600">Tsh <?php echo number_format($total_withdrawals_sum, 2); ?></p>
</div>
</div>

<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">Receipt No.</th>
<th class="px-4 py-3 text-sm font-semibold">Member</th>
<th class="px-4 py-3 text-sm font-semibold">Type</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Amount</th>
<th class="px-4 py-3 text-sm font-semibold">Payment Method</th>
<th class="px-4 py-3 text-sm font-semibold">Date</th>
</tr>
</thead>
<tbody>
<?php foreach ($savings_data as $trans): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($trans['receipt_number']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($trans['member_name']); ?></td>
<td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs font-bold <?php echo $trans['deposit_type'] == 'deposit' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo strtoupper($trans['deposit_type']); ?></span></td>
<td class="px-4 py-3 text-right font-semibold">Tsh <?php echo number_format($trans['amount'], 2); ?></td>
<td class="px-4 py-3 text-sm capitalize"><?php echo str_replace('_', ' ', $trans['payment_method']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($trans['deposit_date'])); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
<?php endif; ?>

<!-- LOANS REPORT VIEW -->
<?php if ($report_type == 'loans'): ?>
<div class="bg-white rounded-xl shadow-sm p-6">
<div class="flex justify-between items-center mb-6">
<h3 class="font-bold text-lg">Loans Report</h3>
<a href="?type=loans&export=excel&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="bg-green-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-green-700">Export to Excel</a>
</div>

<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
<div class="bg-gray-50 p-4 rounded-lg">
<label class="block text-sm font-medium mb-1">Start Date</label>
<input type="date" id="start_date" value="<?php echo $start_date; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div class="bg-gray-50 p-4 rounded-lg">
<label class="block text-sm font-medium mb-1">End Date</label>
<input type="date" id="end_date" value="<?php echo $end_date; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div class="bg-gray-50 p-4 rounded-lg">
<label class="block text-sm font-medium mb-1">Loan Status</label>
<select id="loan_status" class="w-full px-3 py-2 border rounded-lg">
<option value="all">All</option>
<option value="pending">Pending</option>
<option value="approved">Approved</option>
<option value="active">Active</option>
<option value="completed">Completed</option>
<option value="rejected">Rejected</option>
</select>
</div>
<div class="bg-gray-50 p-4 rounded-lg flex items-end">
<button onclick="applyLoanFilter()" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">Apply Filter</button>
</div>
</div>

<?php
$status_filter = isset($_GET['loan_status']) ? $_GET['loan_status'] : 'all';
if ($status_filter != 'all') {
    $stmt = $conn->prepare("SELECT l.loan_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, lt.name as loan_type, l.requested_amount, l.approved_amount, l.interest_rate, l.repayment_period, l.monthly_installment, l.status, l.application_date FROM loans l JOIN members m ON l.member_id = m.id JOIN loan_types lt ON l.loan_type_id = lt.id WHERE l.application_date BETWEEN ? AND ? AND l.status = ? ORDER BY l.application_date DESC");
    $stmt->execute([$start_date, $end_date, $status_filter]);
} else {
    $stmt = $conn->prepare("SELECT l.loan_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, lt.name as loan_type, l.requested_amount, l.approved_amount, l.interest_rate, l.repayment_period, l.monthly_installment, l.status, l.application_date FROM loans l JOIN members m ON l.member_id = m.id JOIN loan_types lt ON l.loan_type_id = lt.id WHERE l.application_date BETWEEN ? AND ? ORDER BY l.application_date DESC");
    $stmt->execute([$start_date, $end_date]);
}
$loans_data = $stmt->fetchAll();
?>

<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">Loan No.</th>
<th class="px-4 py-3 text-sm font-semibold">Member</th>
<th class="px-4 py-3 text-sm font-semibold">Type</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Amount</th>
<th class="px-4 py-3 text-sm font-semibold">Interest</th>
<th class="px-4 py-3 text-sm font-semibold">Period</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Monthly</th>
<th class="px-4 py-3 text-sm font-semibold">Status</th>
<th class="px-4 py-3 text-sm font-semibold">Date</th>
</tr>
</thead>
<tbody>
<?php foreach ($loans_data as $loan): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($loan['loan_number']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($loan['member_name']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($loan['loan_type']); ?></td>
<td class="px-4 py-3 text-right font-semibold">Tsh <?php echo number_format($loan['requested_amount'], 2); ?></td>
<td class="px-4 py-3 text-sm"><?php echo $loan['interest_rate']; ?>%</td>
<td class="px-4 py-3 text-sm"><?php echo $loan['repayment_period']; ?> mo</td>
<td class="px-4 py-3 text-right">Tsh <?php echo number_format($loan['monthly_installment'], 2); ?></td>
<td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs font-bold <?php echo $loan['status'] == 'active' ? 'bg-blue-100 text-blue-700' : ($loan['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-green-100 text-green-700'); ?>"><?php echo strtoupper($loan['status']); ?></span></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($loan['application_date'])); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>

<script>
function applyLoanFilter() {
    const startDate = document.getElementById('start_date').value;
    const endDate = document.getElementById('end_date').value;
    const status = document.getElementById('loan_status').value;
    window.location.href = `?type=loans&start_date=${startDate}&end_date=${endDate}&loan_status=${status}`;
}
</script>
<?php endif; ?>

<!-- SHARES REPORT VIEW -->
<?php if ($report_type == 'shares'): ?>
<div class="bg-white rounded-xl shadow-sm p-6">
<div class="flex justify-between items-center mb-6">
<h3 class="font-bold text-lg">Shares Report</h3>
<a href="?type=shares&export=excel&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="bg-green-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-green-700">Export to Excel</a>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
<div class="bg-gray-50 p-4 rounded-lg"><label class="block text-sm font-medium mb-1">Start Date</label><input type="date" id="start_date" value="<?php echo $start_date; ?>" class="w-full px-3 py-2 border rounded-lg"></div>
<div class="bg-gray-50 p-4 rounded-lg"><label class="block text-sm font-medium mb-1">End Date</label><input type="date" id="end_date" value="<?php echo $end_date; ?>" class="w-full px-3 py-2 border rounded-lg"></div>
<div class="bg-gray-50 p-4 rounded-lg flex items-end"><button onclick="applySharesFilter()" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">Apply Filter</button></div>
</div>

<?php
$stmt = $conn->prepare("SELECT s.share_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, s.number_of_shares, s.share_value, s.total_amount, s.payment_status, s.purchase_date FROM shares s JOIN members m ON s.member_id = m.id WHERE s.purchase_date BETWEEN ? AND ? ORDER BY s.purchase_date DESC");
$stmt->execute([$start_date, $end_date]);
$shares_data = $stmt->fetchAll();

$total_shares_amount = 0;
foreach ($shares_data as $share) {
    $total_shares_amount += $share['total_amount'];
}
?>

<div class="bg-purple-50 p-4 rounded-lg text-center mb-6">
<p class="text-sm text-gray-600">Total Shares Value</p>
<p class="text-2xl font-bold text-purple-600">Tsh <?php echo number_format($total_shares_amount, 2); ?></p>
</div>

<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr><th class="px-4 py-3 text-sm font-semibold">Share No.</th><th class="px-4 py-3 text-sm font-semibold">Member</th><th class="px-4 py-3 text-sm font-semibold text-center">Shares</th><th class="px-4 py-3 text-sm font-semibold text-right">Value</th><th class="px-4 py-3 text-sm font-semibold text-right">Total</th><th class="px-4 py-3 text-sm font-semibold">Status</th><th class="px-4 py-3 text-sm font-semibold">Date</th></tr>
</thead>
<tbody>
<?php foreach ($shares_data as $share): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($share['share_number']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($share['member_name']); ?></td>
<td class="px-4 py-3 text-sm text-center font-semibold"><?php echo number_format($share['number_of_shares']); ?></td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($share['share_value'], 2); ?></td>
<td class="px-4 py-3 text-right font-semibold">Tsh <?php echo number_format($share['total_amount'], 2); ?></td>
<td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs font-bold <?php echo $share['payment_status'] == 'paid' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>"><?php echo strtoupper($share['payment_status']); ?></span></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($share['purchase_date'])); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>

<script>
function applySharesFilter() {
    const startDate = document.getElementById('start_date').value;
    const endDate = document.getElementById('end_date').value;
    window.location.href = `?type=shares&start_date=${startDate}&end_date=${endDate}`;
}
</script>
<?php endif; ?>

<!-- FINANCIAL STATEMENT VIEW -->
<?php if ($report_type == 'financial'): ?>
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-6">Financial Statement</h3>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
<!-- Income Section -->
<div class="border rounded-lg p-4">
<h4 class="font-bold text-green-600 mb-4">INCOME</h4>
<div class="space-y-2">
<div class="flex justify-between py-2 border-b"><span>Savings Deposits</span><span class="font-semibold">Tsh <?php echo number_format($total_deposits, 2); ?></span></div>
<div class="flex justify-between py-2 border-b"><span>Share Capital</span><span class="font-semibold">Tsh <?php echo number_format($total_shares, 2); ?></span></div>
<div class="flex justify-between py-2 border-b"><span>Loan Interest Income (Est.)</span><span class="font-semibold">Tsh <?php echo number_format($total_loans_amount * 0.12, 2); ?></span></div>
<div class="flex justify-between py-2 font-bold text-lg"><span>Total Income</span><span>Tsh <?php echo number_format($total_deposits + $total_shares + ($total_loans_amount * 0.12), 2); ?></span></div>
</div>
</div>

<!-- Expenses Section -->
<div class="border rounded-lg p-4">
<h4 class="font-bold text-red-600 mb-4">EXPENSES</h4>
<div class="space-y-2">
<div class="flex justify-between py-2 border-b"><span>Withdrawals</span><span class="font-semibold">Tsh <?php echo number_format($total_withdrawals, 2); ?></span></div>
<div class="flex justify-between py-2 border-b"><span>Administrative Costs</span><span class="font-semibold">Tsh <?php echo number_format(($total_deposits + $total_shares) * 0.05, 2); ?></span></div>
<div class="flex justify-between py-2 border-b"><span>Staff Salaries</span><span class="font-semibold">Tsh <?php echo number_format(($total_deposits + $total_shares) * 0.08, 2); ?></span></div>
<div class="flex justify-between py-2 font-bold text-lg"><span>Total Expenses</span><span>Tsh <?php echo number_format($total_withdrawals + (($total_deposits + $total_shares) * 0.13), 2); ?></span></div>
</div>
</div>
</div>

<!-- Net Position -->
<div class="mt-6 bg-gray-100 rounded-lg p-6 text-center">
<p class="text-sm text-gray-600">NET POSITION</p>
<p class="text-3xl font-bold <?php echo (($total_deposits + $total_shares + ($total_loans_amount * 0.12)) - ($total_withdrawals + (($total_deposits + $total_shares) * 0.13))) >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
Tsh <?php echo number_format(($total_deposits + $total_shares + ($total_loans_amount * 0.12)) - ($total_withdrawals + (($total_deposits + $total_shares) * 0.13)), 2); ?>
</p>
</div>

<!-- Summary Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-6">
<div class="bg-blue-50 p-4 rounded-lg text-center"><p class="text-sm text-gray-600">Total Members</p><p class="text-xl font-bold"><?php echo number_format($total_members); ?></p></div>
<div class="bg-green-50 p-4 rounded-lg text-center"><p class="text-sm text-gray-600">Active Loans</p><p class="text-xl font-bold"><?php echo $active_loans; ?></p></div>
<div class="bg-purple-50 p-4 rounded-lg text-center"><p class="text-sm text-gray-600">Pending Applications</p><p class="text-xl font-bold"><?php echo $pending_loans; ?></p></div>
<div class="bg-orange-50 p-4 rounded-lg text-center"><p class="text-sm text-gray-600">Completed Loans</p><p class="text-xl font-bold"><?php echo $completed_loans; ?></p></div>
</div>
</div>
<?php endif; ?>

<script>
function applyFilter() {
    const startDate = document.getElementById('start_date').value;
    const endDate = document.getElementById('end_date').value;
    window.location.href = `?type=<?php echo $report_type; ?>&start_date=${startDate}&end_date=${endDate}`;
}

function applySharesFilter() {
    const startDate = document.getElementById('start_date').value;
    const endDate = document.getElementById('end_date').value;
    window.location.href = `?type=shares&start_date=${startDate}&end_date=${endDate}`;
}
</script>

</div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>