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
$limit = 10;
$offset = ($page - 1) * $limit;

$stmt = $conn->query("SELECT COUNT(*) as total FROM members");
$total_members_count = $stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_members_count / $limit);

$stmt = $conn->prepare("SELECT * FROM members ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$members = $stmt->fetchAll();

// Statistics
$stmt = $conn->query("SELECT COUNT(*) as total FROM members");
$total_members = $stmt->fetch()['total'] ?? 0;
$stmt = $conn->query("SELECT COUNT(*) as total FROM members WHERE status = 'active'");
$active_members = $stmt->fetch()['total'] ?? 0;
$stmt = $conn->query("SELECT COUNT(*) as total FROM members WHERE status = 'suspended'");
$suspended_members = $stmt->fetch()['total'] ?? 0;
$stmt = $conn->query("SELECT COUNT(*) as total FROM members WHERE MONTH(membership_date) = MONTH(CURDATE()) AND YEAR(membership_date) = YEAR(CURDATE())");
$new_this_month = $stmt->fetch()['total'] ?? 0;

// Get single member for view
$view_member = null;
if (isset($_GET['view'])) {
    $stmt = $conn->prepare("SELECT * FROM members WHERE id = ?");
    $stmt->execute([$_GET['view']]);
    $view_member = $stmt->fetch();
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Members Management | SACCOS MS Auditor';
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
<input class="w-96 pl-10 pr-4 py-2 border rounded-lg focus:ring-2 focus:ring-primary focus:border-primary" placeholder="Search members by name, email or phone..." type="text" id="searchInput"/>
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
<p class="text-sm text-gray-500 mb-2 uppercase">Total Members</p>
<h2 class="text-3xl font-bold"><?php echo number_format($total_members); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active</p>
<h2 class="text-3xl font-bold"><?php echo number_format($active_members); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-yellow-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Suspended</p>
<h2 class="text-3xl font-bold"><?php echo number_format($suspended_members); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">New This Month</p>
<h2 class="text-3xl font-bold">+<?php echo $new_this_month; ?></h2>
</div>
</div>

<div class="bg-purple-50 border-l-4 border-purple-500 p-4 rounded-lg mb-4">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-purple-600">verified</span>
<p class="text-sm text-purple-700">Auditor View - You have read-only access to member information for compliance and auditing purposes.</p>
</div>
</div>

<!-- Members Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">All Members</h3>
<p class="text-sm text-gray-500">Read-only view</p>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">Member No.</th>
<th class="px-4 py-3 text-sm font-semibold">Full Name</th>
<th class="px-4 py-3 text-sm font-semibold">Email</th>
<th class="px-4 py-3 text-sm font-semibold">Phone</th>
<th class="px-4 py-3 text-sm font-semibold">Status</th>
<th class="px-4 py-3 text-sm font-semibold">Joined</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($members as $member): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($member['member_number']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($member['email'] ?? '-'); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($member['phone']); ?></td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold <?php echo $member['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>">
<?php echo $member['status']; ?>
</span>
</td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($member['membership_date'])); ?></td>
<td class="px-4 py-3 text-center">
<div class="flex items-center justify-center gap-2">
<a href="?view=<?php echo $member['id']; ?>" class="text-purple-600 hover:bg-gray-100 p-1 rounded" title="View">
<span class="material-symbols-outlined text-sm">visibility</span>
</a>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($members) == 0): ?>
<tr>
<td colspan="7" class="text-center py-8 text-gray-500">No members found.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="p-4 border-t flex justify-between items-center">
<div class="text-sm text-gray-500">Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $limit, $total_members_count); ?> of <?php echo $total_members_count; ?></div>
<div class="flex gap-2">
<button class="px-3 py-1 rounded border hover:bg-gray-50" onclick="changePage(<?php echo $page - 1; ?>)" <?php echo $page <= 1 ? 'disabled' : ''; ?>>&larr;</button>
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

<!-- View Member Modal -->
<?php if ($view_member): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Member Details</h3>
<a href="members.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<div class="p-6">
<div class="flex items-center gap-4 pb-4 border-b">
<div class="w-20 h-20 rounded-full bg-purple-100 flex items-center justify-center text-2xl font-bold text-purple-600"><?php echo strtoupper(substr($view_member['first_name'], 0, 1) . substr($view_member['last_name'], 0, 1)); ?></div>
<div>
<h4 class="font-bold text-xl"><?php echo htmlspecialchars($view_member['first_name'] . ' ' . $view_member['last_name']); ?></h4>
<p class="text-gray-500">Member since <?php echo date('F d, Y', strtotime($view_member['membership_date'])); ?></p>
</div>
</div>
<div class="grid grid-cols-2 gap-4 mt-4">
<div><label class="text-sm text-gray-500">Member Number</label><p class="font-medium"><?php echo htmlspecialchars($view_member['member_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Status</label><p><span class="px-2 py-1 rounded text-xs font-bold <?php echo $view_member['status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>"><?php echo ucfirst($view_member['status']); ?></span></p></div>
<div><label class="text-sm text-gray-500">Email</label><p><?php echo htmlspecialchars($view_member['email'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Phone</label><p><?php echo htmlspecialchars($view_member['phone']); ?></p></div>
<div><label class="text-sm text-gray-500">Gender</label><p class="capitalize"><?php echo htmlspecialchars($view_member['gender']); ?></p></div>
<div><label class="text-sm text-gray-500">Date of Birth</label><p><?php echo $view_member['date_of_birth'] ? date('d/m/Y', strtotime($view_member['date_of_birth'])) : '-'; ?></p></div>
<div><label class="text-sm text-gray-500">National ID</label><p><?php echo htmlspecialchars($view_member['national_id'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Occupation</label><p><?php echo htmlspecialchars($view_member['occupation'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Region</label><p><?php echo htmlspecialchars($view_member['region'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">District</label><p><?php echo htmlspecialchars($view_member['district'] ?? '-'); ?></p></div>
</div>
<div class="flex justify-end gap-3 pt-6 border-t mt-4">
<a href="members.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
</div>
</div>
</div>
</div>
<?php endif; ?>

<script>
function changePage(page) { window.location.href = `?page=${page}`; }

// Search
document.getElementById('searchInput')?.addEventListener('keyup', function() {
    const term = this.value.toLowerCase();
    document.querySelectorAll('tbody tr').forEach(row => {
        if (row.cells) {
            const text = (row.cells[1]?.innerText || '').toLowerCase();
            row.style.display = text.includes(term) ? '' : 'none';
        }
    });
});

// Close modal on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modal = document.getElementById('viewModal');
        if (modal) modal.style.display = 'none';
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>