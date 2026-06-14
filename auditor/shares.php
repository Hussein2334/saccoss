<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has auditor role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'auditor') {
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

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Get total shares count
$stmt = $conn->query("SELECT COUNT(*) as total FROM shares");
$total_shares = $stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_shares / $limit);

// Get shares with member names
$stmt = $conn->prepare("
    SELECT s.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, m.phone, m.email
    FROM shares s 
    JOIN members m ON s.member_id = m.id 
    ORDER BY s.created_at DESC 
    LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$shares = $stmt->fetchAll();

// Get statistics
$stmt = $conn->query("SELECT COALESCE(SUM(total_amount), 0) as total_shares_value FROM shares WHERE payment_status = 'paid'");
$total_shares_value = $stmt->fetch()['total_shares_value'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(number_of_shares), 0) as total_number_of_shares FROM shares WHERE payment_status = 'paid'");
$total_number_of_shares = $stmt->fetch()['total_number_of_shares'] ?? 0;

$stmt = $conn->query("SELECT COUNT(DISTINCT member_id) as total_members_with_shares FROM shares WHERE payment_status = 'paid'");
$members_with_shares = $stmt->fetch()['total_members_with_shares'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(total_amount), 0) as pending_payments FROM shares WHERE payment_status = 'pending'");
$pending_payments = $stmt->fetch()['pending_payments'] ?? 0;

// Get single share for view
$view_share = null;
if (isset($_GET['view'])) {
    $stmt = $conn->prepare("
        SELECT s.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, m.phone, m.email, m.national_id, m.occupation
        FROM shares s 
        JOIN members m ON s.member_id = m.id 
        WHERE s.id = ?
    ");
    $stmt->execute([$_GET['view']]);
    $view_share = $stmt->fetch();
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Shares Management | SACCOS MS Auditor';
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
<h1 class="text-xl font-bold">Shares Management</h1>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-3 pl-4 border-l">
<div class="hidden sm:block text-right">
<p class="font-medium"><?php echo htmlspecialchars($user_fullname); ?></p>
<p class="text-sm text-gray-500"><?php echo $user_role_display; ?></p>
</div>
<img alt="Profile" class="w-10 h-10 rounded-full border-2 border-primary" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
</div>
</div>
</header>

<div class="lg:mt-16 p-6 space-y-6">
<!-- Statistics Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
<div class="bg-white p-6 rounded-xl border-l-4 border-blue-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Share Value</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_shares_value, 2); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Number of Shares</p>
<h2 class="text-2xl font-bold"><?php echo number_format($total_number_of_shares); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Members with Shares</p>
<h2 class="text-2xl font-bold"><?php echo number_format($members_with_shares); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-orange-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Pending Payments</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($pending_payments, 2); ?></h2>
</div>
</div>

<div class="bg-purple-50 border-l-4 border-purple-500 p-4 rounded-lg mb-4">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-purple-600">verified</span>
<p class="text-sm text-purple-700">Auditor View - You have read-only access to share records for compliance and auditing purposes.</p>
</div>
</div>

<!-- Shares Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Share Certificates</h3>
<p class="text-sm text-gray-500">Read-only view</p>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<table>
<th class="px-4 py-3 text-sm font-semibold">Share No.</th>
<th class="px-4 py-3 text-sm font-semibold">Member</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Shares</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Share Value</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Total Amount</th>
<th class="px-4 py-3 text-sm font-semibold">Payment Status</th>
<th class="px-4 py-3 text-sm font-semibold">Purchase Date</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($shares as $share): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($share['share_number']); ?></td>
<td class="px-4 py-3 text-sm">
<div>
<p class="font-medium"><?php echo htmlspecialchars($share['member_name']); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($share['member_number']); ?></p>
</div>
</div>
</td>
<td class="px-4 py-3 text-sm text-center font-semibold"><?php echo number_format($share['number_of_shares']); ?></td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($share['share_value'], 2); ?></td>
<td class="px-4 py-3 text-right font-semibold">Tsh <?php echo number_format($share['total_amount'], 2); ?></td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold <?php echo $share['payment_status'] == 'paid' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>">
<?php echo strtoupper($share['payment_status']); ?>
</span>
</td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($share['purchase_date'])); ?></td>
<td class="px-4 py-3 text-center">
<a href="?view=<?php echo $share['id']; ?>" class="text-purple-600 hover:bg-gray-100 p-1 rounded inline-block" title="View Details">
<span class="material-symbols-outlined text-sm">visibility</span>
</a>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($shares) == 0): ?>
<tr>
<td colspan="8" class="text-center py-8 text-gray-500">No share records found.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="p-4 border-t flex justify-between items-center">
<div class="text-sm text-gray-500">Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $limit, $total_shares); ?> of <?php echo $total_shares; ?></div>
<div class="flex gap-2">
<button class="px-3 py-1 rounded border hover:bg-gray-50" onclick="changePage(<?php echo $page - 1; ?>)" <?php echo $page <= 1 ? 'disabled' : ''; ?>&larr;</button>
<?php for ($i = 1; $i <= min($total_pages, 5); $i++): ?>
<button class="px-3 py-1 rounded border <?php echo $i == $page ? 'bg-purple-600 text-white' : 'hover:bg-gray-50'; ?>" onclick="changePage(<?php echo $i; ?>);"><?php echo $i; ?></button>
<?php endfor; ?>
<button class="px-3 py-1 rounded border hover:bg-gray-50" onclick="changePage(<?php echo $page + 1; ?>)" <?php echo $page >= $total_pages ? 'disabled' : ''; ?>>&rarr;</button>
</div>
</div>
<?php endif; ?>
</div>
</div>
</main>

