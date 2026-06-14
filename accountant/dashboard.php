<?php
// Include header
require_once __DIR__ . '/includes/header.php';

// Include sidebar
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Accountant Dashboard | SACCOS MS';

// Database connection for real data
$host = 'localhost';
$dbname = 'saccos_db';
$user = 'root';
$pass = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get total members
    $stmt = $conn->query("SELECT COUNT(*) as total FROM members WHERE status = 'active'");
    $total_members = $stmt->fetch()['total'] ?? 0;
    
    // Get total savings
    $stmt = $conn->query("SELECT COALESCE(SUM(amount), 0) as total FROM savings WHERE deposit_type = 'deposit'");
    $total_savings = $stmt->fetch()['total'] ?? 0;
    
    // Get total shares
    $stmt = $conn->query("SELECT COALESCE(SUM(total_amount), 0) as total FROM shares");
    $total_shares = $stmt->fetch()['total'] ?? 0;
    
    // Get active loans
    $stmt = $conn->query("SELECT COALESCE(SUM(requested_amount), 0) as total FROM loans WHERE status = 'active'");
    $active_loans_amount = $stmt->fetch()['total'] ?? 0;
    
    // Get total withdrawals
    $stmt = $conn->query("SELECT COALESCE(SUM(amount), 0) as total FROM savings WHERE deposit_type = 'withdrawal'");
    $total_withdrawals = $stmt->fetch()['total'] ?? 0;
    
    // Get monthly revenue (last 6 months)
    $monthly_revenue = [];
    for ($i = 5; $i >= 0; $i--) {
        $month = date('M', strtotime("-$i months"));
        $stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM savings WHERE deposit_type = 'deposit' AND MONTH(deposit_date) = MONTH(DATE_SUB(NOW(), INTERVAL ? MONTH)) AND YEAR(deposit_date) = YEAR(DATE_SUB(NOW(), INTERVAL ? MONTH))");
        $stmt->execute([$i, $i]);
        $monthly_revenue[$month] = $stmt->fetch()['total'] ?? 0;
    }
    
    // Get recent transactions - FIXED: Added s.id to SELECT
    $stmt = $conn->prepare("
        SELECT s.id, s.receipt_number, CONCAT(m.first_name, ' ', m.last_name) as member_name, 
               s.deposit_type, s.amount, s.created_at 
        FROM savings s 
        JOIN members m ON s.member_id = m.id 
        ORDER BY s.created_at DESC LIMIT 10
    ");
    $stmt->execute();
    $recent_transactions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $total_members = 0;
    $total_savings = 0;
    $total_shares = 0;
    $active_loans_amount = 0;
    $total_withdrawals = 0;
    $monthly_revenue = ['Jan' => 0, 'Feb' => 0, 'Mar' => 0, 'Apr' => 0, 'May' => 0, 'Jun' => 0];
    $recent_transactions = [];
}

$total_balance = $total_savings - $total_withdrawals;
?>

<main class="lg:ml-[280px] w-full lg:w-[calc(100%-280px)] min-h-screen overflow-y-auto">
<!-- TopNavBar -->
<header class="sticky top-0 lg:fixed lg:right-0 lg:w-[calc(100%-280px)] h-16 bg-white border-b flex justify-between items-center px-6 z-40">
<div class="flex items-center flex-1">
<div class="relative w-full max-w-md">
<span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">search</span>
<input class="w-full pl-10 pr-4 py-2 bg-gray-50 rounded-lg border-none focus:ring-2 focus:ring-primary text-sm" placeholder="Search transactions, members..." type="text" id="searchInput"/>
</div>
</div>
<div class="flex items-center gap-4">
<button class="relative p-2 text-gray-600 hover:bg-gray-100 rounded-full transition-colors" id="notificationBtn">
<span class="material-symbols-outlined">notifications</span>
<span class="absolute top-2 right-2 w-2 h-2 bg-red-500 rounded-full"></span>
</button>
<div class="flex items-center gap-3 pl-4 border-l border-gray-200">
<div class="hidden sm:block text-right">
<p class="font-medium text-sm"><?php echo htmlspecialchars($user_fullname); ?></p>
<p class="text-xs text-gray-500"><?php echo $user_role_display; ?></p>
</div>
<img alt="Profile" class="w-10 h-10 rounded-full border-2 border-primary" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
</div>
</div>
</header>

<div class="lg:mt-16 p-6 space-y-6">
<!-- Welcome Section -->
<div class="bg-gradient-to-r from-green-700 to-green-500 rounded-xl p-6 text-white">
<h1 class="text-2xl font-bold">Welcome back, <?php echo htmlspecialchars($user_fullname); ?>!</h1>
<p class="opacity-90 mt-1">Here's the financial summary of your SACCOS.</p>
</div>

