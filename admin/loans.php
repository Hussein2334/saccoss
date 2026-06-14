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

// Handle Add Loan Application
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $member_id = $_POST['member_id'] ?? 0;
    $loan_type_id = $_POST['loan_type_id'] ?? 0;
    $requested_amount = floatval($_POST['requested_amount'] ?? 0);
    $interest_rate = floatval($_POST['interest_rate'] ?? 0);
    $repayment_period = intval($_POST['repayment_period'] ?? 0);
    $application_date = $_POST['application_date'] ?? date('Y-m-d');
    
    // Calculate monthly installment
    $monthly_interest_rate = ($interest_rate / 100) / 12;
    $monthly_installment = ($requested_amount * $monthly_interest_rate * pow(1 + $monthly_interest_rate, $repayment_period)) / (pow(1 + $monthly_interest_rate, $repayment_period) - 1);
    $total_payable = $monthly_installment * $repayment_period;
    
    if ($member_id <= 0 || $requested_amount <= 0) {
        $_SESSION['swal_error'] = 'Please select a member and enter valid amount';
    } else {
        $loan_number = 'LN' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO loans (loan_number, member_id, loan_type_id, requested_amount, interest_rate, repayment_period, monthly_installment, total_payable, application_date, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)");
        $stmt->execute([$loan_number, $member_id, $loan_type_id, $requested_amount, $interest_rate, $repayment_period, $monthly_installment, $total_payable, $application_date, $_SESSION['user_id'] ?? 1]);
        
        $_SESSION['swal_success'] = 'Loan application submitted successfully. Loan Number: ' . $loan_number;
    }
    header("Location: loans.php");
    exit();
}

// Handle Approve Loan
if (isset($_GET['approve'])) {
    $id = $_GET['approve'];
    $approved_amount = $_GET['amount'] ?? null;
    
    $stmt = $conn->prepare("UPDATE loans SET status = 'approved', approval_date = CURDATE(), approved_by = ?, approved_amount = ? WHERE id = ?");
    $stmt->execute([$_SESSION['user_id'] ?? 1, $approved_amount, $id]);
    
    $_SESSION['swal_success'] = 'Loan approved successfully';
    header("Location: loans.php");
    exit();
}

// Handle Reject Loan
if (isset($_GET['reject'])) {
    $id = $_GET['reject'];
    $reason = $_GET['reason'] ?? 'Not specified';
    
    $stmt = $conn->prepare("UPDATE loans SET status = 'rejected', rejection_reason = ?, manager_notes = ? WHERE id = ?");
    $stmt->execute([$reason, $reason, $id]);
    
    $_SESSION['swal_success'] = 'Loan rejected';
    header("Location: loans.php");
    exit();
}

// Handle Disburse Loan
if (isset($_GET['disburse'])) {
    $id = $_GET['disburse'];
    
    $stmt = $conn->prepare("UPDATE loans SET status = 'active', disbursement_date = CURDATE(), due_date = DATE_ADD(CURDATE(), INTERVAL repayment_period MONTH) WHERE id = ?");
    $stmt->execute([$id]);
    
    $_SESSION['swal_success'] = 'Loan disbursed successfully';
    header("Location: loans.php");
    exit();
}

// Handle Delete Loan
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    $stmt = $conn->prepare("DELETE FROM loans WHERE id = ?");
    $stmt->execute([$id]);
    
    $_SESSION['swal_success'] = 'Loan record deleted successfully';
    header("Location: loans.php");
    exit();
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// Get total loans count with filter
if ($status_filter != 'all') {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM loans WHERE status = ?");
    $stmt->execute([$status_filter]);
} else {
    $stmt = $conn->query("SELECT COUNT(*) as total FROM loans");
}
$total_loans = $stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_loans / $limit);

// Get loans with member and loan type names
if ($status_filter != 'all') {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, lt.name as loan_type_name
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.status = ?
        ORDER BY l.created_at DESC 
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(1, $status_filter);
} else {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, lt.name as loan_type_name
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id
        ORDER BY l.created_at DESC 
        LIMIT :limit OFFSET :offset
    ");
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$loans = $stmt->fetchAll();

// Get statistics
$stmt = $conn->query("SELECT COUNT(*) as total FROM loans");
$total_applications = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'pending'");
$pending_loans = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'active'");
$active_loans = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'completed'");
$completed_loans = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(requested_amount), 0) as total FROM loans WHERE status IN ('active', 'approved')");
$total_loan_amount = $stmt->fetch()['total'] ?? 0;

