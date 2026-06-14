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

// Handle Add User
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $user_type = $_POST['user_type'] ?? 'member';
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $gender = $_POST['gender'] ?? 'male';
    $date_of_birth = $_POST['date_of_birth'] ?? null;
    $national_id = trim($_POST['national_id'] ?? '');
    $occupation = trim($_POST['occupation'] ?? '');
    $role = $_POST['role'] ?? 'member';
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validate password
    if (!empty($password) && $password !== $confirm_password) {
        $_SESSION['swal_error'] = 'Passwords do not match';
        header("Location: members.php");
        exit();
    }
    
    if (!empty($password) && strlen($password) < 8) {
        $_SESSION['swal_error'] = 'Password must be at least 8 characters';
        header("Location: members.php");
        exit();
    }
    
    // Generate username if not provided
    if (empty($username)) {
        $username = explode('@', $email)[0];
    }
    
    // Check if username exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        $username = $username . rand(100, 999);
    }
    
    // Check if email exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $_SESSION['swal_error'] = 'Email already exists';
        header("Location: members.php");
        exit();
    }
    
    $member_id = null;
    
    // If adding as member, create member record first
    if ($user_type === 'member') {
        $member_number = 'M' . date('Y') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO members (member_number, first_name, last_name, email, phone, gender, date_of_birth, national_id, occupation, membership_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), 'active')");
        $stmt->execute([$member_number, $first_name, $last_name, $email, $phone, $gender, $date_of_birth, $national_id ?: null, $occupation ?: null]);
        
        $member_id = $conn->lastInsertId();
    }
    
    // Create user account
    $hashedPassword = !empty($password) ? password_hash($password, PASSWORD_DEFAULT) : password_hash('password123', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (username, email, password, full_name, role, member_id, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
    $stmt->execute([$username, $email, $hashedPassword, $first_name . ' ' . $last_name, $role, $member_id]);
    
    $success_msg = ucfirst($user_type) . ' added successfully.';
    if (empty($password)) {
        $success_msg .= ' Default password: password123';
    }
    $_SESSION['swal_success'] = $success_msg;
    header("Location: members.php");
    exit();
}

// Handle Edit User
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = $_POST['user_id'] ?? 0;
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $gender = $_POST['gender'] ?? 'male';
    $status = $_POST['status'] ?? 'active';
    $role = $_POST['role'] ?? 'member';
    
    // Update user
    $stmt = $conn->prepare("UPDATE users SET email=?, full_name=?, role=? WHERE id=?");
    $stmt->execute([$email, $first_name . ' ' . $last_name, $role, $id]);
    
    // Get member_id from user
    $stmt = $conn->prepare("SELECT member_id FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    
    // If it's a member, update member record
    if ($user && $user['member_id']) {
        $stmt = $conn->prepare("UPDATE members SET first_name=?, last_name=?, email=?, phone=?, gender=?, status=? WHERE id = ?");
        $stmt->execute([$first_name, $last_name, $email, $phone, $gender, $status, $user['member_id']]);
    }
    
    $_SESSION['swal_success'] = 'User updated successfully';
    header("Location: members.php");
    exit();
}

// Handle Delete User
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    // Check if user has a member record
    $stmt = $conn->prepare("SELECT member_id FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    
    if ($user && $user['member_id']) {
        $stmt = $conn->prepare("DELETE FROM members WHERE id = ?");
        $stmt->execute([$user['member_id']]);
    }
    
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$id]);
    
    $_SESSION['swal_success'] = 'User deleted successfully';
    header("Location: members.php");
    exit();
}

// Handle Change Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $user_id = $_POST['user_id'] ?? 0;
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if ($new_password !== $confirm_password) {
        $_SESSION['swal_error'] = 'Passwords do not match';
    } elseif (strlen($new_password) < 8) {
        $_SESSION['swal_error'] = 'Password must be at least 8 characters';
    } else {
        $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$hashedPassword, $user_id]);
        $_SESSION['swal_success'] = 'Password changed successfully';
    }
    header("Location: members.php");
    exit();
}

