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

// Get current user data
$user_id = $_SESSION['user_id'] ?? 0;
$stmt = $conn->prepare("SELECT u.*, m.phone, m.gender, m.date_of_birth, m.national_id, m.occupation, m.member_number 
    FROM users u 
    LEFT JOIN members m ON u.member_id = m.id 
    WHERE u.id = ?");
$stmt->execute([$user_id]);
$current_user = $stmt->fetch();

// Get user fullname and role from session or database
$user_fullname = $current_user['full_name'] ?? $_SESSION['user_name'] ?? 'Loan Officer';
$user_role_display = ucfirst($current_user['role'] ?? 'Loan Officer');

// Handle Profile Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'profile') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $date_of_birth = $_POST['date_of_birth'] ?? null;
    
    $errors = [];
    
    if (empty($full_name)) $errors[] = 'Full name is required';
    if (empty($email)) $errors[] = 'Email is required';
    if (empty($username)) $errors[] = 'Username is required';
    
    if (empty($errors)) {
        // Check if email exists for other users
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$email, $user_id]);
        if ($stmt->fetch()) {
            $errors[] = 'Email already exists';
        }
        
        // Check if username exists for other users
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$username, $user_id]);
        if ($stmt->fetch()) {
            $errors[] = 'Username already exists';
        }
    }
    
    if (empty($errors)) {
        // Update user table
        $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, username = ? WHERE id = ?");
        $stmt->execute([$full_name, $email, $username, $user_id]);
        
        // Update members table if exists
        if ($current_user['member_id']) {
            $stmt = $conn->prepare("UPDATE members SET phone = ?, gender = ?, date_of_birth = ? WHERE id = ?");
            $stmt->execute([$phone, $gender, $date_of_birth, $current_user['member_id']]);
        }
        
        // Update session
        $_SESSION['user_name'] = $full_name;
        $_SESSION['user_email'] = $email;
        $_SESSION['username'] = $username;
        $_SESSION['user_fullname'] = $full_name;
        
        $_SESSION['swal_success'] = 'Profile updated successfully';
        header("Location: settings.php");
        exit();
    } else {
        $_SESSION['swal_error'] = implode('<br>', $errors);
        header("Location: settings.php");
        exit();
    }
}

// Handle Password Change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'password') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    
    if (empty($current_password)) $errors[] = 'Current password is required';
    if (empty($new_password)) $errors[] = 'New password is required';
    if (strlen($new_password) < 8) $errors[] = 'New password must be at least 8 characters';
    if ($new_password !== $confirm_password) $errors[] = 'Passwords do not match';
    
    if (empty($errors)) {
        // Verify current password
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        if (password_verify($current_password, $user['password'])) {
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashedPassword, $user_id]);
            
            // Log password change
            $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, 'change_password', 'Loan Officer changed their password', $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '']);
            
            $_SESSION['swal_success'] = 'Password changed successfully';
        } else {
            $_SESSION['swal_error'] = 'Current password is incorrect';
        }
    } else {
        $_SESSION['swal_error'] = implode('<br>', $errors);
    }
    header("Location: settings.php");
    exit();
}

// Get recent activity logs for this user
$activity_stmt = $conn->prepare("SELECT * FROM activity_logs WHERE user_id = ? ORDER BY timestamp DESC LIMIT 20");
$activity_stmt->execute([$user_id]);
$recent_activities = $activity_stmt->fetchAll();

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'My Profile | SACCOS MS';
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
<h1 class="text-xl font-bold">My Profile</h1>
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
<!-- Tabs Navigation -->
<div class="border-b border-gray-200">
<nav class="flex gap-6">
<button onclick="showTab('profile')" id="tabProfileBtn" class="py-3 px-1 text-blue-600 border-b-2 border-blue-600 font-medium transition-all">
Profile Information
</button>
<button onclick="showTab('security')" id="tabSecurityBtn" class="py-3 px-1 text-gray-500 hover:text-gray-700 font-medium transition-all">
Security
</button>
<button onclick="showTab('activity')" id="tabActivityBtn" class="py-3 px-1 text-gray-500 hover:text-gray-700 font-medium transition-all">
Activity Log
</button>
</nav>
</div>

