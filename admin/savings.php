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

// Handle Add Savings Deposit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $member_id = $_POST['member_id'] ?? 0;
    $amount = floatval($_POST['amount'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $transaction_reference = trim($_POST['transaction_reference'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    
    if ($member_id <= 0 || $amount <= 0) {
        $_SESSION['swal_error'] = 'Please select a member and enter a valid amount';
    } else {
        $receipt_number = 'RCP' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO savings (receipt_number, member_id, amount, deposit_date, deposit_type, payment_method, transaction_reference, notes, recorded_by) VALUES (?, ?, ?, CURDATE(), 'deposit', ?, ?, ?, ?)");
        $stmt->execute([$receipt_number, $member_id, $amount, $payment_method, $transaction_reference, $notes, $_SESSION['user_id'] ?? 1]);
        
        $_SESSION['swal_success'] = 'Savings deposit added successfully. Receipt: ' . $receipt_number;
    }
    header("Location: savings.php");
    exit();
}

// Handle Withdrawal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'withdraw') {
    $member_id = $_POST['member_id'] ?? 0;
    $amount = floatval($_POST['amount'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $notes = trim($_POST['notes'] ?? '');
    
    // Check if member has sufficient balance
    $stmt = $conn->prepare("SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as balance FROM savings WHERE member_id = ?");
    $stmt->execute([$member_id]);
    $balance = $stmt->fetch()['balance'] ?? 0;
    
    if ($member_id <= 0 || $amount <= 0) {
        $_SESSION['swal_error'] = 'Please select a member and enter a valid amount';
    } elseif ($amount > $balance) {
        $_SESSION['swal_error'] = 'Insufficient balance. Available balance: ' . number_format($balance, 2);
    } else {
        $receipt_number = 'WDL' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO savings (receipt_number, member_id, amount, deposit_date, deposit_type, payment_method, notes, recorded_by) VALUES (?, ?, ?, CURDATE(), 'withdrawal', ?, ?, ?)");
        $stmt->execute([$receipt_number, $member_id, $amount, $payment_method, $notes, $_SESSION['user_id'] ?? 1]);
        
        $_SESSION['swal_success'] = 'Withdrawal processed successfully. Receipt: ' . $receipt_number;
    }
    header("Location: savings.php");
    exit();
}

// Handle Delete Transaction
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    $stmt = $conn->prepare("DELETE FROM savings WHERE id = ?");
    $stmt->execute([$id]);
    
    $_SESSION['swal_success'] = 'Transaction deleted successfully';
    header("Location: savings.php");
    exit();
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Get total transactions count
$stmt = $conn->query("SELECT COUNT(*) as total FROM savings");
$total_transactions = $stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_transactions / $limit);

// Get transactions with member names
$stmt = $conn->prepare("
    SELECT s.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number 
    FROM savings s 
    JOIN members m ON s.member_id = m.id 
    ORDER BY s.created_at DESC 
    LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$transactions = $stmt->fetchAll();

// Get statistics
$stmt = $conn->query("SELECT COALESCE(SUM(amount), 0) as total_deposits FROM savings WHERE deposit_type = 'deposit'");
$total_deposits = $stmt->fetch()['total_deposits'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(amount), 0) as total_withdrawals FROM savings WHERE deposit_type = 'withdrawal'");
$total_withdrawals = $stmt->fetch()['total_withdrawals'] ?? 0;

$stmt = $conn->query("SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as balance FROM savings");
$total_balance = $stmt->fetch()['balance'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as count FROM savings WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) AND deposit_type = 'deposit'");
$this_month_deposits = $stmt->fetch()['count'] ?? 0;

// Get members list for dropdown
$stmt = $conn->query("SELECT id, member_number, first_name, last_name FROM members WHERE status = 'active' ORDER BY first_name ASC");
$members = $stmt->fetchAll();

// Get single transaction for view
$view_transaction = null;
if (isset($_GET['view'])) {
    $stmt = $conn->prepare("
        SELECT s.*, CONCAT(m.first_name, ' ', m.last_name) as member_name, m.member_number, m.phone, m.email
        FROM savings s 
        JOIN members m ON s.member_id = m.id 
        WHERE s.id = ?
    ");
    $stmt->execute([$_GET['view']]);
    $view_transaction = $stmt->fetch();
}

// Get member balance for form
$selected_member_id = isset($_GET['get_balance']) ? (int)$_GET['get_balance'] : 0;
$member_balance = 0;
if ($selected_member_id > 0) {
    $stmt = $conn->prepare("SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as balance FROM savings WHERE member_id = ?");
    $stmt->execute([$selected_member_id]);
    $member_balance = $stmt->fetch()['balance'] ?? 0;
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Savings Management | SACCOS MS';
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
<h1 class="text-xl font-bold">Savings Management</h1>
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
<p class="text-sm text-gray-500 mb-2 uppercase">Total Deposits</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_deposits, 2); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-orange-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Withdrawals</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_withdrawals, 2); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Balance</p>
<h2 class="text-2xl font-bold">Tsh <?php echo number_format($total_balance, 2); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">This Month Deposits</p>
<h2 class="text-2xl font-bold"><?php echo $this_month_deposits; ?></h2>
</div>
</div>

<!-- Action Buttons -->
<div class="flex gap-4">
<button onclick="openDepositModal()" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 flex items-center gap-2">
<span class="material-symbols-outlined text-sm">add_circle</span> New Deposit
</button>
<button onclick="openWithdrawModal()" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 flex items-center gap-2">
<span class="material-symbols-outlined text-sm">remove_circle</span> New Withdrawal
</button>
</div>

<!-- Transactions Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Recent Transactions</h3>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">Receipt No.</th>
<th class="px-4 py-3 text-sm font-semibold">Member</th>
<th class="px-4 py-3 text-sm font-semibold">Type</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Amount</th>
<th class="px-4 py-3 text-sm font-semibold">Payment Method</th>
<th class="px-4 py-3 text-sm font-semibold">Date</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($transactions as $trans): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($trans['receipt_number']); ?></td>
<td class="px-4 py-3 text-sm">
<div>
<p class="font-medium"><?php echo htmlspecialchars($trans['member_name']); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($trans['member_number']); ?></p>
</div>
</td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold <?php echo $trans['deposit_type'] == 'deposit' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
<?php echo $trans['deposit_type'] == 'deposit' ? 'DEPOSIT' : 'WITHDRAWAL'; ?>
</span>
</td>
<td class="px-4 py-3 text-right font-semibold <?php echo $trans['deposit_type'] == 'deposit' ? 'text-green-600' : 'text-red-600'; ?>">
Tsh <?php echo number_format($trans['amount'], 2); ?>
</td>
<td class="px-4 py-3 text-sm capitalize"><?php echo str_replace('_', ' ', $trans['payment_method']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y', strtotime($trans['deposit_date'])); ?></td>
<td class="px-4 py-3 text-center">
<div class="flex items-center justify-center gap-2">
<a href="?view=<?php echo $trans['id']; ?>" class="text-blue-600 hover:bg-gray-100 p-1 rounded"><span class="material-symbols-outlined text-sm">visibility</span></a>
<a href="?delete=<?php echo $trans['id']; ?>" class="text-red-600 hover:bg-gray-100 p-1 rounded delete-btn" data-name="<?php echo $trans['receipt_number']; ?>" data-href="?delete=<?php echo $trans['id']; ?>"><span class="material-symbols-outlined text-sm">delete</span></a>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($transactions) == 0): ?>
<tr>
<td colspan="7" class="text-center py-8 text-gray-500">No transactions found.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="p-4 border-t flex justify-between items-center">
<div class="text-sm text-gray-500">Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $limit, $total_transactions); ?> of <?php echo $total_transactions; ?></div>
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

<!-- Deposit Modal -->
<div id="depositModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">New Savings Deposit</h3>
<button onclick="closeDepositModal()" class="text-gray-500 hover:text-gray-700">✕</button>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="add">
<div>
<label class="block text-sm font-medium mb-1">Select Member *</label>
<select name="member_id" id="deposit_member_id" required class="w-full px-3 py-2 border rounded-lg" onchange="getMemberBalance(this.value, 'deposit')">
<option value="">-- Select Member --</option>
<?php foreach ($members as $member): ?>
<option value="<?php echo $member['id']; ?>"><?php echo htmlspecialchars($member['member_number'] . ' - ' . $member['first_name'] . ' ' . $member['last_name']); ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="bg-gray-50 p-3 rounded-lg">
<p class="text-sm text-gray-600">Current Balance: <strong id="deposit_balance_display">Tsh 0.00</strong></p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Amount *</label>
<input type="number" name="amount" step="0.01" required class="w-full px-3 py-2 border rounded-lg" placeholder="Enter amount">
</div>
<div>
<label class="block text-sm font-medium mb-1">Payment Method</label>
<select name="payment_method" class="w-full px-3 py-2 border rounded-lg">
<option value="cash">Cash</option>
<option value="bank_transfer">Bank Transfer</option>
<option value="mobile_money">Mobile Money</option>
<option value="cheque">Cheque</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Transaction Reference</label>
<input type="text" name="transaction_reference" class="w-full px-3 py-2 border rounded-lg" placeholder="Optional">
</div>
<div>
<label class="block text-sm font-medium mb-1">Notes</label>
<textarea name="notes" rows="2" class="w-full px-3 py-2 border rounded-lg" placeholder="Optional notes"></textarea>
</div>
<div class="flex justify-end gap-3 pt-4">
<button type="button" onclick="closeDepositModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
<button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">Process Deposit</button>
</div>
</form>
</div>
</div>

<!-- Withdrawal Modal -->
<div id="withdrawModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">New Withdrawal</h3>
<button onclick="closeWithdrawModal()" class="text-gray-500 hover:text-gray-700">✕</button>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="withdraw">
<div>
<label class="block text-sm font-medium mb-1">Select Member *</label>
<select name="member_id" id="withdraw_member_id" required class="w-full px-3 py-2 border rounded-lg" onchange="getMemberBalance(this.value, 'withdraw')">
<option value="">-- Select Member --</option>
<?php foreach ($members as $member): ?>
<option value="<?php echo $member['id']; ?>"><?php echo htmlspecialchars($member['member_number'] . ' - ' . $member['first_name'] . ' ' . $member['last_name']); ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="bg-gray-50 p-3 rounded-lg">
<p class="text-sm text-gray-600">Current Balance: <strong id="withdraw_balance_display">Tsh 0.00</strong></p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Amount *</label>
<input type="number" name="amount" step="0.01" required class="w-full px-3 py-2 border rounded-lg" placeholder="Enter amount">
</div>
<div>
<label class="block text-sm font-medium mb-1">Payment Method</label>
<select name="payment_method" class="w-full px-3 py-2 border rounded-lg">
<option value="cash">Cash</option>
<option value="bank_transfer">Bank Transfer</option>
<option value="mobile_money">Mobile Money</option>
<option value="cheque">Cheque</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Notes</label>
<textarea name="notes" rows="2" class="w-full px-3 py-2 border rounded-lg" placeholder="Reason for withdrawal"></textarea>
</div>
<div class="flex justify-end gap-3 pt-4">
<button type="button" onclick="closeWithdrawModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
<button type="submit" class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700">Process Withdrawal</button>
</div>
</form>
</div>
</div>

<!-- View Transaction Modal -->
<?php if ($view_transaction): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-lg w-full">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Transaction Details</h3>
<a href="savings.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<div class="p-6 space-y-4">
<div class="grid grid-cols-2 gap-4">
<div><label class="text-sm text-gray-500">Receipt Number</label><p class="font-mono font-medium"><?php echo htmlspecialchars($view_transaction['receipt_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Transaction Type</label><p><span class="px-2 py-1 rounded text-xs font-bold <?php echo $view_transaction['deposit_type'] == 'deposit' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo strtoupper($view_transaction['deposit_type']); ?></span></p></div>
<div><label class="text-sm text-gray-500">Member Name</label><p class="font-medium"><?php echo htmlspecialchars($view_transaction['member_name']); ?></p></div>
<div><label class="text-sm text-gray-500">Member Number</label><p><?php echo htmlspecialchars($view_transaction['member_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Phone</label><p><?php echo htmlspecialchars($view_transaction['phone'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Email</label><p><?php echo htmlspecialchars($view_transaction['email'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Amount</label><p class="font-bold text-lg <?php echo $view_transaction['deposit_type'] == 'deposit' ? 'text-green-600' : 'text-red-600'; ?>">Tsh <?php echo number_format($view_transaction['amount'], 2); ?></p></div>
<div><label class="text-sm text-gray-500">Payment Method</label><p class="capitalize"><?php echo str_replace('_', ' ', $view_transaction['payment_method']); ?></p></div>
<div><label class="text-sm text-gray-500">Transaction Reference</label><p><?php echo htmlspecialchars($view_transaction['transaction_reference'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Date</label><p><?php echo date('d/m/Y H:i:s', strtotime($view_transaction['created_at'])); ?></p></div>
<div><label class="text-sm text-gray-500">Recorded By</label><p><?php echo htmlspecialchars($user_fullname); ?></p></div>
<div class="col-span-2"><label class="text-sm text-gray-500">Notes</label><p><?php echo nl2br(htmlspecialchars($view_transaction['notes'] ?? '-')); ?></p></div>
</div>
<div class="flex justify-end gap-3 pt-4 border-t">
<button onclick="window.print()" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700">Print Receipt</button>
<a href="savings.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
</div>
</div>
</div>
</div>
<?php endif; ?>

<script>
function changePage(page) { window.location.href = `?page=${page}`; }

// Deposit Modal
function openDepositModal() { document.getElementById('depositModal').classList.remove('hidden'); }
function closeDepositModal() { document.getElementById('depositModal').classList.add('hidden'); }

// Withdraw Modal
function openWithdrawModal() { document.getElementById('withdrawModal').classList.remove('hidden'); }
function closeWithdrawModal() { document.getElementById('withdrawModal').classList.add('hidden'); }

// Get Member Balance via AJAX
function getMemberBalance(memberId, type) {
    if (memberId) {
        fetch(`?get_balance=${memberId}`)
            .then(res => res.text())
            .then(html => {
                const match = html.match(/member_balance = (\d+(?:\.\d+)?)/);
                if (match) {
                    const balance = parseFloat(match[1]);
                    const displayElement = document.getElementById(`${type}_balance_display`);
                    if (displayElement) {
                        displayElement.innerText = `Tsh ${balance.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
                    }
                }
            })
            .catch(err => console.error('Error fetching balance:', err));
    }
}

// Delete confirmation with SweetAlert
document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const name = this.getAttribute('data-name');
        const href = this.getAttribute('data-href');
        
        Swal.fire({
            title: 'Delete Transaction?',
            text: `Are you sure you want to delete transaction ${name}?`,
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
        closeDepositModal();
        closeWithdrawModal();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>