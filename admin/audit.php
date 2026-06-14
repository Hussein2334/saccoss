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

// Handle Clear Logs (Admin only)
if (isset($_GET['clear']) && $_GET['clear'] == 'all') {
    $stmt = $conn->prepare("DELETE FROM activity_logs WHERE timestamp < DATE_SUB(NOW(), INTERVAL 90 DAY)");
    $stmt->execute();
    $_SESSION['swal_success'] = 'Old logs cleared successfully (kept last 90 days)';
    header("Location: audit.php");
    exit();
}

// Handle Delete Single Log
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM activity_logs WHERE id = ?");
    $stmt->execute([$id]);
    $_SESSION['swal_success'] = 'Log entry deleted successfully';
    header("Location: audit.php");
    exit();
}

// Get single log for AJAX view
if (isset($_GET['get_log'])) {
    header('Content-Type: application/json');
    $id = $_GET['get_log'];
    $stmt = $conn->prepare("SELECT al.*, u.username, u.full_name, u.role FROM activity_logs al LEFT JOIN users u ON al.user_id = u.id WHERE al.id = ?");
    $stmt->execute([$id]);
    $log = $stmt->fetch();
    echo json_encode(['success' => true, 'log' => $log]);
    exit();
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filter parameters
$action_filter = isset($_GET['action']) ? $_GET['action'] : 'all';
$user_filter = isset($_GET['user']) ? $_GET['user'] : 'all';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// Build query with filters
$query = "SELECT al.*, u.username, u.full_name, u.role 
          FROM activity_logs al 
          LEFT JOIN users u ON al.user_id = u.id 
          WHERE DATE(al.timestamp) BETWEEN :date_from AND :date_to";
$params = [':date_from' => $date_from, ':date_to' => $date_to];

if ($action_filter != 'all') {
    $query .= " AND al.action = :action";
    $params[':action'] = $action_filter;
}

if ($user_filter != 'all') {
    $query .= " AND al.user_id = :user_id";
    $params[':user_id'] = $user_filter;
}

// Get total count for pagination
$countQuery = str_replace("SELECT al.*, u.username, u.full_name, u.role", "SELECT COUNT(*) as total", $query);
$stmt = $conn->prepare($countQuery);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$total_logs = $stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_logs / $limit);

// Get paginated results
$query .= " ORDER BY al.timestamp DESC LIMIT :limit OFFSET :offset";
$stmt = $conn->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

// Get statistics
$stmt = $conn->query("SELECT COUNT(*) as total FROM activity_logs");
$total_activities = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM activity_logs WHERE DATE(timestamp) = CURDATE()");
$today_activities = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM activity_logs WHERE action = 'login'");
$login_count = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM activity_logs WHERE action = 'logout'");
$logout_count = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(DISTINCT user_id) as total FROM activity_logs WHERE user_id IS NOT NULL");
$active_users = $stmt->fetch()['total'] ?? 0;

// Get unique actions for filter
$stmt = $conn->query("SELECT DISTINCT action FROM activity_logs ORDER BY action");
$actions = $stmt->fetchAll();

// Get users for filter
$stmt = $conn->query("SELECT DISTINCT u.id, u.username, u.full_name FROM users u JOIN activity_logs al ON u.id = al.user_id ORDER BY u.full_name");
$users = $stmt->fetchAll();

