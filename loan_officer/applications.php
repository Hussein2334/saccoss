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

// Handle Add Loan Application
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $member_id = $_POST['member_id'] ?? 0;
    $loan_type_id = $_POST['loan_type_id'] ?? 0;
    $requested_amount = floatval($_POST['requested_amount'] ?? 0);
    $interest_rate = floatval($_POST['interest_rate'] ?? 0);
    $repayment_period = intval($_POST['repayment_period'] ?? 0);
    $application_date = $_POST['application_date'] ?? date('Y-m-d');
    $loan_officer_notes = $_POST['loan_officer_notes'] ?? '';
    
    // Calculate monthly installment
    $monthly_interest_rate = ($interest_rate / 100) / 12;
    if ($monthly_interest_rate > 0) {
        $monthly_installment = ($requested_amount * $monthly_interest_rate * pow(1 + $monthly_interest_rate, $repayment_period)) / (pow(1 + $monthly_interest_rate, $repayment_period) - 1);
    } else {
        $monthly_installment = $requested_amount / $repayment_period;
    }
    $total_payable = $monthly_installment * $repayment_period;
    
    if ($member_id <= 0 || $requested_amount <= 0) {
        $_SESSION['swal_error'] = 'Please select a member and enter valid amount';
    } else {
        $loan_number = 'LN' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO loans (loan_number, member_id, loan_type_id, requested_amount, interest_rate, repayment_period, monthly_installment, total_payable, application_date, status, loan_officer_notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?)");
        $stmt->execute([$loan_number, $member_id, $loan_type_id, $requested_amount, $interest_rate, $repayment_period, $monthly_installment, $total_payable, $application_date, $loan_officer_notes, $_SESSION['user_id']]);
        
        $_SESSION['swal_success'] = 'Loan application submitted successfully. Loan Number: ' . $loan_number;
    }
    header("Location: applications.php");
    exit();
}

// Handle Review Application (Approve/Reject/Under Review)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_action'])) {
    $application_id = $_POST['application_id'] ?? 0;
    $action = $_POST['review_action'];
    $notes = $_POST['notes'] ?? '';
    $approved_amount = $_POST['approved_amount'] ?? null;
    
    if ($action === 'approve') {
        $stmt = $conn->prepare("UPDATE loans SET status = 'approved', approved_by = ?, loan_officer_notes = ?, approved_amount = ?, approval_date = CURDATE() WHERE id = ?");
        $stmt->execute([$_SESSION['user_id'], $notes, $approved_amount, $application_id]);
        $_SESSION['swal_success'] = 'Application approved successfully!';
    } elseif ($action === 'reject') {
        $stmt = $conn->prepare("UPDATE loans SET status = 'rejected', rejection_reason = ?, loan_officer_notes = ? WHERE id = ?");
        $stmt->execute([$notes, $notes, $application_id]);
        $_SESSION['swal_success'] = 'Application rejected successfully!';
    } elseif ($action === 'under_review') {
        $stmt = $conn->prepare("UPDATE loans SET status = 'under_review', loan_officer_notes = ? WHERE id = ?");
        $stmt->execute([$notes, $application_id]);
        $_SESSION['swal_success'] = 'Application marked as under review!';
    }
    
    header("Location: applications.php");
    exit();
}

// Handle Delete Application
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    $stmt = $conn->prepare("DELETE FROM loans WHERE id = ?");
    $stmt->execute([$id]);
    
    $_SESSION['swal_success'] = 'Loan application deleted successfully';
    header("Location: applications.php");
    exit();
}

