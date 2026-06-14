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

// Handle Record Payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'record_payment') {
    $loan_id = $_POST['loan_id'] ?? 0;
    $amount = floatval($_POST['amount'] ?? 0);
    $payment_date = $_POST['payment_date'] ?? date('Y-m-d');
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $transaction_reference = $_POST['transaction_reference'] ?? '';
    $notes = $_POST['notes'] ?? '';
    
    if ($loan_id <= 0 || $amount <= 0) {
        $_SESSION['swal_error'] = 'Invalid payment amount';
    } else {
        // Get loan details
        $loan_stmt = $conn->prepare("SELECT * FROM loans WHERE id = ?");
        $loan_stmt->execute([$loan_id]);
        $loan = $loan_stmt->fetch();
        
        // Calculate principal and interest portions
        $interest_amount = $amount * ($loan['interest_rate'] / 100) / 12;
        $principal_amount = $amount - $interest_amount;
        
        $payment_number = 'PAY' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        $receipt_number = 'RCP' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO loan_payments (payment_number, loan_id, amount, principal_amount, interest_amount, payment_date, payment_method, transaction_reference, receipt_number, notes, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$payment_number, $loan_id, $amount, $principal_amount, $interest_amount, $payment_date, $payment_method, $transaction_reference, $receipt_number, $notes, $_SESSION['user_id']]);
        
        // Check if loan is fully paid
        $paid_stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) as total_paid FROM loan_payments WHERE loan_id = ?");
        $paid_stmt->execute([$loan_id]);
        $total_paid = $paid_stmt->fetch()['total_paid'] ?? 0;
        
        if ($total_paid >= $loan['total_payable']) {
            $status_stmt = $conn->prepare("UPDATE loans SET status = 'completed' WHERE id = ?");
            $status_stmt->execute([$loan_id]);
            $_SESSION['swal_success'] = 'Payment recorded successfully! Loan is now fully paid and completed.';
        } else {
            $_SESSION['swal_success'] = 'Payment recorded successfully!';
        }
    }
    header("Location: active_loans.php");
    exit();
}

// Handle Mark as Defaulted
if (isset($_GET['default'])) {
    $id = $_GET['default'];
    $reason = $_GET['reason'] ?? 'Defaulted due to non-payment';
    
    $stmt = $conn->prepare("UPDATE loans SET status = 'defaulted', loan_officer_notes = CONCAT(IFNULL(loan_officer_notes, ''), ' [DEFAULTED: ', ?, ']') WHERE id = ?");
    $stmt->execute([$reason, $id]);
    
    $_SESSION['swal_success'] = 'Loan marked as defaulted';
    header("Location: active_loans.php");
    exit();
}

// Handle Extension Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_extension') {
    $loan_id = $_POST['loan_id'] ?? 0;
    $extension_months = intval($_POST['extension_months'] ?? 0);
    $extension_reason = $_POST['extension_reason'] ?? '';
    
    if ($extension_months <= 0) {
        $_SESSION['swal_error'] = 'Please enter valid extension months';
    } else {
        $stmt = $conn->prepare("UPDATE loans SET repayment_period = repayment_period + ?, loan_officer_notes = CONCAT(IFNULL(loan_officer_notes, ''), ' [EXTENSION REQUEST: ', ?, ' months - ', ?, ']'), due_date = DATE_ADD(due_date, INTERVAL ? MONTH) WHERE id = ?");
        $stmt->execute([$extension_months, $extension_months, $extension_reason, $extension_months, $loan_id]);
        
        $_SESSION['swal_success'] = "Extension request submitted for $extension_months months";
    }
    header("Location: active_loans.php");
    exit();
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'active';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Get total active loans count with filter
$count_query = "SELECT COUNT(*) as total FROM loans l JOIN members m ON l.member_id = m.id WHERE l.status IN ('active', 'approved')";
$params = [];

if (!empty($search)) {
    $count_query .= " AND (l.loan_number LIKE :search OR m.first_name LIKE :search OR m.last_name LIKE :search OR m.member_number LIKE :search)";
    $params[':search'] = "%$search%";
}

$count_stmt = $conn->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_loans = $count_stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_loans / $limit);

