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
    $stmt = $conn->prepare("SELECT u.*, m.id as member_id, m.member_number, m.first_name, m.last_name, m.phone, m.gender, 
                            m.date_of_birth, m.national_id, m.region, m.district, m.ward, m.village, m.occupation,
                            m.membership_date, m.status as member_status, m.passport_photo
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
    $member_phone = $user_data['phone'] ?? '';
    
    // Get member statistics if member exists
    if ($member_id) {
        // Get savings balance
        $savings_stmt = $conn->prepare("SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as balance FROM savings WHERE member_id = ?");
        $savings_stmt->execute([$member_id]);
        $savings_balance = $savings_stmt->fetch()['balance'] ?? 0;
        
        // Get shares total
        $shares_stmt = $conn->prepare("SELECT COALESCE(SUM(total_amount), 0) as total FROM shares WHERE member_id = ?");
        $shares_stmt->execute([$member_id]);
        $shares_total = $shares_stmt->fetch()['total'] ?? 0;
        
        // Get active loans
        $loans_stmt = $conn->prepare("SELECT COUNT(*) as count, COALESCE(SUM(approved_amount), 0) as total FROM loans WHERE member_id = ? AND status IN ('active', 'approved')");
        $loans_stmt->execute([$member_id]);
        $loans_data = $loans_stmt->fetch();
        $active_loans_count = $loans_data['count'] ?? 0;
        $active_loans_total = $loans_data['total'] ?? 0;
        
        // Get recent transactions
        $transactions_stmt = $conn->prepare("
            (SELECT 'Savings' as type, receipt_number as reference, amount, deposit_date as date, deposit_type as transaction_type 
             FROM savings WHERE member_id = ? LIMIT 5)
            UNION ALL
            (SELECT 'Loan' as type, loan_number as reference, requested_amount as amount, application_date as date, status as transaction_type 
             FROM loans WHERE member_id = ? LIMIT 5)
            ORDER BY date DESC LIMIT 10
        ");
        $transactions_stmt->execute([$member_id, $member_id]);
        $recent_transactions = $transactions_stmt->fetchAll();
        
        // Get share price from settings
        $share_price_stmt = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'share_price'");
        $share_price = $share_price_stmt->fetchColumn() ?? 1000;
        $share_units = $shares_total > 0 ? $shares_total / $share_price : 0;
        
        // Get next payment due
        $next_payment_stmt = $conn->prepare("
            SELECT l.loan_number, l.monthly_installment, l.due_date 
            FROM loans l 
            WHERE l.member_id = ? AND l.status = 'active' AND l.due_date >= CURDATE()
            ORDER BY l.due_date ASC LIMIT 1
        ");
        $next_payment_stmt->execute([$member_id]);
        $next_payment = $next_payment_stmt->fetch();
    } else {
        $savings_balance = 0;
        $shares_total = 0;
        $active_loans_count = 0;
        $active_loans_total = 0;
        $recent_transactions = [];
        $share_units = 0;
        $next_payment = null;
    }
    
    // Get system settings
    $settings_stmt = $conn->query("SELECT setting_key, setting_value FROM settings");
    $settings = [];
    while ($row = $settings_stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $savings_balance = 0;
    $shares_total = 0;
    $active_loans_count = 0;
    $active_loans_total = 0;
    $recent_transactions = [];
    $share_units = 0;
    $next_payment = null;
}

$page_title = 'Member Dashboard | SACCOS MS';

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<!-- SweetAlert Messages -->
<?php if (isset($_SESSION['swal_success'])): ?>
<script>
Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', timer: 2000, showConfirmButton: false });
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<main class="lg:ml-[280px] min-h-screen p-4 md:p-6 lg:p-8 bg-background">
    <!-- Welcome Section -->
    <div class="mb-8">
        <h1 class="text-2xl md:text-3xl font-bold text-on-surface">Welcome back, <?php echo htmlspecialchars($member_name ?: $user_fullname); ?>! 👋</h1>
        <p class="text-on-surface-variant mt-1">Here's your financial overview and account summary.</p>
        <?php if ($member_number): ?>
        <p class="text-sm text-on-surface-variant mt-1">Member Number: <span class="font-mono font-medium"><?php echo htmlspecialchars($member_number); ?></span></p>
        <?php endif; ?>
    </div>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <!-- Savings Balance -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-secondary hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
                <div class="w-12 h-12 bg-secondary/10 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-secondary text-2xl">account_balance_wallet</span>
                </div>
            </div>
            <p class="text-sm text-on-surface-variant">Total Savings</p>
            <p class="text-2xl font-bold text-on-surface">TZS <?php echo number_format($savings_balance, 0); ?></p>
            <div class="mt-2 text-xs text-green-600">
                <span class="material-symbols-outlined text-sm inline align-middle">trending_up</span>
                Your savings balance
            </div>
        </div>

        <!-- Shares Total -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-status-pending hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
                <div class="w-12 h-12 bg-amber-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-status-pending text-2xl">pie_chart</span>
                </div>
            </div>
            <p class="text-sm text-on-surface-variant">Total Shares</p>
            <p class="text-2xl font-bold text-on-surface">TZS <?php echo number_format($shares_total, 0); ?></p>
            <div class="mt-2 text-xs text-on-surface-variant">
                <?php echo number_format($share_units, 0); ?> units @ TZS <?php echo number_format($share_price, 0); ?>
            </div>
        </div>

        <!-- Active Loans -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-status-active hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
                <div class="w-12 h-12 bg-blue-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-status-active text-2xl">payments</span>
                </div>
            </div>
            <p class="text-sm text-on-surface-variant">Active Loans</p>
            <p class="text-2xl font-bold text-on-surface"><?php echo number_format($active_loans_count); ?></p>
            <div class="mt-2 text-xs text-on-surface-variant">
                Total: TZS <?php echo number_format($active_loans_total, 0); ?>
            </div>
        </div>

        <!-- Total Assets -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-status-approved hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
                <div class="w-12 h-12 bg-green-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-status-approved text-2xl">account_balance</span>
                </div>
            </div>
            <p class="text-sm text-on-surface-variant">Total Assets</p>
            <p class="text-2xl font-bold text-on-surface">TZS <?php echo number_format($savings_balance + $shares_total, 0); ?></p>
            <div class="mt-2 text-xs text-green-600">
                Savings + Shares
            </div>
        </div>
    </div>

    <!-- Next Payment Due Section -->
    <?php if ($next_payment): ?>
    <div class="bg-gradient-to-r from-secondary to-secondary/80 rounded-2xl p-5 mb-8 text-white">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <p class="text-sm opacity-80">Next Payment Due</p>
                <p class="text-2xl font-bold">TZS <?php echo number_format($next_payment['monthly_installment'], 0); ?></p>
                <p class="text-xs opacity-70 mt-1">Loan #<?php echo htmlspecialchars($next_payment['loan_number']); ?></p>
            </div>
            <div>
                <p class="text-sm opacity-80">Due Date</p>
                <p class="text-xl font-bold"><?php echo date('d M Y', strtotime($next_payment['due_date'])); ?></p>
            </div>
            <a href="my_loans.php" class="px-4 py-2 bg-white text-secondary rounded-lg hover:bg-gray-100 transition-colors text-sm font-medium">
                View Loan Details
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Recent Transactions -->
    <div class="bg-white rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-outline-variant flex justify-between items-center">
            <h3 class="font-bold text-on-surface text-lg">Recent Transactions</h3>
            <a href="statements.php" class="text-secondary text-sm flex items-center gap-1 hover:underline">
                View All
                <span class="material-symbols-outlined text-sm">arrow_forward</span>
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-surface-container-low">
                    <tr class="text-left text-sm text-on-surface-variant">
                        <th class="px-6 py-3 font-medium">Date</th>
                        <th class="px-6 py-3 font-medium">Type</th>
                        <th class="px-6 py-3 font-medium">Reference</th>
                        <th class="px-6 py-3 font-medium text-right">Amount</th>
                        <th class="px-6 py-3 font-medium">Status</th>
                     </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    <?php if (empty($recent_transactions)): ?>
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-on-surface-variant">
                            <span class="material-symbols-outlined text-4xl mb-2">inbox</span>
                            <p>No transactions found</p>
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($recent_transactions as $transaction): ?>
                        <tr class="hover:bg-surface-container-low transition-colors">
                            <td class="px-6 py-3 text-sm"><?php echo date('d M Y', strtotime($transaction['date'])); ?></td>
                            <td class="px-6 py-3">
                                <span class="flex items-center gap-1">
                                    <span class="material-symbols-outlined text-sm <?php echo $transaction['type'] == 'Savings' ? 'text-green-600' : 'text-blue-600'; ?>">
                                        <?php echo $transaction['type'] == 'Savings' ? 'account_balance_wallet' : 'payments'; ?>
                                    </span>
                                    <?php echo $transaction['type']; ?>
                                </span>
                            </td>
                            <td class="px-6 py-3 font-mono text-sm"><?php echo htmlspecialchars($transaction['reference']); ?></td>
                            <td class="px-6 py-3 text-right font-medium">
                                <?php if ($transaction['type'] == 'Savings'): ?>
                                    <?php if ($transaction['transaction_type'] == 'deposit'): ?>
                                        <span class="text-green-600">+ TZS <?php echo number_format($transaction['amount'], 0); ?></span>
                                    <?php else: ?>
                                        <span class="text-red-600">- TZS <?php echo number_format($transaction['amount'], 0); ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-blue-600">TZS <?php echo number_format($transaction['amount'], 0); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-3">
                                <span class="px-2 py-1 rounded-full text-xs font-medium 
                                    <?php echo $transaction['transaction_type'] == 'deposit' || $transaction['transaction_type'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $transaction['transaction_type'])); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-6">
        <a href="new_loan_application.php" class="bg-secondary text-white p-4 rounded-xl text-center hover:bg-secondary/90 transition-colors">
            <span class="material-symbols-outlined text-2xl">add_circle</span>
            <p class="text-sm font-medium mt-1">Apply for Loan</p>
        </a>
        <a href="my_savings.php" class="bg-primary text-white p-4 rounded-xl text-center hover:bg-primary/90 transition-colors">
            <span class="material-symbols-outlined text-2xl">savings</span>
            <p class="text-sm font-medium mt-1">View Savings</p>
        </a>
        <a href="my_shares.php" class="bg-status-pending text-white p-4 rounded-xl text-center hover:bg-status-pending/90 transition-colors">
            <span class="material-symbols-outlined text-2xl">trending_up</span>
            <p class="text-sm font-medium mt-1">Buy Shares</p>
        </a>
        <a href="statements.php" class="bg-status-active text-white p-4 rounded-xl text-center hover:bg-status-active/90 transition-colors">
            <span class="material-symbols-outlined text-2xl">receipt</span>
            <p class="text-sm font-medium mt-1">Get Statement</p>
        </a>
    </div>
</main>

<script>
// Dashboard specific JavaScript
document.addEventListener('DOMContentLoaded', function() {
    // You can add any dashboard-specific initialization here
});
</script>

<?php include 'includes/footer.php'; ?>