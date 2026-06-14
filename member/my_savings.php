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
    $stmt = $conn->prepare("SELECT u.*, m.id as member_id, m.member_number, m.first_name, m.last_name, m.phone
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
    $savings_interest_rate = $settings['savings_interest_rate'] ?? 5;
    
    // Get filter parameters
    $date_filter = isset($_GET['date_filter']) ? $_GET['date_filter'] : 'all';
    $type_filter = isset($_GET['type_filter']) ? $_GET['type_filter'] : 'all';
    
    // Calculate savings balance
    $balance_stmt = $conn->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as balance,
            COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE 0 END), 0) as total_deposits,
            COALESCE(SUM(CASE WHEN deposit_type = 'withdrawal' THEN amount ELSE 0 END), 0) as total_withdrawals
        FROM savings 
        WHERE member_id = ?
    ");
    $balance_stmt->execute([$member_id]);
    $savings_data = $balance_stmt->fetch(PDO::FETCH_ASSOC);
    
    $balance = $savings_data['balance'] ?? 0;
    $total_deposits = $savings_data['total_deposits'] ?? 0;
    $total_withdrawals = $savings_data['total_withdrawals'] ?? 0;
    
    // Build query for transactions
    $query = "SELECT * FROM savings WHERE member_id = ?";
    $params = [$member_id];
    
    if ($type_filter !== 'all') {
        $query .= " AND deposit_type = ?";
        $params[] = $type_filter;
    }
    
    if ($date_filter !== 'all') {
        switch ($date_filter) {
            case 'today':
                $query .= " AND DATE(deposit_date) = CURDATE()";
                break;
            case 'week':
                $query .= " AND deposit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $query .= " AND deposit_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                break;
            case 'year':
                $query .= " AND deposit_date >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
                break;
        }
    }
    
    $query .= " ORDER BY deposit_date DESC, created_at DESC";
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate monthly summary
    $monthly_summary = [];
    foreach ($transactions as $transaction) {
        $month_key = date('Y-m', strtotime($transaction['deposit_date']));
        if (!isset($monthly_summary[$month_key])) {
            $monthly_summary[$month_key] = [
                'month' => date('F Y', strtotime($transaction['deposit_date'])),
                'deposits' => 0,
                'withdrawals' => 0,
                'net' => 0
            ];
        }
        if ($transaction['deposit_type'] == 'deposit') {
            $monthly_summary[$month_key]['deposits'] += $transaction['amount'];
            $monthly_summary[$month_key]['net'] += $transaction['amount'];
        } else {
            $monthly_summary[$month_key]['withdrawals'] += $transaction['amount'];
            $monthly_summary[$month_key]['net'] -= $transaction['amount'];
        }
    }
    
    // Get recent transactions (last 5 for quick view)
    $recent_stmt = $conn->prepare("
        SELECT * FROM savings 
        WHERE member_id = ? 
        ORDER BY deposit_date DESC, created_at DESC 
        LIMIT 5
    ");
    $recent_stmt->execute([$member_id]);
    $recent_transactions = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate estimated annual interest (simple interest calculation)
    $estimated_interest = $balance * ($savings_interest_rate / 100);
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $balance = 0;
    $total_deposits = 0;
    $total_withdrawals = 0;
    $transactions = [];
    $recent_transactions = [];
    $monthly_summary = [];
    $estimated_interest = 0;
}