// Export to CSV
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="audit_logs_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'User', 'Action', 'Details', 'IP Address', 'User Agent', 'Timestamp']);
    
    $exportQuery = "SELECT al.*, u.username, u.full_name FROM activity_logs al LEFT JOIN users u ON al.user_id = u.id WHERE DATE(al.timestamp) BETWEEN :date_from AND :date_to";
    $exportParams = [':date_from' => $date_from, ':date_to' => $date_to];
    
    if ($action_filter != 'all') {
        $exportQuery .= " AND al.action = :action";
        $exportParams[':action'] = $action_filter;
    }
    if ($user_filter != 'all') {
        $exportQuery .= " AND al.user_id = :user_id";
        $exportParams[':user_id'] = $user_filter;
    }
    $exportQuery .= " ORDER BY al.timestamp DESC";
    
    $stmt = $conn->prepare($exportQuery);
    foreach ($exportParams as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $exportData = $stmt->fetchAll();
    
    foreach ($exportData as $row) {
        fputcsv($output, [
            $row['id'],
            $row['username'] . ' (' . ($row['full_name'] ?? 'System') . ')',
            $row['action'],
            strip_tags($row['details']),
            $row['ip_address'],
            substr($row['user_agent'], 0, 100),
            $row['timestamp']
        ]);
    }
    fclose($output);
    exit();
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Audit Logs | SACCOS MS';
?>

<!-- SweetAlert Messages -->
<?php if (isset($_SESSION['swal_success'])): ?>
<script>
Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', timer: 2000, showConfirmButton: false });
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<main class="lg:ml-[280px] w-full lg:w-[calc(100%-280px)] min-h-screen overflow-y-auto">
<header class="sticky top-0 lg:fixed lg:right-0 lg:w-[calc(100%-280px)] h-16 bg-white border-b flex justify-between items-center px-6 z-40">
<div class="flex items-center flex-1">
<h1 class="text-xl font-bold">Audit Logs</h1>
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
<p class="text-sm text-gray-500 mb-2 uppercase">Total Activities</p>
<h2 class="text-2xl font-bold"><?php echo number_format($total_activities); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Today's Activities</p>
<h2 class="text-2xl font-bold"><?php echo number_format($today_activities); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Logins</p>
<h2 class="text-2xl font-bold"><?php echo number_format($login_count); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-orange-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Total Logouts</p>
<h2 class="text-2xl font-bold"><?php echo number_format($logout_count); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-indigo-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Active Users</p>
<h2 class="text-2xl font-bold"><?php echo number_format($active_users); ?></h2>
</div>
</div>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Filter Logs</h3>
<form method="GET" action="" class="grid grid-cols-1 md:grid-cols-5 gap-4">
<input type="hidden" name="type" value="audit">
<div>
<label class="block text-sm font-medium mb-1">Date From</label>
<input type="date" name="date_from" value="<?php echo $date_from; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Date To</label>
<input type="date" name="date_to" value="<?php echo $date_to; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Action Type</label>
<select name="action" class="w-full px-3 py-2 border rounded-lg">
<option value="all">All Actions</option>
<?php foreach ($actions as $action): ?>
<option value="<?php echo htmlspecialchars($action['action']); ?>" <?php echo $action_filter == $action['action'] ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $action['action'])); ?></option>
<?php endforeach; ?>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">User</label>
<select name="user" class="w-full px-3 py-2 border rounded-lg">
<option value="all">All Users</option>
<?php foreach ($users as $user): ?>
<option value="<?php echo $user['id']; ?>" <?php echo $user_filter == $user['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="flex items-end gap-2">
<button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 flex-1">Apply Filter</button>
<a href="?type=audit&export=csv&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&action=<?php echo $action_filter; ?>&user=<?php echo $user_filter; ?>" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 text-center">Export CSV</a>
<?php if ($user_role_display == 'System Administrator'): ?>
<button type="button" onclick="clearLogs()" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700">Clear Old Logs</button>
<?php endif; ?>
</div>
</form>
</div>

<!-- Audit Logs Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b">
<h3 class="font-bold text-lg">Activity Logs</h3>
<p class="text-sm text-gray-500">Showing <?php echo count($logs); ?> of <?php echo $total_logs; ?> records</p>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">ID</th>
<th class="px-4 py-3 text-sm font-semibold">User</th>
<th class="px-4 py-3 text-sm font-semibold">Action</th>
<th class="px-4 py-3 text-sm font-semibold">Details</th>
<th class="px-4 py-3 text-sm font-semibold">IP Address</th>
<th class="px-4 py-3 text-sm font-semibold">Timestamp</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($logs as $log): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono">#<?php echo $log['id']; ?></td>
<td class="px-4 py-3 text-sm">
<div>
<p class="font-medium"><?php echo htmlspecialchars($log['username'] ?? 'System'); ?></p>
<p class="text-xs text-gray-500"><?php echo htmlspecialchars($log['full_name'] ?? 'System User'); ?></p>
</div>
</td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php 
    $action = $log['action'];
    if (strpos($action, 'login') !== false) echo 'bg-green-100 text-green-700';
    elseif (strpos($action, 'logout') !== false) echo 'bg-gray-100 text-gray-700';
    elseif (strpos($action, 'add') !== false) echo 'bg-blue-100 text-blue-700';
    elseif (strpos($action, 'edit') !== false || strpos($action, 'update') !== false) echo 'bg-yellow-100 text-yellow-700';
    elseif (strpos($action, 'delete') !== false) echo 'bg-red-100 text-red-700';
    else echo 'bg-purple-100 text-purple-700';
    ?>">
    <?php echo ucfirst(str_replace('_', ' ', $action)); ?>
</span>
</td>
<td class="px-4 py-3 text-sm max-w-md">
<div class="truncate max-w-xs" title="<?php echo htmlspecialchars($log['details']); ?>">
<?php echo htmlspecialchars(substr($log['details'], 0, 80)) . (strlen($log['details']) > 80 ? '...' : ''); ?>
</div>
</td>
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($log['ip_address'] ?? '-'); ?></td>
<td class="px-4 py-3 text-sm"><?php echo date('d/m/Y H:i:s', strtotime($log['timestamp'])); ?></td>
<td class="px-4 py-3 text-center">
<button onclick="viewLog(<?php echo $log['id']; ?>)" class="text-blue-600 hover:bg-gray-100 p-1 rounded" title="View Details">
<span class="material-symbols-outlined text-sm">visibility</span>
</button>
<?php if ($user_role_display == 'System Administrator'): ?>
<button onclick="deleteLog(<?php echo $log['id']; ?>)" class="text-red-600 hover:bg-gray-100 p-1 rounded" title="Delete">
<span class="material-symbols-outlined text-sm">delete</span>
</button>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($logs) == 0): ?>
<tr>
<td colspan="7" class="text-center py-8 text-gray-500">No audit logs found for the selected criteria.</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="p-4 border-t flex justify-between items-center">
<div class="text-sm text-gray-500">Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $limit, $total_logs); ?> of <?php echo $total_logs; ?> records</div>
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

