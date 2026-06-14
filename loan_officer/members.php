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

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// Get total members count
$count_query = "SELECT COUNT(*) as total FROM members WHERE 1=1";
$params = [];

if (!empty($search)) {
    $count_query .= " AND (member_number LIKE :search OR first_name LIKE :search OR last_name LIKE :search OR phone LIKE :search OR email LIKE :search OR national_id LIKE :search)";
    $params[':search'] = "%$search%";
}

if ($status_filter != 'all') {
    $count_query .= " AND status = :status";
    $params[':status'] = $status_filter;
}

$count_stmt = $conn->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_members = $count_stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_members / $limit);

// Get members with their loan and savings summaries
$query = "
    SELECT m.*,
           (SELECT COUNT(*) FROM loans WHERE member_id = m.id AND status IN ('active', 'approved')) as active_loans_count,
           (SELECT COALESCE(SUM(approved_amount), 0) FROM loans WHERE member_id = m.id AND status IN ('active', 'approved')) as total_loan_amount,
           (SELECT COALESCE(SUM(amount), 0) FROM savings WHERE member_id = m.id AND deposit_type = 'deposit') as total_savings,
           (SELECT COALESCE(SUM(total_amount), 0) FROM shares WHERE member_id = m.id) as total_shares
    FROM members m
    WHERE 1=1
";

if (!empty($search)) {
    $query .= " AND (m.member_number LIKE :search OR m.first_name LIKE :search OR m.last_name LIKE :search OR m.phone LIKE :search OR m.email LIKE :search OR m.national_id LIKE :search)";
}

if ($status_filter != 'all') {
    $query .= " AND m.status = :status";
}

$query .= " ORDER BY m.created_at DESC LIMIT :limit OFFSET :offset";

$stmt = $conn->prepare($query);

if (!empty($search)) {
    $stmt->bindValue(':search', "%$search%");
}
if ($status_filter != 'all') {
    $stmt->bindValue(':status', $status_filter);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$members = $stmt->fetchAll();

// Get statistics
$stats_stmt = $conn->query("
    SELECT 
        COUNT(*) as total_members,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_members,
        SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) as suspended_members,
        SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_members,
        SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) as male_members,
        SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) as female_members,
        (SELECT COUNT(*) FROM loans WHERE status IN ('active', 'approved')) as total_loans,
        (SELECT COUNT(*) FROM loans WHERE status = 'defaulted') as defaulted_loans
    FROM members
");
$stats = $stats_stmt->fetch();

