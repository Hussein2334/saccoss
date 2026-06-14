<?php
// Include header
require_once __DIR__ . '/includes/header.php';

// Include sidebar
require_once __DIR__ . '/includes/sidebar.php';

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
    $active_loans = $stmt->fetch()['total'] ?? 0;
    
    // Get recent transactions
    $stmt = $conn->query("
        (SELECT s.receipt_number as transaction_id, CONCAT(m.first_name, ' ', m.last_name) as member_name, 
                'Savings Deposit' as type, s.amount, 'Completed' as status, s.created_at
         FROM savings s JOIN members m ON s.member_id = m.id WHERE s.deposit_type = 'deposit'
         ORDER BY s.created_at DESC LIMIT 2)
        UNION ALL
        (SELECT l.loan_number as transaction_id, CONCAT(m.first_name, ' ', m.last_name) as member_name,
                'Loan Disbursement' as type, l.approved_amount as amount, 
                CASE l.status WHEN 'active' THEN 'Completed' ELSE l.status END as status, l.created_at
         FROM loans l JOIN members m ON l.member_id = m.id WHERE l.status IN ('active', 'approved')
         ORDER BY l.created_at DESC LIMIT 2)
        ORDER BY created_at DESC LIMIT 4
    ");
    $recent_transactions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $total_members = 5240;
    $total_savings = 1200000000;
    $total_shares = 450000000;
    $active_loans = 890000000;
    $recent_transactions = [
        ['transaction_id' => 'TXN-98210', 'member_name' => 'John Mussa', 'type' => 'Loan Repayment', 'amount' => 120000, 'status' => 'Completed'],
        ['transaction_id' => 'TXN-98211', 'member_name' => 'Anna Shayo', 'type' => 'Share Purchase', 'amount' => 500000, 'status' => 'Pending'],
        ['transaction_id' => 'TXN-98212', 'member_name' => 'Baraka Kway', 'type' => 'Savings Deposit', 'amount' => 75000, 'status' => 'Completed'],
        ['transaction_id' => 'TXN-98213', 'member_name' => 'Lilian Massawe', 'type' => 'Loan Disbursement', 'amount' => 2500000, 'status' => 'Completed'],
    ];
}

// Calculate percentage change (mock data for demo)
$member_growth = '+12%';
$savings_growth = '+8%';
$loan_risk = '15 arrears';
?>

<!-- Main Content Area -->
<main class="lg:ml-[280px] w-full lg:w-[calc(100%-280px)] min-h-screen overflow-y-auto">
<!-- TopNavBar - Only one name display -->
<header class="sticky top-0 lg:fixed lg:right-0 lg:w-[calc(100%-280px)] h-16 bg-surface dark:bg-surface-dark border-b border-outline-variant dark:border-outline flex justify-between items-center px-gutter z-40">
<div class="flex items-center flex-1 max-w-xl">
<div class="relative w-full">
<span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant">search</span>
<input class="w-full pl-10 pr-4 py-2 bg-surface-container-low dark:bg-surface-container-high rounded-lg border-none focus:ring-2 focus:ring-primary text-body-sm" placeholder="Search members, transactions..." type="text" id="globalSearch"/>
</div>
</div>
<div class="flex items-center gap-4 ml-4">
<button class="relative p-2 text-on-surface-variant hover:bg-surface-container-low rounded-full transition-colors" id="notificationBtn">
<span class="material-symbols-outlined">notifications</span>
<span class="absolute top-2 right-2 w-2 h-2 bg-error rounded-full"></span>
</button>
<div class="flex items-center gap-3 pl-4 border-l border-outline-variant">
<div class="hidden sm:block text-right">
<p class="font-label-md text-label-md"><?php echo htmlspecialchars($user_fullname); ?></p>
<p class="text-label-sm text-on-surface-variant"><?php echo $user_role_display; ?></p>
</div>
<img alt="User Profile" class="w-10 h-10 rounded-full border-2 border-primary-fixed" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
</div>
</div>
</header>

