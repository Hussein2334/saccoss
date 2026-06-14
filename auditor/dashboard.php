<?php
// Include header
require_once __DIR__ . '/includes/header.php';

// Include sidebar
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Auditor Dashboard | SACCOS MS';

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
    
    // Get audit log statistics
    $stmt = $conn->query("SELECT COUNT(*) as total FROM activity_logs");
    $total_activities = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $conn->query("SELECT COUNT(*) as total FROM activity_logs WHERE DATE(timestamp) = CURDATE()");
    $today_activities = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $conn->query("SELECT COUNT(*) as total FROM activity_logs WHERE action = 'login'");
    $login_count = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $conn->query("SELECT COUNT(DISTINCT user_id) as total FROM activity_logs WHERE user_id IS NOT NULL");
    $active_users = $stmt->fetch()['total'] ?? 0;
    
    // Get monthly activity data for chart
    $monthly_activity = [];
    for ($i = 5; $i >= 0; $i--) {
        $month = date('M', strtotime("-$i months"));
        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM activity_logs WHERE MONTH(timestamp) = MONTH(DATE_SUB(NOW(), INTERVAL ? MONTH)) AND YEAR(timestamp) = YEAR(DATE_SUB(NOW(), INTERVAL ? MONTH))");
        $stmt->execute([$i, $i]);
        $monthly_activity[$month] = $stmt->fetch()['total'] ?? 0;
    }
    
    // Get recent audit logs
    $stmt = $conn->prepare("
        SELECT al.*, u.username, u.full_name 
        FROM activity_logs al 
        LEFT JOIN users u ON al.user_id = u.id 
        ORDER BY al.timestamp DESC LIMIT 10
    ");
    $stmt->execute();
    $recent_logs = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $total_members = 0;
    $total_savings = 0;
    $total_shares = 0;
    $active_loans_amount = 0;
    $total_withdrawals = 0;
    $total_activities = 0;
    $today_activities = 0;
    $login_count = 0;
    $active_users = 0;
    $monthly_activity = ['Jan' => 0, 'Feb' => 0, 'Mar' => 0, 'Apr' => 0, 'May' => 0, 'Jun' => 0];
    $recent_logs = [];
}

$total_balance = $total_savings - $total_withdrawals;
?>

<main class="lg:ml-[280px] w-full lg:w-[calc(100%-280px)] min-h-screen overflow-y-auto">
<!-- TopNavBar -->
<header class="sticky top-0 lg:fixed lg:right-0 lg:w-[calc(100%-280px)] h-16 bg-white border-b flex justify-between items-center px-6 z-40">
<div class="flex items-center flex-1">
<div class="relative w-full max-w-md">
<span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">search</span>
<input class="w-full pl-10 pr-4 py-2 bg-gray-50 rounded-lg border-none focus:ring-2 focus:ring-primary text-sm" placeholder="Search audit logs, transactions..." type="text" id="searchInput"/>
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
<div class="bg-gradient-to-r from-purple-700 to-purple-500 rounded-xl p-6 text-white">
<h1 class="text-2xl font-bold">Welcome back, <?php echo htmlspecialchars($user_fullname); ?>!</h1>
<p class="opacity-90 mt-1">Audit & Compliance Dashboard</p>
</div>

<!-- Statistics Cards - Financial Overview -->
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

<!-- Audit Statistics Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
<div class="bg-white p-6 rounded-xl border-l-4 border-indigo-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Activities</p>
<h2 class="text-3xl font-bold"><?php echo number_format($total_activities); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-teal-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Today's Activities</p>
<h2 class="text-3xl font-bold"><?php echo number_format($today_activities); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-cyan-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Logins</p>
<h2 class="text-3xl font-bold"><?php echo number_format($login_count); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-pink-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active Users</p>
<h2 class="text-3xl font-bold"><?php echo number_format($active_users); ?></h2>
</div>
</div>

<div class="bg-purple-50 border-l-4 border-purple-500 p-4 rounded-lg mb-4">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-purple-600">verified</span>
<p class="text-sm text-purple-700">Auditor View - You have read-only access to all data for compliance and auditing purposes.</p>
</div>
</div>