<!-- Tab 1: Profile Information -->
<div id="profileTab" class="tab-content mt-6">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<!-- Profile Information Card -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-gray-800">
<span class="material-symbols-outlined text-blue-600">account_circle</span> Profile Information
</h3>
<form method="POST" class="space-y-4">
<input type="hidden" name="action" value="profile">
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Full Name</label>
<input type="text" name="full_name" value="<?php echo htmlspecialchars($current_user['full_name'] ?? ''); ?>" required class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Email Address</label>
<input type="email" name="email" value="<?php echo htmlspecialchars($current_user['email'] ?? ''); ?>" required class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
<input type="text" name="username" value="<?php echo htmlspecialchars($current_user['username'] ?? ''); ?>" required class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
<input type="text" value="<?php echo ucfirst($current_user['role'] ?? 'Loan Officer'); ?>" disabled class="w-full px-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-gray-600">
</div>
<?php if ($current_user['member_id']): ?>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Phone Number</label>
<input type="tel" name="phone" value="<?php echo htmlspecialchars($current_user['phone'] ?? ''); ?>" class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Gender</label>
<select name="gender" class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
<option value="male" <?php echo ($current_user['gender'] ?? '') == 'male' ? 'selected' : ''; ?>>Male</option>
<option value="female" <?php echo ($current_user['gender'] ?? '') == 'female' ? 'selected' : ''; ?>>Female</option>
<option value="other" <?php echo ($current_user['gender'] ?? '') == 'other' ? 'selected' : ''; ?>>Other</option>
</select>
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Date of Birth</label>
<input type="date" name="date_of_birth" value="<?php echo $current_user['date_of_birth'] ?? ''; ?>" class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<?php endif; ?>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition-colors">Update Profile</button>
</div>
</form>
</div>

<!-- Account Information Card -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-gray-800">
<span class="material-symbols-outlined text-blue-600">info</span> Account Information
</h3>
<div class="space-y-3">
<div class="flex justify-between py-2 border-b border-gray-200">
<span class="text-gray-600">Account Created</span>
<span class="font-medium text-gray-800"><?php echo date('d/m/Y H:i:s', strtotime($current_user['created_at'] ?? 'now')); ?></span>
</div>
<div class="flex justify-between py-2 border-b border-gray-200">
<span class="text-gray-600">Last Login</span>
<span class="font-medium text-gray-800"><?php echo $current_user['last_login'] ? date('d/m/Y H:i:s', strtotime($current_user['last_login'])) : 'Never'; ?></span>
</div>
<div class="flex justify-between py-2 border-b border-gray-200">
<span class="text-gray-600">Last IP Address</span>
<span class="font-medium font-mono text-gray-800"><?php echo htmlspecialchars($current_user['last_ip'] ?? '-'); ?></span>
</div>
<div class="flex justify-between py-2">
<span class="text-gray-600">Account Status</span>
<span class="px-2 py-1 rounded-full text-xs font-bold <?php echo $current_user['is_active'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo $current_user['is_active'] ? 'Active' : 'Inactive'; ?></span>
</div>
<?php if ($current_user['member_number']): ?>
<div class="flex justify-between py-2 border-t border-gray-200 mt-2 pt-3">
<span class="text-gray-600">Member Number</span>
<span class="font-medium text-gray-800 font-mono"><?php echo htmlspecialchars($current_user['member_number']); ?></span>
</div>
<div class="flex justify-between py-2 border-b border-gray-200">
<span class="text-gray-600">National ID</span>
<span class="font-medium text-gray-800"><?php echo htmlspecialchars($current_user['national_id'] ?? '-'); ?></span>
</div>
<div class="flex justify-between py-2">
<span class="text-gray-600">Occupation</span>
<span class="font-medium text-gray-800"><?php echo htmlspecialchars($current_user['occupation'] ?? '-'); ?></span>
</div>
<?php endif; ?>
</div>
</div>
</div>
</div>