// Handle Disburse Loan
if (isset($_GET['disburse'])) {
    $id = $_GET['disburse'];
    
    $stmt = $conn->prepare("UPDATE loans SET status = 'active', disbursement_date = CURDATE(), due_date = DATE_ADD(CURDATE(), INTERVAL repayment_period MONTH) WHERE id = ?");
    $stmt->execute([$id]);
    
    $_SESSION['swal_success'] = 'Loan disbursed successfully';
    header("Location: applications.php");
    exit();
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Convert limit and offset to integers (already done above)
$limit_int = (int)$limit;
$offset_int = (int)$offset;

// Get total loans count with filter
if ($status_filter != 'all' && !empty($search)) {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM loans l JOIN members m ON l.member_id = m.id WHERE l.status = ? AND (l.loan_number LIKE ? OR m.first_name LIKE ? OR m.last_name LIKE ? OR m.member_number LIKE ?)");
    $stmt->execute([$status_filter, "%$search%", "%$search%", "%$search%", "%$search%"]);
} elseif ($status_filter != 'all') {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM loans WHERE status = ?");
    $stmt->execute([$status_filter]);
} elseif (!empty($search)) {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM loans l JOIN members m ON l.member_id = m.id WHERE l.loan_number LIKE ? OR m.first_name LIKE ? OR m.last_name LIKE ? OR m.member_number LIKE ?");
    $stmt->execute(["%$search%", "%$search%", "%$search%", "%$search%"]);
} else {
    $stmt = $conn->query("SELECT COUNT(*) as total FROM loans");
}
$total_applications = $stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_applications / $limit);

// Get loans with member and loan type names
if ($status_filter != 'all' && !empty($search)) {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, lt.name as loan_type_name
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.status = ? AND (l.loan_number LIKE ? OR m.first_name LIKE ? OR m.last_name LIKE ? OR m.member_number LIKE ?)
        ORDER BY l.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->bindValue(1, $status_filter);
    $stmt->bindValue(2, "%$search%");
    $stmt->bindValue(3, "%$search%");
    $stmt->bindValue(4, "%$search%");
    $stmt->bindValue(5, "%$search%");
    $stmt->bindValue(6, $limit_int, PDO::PARAM_INT);
    $stmt->bindValue(7, $offset_int, PDO::PARAM_INT);
    $stmt->execute();
} elseif ($status_filter != 'all') {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, lt.name as loan_type_name
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.status = ?
        ORDER BY l.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->bindValue(1, $status_filter);
    $stmt->bindValue(2, $limit_int, PDO::PARAM_INT);
    $stmt->bindValue(3, $offset_int, PDO::PARAM_INT);
    $stmt->execute();
} elseif (!empty($search)) {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, lt.name as loan_type_name
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id
        WHERE l.loan_number LIKE ? OR m.first_name LIKE ? OR m.last_name LIKE ? OR m.member_number LIKE ?
        ORDER BY l.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->bindValue(1, "%$search%");
    $stmt->bindValue(2, "%$search%");
    $stmt->bindValue(3, "%$search%");
    $stmt->bindValue(4, "%$search%");
    $stmt->bindValue(5, $limit_int, PDO::PARAM_INT);
    $stmt->bindValue(6, $offset_int, PDO::PARAM_INT);
    $stmt->execute();
} else {
    $stmt = $conn->prepare("
        SELECT l.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, lt.name as loan_type_name
        FROM loans l 
        JOIN members m ON l.member_id = m.id 
        JOIN loan_types lt ON l.loan_type_id = lt.id
        ORDER BY l.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->bindValue(1, $limit_int, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset_int, PDO::PARAM_INT);
    $stmt->execute();
}
$applications = $stmt->fetchAll();

// Get statistics
$stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans");
$total_apps = $stats_stmt->fetch()['total'] ?? 0;

$stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'pending'");
$pending_apps = $stats_stmt->fetch()['total'] ?? 0;

$stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'under_review'");
$under_review_apps = $stats_stmt->fetch()['total'] ?? 0;

$stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'approved'");
$approved_apps = $stats_stmt->fetch()['total'] ?? 0;

$stats_stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'rejected'");
$rejected_apps = $stats_stmt->fetch()['total'] ?? 0;

$stats_stmt = $conn->query("SELECT COALESCE(SUM(requested_amount), 0) as total FROM loans WHERE status IN ('pending', 'under_review', 'approved')");
$total_requested_amount = $stats_stmt->fetch()['total'] ?? 0;

// Get loan types for dropdown
$stmt = $conn->query("SELECT * FROM loan_types WHERE is_active = 1");
$loan_types = $stmt->fetchAll();

// Get members for dropdown
$stmt = $conn->query("SELECT id, member_number, first_name, last_name, phone, email FROM members WHERE status = 'active' ORDER BY first_name ASC");
$members = $stmt->fetchAll();

// Get single application for view
$view_application = null;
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
    $view_application = $stmt->fetch();
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Loan Applications | SACCOS MS';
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
<h1 class="text-xl font-bold">Loan Applications</h1>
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
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
<div class="bg-white p-6 rounded-xl border-l-4 border-blue-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Applications</p>
<h2 class="text-2xl font-bold"><?php echo number_format($total_apps); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-yellow-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Pending</p>
<h2 class="text-2xl font-bold"><?php echo number_format($pending_apps); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Under Review</p>
<h2 class="text-2xl font-bold"><?php echo number_format($under_review_apps); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Approved</p>
<h2 class="text-2xl font-bold"><?php echo number_format($approved_apps); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-red-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Rejected</p>
<h2 class="text-2xl font-bold"><?php echo number_format($rejected_apps); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-indigo-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Requested</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_requested_amount / 1000000, 1); ?>M</h2>
</div>
</div>