<!-- Charts Section -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Monthly Activity Trend</h3>
<canvas id="activityChart" height="250"></canvas>
</div>
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Quick Actions</h3>
<div class="grid grid-cols-2 gap-4">
<button onclick="window.location.href='audit.php'" class="bg-purple-50 hover:bg-purple-100 p-4 rounded-xl text-center transition">
<span class="material-symbols-outlined text-purple-600 text-3xl">history</span>
<p class="text-sm font-medium mt-2">View Audit Logs</p>
</button>
<button onclick="window.location.href='reports.php'" class="bg-blue-50 hover:bg-blue-100 p-4 rounded-xl text-center transition">
<span class="material-symbols-outlined text-blue-600 text-3xl">description</span>
<p class="text-sm font-medium mt-2">Generate Reports</p>
</button>
<button onclick="window.location.href='members.php'" class="bg-green-50 hover:bg-green-100 p-4 rounded-xl text-center transition">
<span class="material-symbols-outlined text-green-600 text-3xl">group</span>
<p class="text-sm font-medium mt-2">View Members</p>
</button>
<button onclick="window.location.href='savings.php'" class="bg-yellow-50 hover:bg-yellow-100 p-4 rounded-xl text-center transition">
<span class="material-symbols-outlined text-yellow-600 text-3xl">account_balance_wallet</span>
<p class="text-sm font-medium mt-2">View Savings</p>
</button>
</div>
</div>
</div>

<!-- Recent Audit Logs Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b flex justify-between items-center">
<h3 class="font-bold text-lg">Recent Audit Logs</h3>
<a href="audit.php" class="text-purple-600 text-sm hover:underline">View All Logs</a>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">User</th>
<th class="px-4 py-3 text-sm font-semibold">Action</th>
<th class="px-4 py-3 text-sm font-semibold">Details</th>
<th class="px-4 py-3 text-sm font-semibold">IP Address</th>
<th class="px-4 py-3 text-sm font-semibold">Timestamp</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</td>
</thead>
<tbody>
<?php foreach ($recent_logs as $log): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm">
<div>
<p class="font-medium"><?php echo htmlspecialchars($log['username'] ?? 'System'); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($log['full_name'] ?? 'System User'); ?></p>
</div>
</td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php 
    $action = $log['action'];
    if (strpos($action, 'login') !== false) echo 'bg-green-100 text-green-700';
    elseif (strpos($action, 'logout') !== false) echo 'bg-gray-100 text-gray-700';
    elseif (strpos($action, 'add') !== false) echo 'bg-blue-100 text-blue-700';
    elseif (strpos($action, 'edit') !== false || strpos($action, 'update') !== false) echo 'bg-yellow-100 text-yellow-700';
    elseif (strpos($action, 'delete') !== false) echo 'bg-red-100 text-red-700';
    else echo 'bg-purple-100 text-purple-700';
    ?>">
    <?php echo ucfirst(str_replace('_', ' ', $action)); ?>
</span>
</td>
<td class="px-4 py-3 text-sm max-w-md">
<div class="truncate max-w-xs" title="<?php echo htmlspecialchars($log['details']); ?>">
<?php echo htmlspecialchars(substr($log['details'], 0, 50)) . (strlen($log['details']) > 50 ? '...' : ''); ?>
</div>
</td>
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($log['ip_address'] ?? '-'); ?></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y H:i:s', strtotime($log['timestamp'])); ?></td>
<td class="px-4 py-3 text-center">
<a href="audit.php?view=<?php echo $log['id']; ?>" class="text-purple-600 hover:bg-gray-100 p-1 rounded inline-block">
<span class="material-symbols-outlined text-sm">visibility</span>
</a>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($recent_logs) == 0): ?>
<tr>
<td colspan="6" class="text-center py-8 text-gray-500">No audit logs found.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>
</div>
</main>

<script>
// Activity Chart
const activityCtx = document.getElementById('activityChart').getContext('2d');
new Chart(activityCtx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode(array_keys($monthly_activity)); ?>,
        datasets: [{
            label: 'Activities Count',
            data: <?php echo json_encode(array_values($monthly_activity)); ?>,
            borderColor: '#8b5cf6',
            backgroundColor: 'rgba(139, 92, 246, 0.1)',
            fill: true,
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: { legend: { position: 'top' } },
        scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
    }
});

// Notification button
document.getElementById('notificationBtn')?.addEventListener('click', function() {
    showNotification('Audit reminder: Please review recent transactions', 'info');
});

// Search functionality
document.getElementById('searchInput')?.addEventListener('keyup', function() {
    const term = this.value.toLowerCase();
    console.log('Searching for:', term);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>