$page_title = 'My Savings | SACCOS MS';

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
        <h1 class="text-2xl md:text-3xl font-bold text-on-surface">My Savings</h1>
        <p class="text-on-surface-variant mt-1">Track your savings deposits, withdrawals, and interest earnings.</p>
    </div>

    <!-- Savings Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <!-- Current Balance -->
        <div class="bg-gradient-to-r from-secondary to-secondary/80 rounded-2xl p-5 text-white shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm opacity-80">Current Balance</p>
                    <p class="text-2xl font-bold mt-1">TZS <?php echo number_format($balance, 0); ?></p>
                </div>
                <div class="w-12 h-12 bg-white/20 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-2xl">account_balance_wallet</span>
                </div>
            </div>
            <?php if ($savings_interest_rate > 0): ?>
            <p class="text-xs opacity-70 mt-2">Earns <?php echo $savings_interest_rate; ?>% interest per annum</p>
            <?php endif; ?>
        </div>

        <!-- Total Deposits -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-green-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-on-surface-variant">Total Deposits</p>
                    <p class="text-2xl font-bold text-green-600 mt-1">TZS <?php echo number_format($total_deposits, 0); ?></p>
                </div>
                <div class="w-12 h-12 bg-green-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-green-600 text-2xl">arrow_downward</span>
                </div>
            </div>
        </div>

        <!-- Total Withdrawals -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-red-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-on-surface-variant">Total Withdrawals</p>
                    <p class="text-2xl font-bold text-red-600 mt-1">TZS <?php echo number_format($total_withdrawals, 0); ?></p>
                </div>
                <div class="w-12 h-12 bg-red-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-red-600 text-2xl">arrow_upward</span>
                </div>
            </div>
        </div>

        <!-- Estimated Annual Interest -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-on-surface-variant">Est. Annual Interest</p>
                    <p class="text-2xl font-bold text-blue-600 mt-1">TZS <?php echo number_format($estimated_interest, 0); ?></p>
                </div>
                <div class="w-12 h-12 bg-blue-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-blue-600 text-2xl">trending_up</span>
                </div>
            </div>
            <p class="text-xs text-on-surface-variant mt-2">Based on current balance</p>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="grid grid-cols-2 gap-4 mb-8">
        <button onclick="showDepositModal()" class="bg-secondary text-white p-4 rounded-xl text-center hover:bg-secondary/90 transition-colors">
            <span class="material-symbols-outlined text-2xl">add_circle</span>
            <p class="text-sm font-medium mt-1">Make Deposit</p>
        </button>
        <button onclick="showWithdrawalModal()" class="bg-primary text-white p-4 rounded-xl text-center hover:bg-primary/90 transition-colors <?php echo $balance <= 0 ? 'opacity-50 cursor-not-allowed' : ''; ?>" <?php echo $balance <= 0 ? 'disabled' : ''; ?>>
            <span class="material-symbols-outlined text-2xl">remove_circle</span>
            <p class="text-sm font-medium mt-1">Withdraw</p>
        </button>
    </div>

    <!-- Filter Section -->
    <div class="bg-white rounded-xl shadow-sm p-4 mb-6">
        <form method="GET" class="flex flex-wrap gap-3 items-end">
            <div>
                <label class="block text-sm text-gray-600 mb-1">Date Range</label>
                <select name="date_filter" class="border rounded-lg px-3 py-2 text-sm">
                    <option value="all" <?php echo $date_filter == 'all' ? 'selected' : ''; ?>>All Time</option>
                    <option value="today" <?php echo $date_filter == 'today' ? 'selected' : ''; ?>>Today</option>
                    <option value="week" <?php echo $date_filter == 'week' ? 'selected' : ''; ?>>Last 7 Days</option>
                    <option value="month" <?php echo $date_filter == 'month' ? 'selected' : ''; ?>>Last 30 Days</option>
                    <option value="year" <?php echo $date_filter == 'year' ? 'selected' : ''; ?>>Last Year</option>
                </select>
            </div>
            <div>
                <label class="block text-sm text-gray-600 mb-1">Transaction Type</label>
                <select name="type_filter" class="border rounded-lg px-3 py-2 text-sm">
                    <option value="all" <?php echo $type_filter == 'all' ? 'selected' : ''; ?>>All Transactions</option>
                    <option value="deposit" <?php echo $type_filter == 'deposit' ? 'selected' : ''; ?>>Deposits Only</option>
                    <option value="withdrawal" <?php echo $type_filter == 'withdrawal' ? 'selected' : ''; ?>>Withdrawals Only</option>
                </select>
            </div>
            <div>
                <button type="submit" class="bg-secondary text-white px-4 py-2 rounded-lg text-sm hover:bg-secondary/90">
                    Apply Filter
                </button>
                <a href="my_savings.php" class="ml-2 text-gray-500 text-sm hover:text-gray-700 px-3 py-2 inline-block">Reset</a>
            </div>
        </form>
    </div>

    <!-- Transactions Table -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-bold text-on-surface text-lg">Transaction History</h3>
            <button onclick="window.print()" class="text-gray-500 hover:text-gray-700 text-sm flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">print</span>
                Print
            </button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr class="text-left text-sm text-gray-600">
                        <th class="px-5 py-3 font-medium">Date</th>
                        <th class="px-5 py-3 font-medium">Receipt No.</th>
                        <th class="px-5 py-3 font-medium">Type</th>
                        <th class="px-5 py-3 font-medium text-right">Amount</th>
                        <th class="px-5 py-3 font-medium">Payment Method</th>
                        <th class="px-5 py-3 font-medium">Reference</th>
                        <th class="px-5 py-3 font-medium">Notes</th>
                        <th class="px-5 py-3 font-medium">Recorded By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="8" class="px-5 py-8 text-center text-gray-500">
                            <span class="material-symbols-outlined text-4xl mb-2">inbox</span>
                            <p>No savings transactions found</p>
                            <button onclick="showDepositModal()" class="inline-block mt-3 text-secondary hover:underline">Make your first deposit</button>
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php 
                        $running_balance = 0;
                        $reversed = array_reverse($transactions);
                        foreach ($reversed as $transaction): 
                            if ($transaction['deposit_type'] == 'deposit') {
                                $running_balance += $transaction['amount'];
                            } else {
                                $running_balance -= $transaction['amount'];
                            }
                        ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-5 py-3 text-sm"><?php echo date('d M Y', strtotime($transaction['deposit_date'])); ?> <br><span class="text-xs text-gray-400"><?php echo date('h:i A', strtotime($transaction['created_at'])); ?></span></td>
                            <td class="px-5 py-3 font-mono text-sm"><?php echo htmlspecialchars($transaction['receipt_number']); ?></td>
                            <td class="px-5 py-3">
                                <?php if ($transaction['deposit_type'] == 'deposit'): ?>
                                    <span class="px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-700">
                                        <span class="material-symbols-outlined text-xs align-middle">arrow_downward</span> Deposit
                                    </span>
                                <?php else: ?>
                                    <span class="px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-700">
                                        <span class="material-symbols-outlined text-xs align-middle">arrow_upward</span> Withdrawal
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 text-right font-medium <?php echo $transaction['deposit_type'] == 'deposit' ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo $transaction['deposit_type'] == 'deposit' ? '+' : '-'; ?> TZS <?php echo number_format($transaction['amount'], 0); ?>
                            </td>
                            <td class="px-5 py-3 text-sm"><?php echo ucfirst(str_replace('_', ' ', $transaction['payment_method'] ?? 'N/A')); ?></td>
                            <td class="px-5 py-3 font-mono text-sm"><?php echo htmlspecialchars($transaction['transaction_reference'] ?? '-'); ?></td>
                            <td class="px-5 py-3 text-sm max-w-[200px] truncate" title="<?php echo htmlspecialchars($transaction['notes'] ?? ''); ?>">
                                <?php echo htmlspecialchars(substr($transaction['notes'] ?? '', 0, 30)) . (strlen($transaction['notes'] ?? '') > 30 ? '...' : ''); ?>
                            </td>
                            <td class="px-5 py-3 text-sm">
                                <?php
                                $recorder_stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
                                $recorder_stmt->execute([$transaction['recorded_by']]);
                                $recorder = $recorder_stmt->fetch();
                                echo htmlspecialchars($recorder['full_name'] ?? 'System');
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($transactions)): ?>
                <tfoot class="bg-gray-50 font-medium">
                    <tr>
                        <td colspan="3" class="px-5 py-3 text-right">Closing Balance:</td>
                        <td class="px-5 py-3 text-right font-bold text-secondary">TZS <?php echo number_format($running_balance ?? $balance, 0); ?></td>
                        <td colspan="4"></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Monthly Summary Section -->
    <?php if (!empty($monthly_summary)): ?>
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-on-surface text-lg">Monthly Summary</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr class="text-left text-sm text-gray-600">
                        <th class="px-5 py-3 font-medium">Month</th>
                        <th class="px-5 py-3 font-medium text-right">Deposits</th>
                        <th class="px-5 py-3 font-medium text-right">Withdrawals</th>
                        <th class="px-5 py-3 font-medium text-right">Net Change</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach (array_reverse($monthly_summary) as $summary): ?>
                    <tr>
                        <td class="px-5 py-3"><?php echo $summary['month']; ?></td>
                        <td class="px-5 py-3 text-right text-green-600">TZS <?php echo number_format($summary['deposits'], 0); ?></td>
                        <td class="px-5 py-3 text-right text-red-600">TZS <?php echo number_format($summary['withdrawals'], 0); ?></td>
                        <td class="px-5 py-3 text-right font-medium <?php echo $summary['net'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                            <?php echo $summary['net'] >= 0 ? '+' : ''; ?> TZS <?php echo number_format($summary['net'], 0); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Savings Information Box -->
    <div class="mt-8 bg-blue-50 rounded-xl p-5 border border-blue-100">
        <div class="flex gap-3">
            <span class="material-symbols-outlined text-blue-600">info</span>
            <div>
                <h4 class="font-bold text-blue-800">About Your Savings Account</h4>
                <p class="text-sm text-blue-700 mt-1">
                    Your savings account earns <?php echo $savings_interest_rate; ?>% interest per annum, calculated on your minimum monthly balance. 
                    Interest is credited to your account annually. You can make deposits at any SACCOS branch or via mobile money.
                </p>
                <p class="text-sm text-blue-700 mt-2">
                    <strong>Note:</strong> Withdrawals may be subject to a 7-day processing period. Please contact our customer service for large withdrawals.
                </p>
            </div>
        </div>
    </div>