// Get loan types for dropdown
$stmt = $conn->query("SELECT * FROM loan_types WHERE is_active = 1");
$loan_types = $stmt->fetchAll();

// Get members for dropdown
$stmt = $conn->query("SELECT id, member_number, first_name, last_name FROM members WHERE status = 'active' ORDER BY first_name ASC");
$members = $stmt->fetchAll();

// Get single loan for view
$view_loan = null;
if (isset($_GET['view'])) {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, m.phone, m.email, lt.name as loan_type_name, lt.description
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.id = ?
    ");
    $stmt->execute([$_GET['view']]);
    $view_loan = $stmt->fetch();
}

// Get loan type details via AJAX
if (isset($_GET['get_loan_type'])) {
    header('Content-Type: application/json');
    $id = $_GET['get_loan_type'];
    $stmt = $conn->prepare("SELECT * FROM loan_types WHERE id = ?");
    $stmt->execute([$id]);
    $type = $stmt->fetch();
    echo json_encode($type);
    exit();
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Loans Management | SACCOS MS';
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

<main class="lg:ml-[280px] w-full lg:w-[calc(100%-280px)] min-h-screen overflow-y-auto">
<header class="sticky top-0 lg:fixed lg:right-0 lg:w-[calc(100%-280px)] h-16 bg-white border-b flex justify-between items-center px-6 z-40">
<div class="flex items-center flex-1">
<h1 class="text-xl font-bold">Loans Management</h1>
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
<p class="text-sm text-gray-500 mb-2 uppercase">Total Applications</p>
<h2 class="text-2xl font-bold"><?php echo number_format($total_applications); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-yellow-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Pending</p>
<h2 class="text-2xl font-bold"><?php echo number_format($pending_loans); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active Loans</p>
<h2 class="text-2xl font-bold"><?php echo number_format($active_loans); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-gray-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Completed</p>
<h2 class="text-2xl font-bold"><?php echo number_format($completed_loans); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Loan Amount</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_loan_amount / 1000000, 1); ?>M</h2>
</div>
</div>

<!-- Action Button and Filter -->
<div class="flex justify-between items-center">
<button onclick="openAddModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 flex items-center gap-2">
<span class="material-symbols-outlined text-sm">add_circle</span> New Loan Application
</button>
<div class="flex gap-2">
<a href="?status=all" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'all' ? 'bg-blue-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">All</a>
<a href="?status=pending" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'pending' ? 'bg-yellow-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Pending</a>
<a href="?status=approved" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'approved' ? 'bg-green-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Approved</a>
<a href="?status=active" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'active' ? 'bg-blue-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Active</a>
<a href="?status=completed" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'completed' ? 'bg-gray-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Completed</a>
<a href="?status=rejected" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'rejected' ? 'bg-red-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Rejected</a>
</div>
</div>

