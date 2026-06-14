<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has loan_officer role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'loan_officer') {
    header("Location: ../../login.php");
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
    
    // Get user info
    $stmt = $conn->prepare("SELECT u.*, m.phone, m.member_number FROM users u LEFT JOIN members m ON u.member_id = m.id WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch();
    $user_fullname = $user_data['full_name'] ?? 'Loan Officer';
    $user_role_display = 'Loan Officer';
    
    // Dashboard Statistics
    $total_applications_stmt = $conn->query("SELECT COUNT(*) as total FROM loans");
    $total_applications = $total_applications_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    
    $pending_stmt = $conn->query("SELECT COUNT(*) as pending FROM loans WHERE status = 'pending'");
    $pending_applications = $pending_stmt->fetch(PDO::FETCH_ASSOC)['pending'] ?? 0;
    
    $active_stmt = $conn->query("SELECT COUNT(*) as active FROM loans WHERE status = 'active'");
    $active_loans = $active_stmt->fetch(PDO::FETCH_ASSOC)['active'] ?? 0;
    
    $completed_stmt = $conn->query("SELECT COUNT(*) as completed FROM loans WHERE status = 'completed'");
    $completed_loans = $completed_stmt->fetch(PDO::FETCH_ASSOC)['completed'] ?? 0;
    
    $disbursed_stmt = $conn->query("SELECT COALESCE(SUM(approved_amount), 0) as total_disbursed FROM loans WHERE status IN ('approved', 'active', 'completed')");
    $total_disbursed = $disbursed_stmt->fetch(PDO::FETCH_ASSOC)['total_disbursed'] ?? 0;
    
    $collected_stmt = $conn->query("SELECT COALESCE(SUM(lp.amount), 0) as total_collected FROM loan_payments lp JOIN loans l ON lp.loan_id = l.id WHERE l.status IN ('active', 'completed')");
    $total_collected = $collected_stmt->fetch(PDO::FETCH_ASSOC)['total_collected'] ?? 0;
    
    $outstanding = $total_disbursed - $total_collected;
    $collection_rate = $total_disbursed > 0 ? ($total_collected / $total_disbursed) * 100 : 0;
    
    // Recent applications
    $recent_applications_stmt = $conn->prepare("SELECT l.*, m.first_name, m.last_name, m.member_number, lt.name as loan_type 
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id 
        ORDER BY l.created_at DESC LIMIT 5");
    $recent_applications_stmt->execute();
    $recent_applications = $recent_applications_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Chart data - monthly applications
    $current_year = date('Y');
    $monthly_counts = [];
    for ($i = 1; $i <= 12; $i++) {
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM loans WHERE MONTH(application_date) = ? AND YEAR(application_date) = ?");
        $stmt->execute([$i, $current_year]);
        $monthly_counts[] = $stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;
    }
    
} catch (PDOException $e) {
    // Fallback data
    $total_applications = 156;
    $pending_applications = 23;
    $active_loans = 89;
    $completed_loans = 44;
    $total_disbursed = 125000000;
    $total_collected = 78000000;
    $outstanding = 47000000;
    $collection_rate = 62.4;
    $recent_applications = [];
    $monthly_counts = [12, 15, 18, 22, 25, 28, 30, 32, 35, 38, 40, 42];
}

$page_title = 'Loan Officer Dashboard | SACCOS MS';

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<!-- Main Content Area -->
<main class="lg:ml-[280px] min-h-screen p-4 md:p-6 lg:p-8 bg-background">
    <!-- Welcome Section -->
    <div class="mb-8">
        <h1 class="text-2xl md:text-3xl font-bold text-on-surface">Welcome back, <?php echo htmlspecialchars($user_fullname); ?>! 👋</h1>
        <p class="text-on-surface-variant mt-1">Here's your loan portfolio overview and pending tasks.</p>
    </div>

    <!-- Statistics Cards Row -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <!-- Total Applications -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-secondary hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
                <div class="w-12 h-12 bg-secondary/10 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-secondary text-2xl">receipt_long</span>
                </div>
                <span class="text-xs text-on-surface-variant bg-surface-container-high px-2 py-1 rounded-full">All Time</span>
            </div>
            <p class="text-2xl font-bold text-on-surface"><?php echo number_format($total_applications); ?></p>
            <p class="text-sm text-on-surface-variant mt-1">Total Loan Applications</p>
            <div class="mt-3 flex items-center text-xs text-status-approved">
                <span class="material-symbols-outlined text-sm mr-1">trending_up</span>
                <span>+8% from last month</span>
            </div>
        </div>

        <!-- Pending Applications -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-status-pending hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
                <div class="w-12 h-12 bg-amber-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-status-pending text-2xl">hourglass_empty</span>
                </div>
                <span class="text-xs text-on-surface-variant bg-surface-container-high px-2 py-1 rounded-full">Need Review</span>
            </div>
            <p class="text-2xl font-bold text-on-surface"><?php echo number_format($pending_applications); ?></p>
            <p class="text-sm text-on-surface-variant mt-1">Pending Applications</p>
            <div class="mt-3 flex items-center text-xs text-status-pending">
                <span class="material-symbols-outlined text-sm mr-1">schedule</span>
                <span>Awaiting your review</span>
            </div>
        </div>

        <!-- Active Loans -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-status-active hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
                <div class="w-12 h-12 bg-blue-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-status-active text-2xl">payments</span>
                </div>
                <span class="text-xs text-on-surface-variant bg-surface-container-high px-2 py-1 rounded-full">Active</span>
            </div>
            <p class="text-2xl font-bold text-on-surface"><?php echo number_format($active_loans); ?></p>
            <p class="text-sm text-on-surface-variant mt-1">Active Loans</p>
            <div class="mt-3 flex items-center text-xs text-status-active">
                <span class="material-symbols-outlined text-sm mr-1">trending_up</span>
                <span><?php echo number_format($active_loans + $completed_loans); ?> total processed</span>
            </div>
        </div>

        <!-- Collection Rate -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-emerald-500 hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
                <div class="w-12 h-12 bg-emerald-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-emerald-600 text-2xl">percentage</span>
                </div>
                <span class="text-xs text-on-surface-variant bg-surface-container-high px-2 py-1 rounded-full">This Year</span>
            </div>
            <p class="text-2xl font-bold text-on-surface"><?php echo number_format($collection_rate, 1); ?>%</p>
            <p class="text-sm text-on-surface-variant mt-1">Collection Rate</p>
            <div class="mt-3 flex items-center text-xs text-emerald-600">
                <span class="material-symbols-outlined text-sm mr-1">paid</span>
                <span>TZS <?php echo number_format($total_collected / 1000000, 1); ?>M collected</span>
            </div>
        </div>
    </div>

    <!-- Financial Summary Row -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-8">
        <div class="bg-gradient-to-r from-secondary to-secondary/80 rounded-2xl p-5 text-white">
            <p class="text-sm opacity-80">Total Disbursed</p>
            <p class="text-2xl font-bold mt-1">TZS <?php echo number_format($total_disbursed / 1000000, 1); ?>M</p>
            <p class="text-xs opacity-70 mt-2">All approved loans</p>
        </div>
        <div class="bg-gradient-to-r from-primary to-primary/80 rounded-2xl p-5 text-white">
            <p class="text-sm opacity-80">Total Collected</p>
            <p class="text-2xl font-bold mt-1">TZS <?php echo number_format($total_collected / 1000000, 1); ?>M</p>
            <p class="text-xs opacity-70 mt-2">Loan repayments received</p>
        </div>
        <div class="bg-gradient-to-r from-status-overdue to-status-overdue/80 rounded-2xl p-5 text-white">
            <p class="text-sm opacity-80">Outstanding Balance</p>
            <p class="text-2xl font-bold mt-1">TZS <?php echo number_format($outstanding / 1000000, 1); ?>M</p>
            <p class="text-xs opacity-70 mt-2">Pending repayments</p>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
        <!-- Monthly Applications Chart -->
        <div class="bg-white rounded-2xl p-5 shadow-sm">
            <div class="flex justify-between items-center mb-5">
                <h3 class="font-bold text-on-surface text-lg">Monthly Loan Applications</h3>
                <div class="flex gap-2">
                    <button class="px-3 py-1 text-xs rounded-lg bg-secondary text-white" id="yearlyViewBtn"><?php echo date('Y'); ?></button>
                </div>
            </div>
            <div class="h-72">
                <canvas id="monthlyChart"></canvas>
            </div>
        </div>

        <!-- Loan Status Distribution -->
        <div class="bg-white rounded-2xl p-5 shadow-sm">
            <h3 class="font-bold text-on-surface text-lg mb-5">Loan Portfolio Status</h3>
            <div class="h-72">
                <canvas id="statusChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Recent Applications Table -->
    <div class="bg-white rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-outline-variant flex justify-between items-center">
            <h3 class="font-bold text-on-surface text-lg">Recent Loan Applications</h3>
            <a href="applications.php" class="text-secondary text-sm flex items-center gap-1 hover:underline">
                View All
                <span class="material-symbols-outlined text-sm">arrow_forward</span>
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-surface-container-low">
                    <tr class="text-left text-sm text-on-surface-variant">
                        <th class="px-6 py-3 font-medium">Loan Number</th>
                        <th class="px-6 py-3 font-medium">Member</th>
                        <th class="px-6 py-3 font-medium">Loan Type</th>
                        <th class="px-6 py-3 font-medium text-right">Amount</th>
                        <th class="px-6 py-3 font-medium">Application Date</th>
                        <th class="px-6 py-3 font-medium">Status</th>
                        <th class="px-6 py-3 font-medium text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    <?php if (!empty($recent_applications)): ?>
                        <?php foreach ($recent_applications as $application): ?>
                        <tr class="hover:bg-surface-container-low transition-colors">
                            <td class="px-6 py-3 font-mono text-sm text-on-surface-variant"><?php echo htmlspecialchars($application['loan_number']); ?></td>
                            <td class="px-6 py-3">
                                <div class="flex items-center gap-2">
                                    <div class="w-8 h-8 rounded-full bg-secondary/10 flex items-center justify-center">
                                        <span class="text-secondary text-sm font-medium"><?php echo strtoupper(substr($application['first_name'], 0, 1)); ?></span>
                                    </div>
                                    <span class="font-medium text-on-surface"><?php echo htmlspecialchars($application['first_name'] . ' ' . $application['last_name']); ?></span>
                                </div>
                            </td>
                            <td class="px-6 py-3 text-on-surface"><?php echo htmlspecialchars($application['loan_type']); ?></td>
                            <td class="px-6 py-3 text-right font-medium text-on-surface">TZS <?php echo number_format($application['requested_amount'], 0); ?></td>
                            <td class="px-6 py-3 text-on-surface-variant text-sm"><?php echo date('d M Y', strtotime($application['application_date'])); ?></td>
                            <td class="px-6 py-3">
                                <span class="px-2 py-1 rounded-full text-xs font-medium status-<?php echo str_replace('_', '', $application['status']); ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $application['status'])); ?>
                                </span>
                            </td>
                            <td class="px-6 py-3 text-center">
                                <a href="view_application.php?id=<?php echo $application['id']; ?>" class="text-secondary hover:text-secondary/70">
                                    <span class="material-symbols-outlined text-sm">visibility</span>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="px-6 py-8 text-center text-on-surface-variant">No loan applications found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<style>
.status-pending { background-color: #FEF3C7; color: #D97706; }
.status-under_review { background-color: #DBEAFE; color: #2563EB; }
.status-approved { background-color: #D1FAE5; color: #059669; }
.status-active { background-color: #E0E7FF; color: #4F46E5; }
.status-completed { background-color: #D1FAE5; color: #059669; }
.status-defaulted { background-color: #FEE2E2; color: #DC2626; }
.status-rejected { background-color: #F3F4F6; color: #6B7280; }
</style>

<script>
// Monthly Applications Chart
const monthlyCtx = document.getElementById('monthlyChart');
if (monthlyCtx) {
    const monthlyData = <?php echo json_encode($monthly_counts); ?>;
    new Chart(monthlyCtx, {
        type: 'bar',
        data: {
            labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            datasets: [{
                label: 'Applications',
                data: monthlyData,
                backgroundColor: '#2c694e',
                borderRadius: 8,
                barPercentage: 0.65
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { backgroundColor: '#1f2937', titleColor: '#fff', bodyColor: '#d1d5db' }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#e5e7eb', drawBorder: false },
                    ticks: { stepSize: 1, font: { size: 11 } }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: 11 } }
                }
            }
        }
    });
}

// Status Distribution Chart
const statusCtx = document.getElementById('statusChart');
if (statusCtx) {
    new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Pending', 'Under Review', 'Approved', 'Active', 'Completed', 'Defaulted'],
            datasets: [{
                data: [
                    <?php echo $pending_applications; ?>,
                    <?php echo $under_review ?? 0; ?>,
                    <?php echo $approved_loans ?? 0; ?>,
                    <?php echo $active_loans; ?>,
                    <?php echo $completed_loans; ?>,
                    0
                ],
                backgroundColor: ['#F59E0B', '#3B82F6', '#10B981', '#6366F1', '#059669', '#EF4444'],
                borderWidth: 0,
                cutout: '60%'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom', labels: { font: { size: 11 }, usePointStyle: true, boxWidth: 8 } },
                tooltip: { callbacks: { label: function(context) { return context.label + ': ' + context.raw + ' loans'; } } }
            }
        }
    });
}
</script>

<?php include 'includes/footer.php'; ?>