</main>

<!-- Deposit Modal -->
<div id="depositModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full">
        <div class="border-b px-6 py-4 flex justify-between items-center">
            <h2 class="text-xl font-bold text-gray-800">Make a Deposit</h2>
            <button onclick="closeDepositModal()" class="text-gray-500 hover:text-gray-700">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form action="process_savings.php" method="POST" class="p-6">
            <input type="hidden" name="action" value="deposit">
            <input type="hidden" name="member_id" value="<?php echo $member_id; ?>">
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Amount (TZS)</label>
                <input type="number" name="amount" id="depositAmount" required min="1000" step="1000" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" placeholder="Enter amount">
                <p class="text-xs text-gray-500 mt-1">Minimum deposit: TZS 1,000</p>
            </div>
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                <select name="payment_method" required class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                    <option value="cash">Cash</option>
                    <option value="bank_transfer">Bank Transfer</option>
                    <option value="mobile_money">Mobile Money</option>
                    <option value="cheque">Cheque</option>
                </select>
            </div>
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Transaction Reference (Optional)</label>
                <input type="text" name="transaction_reference" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" placeholder="Reference number">
            </div>
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Notes (Optional)</label>
                <textarea name="notes" rows="2" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" placeholder="Any additional information"></textarea>
            </div>
            
            <div class="p-3 bg-yellow-50 rounded-lg mb-4">
                <p class="text-xs text-yellow-700 flex items-center gap-1">
                    <span class="material-symbols-outlined text-sm">info</span>
                    Your deposit will be processed immediately. Please keep your transaction reference for future inquiries.
                </p>
            </div>
            
            <div class="flex justify-end gap-3">
                <button type="button" onclick="closeDepositModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
                <button type="submit" class="px-4 py-2 bg-secondary text-white rounded-lg hover:bg-secondary/90">Confirm Deposit</button>
            </div>
        </form>
    </div>