<!-- Action Button and Filter -->
<div class="flex justify-between items-center flex-wrap gap-3">
<a href="new_application.php" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 flex items-center gap-2">
<span class="material-symbols-outlined text-sm">add_circle</span> New Application
</a>
<div class="flex gap-2 flex-wrap">
<a href="?status=all&search=<?php echo urlencode($search); ?>" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'all' ? 'bg-blue-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">All</a>
<a href="?status=pending&search=<?php echo urlencode($search); ?>" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'pending' ? 'bg-yellow-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Pending</a>
<a href="?status=under_review&search=<?php echo urlencode($search); ?>" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'under_review' ? 'bg-purple-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Under Review</a>
<a href="?status=approved&search=<?php echo urlencode($search); ?>" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'approved' ? 'bg-green-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Approved</a>
<a href="?status=rejected&search=<?php echo urlencode($search); ?>" class="px-3 py-2 rounded-lg text-sm <?php echo $status_filter == 'rejected' ? 'bg-red-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">Rejected</a>
</div>
</div>

<!-- Search Bar -->
<div class="bg-white rounded-xl shadow-sm p-4">
<form method="GET" action="" class="flex flex-col md:flex-row gap-4">
<input type="hidden" name="status" value="<?php echo $status_filter; ?>">
<div class="flex-1">
<input type="text" name="search" placeholder="Search by loan number, member name or member number..." 
       value="<?php echo htmlspecialchars($search); ?>"
       class="w-full px-4 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Search</button>
<?php if (!empty($search)): ?>
<a href="?status=<?php echo $status_filter; ?>" class="px-4 py-2 border border-gray-300 rounded-lg text-center hover:bg-gray-50">Clear</a>
<?php endif; ?>
</form>
</div>

