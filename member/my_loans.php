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
        // Member not found - redirect to profile
        $_SESSION['swal_error'] = 'Member profile not found. Please contact support.';
        header("Location: profile.php");
        exit();
    }
    
    // Get loan statistics
    $stats_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_loans,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_loans,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_loans,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_loans,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_loans,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_loans,
            SUM(CASE WHEN status = 'defaulted' THEN 1 ELSE 0 END) as defaulted_loans,
            COALESCE(SUM(approved_amount), 0) as total_borrowed,
            (SELECT COALESCE(SUM(amount), 0) FROM loan_payments lp WHERE lp.loan_id = l.id) as total_paid
        FROM loans l
        WHERE l.member_id = ?
    ");
    $stats_stmt->execute([$member_id]);
    $stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get total paid across all loans
    $total_paid_stmt = $conn->prepare("
        SELECT COALESCE(SUM(lp.amount), 0) as total_paid
        FROM loan_payments lp
        JOIN loans l ON lp.loan_id = l.id
        WHERE l.member_id = ?
    ");
    $total_paid_stmt->execute([$member_id]);
    $total_paid = $total_paid_stmt->fetch()['total_paid'] ?? 0;
    
    $outstanding_balance = ($stats['total_borrowed'] ?? 0) - $total_paid;
    $collection_rate = $stats['total_borrowed'] > 0 ? ($total_paid / $stats['total_borrowed']) * 100 : 0;
    
    // Get filter parameters
    $status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
    
    // Build query for loans
    $query = "
        SELECT l.*, lt.name as loan_type_name
        FROM loans l
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.member_id = ?
    ";
    
    if ($status_filter !== 'all') {
        $query .= " AND l.status = ?";
        $stmt = $conn->prepare($query . " ORDER BY l.created_at DESC");
        $stmt->execute([$member_id, $status_filter]);
    } else {
        $stmt = $conn->prepare($query . " ORDER BY l.created_at DESC");
        $stmt->execute([$member_id]);
    }
    $loans = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get single loan for view details
    $view_loan = null;
    $view_payments = [];
    if (isset($_GET['view']) && is_numeric($_GET['view'])) {
        $loan_stmt = $conn->prepare("
            SELECT l.*, lt.name as loan_type_name, lt.description as loan_type_description
            FROM loans l
            JOIN loan_types lt ON l.loan_type_id = lt.id
            WHERE l.id = ? AND l.member_id = ?
        ");
        $loan_stmt->execute([$_GET['view'], $member_id]);
        $view_loan = $loan_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($view_loan) {
            // Get payment history
            $payment_stmt = $conn->prepare("
                SELECT * FROM loan_payments 
                WHERE loan_id = ? 
                ORDER BY payment_date DESC
            ");
            $payment_stmt->execute([$_GET['view']]);
            $view_payments = $payment_stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
    
    // Get loan for payment simulation
    if (isset($_GET['simulate']) && is_numeric($_GET['simulate'])) {
        $simulate_loan = null;
        $simulate_stmt = $conn->prepare("
            SELECT l.*, lt.name as loan_type_name
            FROM loans l
            JOIN loan_types lt ON l.loan_type_id = lt.id
            WHERE l.id = ? AND l.member_id = ? AND l.status = 'active'
        ");
        $simulate_stmt->execute([$_GET['simulate'], $member_id]);
        $simulate_loan = $simulate_stmt->fetch(PDO::FETCH_ASSOC);
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $stats = [];
    $loans = [];
}

$page_title = 'My Loans | SACCOS MS';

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
        <h1 class="text-2xl md:text-3xl font-bold text-on-surface">My Loans</h1>
        <p class="text-on-surface-variant mt-1">View and manage your loan applications and repayment history.</p>
    </div>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4 mb-8">
        <div class="bg-white rounded-xl p-4 text-center shadow-sm border-l-4 border-secondary">
            <p class="text-2xl font-bold text-on-surface"><?php echo number_format($stats['total_loans'] ?? 0); ?></p>
            <p class="text-sm text-on-surface-variant">Total Loans</p>
        </div>
        <div class="bg-white rounded-xl p-4 text-center shadow-sm border-l-4 border-green-600">
            <p class="text-2xl font-bold text-green-600"><?php echo number_format($stats['active_loans'] ?? 0); ?></p>
            <p class="text-sm text-on-surface-variant">Active</p>
        </div>
        <div class="bg-white rounded-xl p-4 text-center shadow-sm border-l-4 border-yellow-500">
            <p class="text-2xl font-bold text-yellow-600"><?php echo number_format($stats['pending_loans'] ?? 0); ?></p>
            <p class="text-sm text-on-surface-variant">Pending</p>
        </div>
        <div class="bg-white rounded-xl p-4 text-center shadow-sm border-l-4 border-blue-500">
            <p class="text-2xl font-bold text-blue-600"><?php echo number_format($stats['approved_loans'] ?? 0); ?></p>
            <p class="text-sm text-on-surface-variant">Approved</p>
        </div>
        <div class="bg-white rounded-xl p-4 text-center shadow-sm border-l-4 border-gray-500">
            <p class="text-2xl font-bold text-gray-600"><?php echo number_format($stats['completed_loans'] ?? 0); ?></p>
            <p class="text-sm text-on-surface-variant">Completed</p>
        </div>
        <div class="bg-white rounded-xl p-4 text-center shadow-sm border-l-4 border-red-500">
            <p class="text-2xl font-bold text-red-600">TZS <?php echo number_format($outstanding_balance ?? 0, 0); ?></p>
            <p class="text-sm text-on-surface-variant">Outstanding</p>
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="flex flex-wrap gap-2 mb-6">
        <a href="?status=all" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $status_filter == 'all' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">All Loans</a>
        <a href="?status=pending" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $status_filter == 'pending' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">Pending</a>
        <a href="?status=approved" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $status_filter == 'approved' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">Approved</a>
        <a href="?status=active" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $status_filter == 'active' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">Active</a>
        <a href="?status=completed" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $status_filter == 'completed' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">Completed</a>
        <a href="?status=rejected" class="px-4 py-2 rounded-lg text-sm font-medium transition-colors <?php echo $status_filter == 'rejected' ? 'bg-secondary text-white' : 'bg-white text-on-surface-variant hover:bg-gray-100'; ?>">Rejected</a>
    </div>

    <!-- Loans Table -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr class="text-left text-sm text-gray-600">
                        <th class="px-5 py-3 font-medium">Loan No.</th>
                        <th class="px-5 py-3 font-medium">Loan Type</th>
                        <th class="px-5 py-3 font-medium text-right">Amount</th>
                        <th class="px-5 py-3 font-medium text-right">Paid</th>
                        <th class="px-5 py-3 font-medium text-right">Balance</th>
                        <th class="px-5 py-3 font-medium">Interest</th>
                        <th class="px-5 py-3 font-medium">Period</th>
                        <th class="px-5 py-3 font-medium">Monthly</th>
                        <th class="px-5 py-3 font-medium">Status</th>
                        <th class="px-5 py-3 font-medium">Date</th>
                        <th class="px-5 py-3 font-medium text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if (empty($loans)): ?>
                    <tr>
                        <td colspan="11" class="px-5 py-8 text-center text-gray-500">
                            <span class="material-symbols-outlined text-4xl mb-2">inbox</span>
                            <p>No loan applications found</p>
                            <a href="new_loan_application.php" class="inline-block mt-3 text-secondary hover:underline">Apply for a loan</a>
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($loans as $loan): 
                            $total_paid_loan = isset($loan['total_paid']) ? $loan['total_paid'] : 0;
                            // Get total paid for this loan
                            $paid_stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) as paid FROM loan_payments WHERE loan_id = ?");
                            $paid_stmt->execute([$loan['id']]);
                            $paid_amount = $paid_stmt->fetch()['paid'] ?? 0;
                            $balance = ($loan['approved_amount'] ?? $loan['requested_amount']) - $paid_amount;
                            
                            $status_class = '';
                            $status_text = ucfirst(str_replace('_', ' ', $loan['status']));
                            switch($loan['status']) {
                                case 'pending': $status_class = 'bg-yellow-100 text-yellow-700'; break;
                                case 'under_review': $status_class = 'bg-purple-100 text-purple-700'; break;
                                case 'approved': $status_class = 'bg-blue-100 text-blue-700'; break;
                                case 'active': $status_class = 'bg-green-100 text-green-700'; break;
                                case 'completed': $status_class = 'bg-gray-100 text-gray-700'; break;
                                case 'rejected': $status_class = 'bg-red-100 text-red-700'; break;
                                case 'defaulted': $status_class = 'bg-red-100 text-red-700'; break;
                                default: $status_class = 'bg-gray-100 text-gray-700';
                            }
                        ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-5 py-3 font-mono text-sm"><?php echo htmlspecialchars($loan['loan_number']); ?></td>
                            <td class="px-5 py-3"><?php echo htmlspecialchars($loan['loan_type_name']); ?></td>
                            <td class="px-5 py-3 text-right font-medium">TZS <?php echo number_format($loan['requested_amount'], 0); ?></td>
                            <td class="px-5 py-3 text-right text-green-600">TZS <?php echo number_format($paid_amount, 0); ?></td>
                            <td class="px-5 py-3 text-right font-bold <?php echo $balance > 0 ? 'text-red-600' : 'text-green-600'; ?>">TZS <?php echo number_format($balance, 0); ?></td>
                            <td class="px-5 py-3"><?php echo $loan['interest_rate']; ?>%</td>
                            <td class="px-5 py-3"><?php echo $loan['repayment_period']; ?> mo</td>
                            <td class="px-5 py-3 text-right">TZS <?php echo number_format($loan['monthly_installment'], 0); ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $status_class; ?>">
                                    <?php echo $status_text; ?>
                                </span>
                                <?php if ($loan['status'] == 'active' && $balance > 0): ?>
                                <div class="mt-1 w-20 bg-gray-200 rounded-full h-1">
                                    <?php $progress = ($paid_amount / ($loan['approved_amount'] ?? $loan['requested_amount'])) * 100; ?>
                                    <div class="bg-green-500 h-1 rounded-full" style="width: <?php echo min($progress, 100); ?>%"></div>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 text-sm"><?php echo date('d M Y', strtotime($loan['application_date'])); ?></td>
                            <td class="px-5 py-3 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="?view=<?php echo $loan['id']; ?>" class="text-blue-600 hover:text-blue-800" title="View Details">
                                        <span class="material-symbols-outlined text-sm">visibility</span>
                                    </a>
                                    <?php if ($loan['status'] == 'active' && $balance > 0): ?>
                                    <a href="?simulate=<?php echo $loan['id']; ?>" class="text-green-600 hover:text-green-800" title="Payment Simulation">
                                        <span class="material-symbols-outlined text-sm">calculate</span>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($loan['status'] == 'approved'): ?>
                                    <span class="text-gray-400 text-xs">Awaiting disbursement</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Financial Summary Card -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mt-8">
        <div class="bg-gradient-to-r from-secondary to-secondary/80 rounded-2xl p-5 text-white">
            <p class="text-sm opacity-80">Total Borrowed</p>
            <p class="text-2xl font-bold mt-1">TZS <?php echo number_format($stats['total_borrowed'] ?? 0, 0); ?></p>
        </div>
        <div class="bg-gradient-to-r from-primary to-primary/80 rounded-2xl p-5 text-white">
            <p class="text-sm opacity-80">Total Repaid</p>
            <p class="text-2xl font-bold mt-1">TZS <?php echo number_format($total_paid, 0); ?></p>
        </div>
        <div class="bg-gradient-to-r from-status-overdue to-status-overdue/80 rounded-2xl p-5 text-white">
            <p class="text-sm opacity-80">Outstanding Balance</p>
            <p class="text-2xl font-bold mt-1">TZS <?php echo number_format($outstanding_balance, 0); ?></p>
            <p class="text-xs opacity-70 mt-2">Collection Rate: <?php echo number_format($collection_rate, 1); ?>%</p>
        </div>
    </div>
</main>

<!-- View Loan Details Modal -->
<?php if ($view_loan): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl max-w-3xl w-full max-h-[90vh] overflow-y-auto">
        <div class="sticky top-0 bg-white border-b px-6 py-4 flex justify-between items-center">
            <h2 class="text-xl font-bold text-gray-800">Loan Details</h2>
            <a href="my_loans.php" class="text-gray-500 hover:text-gray-700">
                <span class="material-symbols-outlined">close</span>
            </a>
        </div>
        <div class="p-6 space-y-6">
            <!-- Loan Summary -->
            <div class="border-b pb-4">
                <h3 class="text-lg font-bold text-secondary">Loan #<?php echo htmlspecialchars($view_loan['loan_number']); ?></h3>
                <p class="text-sm text-gray-500">Applied on: <?php echo date('d M Y', strtotime($view_loan['application_date'])); ?></p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <h4 class="font-bold text-gray-700 mb-3">Loan Information</h4>
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between"><span class="text-gray-500">Loan Type:</span><span><?php echo htmlspecialchars($view_loan['loan_type_name']); ?></span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Requested Amount:</span><span class="font-bold">TZS <?php echo number_format($view_loan['requested_amount'], 0); ?></span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Approved Amount:</span><span class="font-bold">TZS <?php echo number_format($view_loan['approved_amount'] ?? $view_loan['requested_amount'], 0); ?></span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Interest Rate:</span><span><?php echo $view_loan['interest_rate']; ?>% per annum</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Repayment Period:</span><span><?php echo $view_loan['repayment_period']; ?> months</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Monthly Installment:</span><span class="font-bold text-green-600">TZS <?php echo number_format($view_loan['monthly_installment'], 0); ?></span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Total Payable:</span><span class="font-bold">TZS <?php echo number_format($view_loan['total_payable'], 0); ?></span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Status:</span>
                            <span class="px-2 py-1 rounded text-xs font-bold 
                                <?php echo $view_loan['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 
                                    ($view_loan['status'] == 'approved' ? 'bg-blue-100 text-blue-700' : 
                                    ($view_loan['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-700')); ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $view_loan['status'])); ?>
                            </span>
                        </div>
                        <?php if ($view_loan['disbursement_date']): ?>
                        <div class="flex justify-between"><span class="text-gray-500">Disbursement Date:</span><span><?php echo date('d M Y', strtotime($view_loan['disbursement_date'])); ?></span></div>
                        <?php endif; ?>
                        <?php if ($view_loan['due_date']): ?>
                        <div class="flex justify-between"><span class="text-gray-500">Due Date:</span><span><?php echo date('d M Y', strtotime($view_loan['due_date'])); ?></span></div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div>
                    <h4 class="font-bold text-gray-700 mb-3">Payment Summary</h4>
                    <?php 
                        $total_paid_view = array_sum(array_column($view_payments, 'amount'));
                        $balance_view = ($view_loan['approved_amount'] ?? $view_loan['requested_amount']) - $total_paid_view;
                    ?>
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between"><span class="text-gray-500">Total Paid:</span><span class="font-bold text-green-600">TZS <?php echo number_format($total_paid_view, 0); ?></span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Remaining Balance:</span><span class="font-bold text-red-600">TZS <?php echo number_format($balance_view, 0); ?></span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Number of Payments:</span><span><?php echo count($view_payments); ?></span></div>
                        <?php if ($view_loan['monthly_installment'] > 0): ?>
                        <div class="flex justify-between"><span class="text-gray-500">Expected Payments:</span><span><?php echo ceil($view_loan['repayment_period']); ?></span></div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($balance_view > 0 && $view_loan['status'] == 'active'): ?>
                    <div class="mt-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-blue-700 flex items-center gap-2">
                            <span class="material-symbols-outlined text-sm">info</span>
                            Make your payments on time to maintain a good credit history.
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Payment History -->
            <?php if (!empty($view_payments)): ?>
            <div>
                <h4 class="font-bold text-gray-700 mb-3">Payment History</h4>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr class="text-left text-gray-600">
                                <th class="px-3 py-2">Date</th>
                                <th class="px-3 py-2 text-right">Amount</th>
                                <th class="px-3 py-2">Method</th>
                                <th class="px-3 py-2">Reference</th>
                                <th class="px-3 py-2">Receipt No</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($view_payments as $payment): ?>
                            <tr>
                                <td class="px-3 py-2"><?php echo date('d M Y', strtotime($payment['payment_date'])); ?></td>
                                <td class="px-3 py-2 text-right font-medium text-green-600">TZS <?php echo number_format($payment['amount'], 0); ?></td>
                                <td class="px-3 py-2"><?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?></td>
                                <td class="px-3 py-2 font-mono"><?php echo htmlspecialchars($payment['transaction_reference'] ?? '-'); ?></td>
                                <td class="px-3 py-2 font-mono"><?php echo htmlspecialchars($payment['receipt_number'] ?? '-'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Loan Officer Notes -->
            <?php if ($view_loan['loan_officer_notes']): ?>
            <div class="bg-gray-50 rounded-lg p-4">
                <h4 class="font-bold text-gray-700 mb-2">Officer Notes</h4>
                <p class="text-sm text-gray-600"><?php echo nl2br(htmlspecialchars($view_loan['loan_officer_notes'])); ?></p>
            </div>
            <?php endif; ?>
            
            <?php if ($view_loan['rejection_reason']): ?>
            <div class="bg-red-50 rounded-lg p-4 border border-red-200">
                <h4 class="font-bold text-red-700 mb-2">Rejection Reason</h4>
                <p class="text-sm text-red-600"><?php echo nl2br(htmlspecialchars($view_loan['rejection_reason'])); ?></p>
            </div>
            <?php endif; ?>
            
            <div class="flex justify-end gap-3 pt-4 border-t">
                <button onclick="window.print()" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">Print</button>
                <a href="my_loans.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Payment Simulation Modal -->
<?php if (isset($simulate_loan) && $simulate_loan): ?>
<div id="simulateModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full">
        <div class="border-b px-6 py-4 flex justify-between items-center">
            <h2 class="text-xl font-bold text-gray-800">Payment Simulation</h2>
            <a href="my_loans.php" class="text-gray-500 hover:text-gray-700">
                <span class="material-symbols-outlined">close</span>
            </a>
        </div>
        <div class="p-6">
            <div class="mb-4 text-center">
                <p class="text-gray-600">Loan #<?php echo htmlspecialchars($simulate_loan['loan_number']); ?></p>
                <p class="text-2xl font-bold text-secondary mt-1">TZS <?php echo number_format($simulate_loan['monthly_installment'], 0); ?></p>
                <p class="text-sm text-gray-500">Monthly Installment</p>
            </div>
            
            <div class="bg-gray-50 rounded-lg p-4 mb-4">
                <div class="flex justify-between text-sm py-1">
                    <span class="text-gray-600">Loan Amount:</span>
                    <span class="font-medium">TZS <?php echo number_format($simulate_loan['approved_amount'] ?? $simulate_loan['requested_amount'], 0); ?></span>
                </div>
                <div class="flex justify-between text-sm py-1">
                    <span class="text-gray-600">Interest Rate:</span>
                    <span><?php echo $simulate_loan['interest_rate']; ?>%</span>
                </div>
                <div class="flex justify-between text-sm py-1">
                    <span class="text-gray-600">Remaining Period:</span>
                    <span><?php echo $simulate_loan['repayment_period']; ?> months</span>
                </div>
                <div class="flex justify-between text-sm py-1 border-t mt-2 pt-2">
                    <span class="text-gray-600">Total Remaining:</span>
                    <span class="font-bold text-red-600">TZS <?php echo number_format($simulate_loan['total_payable'] - $total_paid, 0); ?></span>
                </div>
            </div>
            
            <div class="p-3 bg-green-50 rounded-lg">
                <p class="text-sm text-green-700 flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">info</span>
                    Make payments via cash, bank transfer, or mobile money at any SACCOS branch.
                </p>
            </div>
            
            <div class="flex justify-end gap-3 mt-6 pt-4 border-t">
                <a href="my_loans.php" class="px-4 py-2 bg-secondary text-white rounded-lg hover:bg-secondary/90">Close</a>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
// Close modal on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        // Modals will be closed by the links
    }
});
</script>

<?php include 'includes/footer.php'; ?>