<!-- View Share Modal -->
<?php if ($view_share): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Share Certificate Details</h3>
<a href="shares.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<div class="p-6 space-y-4">
<div class="text-center border-b pb-4">
<h2 class="text-xl font-bold text-primary">SACCOS MS</h2>
<p class="text-sm text-gray-500">Share Certificate</p>
</div>
<div class="grid grid-cols-2 gap-4">
<div><label class="text-sm text-gray-500">Certificate No.</label><p class="font-mono font-medium"><?php echo htmlspecialchars($view_share['share_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Issue Date</label><p><?php echo date('d/m/Y', strtotime($view_share['purchase_date'])); ?></p></div>
<div><label class="text-sm text-gray-500">Member Name</label><p class="font-medium"><?php echo htmlspecialchars($view_share['member_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Member Number</label><p><?php echo htmlspecialchars($view_share['member_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Phone</label><p><?php echo htmlspecialchars($view_share['phone'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Email</label><p><?php echo htmlspecialchars($view_share['email'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">National ID</label><p><?php echo htmlspecialchars($view_share['national_id'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Occupation</label><p><?php echo htmlspecialchars($view_share['occupation'] ?? '-'); ?></p></div>
</div>
<div class="bg-gray-50 p-4 rounded-lg text-center">
<p class="text-sm text-gray-600">Shares Owned</p>
<p class="text-3xl font-bold text-primary"><?php echo number_format($view_share['number_of_shares']); ?></p>
<p class="text-sm text-gray-600">@ Tsh <?php echo number_format($view_share['share_value'], 2); ?> per share</p>
<p class="text-lg font-bold text-green-600 mt-2">Total Value: Tsh <?php echo number_format($view_share['total_amount'], 2); ?></p>
</div>
<div class="flex justify-between items-center pt-2">
<div><label class="text-sm text-gray-500">Payment Status</label><p><span class="px-2 py-1 rounded text-xs font-bold <?php echo $view_share['payment_status'] == 'paid' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>"><?php echo strtoupper($view_share['payment_status']); ?></span></p></div>
<div><label class="text-sm text-gray-500">Recorded By</label><p><?php echo htmlspecialchars($user_fullname); ?></p></div>
</div>
<div class="flex justify-end gap-3 pt-4 border-t">
<button onclick="window.print()" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">Print Certificate</button>
<a href="shares.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
</div>
</div>
</div>
</div>
<?php endif; ?>

<script>
function changePage(page) { window.location.href = `?page=${page}`; }

// Close modal on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modal = document.getElementById('viewModal');
        if (modal) modal.style.display = 'none';
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>