<!-- View Log Modal -->
<div id="viewLogModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Log Details</h3>
<button onclick="closeViewModal()" class="text-gray-500 hover:text-gray-700">✕</button>
</div>
<div class="p-6 space-y-4" id="logDetails">
<!-- Log details will be loaded here -->
</div>
</div>
</div>

<script>
function changePage(page) {
    let url = `?type=audit&page=${page}&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&action=<?php echo $action_filter; ?>&user=<?php echo $user_filter; ?>`;
    window.location.href = url;
}

// View Log Details
function viewLog(id) {
    fetch(`?get_log=${id}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const log = data.log;
                document.getElementById('logDetails').innerHTML = `
                    <div class="grid grid-cols-2 gap-4">
                        <div><label class="text-sm text-gray-500">Log ID</label><p class="font-mono font-medium">#${log.id}</p></div>
                        <div><label class="text-sm text-gray-500">Timestamp</label><p>${new Date(log.timestamp).toLocaleString()}</p></div>
                        <div><label class="text-sm text-gray-500">User</label><p class="font-medium">${escapeHtml(log.username || 'System')} (${escapeHtml(log.full_name || 'System User')})</p></div>
                        <div><label class="text-sm text-gray-500">Role</label><p>${escapeHtml(log.role || 'N/A')}</p></div>
                        <div><label class="text-sm text-gray-500">Action</label><p><span class="px-2 py-1 rounded text-xs font-bold bg-blue-100 text-blue-700">${escapeHtml(log.action)}</span></p></div>
                        <div><label class="text-sm text-gray-500">IP Address</label><p class="font-mono">${escapeHtml(log.ip_address || '-')}</p></div>
                        <div class="col-span-2"><label class="text-sm text-gray-500">Details</label><div class="bg-gray-50 p-3 rounded-lg mt-1">${escapeHtml(log.details)}</div></div>
                        <div class="col-span-2"><label class="text-sm text-gray-500">User Agent</label><div class="bg-gray-50 p-3 rounded-lg mt-1 text-xs break-all">${escapeHtml(log.user_agent || '-')}</div></div>
                    </div>
                    <div class="flex justify-end gap-3 pt-4 border-t">
                        <button onclick="closeViewModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</button>
                    </div>
                `;
                document.getElementById('viewLogModal').classList.remove('hidden');
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: data.message });
            }
        });
}

function closeViewModal() {
    document.getElementById('viewLogModal').classList.add('hidden');
}

// Delete Single Log
function deleteLog(id) {
    Swal.fire({
        title: 'Delete Log Entry?',
        text: 'Are you sure you want to delete this log entry? This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = `?delete=${id}`;
        }
    });
}

// Clear Old Logs
function clearLogs() {
    Swal.fire({
        title: 'Clear Old Logs?',
        html: 'This will delete all logs older than 90 days.<br><strong>This action cannot be undone!</strong>',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, clear old logs',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = '?clear=all';
        }
    });
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Close modal on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeViewModal();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>