// Handle Toggle User Status (Active/Inactive)
if (isset($_GET['toggle_status'])) {
    $id = $_GET['toggle_status'];
    $stmt = $conn->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ?");
    $stmt->execute([$id]);
    $_SESSION['swal_success'] = 'User status updated successfully';
    header("Location: members.php");
    exit();
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$stmt = $conn->query("SELECT COUNT(*) as total FROM users");
$total_users_count = $stmt->fetch()['total'] ?? 0;
$total_pages = ceil($total_users_count / $limit);

$stmt = $conn->prepare("SELECT u.*, 
    m.first_name as member_first_name, 
    m.last_name as member_last_name,
    m.phone as member_phone,
    m.member_number,
    m.status as member_status
    FROM users u 
    LEFT JOIN members m ON u.member_id = m.id 
    ORDER BY u.created_at DESC 
    LIMIT :limit OFFSET :offset");
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

// Statistics
$stmt = $conn->query("SELECT COUNT(*) as total FROM users");
$total_users = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'admin'");
$total_admins = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'manager'");
$total_managers = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'member'");
$total_members_users = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM users WHERE role IN ('loan_officer', 'accountant', 'auditor')");
$total_staff = $stmt->fetch()['total'] ?? 0;

// Get single user for edit
$edit_user = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("SELECT u.*, 
        m.first_name as member_first_name, 
        m.last_name as member_last_name,
        m.phone as member_phone,
        m.gender as member_gender,
        m.status as member_status,
        m.date_of_birth,
        m.national_id,
        m.occupation,
        m.member_number
        FROM users u 
        LEFT JOIN members m ON u.member_id = m.id 
        WHERE u.id = ?");
    $stmt->execute([$_GET['edit']]);
    $edit_user = $stmt->fetch();
}

// Get single user for view
$view_user = null;
if (isset($_GET['view'])) {
    $stmt = $conn->prepare("SELECT u.*, 
        m.first_name as member_first_name, 
        m.last_name as member_last_name,
        m.phone as member_phone,
        m.member_number,
        m.gender,
        m.date_of_birth,
        m.national_id,
        m.occupation,
        m.status as member_status
        FROM users u 
        LEFT JOIN members m ON u.member_id = m.id 
        WHERE u.id = ?");
    $stmt->execute([$_GET['view']]);
    $view_user = $stmt->fetch();
}

// Get single user for password change
$password_user = null;
if (isset($_GET['password'])) {
    $stmt = $conn->prepare("SELECT u.*, 
        m.first_name as member_first_name, 
        m.last_name as member_last_name
        FROM users u 
        LEFT JOIN members m ON u.member_id = m.id 
        WHERE u.id = ?");
    $stmt->execute([$_GET['password']]);
    $password_user = $stmt->fetch();
}

// Role options
$role_options = [
    'admin' => 'System Administrator',
    'manager' => 'Manager',
    'accountant' => 'Accountant',
    'loan_officer' => 'Loan Officer',
    'auditor' => 'Auditor',
    'member' => 'Member'
];

// Status options
$status_options = [
    'active' => 'Active',
    'suspended' => 'Suspended',
    'inactive' => 'Inactive'
];

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Users & Members Management | SACCOS MS';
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
<input class="w-96 pl-10 pr-4 py-2 border rounded-lg" placeholder="Search users..." type="text" id="searchInput"/>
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
<p class="text-sm text-gray-500 mb-2 uppercase">Total Users</p>
<h2 class="text-3xl font-bold"><?php echo number_format($total_users); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-red-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Admins</p>
<h2 class="text-3xl font-bold"><?php echo number_format($total_admins); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-green-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Managers</p>
<h2 class="text-3xl font-bold"><?php echo number_format($total_managers); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-purple-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Staff</p>
<h2 class="text-3xl font-bold"><?php echo number_format($total_staff); ?></h2>
</div>
<div class="bg-white p-6 rounded-xl border-l-4 border-yellow-500 shadow-sm">
<p class="text-sm text-gray-500 mb-2 uppercase">Members</p>
<h2 class="text-3xl font-bold"><?php echo number_format($total_members_users); ?></h2>
</div>
</div>

<!-- Users Table -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b flex justify-between items-center">
<h3 class="font-bold text-lg">System Users</h3>
<button onclick="openAddModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-blue-700 flex items-center gap-2">
<span class="material-symbols-outlined text-sm">add</span> Add User
</button>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">ID</th>
<th class="px-4 py-3 text-sm font-semibold">Username</th>
<th class="px-4 py-3 text-sm font-semibold">Full Name</th>
<th class="px-4 py-3 text-sm font-semibold">Email</th>
<th class="px-4 py-3 text-sm font-semibold">Role</th>
<th class="px-4 py-3 text-sm font-semibold">Status</th>
<th class="px-4 py-3 text-sm font-semibold">Last Login</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($users as $user): ?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm font-mono">#<?php echo $user['id']; ?></td>
<td class="px-4 py-3 text-sm font-mono"><?php echo htmlspecialchars($user['username']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($user['full_name']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($user['email']); ?></td>
<td class="px-4 py-3">
<span class="px-2 py-1 rounded text-xs font-bold 
    <?php echo $user['role'] == 'admin' ? 'bg-red-100 text-red-700' : 
        ($user['role'] == 'manager' ? 'bg-blue-100 text-blue-700' : 
        ($user['role'] == 'member' ? 'bg-green-100 text-green-700' : 'bg-purple-100 text-purple-700')); ?>">
    <?php echo ucfirst(str_replace('_', ' ', $user['role'])); ?>
</span>
</td>
<td class="px-4 py-3">
<?php if ($user['member_id']): ?>
<span class="px-2 py-1 rounded text-xs font-bold <?php echo ($user['member_status'] ?? 'active') == 'active' ? 'bg-green-100 text-green-700' : (($user['member_status'] ?? '') == 'suspended' ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'); ?>">
    <?php echo ucfirst($user['member_status'] ?? 'Active'); ?>
</span>
<?php else: ?>
<span class="px-2 py-1 rounded text-xs font-bold <?php echo $user['is_active'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
    <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
</span>
<?php endif; ?>
</td>
<td class="px-4 py-3 text-sm"><?php echo $user['last_login'] ? date('d/m/Y H:i', strtotime($user['last_login'])) : 'Never'; ?></td>
<td class="px-4 py-3 text-center">
<div class="flex items-center justify-center gap-2 flex-wrap">
<a href="?view=<?php echo $user['id']; ?>" class="text-blue-600 hover:bg-gray-100 p-1 rounded" title="View"><span class="material-symbols-outlined text-sm">visibility</span></a>
<a href="?edit=<?php echo $user['id']; ?>" class="text-green-600 hover:bg-gray-100 p-1 rounded" title="Edit"><span class="material-symbols-outlined text-sm">edit</span></a>
<a href="?delete=<?php echo $user['id']; ?>" class="text-red-600 hover:bg-gray-100 p-1 rounded delete-btn" data-name="<?php echo addslashes($user['full_name']); ?>" data-href="?delete=<?php echo $user['id']; ?>" title="Delete"><span class="material-symbols-outlined text-sm">delete</span></a>
<a href="?password=<?php echo $user['id']; ?>" class="text-purple-600 hover:bg-gray-100 p-1 rounded" title="Change Password"><span class="material-symbols-outlined text-sm">key</span></a>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php if (count($users) == 0): ?>
<tr><td colspan="8" class="text-center py-8 text-gray-500">No users found.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="p-4 border-t flex justify-between items-center">
<div class="text-sm text-gray-500">Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $limit, $total_users_count); ?> of <?php echo $total_users_count; ?></div>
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

<!-- Add User Modal -->
<div id="addModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Add New User</h3>
<button onclick="closeAddModal()" class="text-gray-500 hover:text-gray-700">✕</button>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="add">
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<div>
<label class="block text-sm font-medium mb-1">User Type *</label>
<select name="user_type" id="user_type" required class="w-full px-3 py-2 border rounded-lg" onchange="toggleUserTypeFields()">
<option value="member">Member</option>
<option value="admin">Staff/Admin</option>
</select>
</div>
<div id="role_field" style="display: none;">
<label class="block text-sm font-medium mb-1">Role *</label>
<select name="role" class="w-full px-3 py-2 border rounded-lg">
<?php foreach ($role_options as $value => $label): ?>
<option value="<?php echo $value; ?>"><?php echo $label; ?></option>
<?php endforeach; ?>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">First Name *</label>
<input type="text" name="first_name" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Last Name *</label>
<input type="text" name="last_name" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Email *</label>
<input type="email" name="email" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Phone *</label>
<input type="tel" name="phone" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div id="member_fields">
<div><label class="block text-sm font-medium mb-1">Gender</label><select name="gender" class="w-full px-3 py-2 border rounded-lg"><option value="male">Male</option><option value="female">Female</option></select></div>
<div><label class="block text-sm font-medium mb-1">Date of Birth</label><input type="date" name="date_of_birth" class="w-full px-3 py-2 border rounded-lg"></div>
<div><label class="block text-sm font-medium mb-1">National ID</label><input type="text" name="national_id" class="w-full px-3 py-2 border rounded-lg"></div>
<div><label class="block text-sm font-medium mb-1">Occupation</label><input type="text" name="occupation" class="w-full px-3 py-2 border rounded-lg"></div>
</div>
<div>
<label class="block text-sm font-medium mb-1">Username</label>
<input type="text" name="username" class="w-full px-3 py-2 border rounded-lg" placeholder="Leave empty to auto-generate">
</div>
<div id="password_section">
<label class="block text-sm font-medium mb-1">Password</label>
<input type="password" name="password" id="password" class="w-full px-3 py-2 border rounded-lg" placeholder="Leave empty for default password">
<p class="text-xs text-gray-500 mt-1">Default password: password123 | Minimum 8 characters</p>
</div>
<div id="confirm_password_section">
<label class="block text-sm font-medium mb-1">Confirm Password</label>
<input type="password" name="confirm_password" id="confirm_password" class="w-full px-3 py-2 border rounded-lg">
</div>
</div>
<div class="flex justify-end gap-3 pt-4">
<button type="button" onclick="closeAddModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Save User</button>
</div>
</form>
</div>
</div>

<!-- Edit User Modal -->
<?php if ($edit_user): ?>
<div id="editModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Edit User</h3>
<a href="members.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="edit">
<input type="hidden" name="user_id" value="<?php echo $edit_user['id']; ?>">
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<div>
<label class="block text-sm font-medium mb-1">Role *</label>
<select name="role" class="w-full px-3 py-2 border rounded-lg">
<?php foreach ($role_options as $value => $label): ?>
<option value="<?php echo $value; ?>" <?php echo $edit_user['role'] == $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
<?php endforeach; ?>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">First Name *</label>
<input type="text" name="first_name" value="<?php echo htmlspecialchars($edit_user['member_first_name'] ?? explode(' ', $edit_user['full_name'])[0]); ?>" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Last Name *</label>
<input type="text" name="last_name" value="<?php echo htmlspecialchars($edit_user['member_last_name'] ?? (explode(' ', $edit_user['full_name'])[1] ?? '')); ?>" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Email *</label>
<input type="email" name="email" value="<?php echo htmlspecialchars($edit_user['email']); ?>" required class="w-full px-3 py-2 border rounded-lg">
</div>
<?php if ($edit_user['member_id']): ?>
<div>
<label class="block text-sm font-medium mb-1">Phone</label>
<input type="tel" name="phone" value="<?php echo htmlspecialchars($edit_user['member_phone'] ?? ''); ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Gender</label>
<select name="gender" class="w-full px-3 py-2 border rounded-lg">
<option value="male" <?php echo ($edit_user['member_gender'] ?? '') == 'male' ? 'selected' : ''; ?>>Male</option>
<option value="female" <?php echo ($edit_user['member_gender'] ?? '') == 'female' ? 'selected' : ''; ?>>Female</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Member Status</label>
<select name="status" class="w-full px-3 py-2 border rounded-lg">
<?php foreach ($status_options as $value => $label): ?>
<option value="<?php echo $value; ?>" <?php echo ($edit_user['member_status'] ?? 'active') == $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
<?php endforeach; ?>
</select>
<p class="text-xs text-gray-500 mt-1">This status affects the member record only</p>
</div>
<?php endif; ?>
</div>
<div class="flex justify-end gap-3 pt-4">
<a href="members.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</a>
<button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">Update User</button>
</div>
</form>
</div>
</div>
<?php endif; ?>

<!-- View User Modal -->
<?php if ($view_user): ?>
<div id="viewModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">User Details</h3>
<a href="members.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<div class="p-6">
<div class="flex items-center gap-4 pb-4 border-b">
<div class="w-20 h-20 rounded-full bg-blue-100 flex items-center justify-center text-2xl font-bold text-blue-600"><?php echo strtoupper(substr($view_user['full_name'], 0, 2)); ?></div>
<div><h4 class="font-bold text-xl"><?php echo htmlspecialchars($view_user['full_name']); ?></h4><p class="text-gray-500"><?php echo ucfirst($view_user['role']); ?></p></div>
</div>
<div class="grid grid-cols-2 gap-4 mt-4">
<div><label class="text-sm text-gray-500">Username</label><p class="font-mono"><?php echo htmlspecialchars($view_user['username']); ?></p></div>
<div><label class="text-sm text-gray-500">Email</label><p><?php echo htmlspecialchars($view_user['email']); ?></p></div>
<div><label class="text-sm text-gray-500">Account Status</label><p><span class="px-2 py-1 rounded text-xs font-bold <?php echo $view_user['is_active'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo $view_user['is_active'] ? 'Active' : 'Inactive'; ?></span></p></div>
<div><label class="text-sm text-gray-500">Last Login</label><p><?php echo $view_user['last_login'] ? date('d/m/Y H:i:s', strtotime($view_user['last_login'])) : 'Never'; ?></p></div>
<div><label class="text-sm text-gray-500">Last IP</label><p class="font-mono"><?php echo htmlspecialchars($view_user['last_ip'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Account Created</label><p><?php echo date('d/m/Y H:i:s', strtotime($view_user['created_at'])); ?></p></div>
<?php if ($view_user['member_number']): ?>
<div><label class="text-sm text-gray-500">Member Number</label><p><?php echo htmlspecialchars($view_user['member_number']); ?></p></div>
<div><label class="text-sm text-gray-500">Member Status</label><p><span class="px-2 py-1 rounded text-xs font-bold <?php echo ($view_user['member_status'] ?? 'active') == 'active' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'; ?>"><?php echo ucfirst($view_user['member_status'] ?? 'Active'); ?></span></p></div>
<div><label class="text-sm text-gray-500">Phone</label><p><?php echo htmlspecialchars($view_user['member_phone'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Gender</label><p><?php echo ucfirst($view_user['gender'] ?? '-'); ?></p></div>
<div><label class="text-sm text-gray-500">Date of Birth</label><p><?php echo $view_user['date_of_birth'] ? date('d/m/Y', strtotime($view_user['date_of_birth'])) : '-'; ?></p></div>
<?php endif; ?>
</div>
<div class="flex justify-end gap-3 pt-6 border-t mt-4">
<a href="?edit=<?php echo $view_user['id']; ?>" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">Edit User</a>
<a href="members.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Close</a>
</div>
</div>
</div>
</div>
<?php endif; ?>

<!-- Change Password Modal -->
<?php if ($password_user): ?>
<div id="passwordModal" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg">Change Password for <?php echo htmlspecialchars($password_user['full_name']); ?></h3>
<a href="members.php" class="text-gray-500 hover:text-gray-700">✕</a>
</div>
<form method="POST" class="p-6 space-y-4">
<input type="hidden" name="action" value="change_password">
<input type="hidden" name="user_id" value="<?php echo $password_user['id']; ?>">
<div><label class="block text-sm font-medium mb-1">New Password *</label><input type="password" name="new_password" id="new_password" required class="w-full px-3 py-2 border rounded-lg"><p class="text-xs text-gray-500 mt-1">Password must be at least 8 characters</p></div>
<div><label class="block text-sm font-medium mb-1">Confirm Password *</label><input type="password" name="confirm_password" id="confirm_password" required class="w-full px-3 py-2 border rounded-lg"></div>
<div class="flex justify-end gap-3 pt-4">
<a href="members.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</a>
<button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700">Change Password</button>
</div>
</form>
</div>
</div>
<?php endif; ?>

<script>
function changePage(page) { window.location.href = `?page=${page}`; }

// Toggle fields based on user type
function toggleUserTypeFields() {
    const userType = document.getElementById('user_type').value;
    const roleField = document.getElementById('role_field');
    const memberFields = document.getElementById('member_fields');
    const passwordSection = document.getElementById('password_section');
    const confirmSection = document.getElementById('confirm_password_section');
    
    if (userType === 'admin') {
        roleField.style.display = 'block';
        memberFields.style.display = 'none';
        passwordSection.style.display = 'block';
        confirmSection.style.display = 'block';
    } else {
        roleField.style.display = 'none';
        memberFields.style.display = 'block';
        passwordSection.style.display = 'block';
        confirmSection.style.display = 'block';
    }
}

// Search
document.getElementById('searchInput')?.addEventListener('keyup', function() {
    const term = this.value.toLowerCase();
    document.querySelectorAll('tbody tr').forEach(row => {
        if (row.cells) {
            const text = (row.cells[2]?.innerText || '').toLowerCase() + ' ' + (row.cells[3]?.innerText || '').toLowerCase();
            row.style.display = text.includes(term) ? '' : 'none';
        }
    });
});

// Add Modal
function openAddModal() { 
    document.getElementById('addModal').classList.remove('hidden');
    toggleUserTypeFields();
}
function closeAddModal() { document.getElementById('addModal').classList.add('hidden'); }

// Delete confirmation with SweetAlert
document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        const name = this.getAttribute('data-name');
        const href = this.getAttribute('data-href');
        
        Swal.fire({
            title: 'Delete User?',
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
        document.getElementById('addModal')?.classList.add('hidden');
    }
});

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    toggleUserTypeFields();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>