<!-- Applications Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Loan Applications List</h3>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr class="text-left text-sm text-gray-600">
<th class="px-4 py-3 font-semibold">Loan No.</th>
<th class="px-4 py-3 font-semibold">Member</th>
<th class="px-4 py-3 font-semibold">Loan Type</th>
<th class="px-4 py-3 font-semibold text-right">Amount</th>
<th class="px-4 py-3 font-semibold">Interest</th>
<th class="px-4 py-3 font-semibold">Period</th>
<th class="px-4 py-3 font-semibold text-right">Monthly</th>
<th class="px-4 py-3 font-semibold">Status</th>
<th class="px-4 py-3 font-semibold">Date</th>
<th class="px-4 py-3 font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($applications as $app): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($app['loan_number']); ?></td>
<td class="px-4 py-3 text-sm">
<div>
<p class="font-medium"><?php echo htmlspecialchars($app['member_name']); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($app['member_number']); ?></p>
</div>
</td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($app['loan_type_name']); ?></td>
<td class="px-4 py-3 text-sm text-right font-semibold">Tsh <?php echo number_format($app['requested_amount'], 2); ?></td>
<td class="px-4 py-3 text-sm"><?php echo $app['interest_rate']; ?>%</td>
<td class="px-4 py-3 text-sm"><?php echo $app['repayment_period']; ?> mo</td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($app['monthly_installment'], 2); ?></td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php 
    echo $app['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 
        ($app['status'] == 'under_review' ? 'bg-purple-100 text-purple-700' :
        ($app['status'] == 'approved' ? 'bg-green-100 text-green-700' : 
        ($app['status'] == 'rejected' ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-700'))); 
    ?>">
<?php echo strtoupper(str_replace('_', ' ', $app['status'])); ?>
</span>
</td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($app['application_date'])); ?></td>
<td class="px-4 py-3 text-center">
<div class="flex items-center justify-center gap-1 flex-wrap">
<a href="?view=<?php echo $app['id']; ?>" class="text-blue-600 hover:bg-gray-100 p-1 rounded" title="View"><span class="material-symbols-outlined text-sm">visibility</span></a>
<?php if ($app['status'] == 'pending'): ?>
<button onclick="openReviewModal(<?php echo $app['id']; ?>, '<?php echo htmlspecialchars($app['loan_number']); ?>', <?php echo $app['requested_amount']; ?>)" class="text-green-600 hover:bg-gray-100 p-1 rounded" title="Review"><span class="material-symbols-outlined text-sm">rate_review</span></button>
<?php endif; ?>
<?php if ($app['status'] == 'approved'): ?>
<button onclick="disburseLoan(<?php echo $app['id']; ?>)" class="text-purple-600 hover:bg-gray-100 p-1 rounded" title="Disburse"><span class="material-symbols-outlined text-sm">payments</span></button>
<?php endif; ?>
<a href="?delete=<?php echo $app['id']; ?>" class="text-red-600 hover:bg-gray-100 p-1 rounded delete-btn" data-name="<?php echo $app['loan_number']; ?>" data-href="?delete=<?php echo $app['id']; ?>" title="Delete"><span class="material-symbols-outlined text-sm">delete</span></a>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($applications) == 0): ?>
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
<div class="text-sm text-gray-500">Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $limit, $total_applications); ?> of <?php echo $total_applications; ?></div>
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

<!-- Review Application Modal -->
<div id="reviewModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full">
<div class="border-b p-4">
<h3 class="font-bold text-lg">Review Loan Application</h3>
<p class="text-sm text-gray-500 mt-1" id="reviewLoanNumber"></p>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="application_id" id="review_app_id">
<input type="hidden" name="review_action" id="review_action" value="under_review">
<div>
<label class="block text-sm font-medium mb-1">Requested Amount</label>
<p class="text-lg font-bold text-gray-800" id="reviewRequestedAmount"></p>
</div>
<div id="approvedAmountDiv" style="display: none;">
<label class="block text-sm font-medium mb-1">Approved Amount (TZS)</label>
<input type="number" name="approved_amount" id="approved_amount" class="w-full px-3 py-2 border rounded-lg">
<p class="text-xs text-gray-500 mt-1">Leave empty to use requested amount</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Decision</label>
<select id="decisionSelect" class="w-full px-3 py-2 border rounded-lg">
<option value="under_review">📝 Mark as Under Review</option>
<option value="approve">✅ Approve Application</option>
<option value="reject">❌ Reject Application</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Notes / Comments</label>
<textarea name="notes" id="review_notes" rows="3" class="w-full px-3 py-2 border rounded-lg" placeholder="Add your comments here..."></textarea>
</div>
<div class="flex justify-end gap-3 pt-4">
<button type="button" onclick="closeReviewModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Submit Decision</button>
</div>
</form>
</div>
</div>

<!-- View Application Modal -->
<?php if ($view_application): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4 overflow-y-auto">
<div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Loan Application Details</h3>
<a href="applications.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<div class="p-6 space-y-4">
<div class="border-b pb-4">
<h2 class="text-xl font-bold text-primary">Loan Application Form</h2>
<p class="text-sm text-gray-500">Application #: <?php echo htmlspecialchars($view_application['loan_number']); ?></p>
</div>
<div class="grid grid-cols-2 gap-4">
<div><label class="text-sm text-gray-500">Member Name</label><p class="font-medium"><?php echo htmlspecialchars($view_application['member_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Member Number</label><p><?php echo htmlspecialchars($view_application['member_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Phone</label><p><?php echo htmlspecialchars($view_application['phone'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Email</label><p><?php echo htmlspecialchars($view_application['email'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Loan Type</label><p><?php echo htmlspecialchars($view_application['loan_type_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Application Date</label><p><?php echo date('d/m/Y', strtotime($view_application['application_date'])); ?></p></div>
<div><label class="text-sm text-gray-500">Requested Amount</label><p class="font-bold">Tsh <?php echo number_format($view_application['requested_amount'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Approved Amount</label><p class="font-bold">Tsh <?php echo number_format($view_application['approved_amount'] ?? $view_application['requested_amount'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Interest Rate</label><p><?php echo $view_application['interest_rate']; ?>% per annum</p></div>
<div><label class="text-sm text-gray-500">Repayment Period</label><p><?php echo $view_application['repayment_period']; ?> months</p></div>
<div><label class="text-sm text-gray-500">Monthly Installment</label><p class="font-bold text-green-600">Tsh <?php echo number_format($view_application['monthly_installment'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Total Payable</label><p class="font-bold">Tsh <?php echo number_format($view_application['total_payable'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Status</label>
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php 
    echo $view_application['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : 
        ($view_application['status'] == 'under_review' ? 'bg-purple-100 text-purple-700' :
        ($view_application['status'] == 'approved' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700')); 
    ?>">
    <?php echo strtoupper(str_replace('_', ' ', $view_application['status'])); ?>
</span>
</div>
<?php if ($view_application['loan_officer_notes']): ?>
<div class="col-span-2"><label class="text-sm text-gray-500">Officer Notes</label><p><?php echo nl2br(htmlspecialchars($view_application['loan_officer_notes'])); ?></p></div>
<?php endif; ?>
<?php if ($view_application['rejection_reason']): ?>
<div class="col-span-2"><label class="text-sm text-gray-500">Rejection Reason</label><p class="text-red-600"><?php echo htmlspecialchars($view_application['rejection_reason']); ?></p></div>
<?php endif; ?>
</div>
<div class="flex justify-end gap-3 pt-4 border-t">
<?php if ($view_application['status'] == 'pending'): ?>
<button onclick="closeViewModalAndReview(<?php echo $view_application['id']; ?>, '<?php echo htmlspecialchars($view_application['loan_number']); ?>', <?php echo $view_application['requested_amount']; ?>)" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">Review Application</button>
<?php endif; ?>
<?php if ($view_application['status'] == 'approved'): ?>
<button onclick="disburseLoan(<?php echo $view_application['id']; ?>)" class="px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700">Disburse Loan</button>
<?php endif; ?>
<button onclick="window.print()" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">Print</button>
<a href="applications.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
</div>
</div>
</div>
</div>
<?php endif; ?>

<script>
function changePage(page) { 
    let url = `?page=${page}&status=<?php echo $status_filter; ?>`;
    const search = '<?php echo $search; ?>';
    if (search) {
        url += `&search=${encodeURIComponent(search)}`;
    }
    window.location.href = url;
}

// Review Modal
function openReviewModal(id, loanNumber, requestedAmount) {
    document.getElementById('review_app_id').value = id;
    document.getElementById('reviewLoanNumber').innerHTML = `Loan: ${loanNumber}`;
    document.getElementById('reviewRequestedAmount').innerHTML = `Tsh ${new Intl.NumberFormat().format(requestedAmount)}`;
    document.getElementById('review_notes').value = '';
    document.getElementById('decisionSelect').value = 'under_review';
    document.getElementById('approvedAmountDiv').style.display = 'none';
    document.getElementById('approved_amount').value = requestedAmount;
    
    document.getElementById('reviewModal').classList.remove('hidden');
}

function closeReviewModal() {
    document.getElementById('reviewModal').classList.add('hidden');
}

function closeViewModalAndReview(id, loanNumber, requestedAmount) {
    window.location.href = `applications.php?review=${id}&loan=${loanNumber}&amount=${requestedAmount}`;
    setTimeout(function() {
        openReviewModal(id, loanNumber, requestedAmount);
    }, 100);
}

// Disburse Loan
function disburseLoan(id) {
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
}

// Handle decision change
document.getElementById('decisionSelect')?.addEventListener('change', function() {
    const action = this.value;
    const actionInput = document.getElementById('review_action');
    const approvedAmountDiv = document.getElementById('approvedAmountDiv');
    
    actionInput.value = action;
    
    if (action === 'approve') {
        approvedAmountDiv.style.display = 'block';
    } else {
        approvedAmountDiv.style.display = 'none';
    }
});

// Delete confirmation
document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const name = this.getAttribute('data-name');
        const href = this.getAttribute('data-href');
        
        Swal.fire({
            title: 'Delete Loan Application?',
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
        closeReviewModal();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>