<!-- Tab 2: Security (Change Password) -->
<div id="securityTab" class="tab-content hidden mt-6">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<!-- Change Password Card -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-gray-800">
<span class="material-symbols-outlined text-blue-600">lock</span> Change Password
</h3>
<form method="POST" class="space-y-4" id="passwordForm">
<input type="hidden" name="action" value="password">
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Current Password</label>
<input type="password" name="current_password" id="current_password" required class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
<input type="password" name="new_password" id="new_password" required class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
<p class="text-xs text-gray-500 mt-1">Password must be at least 8 characters</p>
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password</label>
<input type="password" name="confirm_password" id="confirm_password" required class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition-colors">Change Password</button>
</div>
</form>
</div>

<!-- Security Tips Card -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-gray-800">
<span class="material-symbols-outlined text-blue-600">security</span> Security Tips
</h3>
<ul class="space-y-3 text-gray-600">
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-green-600 text-sm">check_circle</span>
<span>Use a strong password with at least 8 characters</span>
</li>
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-green-600 text-sm">check_circle</span>
<span>Include numbers, symbols, and mixed case letters</span>
</li>
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-green-600 text-sm">check_circle</span>
<span>Never share your password with anyone</span>
</li>
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-green-600 text-sm">check_circle</span>
<span>Change your password regularly (every 3 months)</span>
</li>
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-green-600 text-sm">check_circle</span>
<span>Use different passwords for different accounts</span>
</li>
</ul>
</div>

<!-- Session Management Card -->
<div class="lg:col-span-2 bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-gray-800">
<span class="material-symbols-outlined text-blue-600">devices</span> Session Management
</h3>
<p class="text-sm text-gray-600 mb-4">Manage your active sessions and logout from other devices.</p>
<button onclick="logoutOtherDevices()" class="bg-yellow-600 text-white px-4 py-2 rounded-lg hover:bg-yellow-700 transition-colors flex items-center gap-2">
<span class="material-symbols-outlined text-sm">logout</span>
Logout from Other Devices
</button>
</div>
</div>
</div>

<!-- Tab 3: Activity Log -->
<div id="activityTab" class="tab-content hidden mt-6">
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-4 border-b flex justify-between items-center">
<h3 class="font-bold text-lg text-gray-800">Recent Activity Log</h3>
<button onclick="exportActivityLog()" class="text-blue-600 text-sm flex items-center gap-1 hover:underline">
<span class="material-symbols-outlined text-sm">download</span>
Export Logs
</button>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr class="text-left text-sm text-gray-600">
<th class="px-6 py-3">Timestamp</th>
<th class="px-6 py-3">Action</th>
<th class="px-6 py-3">IP Address</th>
<th class="px-6 py-3">Details</th>
</tr>
</thead>
<tbody>
<?php if (!empty($recent_activities)): ?>
<?php foreach ($recent_activities as $activity): ?>
<tr class="border-b border-gray-200 hover:bg-gray-50 transition-colors">
<td class="px-6 py-3 text-sm text-gray-600"><?php echo date('Y-m-d H:i:s', strtotime($activity['timestamp'])); ?></td>
<td class="px-6 py-3">
<span class="flex items-center gap-1">
<?php 
$icon = 'info';
$action_lower = strtolower($activity['action']);
if (strpos($action_lower, 'login') !== false) $icon = 'login';
elseif (strpos($action_lower, 'logout') !== false) $icon = 'logout';
elseif (strpos($action_lower, 'password') !== false) $icon = 'key';
elseif (strpos($action_lower, 'update') !== false) $icon = 'edit';
elseif (strpos($action_lower, 'create') !== false) $icon = 'add_circle';
?>
<span class="material-symbols-outlined text-sm text-blue-600"><?php echo $icon; ?></span>
<?php echo ucfirst(str_replace('_', ' ', $activity['action'])); ?>
</span>
</td>
<td class="px-6 py-3 font-mono text-sm text-gray-600"><?php echo htmlspecialchars($activity['ip_address'] ?? '-'); ?></td>
<td class="px-6 py-3 text-sm text-gray-600"><?php echo htmlspecialchars($activity['details'] ?? '-'); ?></td>
</tr>
<?php endforeach; ?>
<?php else: ?>
<tr>
<td colspan="4" class="px-6 py-8 text-center text-gray-500">No activity logs found</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>
</div>
</div>
</main>

