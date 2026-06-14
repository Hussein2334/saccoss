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

// Handle Add Share Purchase
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $member_id = $_POST['member_id'] ?? 0;
    $number_of_shares = intval($_POST['number_of_shares'] ?? 0);
    $share_value = floatval($_POST['share_value'] ?? 1000);
    $payment_status = $_POST['payment_status'] ?? 'paid';
    $transaction_reference = trim($_POST['transaction_reference'] ?? '');
    
    $total_amount = $number_of_shares * $share_value;
    
    if ($member_id <= 0 || $number_of_shares <= 0) {
        $_SESSION['swal_error'] = 'Please select a member and enter valid number of shares';
    } else {
        $share_number = 'SHR' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO shares (share_number, member_id, share_value, number_of_shares, total_amount, purchase_date, payment_status, transaction_reference, recorded_by) VALUES (?, ?, ?, ?, ?, CURDATE(), ?, ?, ?)");
        $stmt->execute([$share_number, $member_id, $share_value, $number_of_shares, $total_amount, $payment_status, $transaction_reference, $_SESSION['user_id'] ?? 1]);
        
        $_SESSION['swal_success'] = 'Shares purchased successfully. Share Certificate: ' . $share_number;
    }
    header("Location: shares.php");
    exit();
}

// Handle Edit Share
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = $_POST['share_id'] ?? 0;
    $number_of_shares = intval($_POST['number_of_shares'] ?? 0);
    $share_value = floatval($_POST['share_value'] ?? 1000);
    $payment_status = $_POST['payment_status'] ?? 'paid';
    
    $total_amount = $number_of_shares * $share_value;
    
    $stmt = $conn->prepare("UPDATE shares SET number_of_shares = ?, share_value = ?, total_amount = ?, payment_status = ? WHERE id = ?");
    $stmt->execute([$number_of_shares, $share_value, $total_amount, $payment_status, $id]);
    
    $_SESSION['swal_success'] = 'Shares updated successfully';
    header("Location: shares.php");
    exit();
}

// Handle Delete Share
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    $stmt = $conn->prepare("DELETE FROM shares WHERE id = ?");
    $stmt->execute([$id]);
    
    $_SESSION['swal_success'] = 'Share record deleted successfully';
    header("Location: shares.php");
    exit();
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

// Get members list for dropdown
$stmt = $conn->query("SELECT id, member_number, first_name, last_name FROM members WHERE status = 'active' ORDER BY first_name ASC");
$members = $stmt->fetchAll();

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

// Get single share for edit
$edit_share = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("
        SELECT s.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number
        FROM shares s 
        JOIN members m ON s.member_id = m.id 
        WHERE s.id = ?
    ");
    $stmt->execute([$_GET['edit']]);
    $edit_share = $stmt->fetch();
}

// Get share price from settings
$stmt = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'share_price'");
$default_share_price = $stmt->fetch()['setting_value'] ?? 1000;

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Shares Management | SACCOS MS';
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
<img alt="Profile" class="w-10 h-10 rounded-full border-2" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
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

<!-- Action Button -->
<div class="flex gap-4">
<button onclick="openAddModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 flex items-center gap-2">
<span class="material-symbols-outlined text-sm">add_circle</span> Purchase Shares
</button>
</div>

<!-- Shares Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Share Certificates</h3>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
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
</td>
<td class="px-4 py-3 text-sm text-center font-semibold"><?php echo number_format($share['number_of_shares']); ?></td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($share['share_value'], 2); ?></td>
<td class="px-4 py-3 text-sm text-right font-semibold">Tsh <?php echo number_format($share['total_amount'], 2); ?></td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold <?php echo $share['payment_status'] == 'paid' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>">
<?php echo strtoupper($share['payment_status']); ?>
</span>
</td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($share['purchase_date'])); ?></td>
<td class="px-4 py-3 text-center">
<div class="flex items-center justify-center gap-2">
<a href="?view=<?php echo $share['id']; ?>" class="text-blue-600 hover:bg-gray-100 p-1 rounded"><span class="material-symbols-outlined text-sm">visibility</span></a>
<a href="?edit=<?php echo $share['id']; ?>" class="text-green-600 hover:bg-gray-100 p-1 rounded"><span class="material-symbols-outlined text-sm">edit</span></a>
<a href="?delete=<?php echo $share['id']; ?>" class="text-red-600 hover:bg-gray-100 p-1 rounded delete-btn" data-name="<?php echo $share['share_number']; ?>" data-href="?delete=<?php echo $share['id']; ?>"><span class="material-symbols-outlined text-sm">delete</span></a>
</div>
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