// Get active loans with member details
$query = "
    SELECT l.*, 
           CONCAT(m.first_name, ' ', m.last_name) as member_name, 
           m.member_number, m.phone, m.email,
           lt.name as loan_type_name,
           (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_paid,
           (SELECT COUNT(*) FROM loan_payments WHERE loan_id = l.id) as payment_count,
           (SELECT MAX(payment_date) FROM loan_payments WHERE loan_id = l.id) as last_payment_date
    FROM loans l 
    JOIN members m ON l.member_id = m.id 
    JOIN loan_types lt ON l.loan_type_id = lt.id
    WHERE l.status IN ('active', 'approved')
";

if (!empty($search)) {
    $query .= " AND (l.loan_number LIKE :search OR m.first_name LIKE :search OR m.last_name LIKE :search OR m.member_number LIKE :search)";
}

$query .= " ORDER BY l.disbursement_date DESC, l.created_at DESC LIMIT :limit OFFSET :offset";

$stmt = $conn->prepare($query);

if (!empty($search)) {
    $stmt->bindValue(':search', "%$search%");
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$active_loans = $stmt->fetchAll();

// Get statistics
$stats_stmt = $conn->query("
    SELECT 
        COUNT(*) as total_active,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
        COALESCE(SUM(approved_amount), 0) as total_disbursed,
        COALESCE(SUM(total_payable), 0) as total_expected,
        (SELECT COALESCE(SUM(amount), 0) FROM loan_payments lp JOIN loans l ON lp.loan_id = l.id WHERE l.status IN ('active', 'approved')) as total_received
    FROM loans 
    WHERE status IN ('active', 'approved')
");
$stats = $stats_stmt->fetch();

$outstanding = $stats['total_expected'] - $stats['total_received'];
$collection_rate = $stats['total_expected'] > 0 ? ($stats['total_received'] / $stats['total_expected']) * 100 : 0;

// Get single loan for view
$view_loan = null;
$view_payments = [];
if (isset($_GET['view'])) {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, m.phone, m.email, m.national_id, m.occupation,
               lt.name as loan_type_name, lt.description as loan_type_description
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.id = ?
    ");
    $stmt->execute([$_GET['view']]);
    $view_loan = $stmt->fetch();
    
    if ($view_loan) {
        $payment_stmt = $conn->prepare("SELECT * FROM loan_payments WHERE loan_id = ? ORDER BY payment_date DESC");
        $payment_stmt->execute([$_GET['view']]);
        $view_payments = $payment_stmt->fetchAll();
    }
}

// Get loan for payment modal
$payment_loan = null;
if (isset($_GET['pay'])) {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, m.phone,
               (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_paid
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        WHERE l.id = ?
    ");
    $stmt->execute([$_GET['pay']]);
    $payment_loan = $stmt->fetch();
}

// Get loan for extension
$extension_loan = null;
if (isset($_GET['extend'])) {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        WHERE l.id = ?
    ");
    $stmt->execute([$_GET['extend']]);
    $extension_loan = $stmt->fetch();
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Active Loans | SACCOS MS';
?>

<!-- SweetAlert Messages -->
<?php if (isset($_SESSION['swal_success'])): ?>
<script>
Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', timer: 3000, showConfirmButton: false });
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<?php if (isset($_SESSION['swal_error'])): ?>
<script>
Swal.fire({ icon: 'error', title: 'Error!', text: '<?php echo addslashes($_SESSION['swal_error']); ?>' });
</script>
<?php unset($_SESSION['swal_error']); endif; ?>

<main class="lg:ml-[280px] w-full lg:w-[calc(100%-280px)] min-h-screen overflow-y-auto">
<header class="sticky top-0 lg:fixed lg:right-0 lg:w-[calc(100%-280px)] h-16 bg-white border-b flex justify-between items-center px-6 z-40">
<div class="flex items-center flex-1">
<h1 class="text-xl font-bold">Active Loans</h1>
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
<!-- Statistics Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
<div class="bg-white p-6 rounded-xl border-l-4 border-blue-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active Loans</p>
<h2 class="text-2xl font-bold"><?php echo number_format($stats['active_count'] ?? 0); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-yellow-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Approved (Pending Disbursement)</p>
<h2 class="text-2xl font-bold"><?php echo number_format($stats['approved_count'] ?? 0); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Disbursed</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format(($stats['total_disbursed'] ?? 0) / 1000000, 1); ?>M</h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Received</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format(($stats['total_received'] ?? 0) / 1000000, 1); ?>M</h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-red-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Outstanding Balance</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format(($outstanding ?? 0) / 1000000, 1); ?>M</h2>
<p class="text-xs text-gray-500 mt-1">Collection Rate: <?php echo number_format($collection_rate, 1); ?>%</p>
</div>
</div>

<!-- Search Bar -->
<div class="bg-white rounded-xl shadow-sm p-4">
<form method="GET" action="" class="flex flex-col md:flex-row gap-4">
<div class="flex-1">
<input type="text" name="search" placeholder="Search by loan number, member name or member number..." 
       value="<?php echo htmlspecialchars($search); ?>"
       class="w-full px-4 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Search</button>
<?php if (!empty($search)): ?>
<a href="active_loans.php" class="px-4 py-2 border border-gray-300 rounded-lg text-center hover:bg-gray-50">Clear</a>
<?php endif; ?>
</form>
</div>

<!-- Active Loans Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Active Loan Portfolio</h3>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">Loan No.</th>
<th class="px-4 py-3 text-sm font-semibold">Member</th>
<th class="px-4 py-3 text-sm font-semibold">Loan Type</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Amount</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Paid</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Balance</th>
<th class="px-4 py-3 text-sm font-semibold">Monthly</th>
<th class="px-4 py-3 text-sm font-semibold">Disbursement Date</th>
<th class="px-4 py-3 text-sm font-semibold">Status</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($active_loans as $loan): 
    $balance = ($loan['approved_amount'] ?? $loan['requested_amount']) - ($loan['total_paid'] ?? 0);
    $progress = ($loan['approved_amount'] ?? $loan['requested_amount']) > 0 ? (($loan['total_paid'] ?? 0) / ($loan['approved_amount'] ?? $loan['requested_amount'])) * 100 : 0;
?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($loan['loan_number']); ?></td>
<td class="px-4 py-3 text-sm">
<div>
<p class="font-medium"><?php echo htmlspecialchars($loan['member_name']); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($loan['member_number']); ?></p>
</div>
</td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($loan['loan_type_name']); ?></td>
<td class="px-4 py-3 text-sm text-right font-semibold">Tsh <?php echo number_format($loan['approved_amount'] ?? $loan['requested_amount'], 0); ?></td>
<td class="px-4 py-3 text-sm text-right text-green-600">Tsh <?php echo number_format($loan['total_paid'] ?? 0, 0); ?></td>
<td class="px-4 py-3 text-sm text-right font-bold <?php echo $balance > 0 ? 'text-red-600' : 'text-green-600'; ?>">Tsh <?php echo number_format($balance, 0); ?></td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($loan['monthly_installment'], 0); ?></td>
<td class="px-4 py-3 text-sm"><?php echo $loan['disbursement_date'] ? date('d/m/Y', strtotime($loan['disbursement_date'])) : '-'; ?></td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold <?php echo $loan['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>">
<?php echo strtoupper($loan['status']); ?>
</span>
<?php if ($progress > 0): ?>
<div class="mt-1 w-full bg-gray-200 rounded-full h-1">
<div class="bg-green-500 h-1 rounded-full" style="width: <?php echo min($progress, 100); ?>%"></div>
</div>
<?php endif; ?>
</td>
<td class="px-4 py-3 text-center">
<div class="flex items-center justify-center gap-1 flex-wrap">
<a href="?view=<?php echo $loan['id']; ?>" class="text-blue-600 hover:bg-gray-100 p-1 rounded" title="View Details"><span class="material-symbols-outlined text-sm">visibility</span></a>
<?php if ($loan['status'] == 'approved'): ?>
<a href="?disburse=<?php echo $loan['id']; ?>" class="text-purple-600 hover:bg-gray-100 p-1 rounded disburse-btn" data-id="<?php echo $loan['id']; ?>" title="Disburse Loan"><span class="material-symbols-outlined text-sm">payments</span></a>
<?php endif; ?>
<a href="?pay=<?php echo $loan['id']; ?>" class="text-green-600 hover:bg-gray-100 p-1 rounded" title="Record Payment"><span class="material-symbols-outlined text-sm">receipt</span></a>
<a href="?extend=<?php echo $loan['id']; ?>" class="text-orange-600 hover:bg-gray-100 p-1 rounded" title="Request Extension"><span class="material-symbols-outlined text-sm">schedule</span></a>
<a href="?default=<?php echo $loan['id']; ?>" class="text-red-600 hover:bg-gray-100 p-1 rounded default-btn" data-id="<?php echo $loan['id']; ?>" title="Mark as Defaulted"><span class="material-symbols-outlined text-sm">warning</span></a>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($active_loans) == 0): ?>
<tr>
<td colspan="10" class="text-center py-8 text-gray-500">No active loans found.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="p-4 border-t flex justify-between items-center">
<div class="text-sm text-gray-500">Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $limit, $total_loans); ?> of <?php echo $total_loans; ?></div>
<div class="flex gap-2">
<button class="px-3 py-1 rounded border hover:bg-gray-50" onclick="changePage(<?php echo $page - 1; ?>)" <?php echo $page <= 1 ? 'disabled' : ''; ?>>&larr;</button>
<?php for ($i = 1; $i <= min($total_pages, 5); $i++): ?>
<button class="px-3 py-1 rounded border <?php echo $i == $page ? 'bg-blue-600 text-white' : 'hover:bg-gray-50'; ?>" onclick="changePage(<?php echo $i; ?>);"><?php echo $i; ?></button>
<?php endfor; ?>
<button class="px-3 py-1 rounded border hover:bg-gray-50" onclick="changePage(<?php echo $page + 1; ?>)" <?php echo $page >= $total_pages ? 'disabled' : ''; ?>>&rarr;</button>
</div>
</div>
<?php endif; ?>
</div>
</div>
</main>

<!-- Record Payment Modal -->
<?php if ($payment_loan): ?>
<div id="paymentModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full">
<div class="border-b p-4">
<h3 class="font-bold text-lg">Record Loan Payment</h3>
<p class="text-sm text-gray-500 mt-1">Loan: <?php echo htmlspecialchars($payment_loan['loan_number']); ?> | Member: <?php echo htmlspecialchars($payment_loan['member_name']); ?></p>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="record_payment">
<input type="hidden" name="loan_id" value="<?php echo $payment_loan['id']; ?>">
<div>
<label class="block text-sm font-medium mb-1">Payment Amount (TZS) *</label>
<input type="number" name="amount" id="payment_amount" step="1000" required class="w-full px-3 py-2 border rounded-lg" onchange="updateRemaining()">
<p class="text-xs text-gray-500 mt-1">Outstanding Balance: Tsh <?php echo number_format(($payment_loan['approved_amount'] ?? $payment_loan['requested_amount']) - ($payment_loan['total_paid'] ?? 0), 0); ?></p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Payment Date *</label>
<input type="date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Payment Method *</label>
<select name="payment_method" required class="w-full px-3 py-2 border rounded-lg">
<option value="cash">Cash</option>
<option value="bank_transfer">Bank Transfer</option>
<option value="mobile_money">Mobile Money</option>
<option value="cheque">Cheque</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Transaction Reference</label>
<input type="text" name="transaction_reference" class="w-full px-3 py-2 border rounded-lg" placeholder="Reference number if any">
</div>
<div>
<label class="block text-sm font-medium mb-1">Notes</label>
<textarea name="notes" rows="2" class="w-full px-3 py-2 border rounded-lg" placeholder="Additional notes..."></textarea>
</div>
<div class="flex justify-end gap-3 pt-4">
<a href="active_loans.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</a>
<button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">Record Payment</button>
</div>
</form>
</div>
</div>
<?php endif; ?>

<!-- Extension Request Modal -->
<?php if ($extension_loan): ?>
<div id="extensionModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full">
<div class="border-b p-4">
<h3 class="font-bold text-lg">Request Loan Extension</h3>
<p class="text-sm text-gray-500 mt-1">Loan: <?php echo htmlspecialchars($extension_loan['loan_number']); ?> | Member: <?php echo htmlspecialchars($extension_loan['member_name']); ?></p>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="request_extension">
<input type="hidden" name="loan_id" value="<?php echo $extension_loan['id']; ?>">
<div>
<label class="block text-sm font-medium mb-1">Extension Period (Months) *</label>
<input type="number" name="extension_months" min="1" max="12" required class="w-full px-3 py-2 border rounded-lg">
<p class="text-xs text-gray-500 mt-1">Current period: <?php echo $extension_loan['repayment_period']; ?> months</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Reason for Extension *</label>
<textarea name="extension_reason" rows="3" required class="w-full px-3 py-2 border rounded-lg" placeholder="Explain why extension is needed..."></textarea>
</div>
<div class="flex justify-end gap-3 pt-4">
<a href="active_loans.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</a>
<button type="submit" class="px-4 py-2 bg-orange-600 text-white rounded-lg hover:bg-orange-700">Request Extension</button>
</div>
</form>
</div>
</div>
<?php endif; ?>

<!-- View Loan Details Modal -->
<?php if ($view_loan): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4 overflow-y-auto">
<div class="bg-white rounded-xl max-w-3xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Loan Details</h3>
<a href="active_loans.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<div class="p-6 space-y-4">
<div class="border-b pb-4">
<h2 class="text-xl font-bold text-primary">Loan Information</h2>
<p class="text-sm text-gray-500">Loan #: <?php echo htmlspecialchars($view_loan['loan_number']); ?></p>
</div>
<div class="grid grid-cols-2 gap-4">
<div><label class="text-sm text-gray-500">Member Name</label><p class="font-medium"><?php echo htmlspecialchars($view_loan['member_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Member Number</label><p><?php echo htmlspecialchars($view_loan['member_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Phone</label><p><?php echo htmlspecialchars($view_loan['phone'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Email</label><p><?php echo htmlspecialchars($view_loan['email'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Loan Type</label><p><?php echo htmlspecialchars($view_loan['loan_type_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Disbursement Date</label><p><?php echo $view_loan['disbursement_date'] ? date('d/m/Y', strtotime($view_loan['disbursement_date'])) : '-'; ?></p></div>
<div><label class="text-sm text-gray-500">Due Date</label><p><?php echo $view_loan['due_date'] ? date('d/m/Y', strtotime($view_loan['due_date'])) : '-'; ?></p></div>
<div><label class="text-sm text-gray-500">Approved Amount</label><p class="font-bold">Tsh <?php echo number_format($view_loan['approved_amount'] ?? $view_loan['requested_amount'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Interest Rate</label><p><?php echo $view_loan['interest_rate']; ?>% per annum</p></div>
<div><label class="text-sm text-gray-500">Repayment Period</label><p><?php echo $view_loan['repayment_period']; ?> months</p></div>
<div><label class="text-sm text-gray-500">Monthly Installment</label><p class="font-bold text-green-600">Tsh <?php echo number_format($view_loan['monthly_installment'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Total Payable</label><p class="font-bold">Tsh <?php echo number_format($view_loan['total_payable'], 2); ?></p></div>
</div>

<!-- Payment History -->
<?php if (!empty($view_payments)): ?>
<div class="border-t pt-4">
<h3 class="font-bold text-lg mb-3">Payment History</h3>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-3 py-2 text-xs font-semibold">Date</th>
<th class="px-3 py-2 text-xs font-semibold text-right">Amount</th>
<th class="px-3 py-2 text-xs font-semibold">Method</th>
<th class="px-3 py-2 text-xs font-semibold">Reference</th>
</tr>
</thead>
<tbody>
<?php 
$total_paid = 0;
foreach ($view_payments as $payment): 
    $total_paid += $payment['amount'];
?>
<tr class="border-b">
<td class="px-3 py-2 text-sm"><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
<td class="px-3 py-2 text-sm text-right font-medium">Tsh <?php echo number_format($payment['amount'], 0); ?></td>
<td class="px-3 py-2 text-sm"><?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?></td>
<td class="px-3 py-2 text-sm font-mono"><?php echo htmlspecialchars($payment['transaction_reference'] ?? '-'); ?></td>
</tr>
<?php endforeach; ?>
<tr class="bg-gray-100 font-bold">
<td class="px-3 py-2">Total Paid</td>
<td class="px-3 py-2 text-right">Tsh <?php echo number_format($total_paid, 0); ?></td>
<td colspan="2"></td>
</tr>
</tbody>
</table>
</div>
</div>
<?php endif; ?>

<div class="flex justify-end gap-3 pt-4 border-t">
<button onclick="window.print()" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">Print</button>
<a href="active_loans.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
</div>
</div>
</div>
</div>
<?php endif; ?>

<script>
function changePage(page) { 
    let url = `?page=${page}`;
    const search = '<?php echo $search; ?>';
    if (search) {
        url += `&search=${encodeURIComponent(search)}`;
    }
    window.location.href = url;
}

// Disburse confirmation
document.querySelectorAll('.disburse-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const id = this.getAttribute('data-id');
        
        Swal.fire({
            title: 'Disburse Loan?',
            text: 'Confirm loan disbursement to member account?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, disburse',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = `?disburse=${id}`;
            }
        });
    });
});

// Default confirmation
document.querySelectorAll('.default-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const id = this.getAttribute('data-id');
        
        Swal.fire({
            title: 'Mark as Defaulted?',
            input: 'textarea',
            inputLabel: 'Reason for default',
            inputPlaceholder: 'Enter reason...',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, mark as defaulted',
            cancelButtonText: 'Cancel',
            inputValidator: (value) => {
                if (!value) {
                    return 'Please enter a reason';
                }
            }
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = `?default=${id}&reason=${encodeURIComponent(result.value)}`;
            }
        });
    });
});

// Update remaining balance in payment modal
function updateRemaining() {
    const amount = parseFloat(document.getElementById('payment_amount').value) || 0;
    const remainingSpan = document.querySelector('#paymentModal .text-xs');
    if (remainingSpan) {
        // This is just visual feedback
    }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>