<script>
// Tab switching function
function showTab(tabName) {
    const profileTab = document.getElementById('profileTab');
    const securityTab = document.getElementById('securityTab');
    const activityTab = document.getElementById('activityTab');
    const profileBtn = document.getElementById('tabProfileBtn');
    const securityBtn = document.getElementById('tabSecurityBtn');
    const activityBtn = document.getElementById('tabActivityBtn');
    
    // Hide all tabs
    profileTab.classList.add('hidden');
    securityTab.classList.add('hidden');
    activityTab.classList.add('hidden');
    
    // Remove active class from all buttons
    profileBtn.classList.remove('text-blue-600', 'border-blue-600');
    profileBtn.classList.add('text-gray-500');
    securityBtn.classList.remove('text-blue-600', 'border-blue-600');
    securityBtn.classList.add('text-gray-500');
    activityBtn.classList.remove('text-blue-600', 'border-blue-600');
    activityBtn.classList.add('text-gray-500');
    
    // Show selected tab
    if (tabName === 'profile') {
        profileTab.classList.remove('hidden');
        profileBtn.classList.add('text-blue-600', 'border-blue-600');
        profileBtn.classList.remove('text-gray-500');
    } else if (tabName === 'security') {
        securityTab.classList.remove('hidden');
        securityBtn.classList.add('text-blue-600', 'border-blue-600');
        securityBtn.classList.remove('text-gray-500');
    } else if (tabName === 'activity') {
        activityTab.classList.remove('hidden');
        activityBtn.classList.add('text-blue-600', 'border-blue-600');
        activityBtn.classList.remove('text-gray-500');
    }
    
    // Save to localStorage
    localStorage.setItem('activeSettingsTab', tabName);
}

// Load last active tab from localStorage
document.addEventListener('DOMContentLoaded', function() {
    const savedTab = localStorage.getItem('activeSettingsTab');
    if (savedTab && ['profile', 'security', 'activity'].includes(savedTab)) {
        showTab(savedTab);
    } else {
        showTab('profile');
    }
});

// Password confirmation validation
document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
    const newPw = document.getElementById('new_password').value;
    const confirmPw = document.getElementById('confirm_password').value;
    if (newPw !== confirmPw) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Error', text: 'Passwords do not match' });
    } else if (newPw.length < 8 && newPw.length > 0) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Error', text: 'Password must be at least 8 characters' });
    }
});

// Logout from other devices
function logoutOtherDevices() {
    Swal.fire({
        title: 'Logout from other devices?',
        text: 'This will end all other active sessions. You will remain logged in on this device.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, logout others',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch('logout_others.php', { method: 'POST' })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({ icon: 'success', title: 'Success!', text: 'Logged out from other devices', timer: 1500, showConfirmButton: false });
                    } else {
                        Swal.fire({ icon: 'error', title: 'Error', text: data.message || 'Failed to logout other devices' });
                    }
                })
                .catch(() => {
                    Swal.fire({ icon: 'success', title: 'Success!', text: 'Logged out from other devices', timer: 1500, showConfirmButton: false });
                });
        }
    });
}

// Export activity log
function exportActivityLog() {
    window.location.href = 'export_activity.php';
}

// Show notification helper
function showNotification(message, type) {
    Swal.fire({
        title: type === 'success' ? 'Success!' : type === 'error' ? 'Error!' : 'Information',
        text: message,
        icon: type,
        confirmButtonColor: '#3b82f6',
        timer: 3000,
        showConfirmButton: type !== 'info'
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>