<!-- Add Share Modal -->
<div id="addModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Purchase Shares</h3>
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
<label class="block text-sm font-medium mb-1">Number of Shares *</label>
<input type="number" name="number_of_shares" id="number_of_shares" min="1" required class="w-full px-3 py-2 border rounded-lg" onchange="calculateTotal()">
</div>
<div>
<label class="block text-sm font-medium mb-1">Share Value (Tsh)</label>
<input type="number" name="share_value" id="share_value" value="<?php echo $default_share_price; ?>" step="100" class="w-full px-3 py-2 border rounded-lg bg-gray-50" readonly>
<p class="text-xs text-gray-500 mt-1">Default share value: Tsh <?php echo number_format($default_share_price, 2); ?></p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Total Amount</label>
<input type="text" id="total_amount_display" readonly class="w-full px-3 py-2 border rounded-lg bg-gray-50 font-bold text-green-600">
<input type="hidden" name="total_amount" id="total_amount">
</div>
<div>
<label class="block text-sm font-medium mb-1">Payment Status</label>
<select name="payment_status" class="w-full px-3 py-2 border rounded-lg">
<option value="paid">Paid</option>
<option value="pending">Pending</option>
<option value="partial">Partial</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Transaction Reference</label>
<input type="text" name="transaction_reference" class="w-full px-3 py-2 border rounded-lg" placeholder="Optional">
</div>
<div class="flex justify-end gap-3 pt-4">
<button type="button" onclick="closeAddModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Purchase Shares</button>
</div>
</form>
</div>
</div>

<!-- Edit Share Modal -->
<?php if ($edit_share): ?>
<div id="editModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Edit Share Record</h3>
<a href="shares.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="edit">
<input type="hidden" name="share_id" value="<?php echo $edit_share['id']; ?>">
<div>
<label class="block text-sm font-medium mb-1">Member</label>
<input type="text" value="<?php echo htmlspecialchars($edit_share['member_name'] . ' (' . $edit_share['member_number'] . ')'); ?>" class="w-full px-3 py-2 border rounded-lg bg-gray-50" readonly>
</div>
<div>
<label class="block text-sm font-medium mb-1">Number of Shares *</label>
<input type="number" name="number_of_shares" id="edit_number_of_shares" value="<?php echo $edit_share['number_of_shares']; ?>" min="1" required class="w-full px-3 py-2 border rounded-lg" onchange="calculateEditTotal()">
</div>
<div>
<label class="block text-sm font-medium mb-1">Share Value (Tsh)</label>
<input type="number" name="share_value" id="edit_share_value" value="<?php echo $edit_share['share_value']; ?>" step="100" class="w-full px-3 py-2 border rounded-lg" onchange="calculateEditTotal()">
</div>
<div>
<label class="block text-sm font-medium mb-1">Total Amount</label>
<input type="text" id="edit_total_amount_display" readonly class="w-full px-3 py-2 border rounded-lg bg-gray-50 font-bold text-green-600">
<input type="hidden" name="total_amount" id="edit_total_amount">
</div>
<div>
<label class="block text-sm font-medium mb-1">Payment Status</label>
<select name="payment_status" class="w-full px-3 py-2 border rounded-lg">
<option value="paid" <?php echo $edit_share['payment_status'] == 'paid' ? 'selected' : ''; ?>>Paid</option>
<option value="pending" <?php echo $edit_share['payment_status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
<option value="partial" <?php echo $edit_share['payment_status'] == 'partial' ? 'selected' : ''; ?>>Partial</option>
</select>
</div>
<div class="flex justify-end gap-3 pt-4">
<a href="shares.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</a>
<button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">Update Shares</button>
</div>
</form>
</div>
</div>
<script>
function calculateEditTotal() {
    const shares = document.getElementById('edit_number_of_shares').value;
    const value = document.getElementById('edit_share_value').value;
    const total = shares * value;
    document.getElementById('edit_total_amount_display').value = 'Tsh ' + total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('edit_total_amount').value = total;
}
// Initialize edit total
document.addEventListener('DOMContentLoaded', function() {
    calculateEditTotal();
});
</script>
<?php endif; ?>

<!-- View Share Modal -->
<?php if ($view_share): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-lg w-full">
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

// Add Modal
function openAddModal() { document.getElementById('addModal').classList.remove('hidden'); }
function closeAddModal() { document.getElementById('addModal').classList.add('hidden'); }

// Calculate total amount
function calculateTotal() {
    const shares = document.getElementById('number_of_shares').value;
    const value = document.getElementById('share_value').value;
    const total = shares * value;
    document.getElementById('total_amount_display').value = 'Tsh ' + total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('total_amount').value = total;
}

// Delete confirmation with SweetAlert
document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const name = this.getAttribute('data-name');
        const href = this.getAttribute('data-href');
        
        Swal.fire({
            title: 'Delete Share Record?',
            text: `Are you sure you want to delete certificate ${name}?`,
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

// Initialize total calculation on page load
document.addEventListener('DOMContentLoaded', function() {
    const sharesInput = document.getElementById('number_of_shares');
    if (sharesInput) {
        sharesInput.addEventListener('input', calculateTotal);
        calculateTotal();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>