<!-- Dashboard Content -->
<div class="lg:mt-16 p-4 md:p-gutter space-y-stack-md">
<!-- Statistics Bento Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter">
<!-- Total Members -->
<div class="bg-surface-container-lowest p-6 rounded-xl border-l-4 border-status-active shadow-sm flex flex-col justify-between transition-transform hover:-translate-y-1">
<div>
<p class="font-label-sm text-label-sm text-on-surface-variant mb-2 uppercase">Total Members</p>
<h2 class="font-headline-lg text-headline-lg"><?php echo number_format($total_members); ?></h2>
</div>
<div class="mt-4 flex items-center text-secondary text-label-sm">
<span class="material-symbols-outlined text-sm">trending_up</span>
<span class="ml-1"><?php echo $member_growth; ?> from last month</span>
</div>
</div>
<!-- Total Savings -->
<div class="bg-surface-container-lowest p-6 rounded-xl border-l-4 border-status-approved shadow-sm flex flex-col justify-between transition-transform hover:-translate-y-1">
<div>
<p class="font-label-sm text-label-sm text-on-surface-variant mb-2 uppercase">Total Savings</p>
<h2 class="font-headline-lg text-headline-lg">Tsh <?php echo number_format($total_savings / 1000000, 1); ?>M</h2>
</div>
<div class="mt-4 flex items-center text-secondary text-label-sm">
<span class="material-symbols-outlined text-sm">trending_up</span>
<span class="ml-1">Member contributions up</span>
</div>
</div>
<!-- Total Shares -->
<div class="bg-surface-container-lowest p-6 rounded-xl border-l-4 border-status-pending shadow-sm flex flex-col justify-between transition-transform hover:-translate-y-1">
<div>
<p class="font-label-sm text-label-sm text-on-surface-variant mb-2 uppercase">Total Shares</p>
<h2 class="font-headline-lg text-headline-lg">Tsh <?php echo number_format($total_shares / 1000000, 1); ?>M</h2>
</div>
<div class="mt-4 flex items-center text-on-surface-variant text-label-sm">
<span class="material-symbols-outlined text-sm">balance</span>
<span class="ml-1">Stable growth</span>
</div>
</div>
<!-- Active Loans -->
<div class="bg-surface-container-lowest p-6 rounded-xl border-l-4 border-status-overdue shadow-sm flex flex-col justify-between transition-transform hover:-translate-y-1">
<div>
<p class="font-label-sm text-label-sm text-on-surface-variant mb-2 uppercase">Active Loans</p>
<h2 class="font-headline-lg text-headline-lg">Tsh <?php echo number_format($active_loans / 1000000, 1); ?>M</h2>
</div>
<div class="mt-4 flex items-center text-status-overdue text-label-sm font-bold">
<span class="material-symbols-outlined text-sm">warning</span>
<span class="ml-1"><?php echo $loan_risk; ?> requiring attention</span>
</div>
</div>
</div>

<!-- Charts Section -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter">
<!-- Monthly Revenue Line Chart -->
<div class="lg:col-span-2 bg-surface-container-lowest p-gutter rounded-xl shadow-sm overflow-hidden">
<div class="flex justify-between items-center mb-6">
<h3 class="font-headline-sm text-headline-sm">Monthly Revenue Performance</h3>
<div class="flex gap-2">
<span class="px-3 py-1 bg-surface-container-high rounded text-label-sm cursor-pointer hover:bg-outline-variant transition-colors" id="yearlyBtn">Yearly</span>
<span class="px-3 py-1 bg-primary text-on-primary rounded text-label-sm cursor-pointer" id="monthlyBtn">Monthly</span>
</div>
</div>
<div class="h-[300px] w-full">
<canvas id="revenueChart"></canvas>
</div>
</div>
<!-- Savings vs Loans Bar Chart -->
<div class="bg-surface-container-lowest p-gutter rounded-xl shadow-sm">
<h3 class="font-headline-sm text-headline-sm mb-6">Portfolio Distribution</h3>
<div class="h-[300px] w-full">
<canvas id="distributionChart"></canvas>
</div>
</div>
</div>