// Get single member for view
$view_member = null;
$member_loans = [];
$member_savings = [];
$member_shares = [];
if (isset($_GET['view'])) {
    $stmt = $conn->prepare("SELECT * FROM members WHERE id = ?");
    $stmt->execute([$_GET['view']]);
    $view_member = $stmt->fetch();
    
    if ($view_member) {
        // Get member loans
        $loan_stmt = $conn->prepare("
            SELECT l.*, lt.name as loan_type_name
            FROM loans l
            JOIN loan_types lt ON l.loan_type_id = lt.id
            WHERE l.member_id = ?
            ORDER BY l.created_at DESC
        ");
        $loan_stmt->execute([$_GET['view']]);
        $member_loans = $loan_stmt->fetchAll();
        
        // Get member savings
        $saving_stmt = $conn->prepare("
            SELECT * FROM savings 
            WHERE member_id = ? 
            ORDER BY created_at DESC LIMIT 10
        ");
        $saving_stmt->execute([$_GET['view']]);
        $member_savings = $saving_stmt->fetchAll();
        
        // Get member shares
        $share_stmt = $conn->prepare("
            SELECT * FROM shares 
            WHERE member_id = ? 
            ORDER BY created_at DESC
        ");
        $share_stmt->execute([$_GET['view']]);
        $member_shares = $share_stmt->fetchAll();
    }
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Members Management | SACCOS MS';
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
<h1 class="text-xl font-bold">Members Management</h1>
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
<p class="text-sm text-gray-500 mb-2 uppercase">Total Members</p>
<h2 class="text-2xl font-bold"><?php echo number_format($stats['total_members'] ?? 0); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active Members</p>
<h2 class="text-2xl font-bold"><?php echo number_format($stats['active_members'] ?? 0); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-yellow-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Suspended</p>
<h2 class="text-2xl font-bold"><?php echo number_format($stats['suspended_members'] ?? 0); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-gray-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Inactive</p>
<h2 class="text-2xl font-bold"><?php echo number_format($stats['inactive_members'] ?? 0); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Male/Female</p>
<h2 class="text-xl font-bold"><?php echo number_format($stats['male_members'] ?? 0); ?> / <?php echo number_format($stats['female_members'] ?? 0); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-red-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active Loans / Defaulted</p>
<h2 class="text-xl font-bold"><?php echo number_format($stats['total_loans'] ?? 0); ?> / <?php echo number_format($stats['defaulted_loans'] ?? 0); ?></h2>
</div>
</div>

<!-- Search and Filter -->
<div class="bg-white rounded-xl shadow-sm p-4">
<form method="GET" action="" class="flex flex-col md:flex-row gap-4">
<div class="flex-1">
<input type="text" name="search" placeholder="Search by member number, name, phone, email or national ID..." 
       value="<?php echo htmlspecialchars($search); ?>"
       class="w-full px-4 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div class="w-full md:w-48">
<select name="status" class="w-full px-4 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
<option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Status</option>
<option value="active" <?php echo $status_filter == 'active' ? 'selected' : ''; ?>>Active</option>
<option value="suspended" <?php echo $status_filter == 'suspended' ? 'selected' : ''; ?>>Suspended</option>
<option value="inactive" <?php echo $status_filter == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
</select>
</div>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Search</button>
<?php if (!empty($search) || $status_filter != 'all'): ?>
<a href="members.php" class="px-4 py-2 border border-gray-300 rounded-lg text-center hover:bg-gray-50">Clear</a>
<?php endif; ?>
</form>
</div>

<!-- Members Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Member Directory</h3>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr class="text-left text-sm text-gray-600">
<th class="px-4 py-3 font-semibold">Member No.</th>
<th class="px-4 py-3 font-semibold">Full Name</th>
<th class="px-4 py-3 font-semibold">Contact</th>
<th class="px-4 py-3 font-semibold">Region</th>
<th class="px-4 py-3 font-semibold">Joined</th>
<th class="px-4 py-3 font-semibold">Status</th>
<th class="px-4 py-3 font-semibold text-right">Savings</th>
<th class="px-4 py-3 font-semibold text-right">Shares</th>
<th class="px-4 py-3 font-semibold text-right">Loans</th>
<th class="px-4 py-3 font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($members as $member): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($member['member_number']); ?></td>
<td class="px-4 py-3 text-sm">
<div>
<p class="font-medium"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($member['national_id'] ?? 'N/A'); ?></p>
</div>
</td>
<td class="px-4 py-3 text-sm">
<div>
<p><?php echo htmlspecialchars($member['phone']); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($member['email'] ?? '-'); ?></p>
</div>
</td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($member['region'] ?? '-'); ?></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($member['membership_date'])); ?></td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php echo $member['status'] == 'active' ? 'bg-green-100 text-green-700' : ($member['status'] == 'suspended' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-700'); ?>">
    <?php echo strtoupper($member['status']); ?>
</span>
</td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($member['total_savings'] ?? 0, 0); ?></td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($member['total_shares'] ?? 0, 0); ?></td>
<td class="px-4 py-3 text-sm text-right">
<div>
<p><?php echo number_format($member['active_loans_count'] ?? 0); ?> active</p>
<p class="text-xs text-gray-500">Tsh <?php echo number_format($member['total_loan_amount'] ?? 0, 0); ?></p>
</div>
</td>
<td class="px-4 py-3 text-center">
<div class="flex items-center justify-center gap-1 flex-wrap">
<a href="?view=<?php echo $member['id']; ?>" class="text-blue-600 hover:bg-gray-100 p-1 rounded" title="View Details">
<span class="material-symbols-outlined text-sm">visibility</span>
</a>
<a href="new_application.php?member=<?php echo $member['id']; ?>" class="text-green-600 hover:bg-gray-100 p-1 rounded" title="New Loan Application">
<span class="material-symbols-outlined text-sm">add_circle</span>
</a>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($members) == 0): ?>
<tr>
<td colspan="10" class="text-center py-8 text-gray-500">No members found.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="p-4 border-t flex justify-between items-center">
<div class="text-sm text-gray-500">Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $limit, $total_members); ?> of <?php echo $total_members; ?> members</div>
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

<!-- View Member Modal -->
<?php if ($view_member): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4 overflow-y-auto">
<div class="bg-white rounded-xl max-w-4xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Member Details</h3>
<a href="members.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<div class="p-6 space-y-6">
<!-- Profile Header -->
<div class="flex items-center gap-4 border-b pb-4">
<div class="w-20 h-20 rounded-full bg-blue-100 flex items-center justify-center">
<span class="text-3xl font-bold text-blue-600"><?php echo strtoupper(substr($view_member['first_name'], 0, 1)) . strtoupper(substr($view_member['last_name'], 0, 1)); ?></span>
</div>
<div>
<h2 class="text-2xl font-bold"><?php echo htmlspecialchars($view_member['first_name'] . ' ' . $view_member['last_name']); ?></h2>
<p class="text-gray-500">Member #: <?php echo htmlspecialchars($view_member['member_number']); ?></p>
<p class="text-sm mt-1">
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php echo $view_member['status'] == 'active' ? 'bg-green-100 text-green-700' : ($view_member['status'] == 'suspended' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-700'); ?>">
    <?php echo strtoupper($view_member['status']); ?>
</span>
</p>
</div>
</div>

<!-- Personal Information -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<h3 class="col-span-2 text-lg font-bold border-b pb-2">Personal Information</h3>
<div><label class="text-sm text-gray-500">Full Name</label><p><?php echo htmlspecialchars($view_member['first_name'] . ' ' . $view_member['last_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Gender</label><p><?php echo ucfirst($view_member['gender'] ?? 'N/A'); ?></p></div>
<div><label class="text-sm text-gray-500">Date of Birth</label><p><?php echo $view_member['date_of_birth'] ? date('d/m/Y', strtotime($view_member['date_of_birth'])) : 'N/A'; ?></p></div>
<div><label class="text-sm text-gray-500">National ID</label><p><?php echo htmlspecialchars($view_member['national_id'] ?? 'N/A'); ?></p></div>
<div><label class="text-sm text-gray-500">Phone Number</label><p><?php echo htmlspecialchars($view_member['phone']); ?></p></div>
<div><label class="text-sm text-gray-500">Email</label><p><?php echo htmlspecialchars($view_member['email'] ?? 'N/A'); ?></p></div>
<div><label class="text-sm text-gray-500">Occupation</label><p><?php echo htmlspecialchars($view_member['occupation'] ?? 'N/A'); ?></p></div>
<div><label class="text-sm text-gray-500">Membership Date</label><p><?php echo date('d/m/Y', strtotime($view_member['membership_date'])); ?></p></div>
</div>

<!-- Address Information -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<h3 class="col-span-2 text-lg font-bold border-b pb-2">Address Information</h3>
<div><label class="text-sm text-gray-500">Region</label><p><?php echo htmlspecialchars($view_member['region'] ?? 'N/A'); ?></p></div>
<div><label class="text-sm text-gray-500">District</label><p><?php echo htmlspecialchars($view_member['district'] ?? 'N/A'); ?></p></div>
<div><label class="text-sm text-gray-500">Ward</label><p><?php echo htmlspecialchars($view_member['ward'] ?? 'N/A'); ?></p></div>
<div><label class="text-sm text-gray-500">Village</label><p><?php echo htmlspecialchars($view_member['village'] ?? 'N/A'); ?></p></div>
</div>

<!-- Loans Summary -->
<div>
<h3 class="text-lg font-bold border-b pb-2 mb-3">Loan History</h3>
<?php if (empty($member_loans)): ?>
<p class="text-gray-500 text-center py-4">No loan records found</p>
<?php else: ?>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-3 py-2 text-xs font-semibold">Loan No.</th>
<th class="px-3 py-2 text-xs font-semibold">Type</th>
<th class="px-3 py-2 text-xs font-semibold text-right">Amount</th>
<th class="px-3 py-2 text-xs font-semibold">Status</th>
<th class="px-3 py-2 text-xs font-semibold">Date</th>
</tr>
</thead>
<tbody>
<?php foreach ($member_loans as $loan): ?>
<tr class="border-b">
<td class="px-3 py-2 text-sm font-mono"><?php echo htmlspecialchars($loan['loan_number']); ?></td>
<td class="px-3 py-2 text-sm"><?php echo htmlspecialchars($loan['loan_type_name']); ?></td>
<td class="px-3 py-2 text-sm text-right">Tsh <?php echo number_format($loan['requested_amount'], 0); ?></td>
<td class="px-3 py-2 text-sm">
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php echo $loan['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700' : ($loan['status'] == 'approved' ? 'bg-green-100 text-green-700' : ($loan['status'] == 'active' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-700')); ?>">
    <?php echo strtoupper(str_replace('_', ' ', $loan['status'])); ?>
</span>
</td>
<td class="px-3 py-2 text-sm"><?php echo date('d/m/Y', strtotime($loan['application_date'])); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</div>

<!-- Financial Summary -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<div class="bg-green-50 p-4 rounded-lg text-center">
<p class="text-sm text-gray-600">Total Savings</p>
<p class="text-xl font-bold text-green-600">Tsh <?php echo number_format(array_sum(array_column($member_savings, 'amount')), 0); ?></p>
</div>
<div class="bg-purple-50 p-4 rounded-lg text-center">
<p class="text-sm text-gray-600">Total Shares</p>
<p class="text-xl font-bold text-purple-600">Tsh <?php echo number_format(array_sum(array_column($member_shares, 'total_amount')), 0); ?></p>
</div>
<div class="bg-blue-50 p-4 rounded-lg text-center">
<p class="text-sm text-gray-600">Active Loans</p>
<p class="text-xl font-bold text-blue-600"><?php echo count(array_filter($member_loans, function($l) { return $l['status'] == 'active'; })); ?></p>
</div>
</div>

<div class="flex justify-end gap-3 pt-4 border-t">
<a href="new_application.php?member=<?php echo $view_member['id']; ?>" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">New Loan Application</a>
<button onclick="window.print()" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">Print Profile</button>
<a href="members.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
</div>
</div>
</div>
</div>
<?php endif; ?>

<script>
function changePage(page) { 
    let url = `?page=${page}`;
    const search = '<?php echo $search; ?>';
    const status = '<?php echo $status_filter; ?>';
    if (search) {
        url += `&search=${encodeURIComponent(search)}`;
    }
    if (status && status !== 'all') {
        url += `&status=${status}`;
    }
    window.location.href = url;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>