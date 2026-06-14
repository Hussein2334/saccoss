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
    $stmt = $conn->prepare("SELECT u.*, m.id as member_id, m.member_number, m.first_name, m.last_name, m.phone, m.email,
                            m.gender, m.region, m.district, m.occupation, m.membership_date, m.status as member_status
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
    $member_email = $user_data['email'] ?? '';
    $member_phone = $user_data['phone'] ?? '';
    
    if (!$member_id) {
        $_SESSION['swal_error'] = 'Member profile not found. Please contact support.';
        header("Location: profile.php");
        exit();
    }
    
    // Get share price from settings
    $share_price_stmt = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'share_price'");
    $share_price = $share_price_stmt->fetchColumn() ?? 1000;
    
    // Get member's shares summary
    $shares_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_shares_count,
            COALESCE(SUM(number_of_shares), 0) as total_units,
            COALESCE(SUM(total_amount), 0) as total_value,
            COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END), 0) as paid_value,
            COALESCE(SUM(CASE WHEN payment_status = 'pending' THEN total_amount ELSE 0 END), 0) as pending_value,
            COALESCE(SUM(CASE WHEN payment_status = 'partial' THEN total_amount ELSE 0 END), 0) as partial_value
        FROM shares 
        WHERE member_id = ?
    ");
    $shares_stmt->execute([$member_id]);
    $shares_summary = $shares_stmt->fetch(PDO::FETCH_ASSOC);
    
    $total_units = $shares_summary['total_units'] ?? 0;
    $total_shares_value = $shares_summary['total_value'] ?? 0;
    $paid_value = $shares_summary['paid_value'] ?? 0;
    $pending_value = $shares_summary['pending_value'] ?? 0;
    $partial_value = $shares_summary['partial_value'] ?? 0;
    
    // Get filter parameters
    $payment_status_filter = isset($_GET['payment_status']) ? $_GET['payment_status'] : 'all';
    
    // Build query for shares
    $query = "SELECT * FROM shares WHERE member_id = ?";
    $params = [$member_id];
    
    if ($payment_status_filter !== 'all') {
        $query .= " AND payment_status = ?";
        $params[] = $payment_status_filter;
    }
    
    $query .= " ORDER BY purchase_date DESC, created_at DESC";
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $shares = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get share purchase history with payment details
    $history_stmt = $conn->prepare("
        SELECT s.*, u.full_name as recorded_by_name
        FROM shares s
        LEFT JOIN users u ON s.recorded_by = u.id
        WHERE s.member_id = ?
        ORDER BY s.purchase_date DESC, s.created_at DESC
        LIMIT 20
    ");
    $history_stmt->execute([$member_id]);
    $share_history = $history_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get member's savings balance for share purchase
    $savings_stmt = $conn->prepare("
        SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as savings_balance
        FROM savings 
        WHERE member_id = ?
    ");
    $savings_stmt->execute([$member_id]);
    $savings_balance = $savings_stmt->fetch()['savings_balance'] ?? 0;
    
    // Calculate dividend history (mock calculation - based on shares)
    $current_year = date('Y');
    $dividend_rate = 8; // Example dividend rate - could come from settings
    $estimated_dividend = ($total_shares_value * $dividend_rate) / 100;
    
    // Calculate share percentage of total SACCOS shares (mock calculation)
    // In real system, you'd have a total_shares_issued table
    $total_saccos_shares = 10000000; // Example total shares value
    $share_percentage = $total_saccos_shares > 0 ? ($total_shares_value / $total_saccos_shares) * 100 : 0;
    
    // Process share purchase submission
    $errors = [];
    $success = false;
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['purchase_shares'])) {
        $number_of_shares = intval($_POST['number_of_shares'] ?? 0);
        $payment_method = $_POST['payment_method'] ?? 'cash';
        $transaction_reference = trim($_POST['transaction_reference'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        
        // Validate number of shares
        if ($number_of_shares <= 0) {
            $errors[] = 'Please enter a valid number of shares.';
        }
        
        $total_amount = $number_of_shares * $share_price;
        
        // Check if member has sufficient savings if paying from savings
        if ($payment_method === 'savings' && $total_amount > $savings_balance) {
            $errors[] = 'Insufficient savings balance. Your savings balance is TZS ' . number_format($savings_balance, 0);
        }
        
        if (empty($errors)) {
            try {
                // Start transaction
                $conn->beginTransaction();
                
                // Generate unique share number
                $share_number = 'SH' . date('Ymd') . rand(1000, 9999);
                
                // Determine payment status
                $payment_status = 'paid';
                if ($payment_method === 'installment') {
                    $payment_status = 'pending';
                }
                
                // Insert share purchase
                $insert_stmt = $conn->prepare("
                    INSERT INTO shares (
                        share_number, member_id, share_value, number_of_shares, total_amount, 
                        purchase_date, payment_status, transaction_reference, recorded_by
                    ) VALUES (?, ?, ?, ?, ?, CURDATE(), ?, ?, ?)
                ");
                $insert_stmt->execute([
                    $share_number, $member_id, $share_price, $number_of_shares, $total_amount,
                    $payment_status, $transaction_reference, $_SESSION['user_id']
                ]);
                
                // If payment method is savings, deduct from savings
                if ($payment_method === 'savings') {
                    $receipt_number = 'SHP' . date('YmdHis') . rand(100, 999);
                    $savings_insert = $conn->prepare("
                        INSERT INTO savings (receipt_number, member_id, amount, deposit_date, deposit_type, 
                                             payment_method, transaction_reference, notes, recorded_by)
                        VALUES (?, ?, ?, CURDATE(), 'withdrawal', 'share_purchase', ?, ?, ?)
                    ");
                    $savings_insert->execute([
                        $receipt_number, $member_id, $total_amount,
                        'Share purchase - ' . $share_number, 
                        'Purchase of ' . $number_of_shares . ' shares', 
                        $_SESSION['user_id']
                    ]);
                }
                
                // Log activity
                $log_stmt = $conn->prepare("
                    INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent)
                    VALUES (?, 'share_purchase', ?, ?, ?)
                ");
                $log_stmt->execute([
                    $_SESSION['user_id'], 
                    "Member purchased " . $number_of_shares . " shares worth TZS " . number_format($total_amount, 0) . " (Share #: $share_number)", 
                    $_SERVER['REMOTE_ADDR'], 
                    $_SERVER['HTTP_USER_AGENT'] ?? ''
                ]);
                
                $conn->commit();
                
                $_SESSION['swal_success'] = 'Successfully purchased ' . $number_of_shares . ' shares worth TZS ' . number_format($total_amount, 0);
                header("Location: my_shares.php");
                exit();
                
            } catch (PDOException $e) {
                $conn->rollBack();
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $shares = [];
    $share_history = [];
    $total_units = 0;
    $total_shares_value = 0;
    $paid_value = 0;
    $pending_value = 0;
    $partial_value = 0;
    $share_price = 1000;
    $savings_balance = 0;
    $estimated_dividend = 0;
    $share_percentage = 0;
}

$page_title = 'My Shares | SACCOS MS';

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<!-- SweetAlert Messages -->
<?php if (isset($_SESSION['swal_success'])): ?>
<script>
Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', timer: 3000, showConfirmButton: false });
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<?php if (!empty($errors)): ?>
<script>
Swal.fire({ 
    icon: 'error', 
    title: 'Purchase Error', 
    html: '<?php echo implode('<br>', array_map('addslashes', $errors)); ?>'
});
</script>
<?php endif; ?>

<main class="lg:ml-[280px] min-h-screen p-4 md:p-6 lg:p-8 bg-background">
    <!-- Page Header -->
    <div class="mb-6">
        <h1 class="text-2xl md:text-3xl font-bold text-on-surface">My Shares</h1>
        <p class="text-on-surface-variant mt-1">View your share portfolio, purchase additional shares, and track dividend earnings.</p>
    </div>

    <!-- Shares Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <!-- Total Shares Value -->
        <div class="bg-gradient-to-r from-secondary to-secondary/80 rounded-2xl p-5 text-white shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm opacity-80">Total Shares Value</p>
                    <p class="text-2xl font-bold mt-1">TZS <?php echo number_format($total_shares_value, 0); ?></p>
                </div>
                <div class="w-12 h-12 bg-white/20 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-2xl">account_balance</span>
                </div>
            </div>
            <p class="text-xs opacity-70 mt-2"><?php echo number_format($total_units, 0); ?> units @ TZS <?php echo number_format($share_price, 0); ?></p>
        </div>

        <!-- Total Units -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-blue-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-on-surface-variant">Total Share Units</p>
                    <p class="text-2xl font-bold text-blue-600 mt-1"><?php echo number_format($total_units, 0); ?></p>
                </div>
                <div class="w-12 h-12 bg-blue-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-blue-600 text-2xl">pie_chart</span>
                </div>
            </div>
        </div>

        <!-- Paid vs Pending -->
        <div class="bg-white rounded-2xl p-5 shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <div>
                    <p class="text-sm text-on-surface-variant">Paid Amount</p>
                    <p class="text-xl font-bold text-green-600">TZS <?php echo number_format($paid_value, 0); ?></p>
                </div>
                <div>
                    <p class="text-sm text-on-surface-variant">Pending</p>
                    <p class="text-xl font-bold text-yellow-600">TZS <?php echo number_format($pending_value, 0); ?></p>
                </div>
            </div>
            <div class="w-full bg-gray-200 rounded-full h-2 mt-2">
                <?php 
                $paid_percentage = $total_shares_value > 0 ? ($paid_value / $total_shares_value) * 100 : 0;
                ?>
                <div class="bg-green-500 h-2 rounded-full" style="width: <?php echo $paid_percentage; ?>%"></div>
            </div>
            <p class="text-xs text-gray-500 mt-2"><?php echo number_format($paid_percentage, 1); ?>% paid</p>
        </div>

        <!-- Estimated Dividend -->
        <div class="bg-white rounded-2xl p-5 shadow-sm border-l-4 border-purple-500">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-on-surface-variant">Est. Annual Dividend</p>
                    <p class="text-2xl font-bold text-purple-600 mt-1">TZS <?php echo number_format($estimated_dividend, 0); ?></p>
                </div>
                <div class="w-12 h-12 bg-purple-50 rounded-xl flex items-center justify-center">
                    <span class="material-symbols-outlined text-purple-600 text-2xl">trending_up</span>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-2">Based on <?php echo $dividend_rate; ?>% dividend rate</p>
        </div>
    </div>

    <!-- Share Price Info Bar -->
    <div class="bg-gradient-to-r from-primary to-primary/80 rounded-xl p-3 mb-8 text-white text-center">
        <p class="text-sm">
            <span class="material-symbols-outlined text-sm inline align-middle mr-1">info</span>
            Current Share Price: <strong>TZS <?php echo number_format($share_price, 0); ?></strong> per share
            <?php if ($share_percentage > 0): ?>
            | Your ownership: <strong><?php echo number_format($share_percentage, 2); ?>%</strong> of SACCOS shares
            <?php endif; ?>
        </p>
    </div>

    <!-- Quick Purchase Section -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h2 class="font-bold text-on-surface text-lg flex items-center gap-2">
                <span class="material-symbols-outlined text-secondary">shopping_cart</span>
                Purchase Additional Shares
            </h2>
        </div>
        
        <form method="POST" action="" class="p-6" id="purchaseForm">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Number of Shares -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Number of Shares <span class="text-red-500">*</span></label>
                    <div class="flex items-center gap-3">
                        <button type="button" onclick="adjustShares(-5)" class="w-10 h-10 rounded-lg border hover:bg-gray-50">-5</button>
                        <button type="button" onclick="adjustShares(-1)" class="w-10 h-10 rounded-lg border hover:bg-gray-50">-1</button>
                        <input type="number" name="number_of_shares" id="number_of_shares" required 
                               min="1" step="1" value="1"
                               class="w-32 text-center border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary"
                               oninput="calculateTotalAmount()">
                        <button type="button" onclick="adjustShares(1)" class="w-10 h-10 rounded-lg border hover:bg-gray-50">+1</button>
                        <button type="button" onclick="adjustShares(5)" class="w-10 h-10 rounded-lg border hover:bg-gray-50">+5</button>
                    </div>
                    <p class="text-xs text-gray-500 mt-2">Minimum purchase: 1 share</p>
                </div>

                <!-- Total Amount -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Total Amount (TZS)</label>
                    <p class="text-2xl font-bold text-secondary" id="total_amount_display">TZS <?php echo number_format($share_price, 0); ?></p>
                    <input type="hidden" name="total_amount" id="total_amount_hidden" value="<?php echo $share_price; ?>">
                </div>

                <!-- Payment Method -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Payment Method <span class="text-red-500">*</span></label>
                    <select name="payment_method" id="payment_method" required class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" onchange="updatePaymentHint()">
                        <option value="cash">Cash (Branch Payment)</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="mobile_money">Mobile Money</option>
                        <option value="savings">Deduct from Savings</option>
                        <option value="installment">Installment Payment</option>
                    </select>
                    <p class="text-xs text-gray-500 mt-1" id="payment_hint"></p>
                </div>

                <!-- Transaction Reference -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Transaction Reference (Optional)</label>
                    <input type="text" name="transaction_reference" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" 
                           placeholder="Reference number from payment">
                </div>

                <!-- Notes -->
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Notes (Optional)</label>
                    <textarea name="notes" rows="2" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" 
                              placeholder="Any additional information about this purchase"></textarea>
                </div>
            </div>

            <!-- Savings Balance Warning -->
            <div id="savings_warning" class="mt-4 p-3 bg-yellow-50 rounded-lg hidden">
                <p class="text-sm text-yellow-700 flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">warning</span>
                    Your savings balance is <strong>TZS <?php echo number_format($savings_balance, 0); ?></strong>. 
                    The total amount will be deducted from your savings.
                </p>
            </div>

            <div class="flex justify-end gap-3 mt-6 pt-4 border-t">
                <button type="reset" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Clear</button>
                <button type="submit" name="purchase_shares" class="px-6 py-2 bg-secondary text-white rounded-lg hover:bg-secondary/90 transition-colors">
                    Purchase Shares
                </button>
            </div>
        </form>
    </div>

    <!-- Filter Tabs -->
    <div class="flex flex-wrap gap-2 mb-6">
        <a href="?payment_status=all" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $payment_status_filter == 'all' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">All Transactions</a>
        <a href="?payment_status=paid" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $payment_status_filter == 'paid' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">Paid</a>
        <a href="?payment_status=pending" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $payment_status_filter == 'pending' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">Pending</a>
        <a href="?payment_status=partial" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $payment_status_filter == 'partial' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">Partial</a>
    </div>

    <!-- Shares Table -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-bold text-on-surface text-lg">Share Holdings</h3>
            <button onclick="window.print()" class="text-gray-500 hover:text-gray-700 text-sm flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">print</span>
                Print
            </button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr class="text-left text-sm text-gray-600">
                        <th class="px-5 py-3 font-medium">Share No.</th>
                        <th class="px-5 py-3 font-medium">Purchase Date</th>
                        <th class="px-5 py-3 font-medium text-right">Units</th>
                        <th class="px-5 py-3 font-medium text-right">Price/Unit</th>
                        <th class="px-5 py-3 font-medium text-right">Total Amount</th>
                        <th class="px-5 py-3 font-medium">Payment Status</th>
                        <th class="px-5 py-3 font-medium">Reference</th>
                        <th class="px-5 py-3 font-medium">Recorded By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if (empty($shares)): ?>
                    <tr>
                        <td colspan="8" class="px-5 py-8 text-center text-gray-500">
                            <span class="material-symbols-outlined text-4xl mb-2">inbox</span>
                            <p>No share purchases found</p>
                            <p class="text-sm mt-1">Use the form above to purchase your first shares</p>
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($shares as $share): 
                            $status_class = '';
                            $status_text = ucfirst($share['payment_status']);
                            switch($share['payment_status']) {
                                case 'paid': $status_class = 'bg-green-100 text-green-700'; break;
                                case 'pending': $status_class = 'bg-yellow-100 text-yellow-700'; break;
                                case 'partial': $status_class = 'bg-blue-100 text-blue-700'; break;
                                default: $status_class = 'bg-gray-100 text-gray-700';
                            }
                        ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-5 py-3 font-mono text-sm font-medium"><?php echo htmlspecialchars($share['share_number']); ?></td>
                            <td class="px-5 py-3 text-sm"><?php echo date('d M Y', strtotime($share['purchase_date'])); ?></td>
                            <td class="px-5 py-3 text-right font-medium"><?php echo number_format($share['number_of_shares'], 0); ?></td>
                            <td class="px-5 py-3 text-right">TZS <?php echo number_format($share['share_value'], 0); ?></td>
                            <td class="px-5 py-3 text-right font-bold">TZS <?php echo number_format($share['total_amount'], 0); ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $status_class; ?>">
                                    <?php echo $status_text; ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 font-mono text-sm"><?php echo htmlspecialchars($share['transaction_reference'] ?? '-'); ?></td>
                            <td class="px-5 py-3 text-sm">
                                <?php
                                $recorder_stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
                                $recorder_stmt->execute([$share['recorded_by']]);
                                $recorder = $recorder_stmt->fetch();
                                echo htmlspecialchars($recorder['full_name'] ?? 'System');
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($shares)): ?>
                <tfoot class="bg-gray-50 font-medium">
                    <tr>
                        <td colspan="2" class="px-5 py-3 text-right">Total:</td>
                        <td class="px-5 py-3 text-right"><?php echo number_format($total_units, 0); ?></td>
                        <td class="px-5 py-3"></td>
                        <td class="px-5 py-3 text-right font-bold text-secondary">TZS <?php echo number_format($total_shares_value, 0); ?></td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Share History Timeline -->
    <?php if (!empty($share_history)): ?>
    <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-on-surface text-lg">Recent Share Activities</h3>
        </div>
        <div class="p-6">
            <div class="relative">
                <!-- Timeline line -->
                <div class="absolute left-4 top-0 bottom-0 w-0.5 bg-gray-200"></div>
                
                <div class="space-y-6">
                    <?php foreach ($share_history as $history): ?>
                    <div class="relative flex gap-4">
                        <div class="relative z-10">
                            <div class="w-8 h-8 rounded-full flex items-center justify-center 
                                <?php echo $history['payment_status'] == 'paid' ? 'bg-green-100' : ($history['payment_status'] == 'pending' ? 'bg-yellow-100' : 'bg-blue-100'); ?>">
                                <span class="material-symbols-outlined text-sm 
                                    <?php echo $history['payment_status'] == 'paid' ? 'text-green-600' : ($history['payment_status'] == 'pending' ? 'text-yellow-600' : 'text-blue-600'); ?>">
                                    <?php echo $history['payment_status'] == 'paid' ? 'check_circle' : 'schedule'; ?>
                                </span>
                            </div>
                        </div>
                        <div class="flex-1 pb-4">
                            <div class="flex flex-wrap justify-between items-start gap-2">
                                <div>
                                    <p class="font-semibold text-gray-800">
                                        Purchased <?php echo number_format($history['number_of_shares'], 0); ?> shares
                                    </p>
                                    <p class="text-sm text-gray-500">
                                        Share #: <?php echo htmlspecialchars($history['share_number']); ?>
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold text-secondary">TZS <?php echo number_format($history['total_amount'], 0); ?></p>
                                    <p class="text-xs text-gray-400"><?php echo date('d M Y, h:i A', strtotime($history['created_at'])); ?></p>
                                </div>
                            </div>
                            <div class="mt-2 flex gap-3 text-xs">
                                <span class="px-2 py-0.5 rounded-full 
                                    <?php echo $history['payment_status'] == 'paid' ? 'bg-green-100 text-green-700' : ($history['payment_status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-blue-100 text-blue-700'); ?>">
                                    <?php echo ucfirst($history['payment_status']); ?>
                                </span>
                                <?php if ($history['transaction_reference']): ?>
                                <span class="text-gray-500">Ref: <?php echo htmlspecialchars($history['transaction_reference']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Share Benefits Information -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <div class="bg-white rounded-xl p-5 shadow-sm border border-gray-100">
            <div class="flex items-center gap-3 mb-3">
                <span class="material-symbols-outlined text-green-600">dividend</span>
                <h3 class="font-semibold">Dividend Earnings</h3>
            </div>
            <p class="text-sm text-gray-600">Shareholders receive annual dividends based on SACCOS profitability. Dividends are calculated proportionally to your shareholding.</p>
        </div>
        <div class="bg-white rounded-xl p-5 shadow-sm border border-gray-100">
            <div class="flex items-center gap-3 mb-3">
                <span class="material-symbols-outlined text-blue-600">gavel</span>
                <h3 class="font-semibold">Voting Rights</h3>
            </div>
            <p class="text-sm text-gray-600">Shareholders have voting rights in Annual General Meetings (AGM). One share equals one vote in SACCOS elections and decisions.</p>
        </div>
        <div class="bg-white rounded-xl p-5 shadow-sm border border-gray-100">
            <div class="flex items-center gap-3 mb-3">
                <span class="material-symbols-outlined text-purple-600">security</span>
                <h3 class="font-semibold">Loan Collateral</h3>
            </div>
            <p class="text-sm text-gray-600">Your shares can be used as collateral for larger loans. The more shares you own, the higher your borrowing capacity.</p>
        </div>
    </div>
</main>

<script>
// Current share price
const sharePrice = <?php echo $share_price; ?>;
const savingsBalance = <?php echo $savings_balance; ?>;

// Adjust number of shares
function adjustShares(delta) {
    const input = document.getElementById('number_of_shares');
    let currentValue = parseInt(input.value) || 0;
    let newValue = currentValue + delta;
    if (newValue < 1) newValue = 1;
    input.value = newValue;
    calculateTotalAmount();
}

// Calculate total amount based on number of shares
function calculateTotalAmount() {
    const shares = parseInt(document.getElementById('number_of_shares').value) || 0;
    const totalAmount = shares * sharePrice;
    document.getElementById('total_amount_display').innerHTML = 'TZS ' + formatNumber(totalAmount);
    document.getElementById('total_amount_hidden').value = totalAmount;
    updatePaymentHint();
}

// Update payment method hint
function updatePaymentHint() {
    const paymentMethod = document.getElementById('payment_method').value;
    const totalAmount = parseInt(document.getElementById('number_of_shares').value) * sharePrice;
    const hintElement = document.getElementById('payment_hint');
    const savingsWarning = document.getElementById('savings_warning');
    
    switch(paymentMethod) {
        case 'cash':
            hintElement.innerHTML = 'Pay with cash at any SACCOS branch. Bring your member ID.';
            savingsWarning.classList.add('hidden');
            break;
        case 'bank_transfer':
            hintElement.innerHTML = 'Bank: CRDB Bank | Account: 01XXXXXXXXX | Ref: SHARE_PURCHASE';
            savingsWarning.classList.add('hidden');
            break;
        case 'mobile_money':
            hintElement.innerHTML = 'Pay via M-PESA, Tigo Pesa, or Airtel Money. Use business number XXXXXX.';
            savingsWarning.classList.add('hidden');
            break;
        case 'savings':
            hintElement.innerHTML = 'Amount will be deducted from your savings balance.';
            if (totalAmount > savingsBalance) {
                hintElement.innerHTML = '<span class="text-red-500">⚠ Insufficient savings balance. Available: TZS ' + formatNumber(savingsBalance) + '</span>';
                savingsWarning.classList.remove('hidden');
            } else {
                savingsWarning.classList.remove('hidden');
            }
            break;
        case 'installment':
            hintElement.innerHTML = 'You can pay in installments. Contact the share office for payment schedule.';
            savingsWarning.classList.add('hidden');
            break;
        default:
            hintElement.innerHTML = '';
            savingsWarning.classList.add('hidden');
    }
}

// Format number with commas
function formatNumber(num) {
    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

// Validate form before submit
document.getElementById('purchaseForm').addEventListener('submit', function(e) {
    const shares = parseInt(document.getElementById('number_of_shares').value) || 0;
    const paymentMethod = document.getElementById('payment_method').value;
    const totalAmount = shares * sharePrice;
    
    if (shares < 1) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Invalid Quantity',
            text: 'Please enter a valid number of shares (minimum 1).'
        });
        return false;
    }
    
    if (paymentMethod === 'savings' && totalAmount > savingsBalance) {
        e.preventDefault();
        Swal.fire({
            icon: 'error',
            title: 'Insufficient Savings',
            text: 'Your savings balance is TZS ' + formatNumber(savingsBalance) + '. Please choose another payment method.'
        });
        return false;
    }
    
    Swal.fire({
        title: 'Confirm Purchase',
        html: `You are about to purchase <strong>${shares}</strong> share(s) worth <strong>TZS ${formatNumber(totalAmount)}</strong>.<br><br>Payment method: <strong>${paymentMethod.toUpperCase()}</strong>`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#2c694e',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Confirm Purchase',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (!result.isConfirmed) {
            e.preventDefault();
        }
    });
});

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    calculateTotalAmount();
    updatePaymentHint();
});
</script>

<style>
/* Number input styling */
input[type="number"] {
    -moz-appearance: textfield;
}
input[type="number"]::-webkit-inner-spin-button,
input[type="number"]::-webkit-outer-spin-button {
    -webkit-appearance: none;
    margin: 0;
}

/* Timeline styling */
.relative .absolute {
    left: 16px;
}
</style>

<?php include 'includes/footer.php'; ?>