<!-- Recent Transactions Table -->
<div class="bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden">
<div class="p-gutter border-b border-outline-variant flex justify-between items-center">
<h3 class="font-headline-sm text-headline-sm">Recent Transactions</h3>
<button class="text-primary font-label-md hover:underline" onclick="showNotification('View all transactions feature coming soon!', 'info')">View All Records</button>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left border-collapse min-w-[800px]">
<thead>
<tr class="bg-surface-container-low">
<th class="px-gutter py-4 font-label-md text-label-md text-on-surface-variant uppercase tracking-wider">Transaction ID</th>
<th class="px-gutter py-4 font-label-md text-label-md text-on-surface-variant uppercase tracking-wider">Member Name</th>
<th class="px-gutter py-4 font-label-md text-label-md text-on-surface-variant uppercase tracking-wider">Type</th>
<th class="px-gutter py-4 font-label-md text-label-md text-on-surface-variant uppercase tracking-wider text-right">Amount</th>
<th class="px-gutter py-4 font-label-md text-label-md text-on-surface-variant uppercase tracking-wider text-center">Status</th>
<th class="px-gutter py-4 font-label-md text-label-md text-on-surface-variant uppercase tracking-wider text-right">Actions</th>
</tr>
</thead>
<tbody class="divide-y divide-outline-variant">
<?php foreach ($recent_transactions as $transaction): ?>
<tr class="hover:bg-surface-container-low transition-colors group">
<td class="px-gutter py-3 font-data-mono text-body-sm text-on-surface-variant">#<?php echo htmlspecialchars($transaction['transaction_id'] ?? 'N/A'); ?></td>
<td class="px-gutter py-3">
<div class="flex items-center gap-3">
<div class="w-8 h-8 rounded-full bg-secondary-fixed flex items-center justify-center font-bold text-on-secondary-fixed-variant text-xs">
<?php echo strtoupper(substr($transaction['member_name'] ?? '??', 0, 2)); ?>
</div>
<span class="font-label-md"><?php echo htmlspecialchars($transaction['member_name'] ?? 'Unknown'); ?></span>
</div>
</td>
<td class="px-gutter py-3"><span class="text-body-sm"><?php echo htmlspecialchars($transaction['type'] ?? ''); ?></span></td>
<td class="px-gutter py-3 text-right font-bold text-body-sm">Tsh <?php echo number_format($transaction['amount'] ?? 0); ?></td>
<td class="px-gutter py-3 text-center">
<span class="px-2 py-1 rounded <?php echo ($transaction['status'] ?? '') == 'Completed' ? 'bg-secondary-container text-on-secondary-container' : 'bg-status-pending/20 text-status-pending'; ?> text-[11px] font-bold uppercase">
<?php echo htmlspecialchars($transaction['status'] ?? 'Pending'); ?>
</span>
</td>
<td class="px-gutter py-3 text-right">
<button class="text-on-surface-variant opacity-0 group-hover:opacity-100 transition-opacity" onclick="showNotification('Transaction details coming soon!', 'info')">
<span class="material-symbols-outlined">more_vert</span>
</button>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
</div>
</main>

<script>
// Revenue Chart
const ctxRevenue = document.getElementById('revenueChart').getContext('2d');
let revenueChart = new Chart(ctxRevenue, {
    type: 'line',
    data: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        datasets: [{
            label: 'Revenue (M Tsh)',
            data: [45, 52, 48, 61, 55, 68, 72, 85, 80, 92, 88, 95],
            borderColor: '#051125',
            backgroundColor: 'rgba(5, 17, 37, 0.05)',
            fill: true,
            tension: 0.4,
            pointRadius: 4,
            pointBackgroundColor: '#051125'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, grid: { color: '#e1e3e4' }, ticks: { font: { family: 'Inter', size: 11 } } },
            x: { grid: { display: false }, ticks: { font: { family: 'Inter', size: 11 } } }
        }
    }
});

// Distribution Chart
const ctxDistribution = document.getElementById('distributionChart').getContext('2d');
new Chart(ctxDistribution, {
    type: 'bar',
    data: {
        labels: ['Savings', 'Loans', 'Shares'],
        datasets: [{
            label: 'Portfolio Distribution (M Tsh)',
            data: [<?php echo $total_savings / 1000000; ?>, <?php echo $active_loans / 1000000; ?>, <?php echo $total_shares / 1000000; ?>],
            backgroundColor: ['#2c694e', '#051125', '#b1f0ce'],
            borderRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, grid: { color: '#e1e3e4' }, title: { display: true, text: 'Amount in Million Tsh' } },
            x: { grid: { display: false } }
        }
    }
});

// Global search functionality
document.getElementById('globalSearch')?.addEventListener('keyup', function(e) {
    const searchTerm = e.target.value.toLowerCase();
    if (searchTerm.length > 2) {
        showNotification(`Searching for: ${searchTerm}`, 'info');
    }
});

// Notification button
document.getElementById('notificationBtn')?.addEventListener('click', function() {
    showNotification('You have 3 unread notifications', 'info');
});

// Yearly/Monthly toggle
document.getElementById('yearlyBtn')?.addEventListener('click', function() {
    revenueChart.data.datasets[0].data = [520, 580, 610, 590, 640, 720, 780, 820, 850, 890, 920, 950];
    revenueChart.update();
    this.classList.add('bg-primary', 'text-on-primary');
    this.classList.remove('bg-surface-container-high');
    document.getElementById('monthlyBtn').classList.remove('bg-primary', 'text-on-primary');
    document.getElementById('monthlyBtn').classList.add('bg-surface-container-high');
});

document.getElementById('monthlyBtn')?.addEventListener('click', function() {
    revenueChart.data.datasets[0].data = [45, 52, 48, 61, 55, 68, 72, 85, 80, 92, 88, 95];
    revenueChart.update();
    this.classList.add('bg-primary', 'text-on-primary');
    this.classList.remove('bg-surface-container-high');
    document.getElementById('yearlyBtn').classList.remove('bg-primary', 'text-on-primary');
    document.getElementById('yearlyBtn').classList.add('bg-surface-container-high');
});
</script>

<?php
// Include footer
require_once __DIR__ . '/includes/footer.php';
?>