<!-- Loans Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Loan Applications</h3>
</div>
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
<th class="px-4 py-3 text-sm font-semibold">Monthly</th>
<th class="px-4 py-3 text-sm font-semibold">Status</th>
<th class="px-4 py-3 text-sm font-semibold">Date</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($loans as $loan): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($loan['loan_number']); ?></td>
<td class="px-4 py-3 text-sm">
<div>
<p class="font-medium"><?php echo htmlspecialchars($loan['member_name']); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($loan['member_number']); ?></p>
</div>
</td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($loan['loan_type_name']); ?></td>
<td class="px-4 py-3 text-sm text-right font-semibold">Tsh <?php echo number_format($loan['requested_amount'], 2); ?></td>
<td class="px-4 py-3 text-sm"><?php echo $loan['interest_rate']; ?>%</td>
<td class="px-4 py-3 text-sm"><?php echo $loan['repayment_period']; ?> months</td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($loan['monthly_installment'], 2); ?></td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php 
    echo $loan['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 
        ($loan['status'] == 'approved' ? 'bg-green-100 text-green-700' : 
        ($loan['status'] == 'active' ? 'bg-blue-100 text-blue-700' : 
        ($loan['status'] == 'completed' ? 'bg-gray-100 text-gray-700' : 'bg-red-100 text-red-700'))); 
    ?>">
<?php echo strtoupper(str_replace('_', ' ', $loan['status'])); ?>
</span>
</td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($loan['application_date'])); ?></td>
<td class="px-4 py-3 text-center">
<div class="flex items-center justify-center gap-1 flex-wrap">
<a href="?view=<?php echo $loan['id']; ?>" class="text-blue-600 hover:bg-gray-100 p-1 rounded" title="View"><span class="material-symbols-outlined text-sm">visibility</span></a>
<?php if ($loan['status'] == 'pending'): ?>
<a href="?approve=<?php echo $loan['id']; ?>" class="text-green-600 hover:bg-gray-100 p-1 rounded approve-btn" data-id="<?php echo $loan['id']; ?>" data-amount="<?php echo $loan['requested_amount']; ?>" title="Approve"><span class="material-symbols-outlined text-sm">check_circle</span></a>
<a href="?reject=<?php echo $loan['id']; ?>" class="text-red-600 hover:bg-gray-100 p-1 rounded reject-btn" data-id="<?php echo $loan['id']; ?>" title="Reject"><span class="material-symbols-outlined text-sm">cancel</span></a>
<?php endif; ?>
<?php if ($loan['status'] == 'approved'): ?>
<a href="?disburse=<?php echo $loan['id']; ?>" class="text-purple-600 hover:bg-gray-100 p-1 rounded disburse-btn" data-id="<?php echo $loan['id']; ?>" title="Disburse"><span class="material-symbols-outlined text-sm">payments</span></a>
<?php endif; ?>
<a href="?delete=<?php echo $loan['id']; ?>" class="text-red-600 hover:bg-gray-100 p-1 rounded delete-btn" data-name="<?php echo $loan['loan_number']; ?>" data-href="?delete=<?php echo $loan['id']; ?>" title="Delete"><span class="material-symbols-outlined text-sm">delete</span></a>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($loans) == 0): ?>
<tr>
<td colspan="10" class="text-center py-8 text-gray-500">No loan applications found.</td>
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

<!-- Add Loan Modal -->
<div id="addModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">New Loan Application</h3>
<button onclick="closeAddModal()" class="text-gray-500 hover:text-gray-700">✕</button>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="add">
<div>
<label class="block text-sm font-medium mb-1">Select Member *</label>
<select name="member_id" required class="w-full px-3 py-2 border rounded-lg">
<option value="">-- Select Member --</option>
<?php foreach ($members as $member): ?>
<option value="<?php echo $member['id']; ?>"><?php echo htmlspecialchars($member['member_number'] . ' - ' . $member['first_name'] . ' ' . $member['last_name']); ?></option>
<?php endforeach; ?>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Loan Type *</label>
<select name="loan_type_id" id="loan_type_id" required class="w-full px-3 py-2 border rounded-lg" onchange="loadLoanTypeDetails()">
<option value="">-- Select Loan Type --</option>
<?php foreach ($loan_types as $type): ?>
<option value="<?php echo $type['id']; ?>" data-min="<?php echo $type['min_amount']; ?>" data-max="<?php echo $type['max_amount']; ?>" data-interest="<?php echo $type['interest_rate']; ?>" data-min-period="<?php echo $type['min_period']; ?>" data-max-period="<?php echo $type['max_period']; ?>"><?php echo htmlspecialchars($type['name']); ?></option>
<?php endforeach; ?>
</select>
</div>
<div id="loan_type_info" class="bg-gray-50 p-3 rounded-lg text-sm hidden">
<p><strong>Description:</strong> <span id="type_desc"></span></p>
<p><strong>Range:</strong> Tsh <span id="min_amount"></span> - Tsh <span id="max_amount"></span></p>
<p><strong>Interest Rate:</strong> <span id="interest_rate"></span>%</p>
<p><strong>Period:</strong> <span id="min_period"></span> - <span id="max_period"></span> months</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Requested Amount *</label>
<input type="number" name="requested_amount" id="requested_amount" step="1000" required class="w-full px-3 py-2 border rounded-lg" onchange="calculateInstallment()">
</div>
<div>
<label class="block text-sm font-medium mb-1">Interest Rate (%)</label>
<input type="number" name="interest_rate" id="interest_rate_input" step="0.5" required class="w-full px-3 py-2 border rounded-lg bg-gray-50" readonly>
</div>
<div>
<label class="block text-sm font-medium mb-1">Repayment Period (Months)</label>
<input type="number" name="repayment_period" id="repayment_period" required class="w-full px-3 py-2 border rounded-lg" onchange="calculateInstallment()">
</div>
<div>
<label class="block text-sm font-medium mb-1">Monthly Installment</label>
<input type="text" id="monthly_installment_display" readonly class="w-full px-3 py-2 border rounded-lg bg-gray-50 font-bold text-green-600">
<input type="hidden" name="monthly_installment" id="monthly_installment">
</div>
<div>
<label class="block text-sm font-medium mb-1">Application Date</label>
<input type="date" name="application_date" value="<?php echo date('Y-m-d'); ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div class="flex justify-end gap-3 pt-4">
<button type="button" onclick="closeAddModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Submit Application</button>
</div>
</form>
</div>
</div>