<!-- Statistics Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
<div class="bg-white p-6 rounded-xl border-l-4 border-blue-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Members</p>
<h2 class="text-3xl font-bold"><?php echo number_format($total_members); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Savings</p>
<h2 class="text-3xl font-bold">Tsh <?php echo number_format($total_savings / 1000000, 1); ?>M</h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Share Capital</p>
<h2 class="text-3xl font-bold">Tsh <?php echo number_format($total_shares / 1000000, 1); ?>M</h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-orange-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active Loans</p>
<h2 class="text-3xl font-bold">Tsh <?php echo number_format($active_loans_amount / 1000000, 1); ?>M</h2>
</div>
</div>

<!-- Second Row Stats -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
<div class="bg-white p-6 rounded-xl shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Balance</p>
<h2 class="text-3xl font-bold text-green-600">Tsh <?php echo number_format($total_balance / 1000000, 1); ?>M</h2>
<p class="text-xs text-gray-500 mt-1">Savings - Withdrawals</p>
</div>
<div class="bg-white p-6 rounded-xl shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Withdrawals</p>
<h2 class="text-3xl font-bold text-red-600">Tsh <?php echo number_format($total_withdrawals / 1000000, 1); ?>M</h2>
</div>
<div class="bg-white p-6 rounded-xl shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Assets</p>
<h2 class="text-3xl font-bold text-purple-600">Tsh <?php echo number_format(($total_savings + $total_shares) / 1000000, 1); ?>M</h2>
</div>
</div>

<!-- Charts Section -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Monthly Revenue Trend</h3>
<canvas id="revenueChart" height="250"></canvas>
</div>
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Quick Actions</h3>
<div class="grid grid-cols-2 gap-4">
<button onclick="window.location.href='savings.php'" class="bg-green-50 hover:bg-green-100 p-4 rounded-xl text-center transition">
<span class="material-symbols-outlined text-green-600 text-3xl">account_balance_wallet</span>
<p class="text-sm font-medium mt-2">New Deposit</p>
</button>
<button onclick="window.location.href='reports.php'" class="bg-blue-50 hover:bg-blue-100 p-4 rounded-xl text-center transition">
<span class="material-symbols-outlined text-blue-600 text-3xl">description</span>
<p class="text-sm font-medium mt-2">Generate Report</p>
</button>
<button onclick="window.location.href='savings.php'" class="bg-red-50 hover:bg-red-100 p-4 rounded-xl text-center transition">
<span class="material-symbols-outlined text-red-600 text-3xl">remove_circle</span>
<p class="text-sm font-medium mt-2">Process Withdrawal</p>
</button>
<button onclick="window.location.href='shares.php'" class="bg-purple-50 hover:bg-purple-100 p-4 rounded-xl text-center transition">
<span class="material-symbols-outlined text-purple-600 text-3xl">pie_chart</span>
<p class="text-sm font-medium mt-2">Shares Report</p>
</button>
</div>
</div>
</div>

<!-- Recent Transactions Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b flex justify-between items-center">
<h3 class="font-bold text-lg">Recent Transactions</h3>
<a href="savings.php" class="text-blue-600 text-sm hover:underline">View All</a>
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
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($recent_transactions as $trans): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($trans['receipt_number']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($trans['member_name']); ?></td>
<td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs font-bold <?php echo $trans['deposit_type'] == 'deposit' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo strtoupper($trans['deposit_type']); ?></span></td>
<td class="px-4 py-3 text-right font-semibold">Tsh <?php echo number_format($trans['amount'], 2); ?></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y H:i', strtotime($trans['created_at'])); ?></td>
<td class="px-4 py-3 text-center">
<a href="savings.php?view=<?php echo $trans['id']; ?>" class="text-blue-600 hover:bg-gray-100 p-1 rounded inline-block">
<span class="material-symbols-outlined text-sm">visibility</span>
</a>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($recent_transactions) == 0): ?>
<tr>
<td colspan="6" class="text-center py-8 text-gray-500">No transactions found.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>
</div>
</main>

<script>
// Revenue Chart
const ctxRevenue = document.getElementById('revenueChart').getContext('2d');
new Chart(ctxRevenue, {
    type: 'line',
    data: {
        labels: <?php echo json_encode(array_keys($monthly_revenue)); ?>,
        datasets: [{
            label: 'Revenue (Tsh)',
            data: <?php echo json_encode(array_values($monthly_revenue)); ?>,
            borderColor: '#2c694e',
            backgroundColor: 'rgba(44, 105, 78, 0.1)',
            fill: true,
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: { legend: { position: 'top' } },
        scales: { y: { beginAtZero: true, ticks: { callback: function(value) { return 'Tsh ' + value.toLocaleString(); } } } }
    }
});

// Notification button
document.getElementById('notificationBtn')?.addEventListener('click', function() {
    showNotification('You have 3 unread notifications', 'info');
});

// Search functionality
document.getElementById('searchInput')?.addEventListener('keyup', function() {
    const term = this.value.toLowerCase();
    console.log('Searching for:', term);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>