</div>

<!-- Withdrawal Modal -->
<div id="withdrawalModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full">
        <div class="border-b px-6 py-4 flex justify-between items-center">
            <h2 class="text-xl font-bold text-gray-800">Request Withdrawal</h2>
            <button onclick="closeWithdrawalModal()" class="text-gray-500 hover:text-gray-700">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form action="process_savings.php" method="POST" class="p-6">
            <input type="hidden" name="action" value="withdrawal">
            <input type="hidden" name="member_id" value="<?php echo $member_id; ?>">
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Available Balance</label>
                <p class="text-2xl font-bold text-secondary">TZS <?php echo number_format($balance, 0); ?></p>
            </div>
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Withdrawal Amount (TZS)</label>
                <input type="number" name="amount" id="withdrawalAmount" required min="1000" max="<?php echo $balance; ?>" step="1000" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" placeholder="Enter amount">
                <p class="text-xs text-gray-500 mt-1">Minimum withdrawal: TZS 1,000</p>
            </div>
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                <select name="payment_method" required class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                    <option value="cash">Cash (Branch Visit)</option>
                    <option value="bank_transfer">Bank Transfer</option>
                    <option value="mobile_money">Mobile Money</option>
                </select>
            </div>
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Reason for Withdrawal (Optional)</label>
                <textarea name="notes" rows="2" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" placeholder="Please state the reason for withdrawal"></textarea>
            </div>
            
            <div class="p-3 bg-yellow-50 rounded-lg mb-4">
                <p class="text-xs text-yellow-700 flex items-center gap-1">
                    <span class="material-symbols-outlined text-sm">schedule</span>
                    Withdrawal requests are processed within 3-5 business days. Funds will be disbursed to your selected payment method.
                </p>
            </div>
            
            <div class="flex justify-end gap-3">
                <button type="button" onclick="closeWithdrawalModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
                <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90">Submit Request</button>
            </div>
        </form>
    </div>