<!-- View Loan Modal -->
<?php if ($view_loan): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Loan Application Details</h3>
<a href="loans.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<div class="p-6 space-y-4">
<div class="border-b pb-4">
<h2 class="text-xl font-bold text-primary">Loan Application Form</h2>
<p class="text-sm text-gray-500">Application #: <?php echo htmlspecialchars($view_loan['loan_number']); ?></p>
</div>
<div class="grid grid-cols-2 gap-4">
<div><label class="text-sm text-gray-500">Member Name</label><p class="font-medium"><?php echo htmlspecialchars($view_loan['member_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Member Number</label><p><?php echo htmlspecialchars($view_loan['member_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Phone</label><p><?php echo htmlspecialchars($view_loan['phone'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Email</label><p><?php echo htmlspecialchars($view_loan['email'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Loan Type</label><p><?php echo htmlspecialchars($view_loan['loan_type_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Application Date</label><p><?php echo date('d/m/Y', strtotime($view_loan['application_date'])); ?></p></div>
<div><label class="text-sm text-gray-500">Requested Amount</label><p class="font-bold">Tsh <?php echo number_format($view_loan['requested_amount'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Approved Amount</label><p class="font-bold">Tsh <?php echo number_format($view_loan['approved_amount'] ?? $view_loan['requested_amount'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Interest Rate</label><p><?php echo $view_loan['interest_rate']; ?>% per annum</p></div>
<div><label class="text-sm text-gray-500">Repayment Period</label><p><?php echo $view_loan['repayment_period']; ?> months</p></div>
<div><label class="text-sm text-gray-500">Monthly Installment</label><p class="font-bold text-green-600">Tsh <?php echo number_format($view_loan['monthly_installment'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Total Payable</label><p class="font-bold">Tsh <?php echo number_format($view_loan['total_payable'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Status</label><p><span class="px-2 py-1 rounded text-xs font-bold <?php echo $view_loan['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : ($view_loan['status'] == 'approved' ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700'); ?>"><?php echo strtoupper($view_loan['status']); ?></span></p></div>
<?php if ($view_loan['approval_date']): ?>
<div><label class="text-sm text-gray-500">Approval Date</label><p><?php echo date('d/m/Y', strtotime($view_loan['approval_date'])); ?></p></div>
<?php endif; ?>
<?php if ($view_loan['disbursement_date']): ?>
<div><label class="text-sm text-gray-500">Disbursement Date</label><p><?php echo date('d/m/Y', strtotime($view_loan['disbursement_date'])); ?></p></div>
<div><label class="text-sm text-gray-500">Due Date</label><p><?php echo date('d/m/Y', strtotime($view_loan['due_date'])); ?></p></div>
<?php endif; ?>
<?php if ($view_loan['rejection_reason']): ?>
<div class="col-span-2"><label class="text-sm text-gray-500">Rejection Reason</label><p class="text-red-600"><?php echo htmlspecialchars($view_loan['rejection_reason']); ?></p></div>
<?php endif; ?>
</div>
<div class="flex justify-end gap-3 pt-4 border-t">
<button onclick="window.print()" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">Print Application</button>
<a href="loans.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
</div>
</div>
</div>
</div>
<?php endif; ?>

<script>
function changePage(page) { 
    let url = `?page=${page}`;
    const status = '<?php echo $status_filter; ?>';
    if (status !== 'all') {
        url += `&status=${status}`;
    }
    window.location.href = url;
}

// Add Modal
function openAddModal() { document.getElementById('addModal').classList.remove('hidden'); }
function closeAddModal() { document.getElementById('addModal').classList.add('hidden'); }

// Load Loan Type Details
function loadLoanTypeDetails() {
    const select = document.getElementById('loan_type_id');
    const selectedOption = select.options[select.selectedIndex];
    
    if (select.value) {
        const minAmount = selectedOption.getAttribute('data-min');
        const maxAmount = selectedOption.getAttribute('data-max');
        const interestRate = selectedOption.getAttribute('data-interest');
        const minPeriod = selectedOption.getAttribute('data-min-period');
        const maxPeriod = selectedOption.getAttribute('data-max-period');
        
        document.getElementById('type_desc').innerText = selectedOption.text;
        document.getElementById('min_amount').innerText = parseFloat(minAmount).toLocaleString();
        document.getElementById('max_amount').innerText = parseFloat(maxAmount).toLocaleString();
        document.getElementById('interest_rate').innerText = interestRate;
        document.getElementById('min_period').innerText = minPeriod;
        document.getElementById('max_period').innerText = maxPeriod;
        
        document.getElementById('interest_rate_input').value = interestRate;
        document.getElementById('repayment_period').min = minPeriod;
        document.getElementById('repayment_period').max = maxPeriod;
        document.getElementById('requested_amount').min = minAmount;
        document.getElementById('requested_amount').max = maxAmount;
        
        document.getElementById('loan_type_info').classList.remove('hidden');
        calculateInstallment();
    } else {
        document.getElementById('loan_type_info').classList.add('hidden');
    }
}

// Calculate Monthly Installment
function calculateInstallment() {
    const amount = parseFloat(document.getElementById('requested_amount').value);
    const rate = parseFloat(document.getElementById('interest_rate_input').value);
    const period = parseInt(document.getElementById('repayment_period').value);
    
    if (amount && rate && period && amount > 0 && period > 0) {
        const monthlyRate = (rate / 100) / 12;
        const installment = (amount * monthlyRate * Math.pow(1 + monthlyRate, period)) / (Math.pow(1 + monthlyRate, period) - 1);
        const monthlyInstallment = isNaN(installment) ? 0 : installment;
        
        document.getElementById('monthly_installment_display').value = 'Tsh ' + monthlyInstallment.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('monthly_installment').value = monthlyInstallment.toFixed(2);
    }
}

// Approve with amount confirmation
document.querySelectorAll('.approve-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const id = this.getAttribute('data-id');
        const requestedAmount = this.getAttribute('data-amount');
        
        Swal.fire({
            title: 'Approve Loan?',
            html: `
                <p>Loan Amount: Tsh ${parseFloat(requestedAmount).toLocaleString()}</p>
                <label class="block text-left mt-3">Approved Amount:</label>
                <input type="number" id="approved_amount" class="swal2-input" value="${requestedAmount}" step="1000">
            `,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, approve',
            cancelButtonText: 'Cancel',
            preConfirm: () => {
                const amount = document.getElementById('approved_amount').value;
                if (!amount || amount <= 0) {
                    Swal.showValidationMessage('Please enter a valid amount');
                }
                return { amount: amount };
            }
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = `?approve=${id}&amount=${result.value.amount}`;
            }
        });
    });
});

// Reject with reason
document.querySelectorAll('.reject-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const id = this.getAttribute('data-id');
        
        Swal.fire({
            title: 'Reject Loan?',
            input: 'textarea',
            inputLabel: 'Reason for rejection',
            inputPlaceholder: 'Enter reason...',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, reject',
            cancelButtonText: 'Cancel',
            inputValidator: (value) => {
                if (!value) {
                    return 'Please enter a reason';
                }
            }
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = `?reject=${id}&reason=${encodeURIComponent(result.value)}`;
            }
        });
    });
});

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

// Delete confirmation
document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const name = this.getAttribute('data-name');
        const href = this.getAttribute('data-href');
        
        Swal.fire({
            title: 'Delete Loan Record?',
            text: `Are you sure you want to delete ${name}?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = href;
            }
        });
    });
});

// Close modals on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeAddModal();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>