</div>

<script>
// Modal functions
function showDepositModal() {
    document.getElementById('depositModal').classList.remove('hidden');
    document.getElementById('depositModal').classList.add('flex');
}

function closeDepositModal() {
    document.getElementById('depositModal').classList.add('hidden');
    document.getElementById('depositModal').classList.remove('flex');
}

function showWithdrawalModal() {
    <?php if ($balance <= 0): ?>
    Swal.fire({
        icon: 'warning',
        title: 'Insufficient Balance',
        text: 'You don\'t have any savings to withdraw. Please make a deposit first.'
    });
    <?php else: ?>
    document.getElementById('withdrawalModal').classList.remove('hidden');
    document.getElementById('withdrawalModal').classList.add('flex');
    <?php endif; ?>
}

function closeWithdrawalModal() {
    document.getElementById('withdrawalModal').classList.add('hidden');
    document.getElementById('withdrawalModal').classList.remove('flex');
}

// Close modals on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeDepositModal();
        closeWithdrawalModal();
    }
});

// Validate withdrawal amount
document.getElementById('withdrawalAmount')?.addEventListener('input', function() {
    let max = <?php echo $balance; ?>;
    if (parseFloat(this.value) > max) {
        this.value = max;
        Swal.fire({
            icon: 'info',
            title: 'Maximum Amount',
            text: 'Withdrawal amount cannot exceed your available balance.',
            timer: 2000,
            showConfirmButton: false
        });
    }
    if (parseFloat(this.value) < 1000 && this.value !== '') {
        this.value = 1000;
    }
});

// Validate deposit amount
document.getElementById('depositAmount')?.addEventListener('input', function() {
    if (parseFloat(this.value) < 1000 && this.value !== '') {
        this.value = 1000;
    }
});
</script>

<?php include 'includes/footer.php'; ?>