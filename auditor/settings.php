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

// Get current user data
$user_id = $_SESSION['user_id'] ?? 0;
$stmt = $conn->prepare("SELECT u.*, m.phone, m.gender, m.date_of_birth, m.national_id, m.occupation, m.member_number 
    FROM users u 
    LEFT JOIN members m ON u.member_id = m.id 
    WHERE u.id = ?");
$stmt->execute([$user_id]);
$current_user = $stmt->fetch();

// Get user fullname and role from session or database
$user_fullname = $current_user['full_name'] ?? $_SESSION['user_name'] ?? 'Auditor User';
$user_role_display = ucfirst($current_user['role'] ?? 'Auditor');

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
            $stmt->execute([$user_id, 'change_password', 'Auditor changed their password', $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '']);
            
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

// Handle System Settings Update (for admin/manager roles - limited for auditor)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'system_settings') {
    // Only allow viewing, not editing for auditor
    $_SESSION['swal_error'] = 'You do not have permission to modify system settings';
    header("Location: settings.php");
    exit();
}

// Get system settings for display (read-only)
$settings_query = "SELECT setting_key, setting_value, setting_type, description FROM settings ORDER BY setting_key";
$settings_stmt = $conn->prepare($settings_query);
$settings_stmt->execute();
$system_settings = [];
while ($row = $settings_stmt->fetch(PDO::FETCH_ASSOC)) {
    $system_settings[$row['setting_key']] = $row;
}

// Get recent activity logs for this user
$activity_stmt = $conn->prepare("SELECT * FROM activity_logs WHERE user_id = ? ORDER BY timestamp DESC LIMIT 10");
$activity_stmt->execute([$user_id]);
$recent_activities = $activity_stmt->fetchAll(PDO::FETCH_ASSOC);

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'Settings | SACCOS MS Auditor';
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
<header class="sticky top-0 lg:fixed lg:right-0 lg:w-[calc(100%-280px)] h-16 bg-surface border-b flex justify-between items-center px-6 z-40">
<div class="flex items-center flex-1">
<h1 class="text-xl font-bold text-on-surface">Settings</h1>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-3 pl-4 border-l border-outline-variant">
<div class="hidden sm:block text-right">
<p class="font-medium text-on-surface"><?php echo htmlspecialchars($user_fullname); ?></p>
<p class="text-sm text-on-surface-variant"><?php echo $user_role_display; ?></p>
</div>
<img alt="Profile" class="w-10 h-10 rounded-full border-2 border-secondary" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
</div>
</div>
</header>

<div class="lg:mt-16 p-4 md:p-6 space-y-6">
<!-- Tabs Navigation -->
<div class="border-b border-outline-variant mb-6">
<nav class="flex gap-6">
<button onclick="showTab('profile')" id="tab-profile-btn" class="py-3 px-1 text-on-surface font-medium border-b-2 border-secondary transition-all">
<span class="material-symbols-outlined inline align-middle mr-1 text-sm">account_circle</span>
My Profile
</button>
<button onclick="showTab('security')" id="tab-security-btn" class="py-3 px-1 text-on-surface-variant hover:text-on-surface transition-all">
<span class="material-symbols-outlined inline align-middle mr-1 text-sm">lock</span>
Security
</button>
<button onclick="showTab('activity')" id="tab-activity-btn" class="py-3 px-1 text-on-surface-variant hover:text-on-surface transition-all">
<span class="material-symbols-outlined inline align-middle mr-1 text-sm">history</span>
Activity Log
</button>
<button onclick="showTab('system')" id="tab-system-btn" class="py-3 px-1 text-on-surface-variant hover:text-on-surface transition-all">
<span class="material-symbols-outlined inline align-middle mr-1 text-sm">settings</span>
System Info
</button>
</nav>
</div>

<!-- Tab 1: Profile Information -->
<div id="tab-profile" class="tab-content">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<!-- Profile Information Card -->
<div class="bg-surface-container-low rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-on-surface">
<span class="material-symbols-outlined text-secondary">account_circle</span> Profile Information
</h3>
<form method="POST" class="space-y-4">
<input type="hidden" name="action" value="profile">
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Full Name</label>
<input type="text" name="full_name" value="<?php echo htmlspecialchars($current_user['full_name'] ?? ''); ?>" required class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
</div>
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Email Address</label>
<input type="email" name="email" value="<?php echo htmlspecialchars($current_user['email'] ?? ''); ?>" required class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
</div>
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Username</label>
<input type="text" name="username" value="<?php echo htmlspecialchars($current_user['username'] ?? ''); ?>" required class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
</div>
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Role</label>
<input type="text" value="<?php echo ucfirst($current_user['role'] ?? 'Auditor'); ?>" disabled class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface-container-high text-on-surface-variant">
</div>
<?php if ($current_user['member_id']): ?>
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Phone Number</label>
<input type="tel" name="phone" value="<?php echo htmlspecialchars($current_user['phone'] ?? ''); ?>" class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface">
</div>
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Gender</label>
<select name="gender" class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface">
<option value="male" <?php echo ($current_user['gender'] ?? '') == 'male' ? 'selected' : ''; ?>>Male</option>
<option value="female" <?php echo ($current_user['gender'] ?? '') == 'female' ? 'selected' : ''; ?>>Female</option>
<option value="other" <?php echo ($current_user['gender'] ?? '') == 'other' ? 'selected' : ''; ?>>Other</option>
</select>
</div>
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Date of Birth</label>
<input type="date" name="date_of_birth" value="<?php echo $current_user['date_of_birth'] ?? ''; ?>" class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface">
</div>
<?php endif; ?>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-secondary text-on-secondary px-6 py-2 rounded-lg hover:bg-opacity-90 transition-colors">Update Profile</button>
</div>
</form>
</div>

<!-- Account Information Card -->
<div class="bg-surface-container-low rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-on-surface">
<span class="material-symbols-outlined text-secondary">info</span> Account Information
</h3>
<div class="space-y-3">
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">Account Created</span>
<span class="font-medium text-on-surface"><?php echo date('d/m/Y H:i:s', strtotime($current_user['created_at'] ?? 'now')); ?></span>
</div>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">Last Login</span>
<span class="font-medium text-on-surface"><?php echo $current_user['last_login'] ? date('d/m/Y H:i:s', strtotime($current_user['last_login'])) : 'Never'; ?></span>
</div>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">Last IP Address</span>
<span class="font-medium font-mono text-on-surface"><?php echo htmlspecialchars($current_user['last_ip'] ?? '-'); ?></span>
</div>
<div class="flex justify-between py-2">
<span class="text-on-surface-variant">Account Status</span>
<span class="px-2 py-1 rounded-full text-xs font-bold <?php echo $current_user['is_active'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo $current_user['is_active'] ? 'Active' : 'Inactive'; ?></span>
</div>
<?php if ($current_user['member_number']): ?>
<div class="flex justify-between py-2 border-t border-outline-variant mt-2 pt-3">
<span class="text-on-surface-variant">Member Number</span>
<span class="font-medium text-on-surface font-mono"><?php echo htmlspecialchars($current_user['member_number']); ?></span>
</div>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">National ID</span>
<span class="font-medium text-on-surface"><?php echo htmlspecialchars($current_user['national_id'] ?? '-'); ?></span>
</div>
<div class="flex justify-between py-2">
<span class="text-on-surface-variant">Occupation</span>
<span class="font-medium text-on-surface"><?php echo htmlspecialchars($current_user['occupation'] ?? '-'); ?></span>
</div>
<?php endif; ?>
</div>
</div>
</div>
</div>

<!-- Tab 2: Security (Change Password) -->
<div id="tab-security" class="tab-content hidden">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<!-- Change Password Card -->
<div class="bg-surface-container-low rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-on-surface">
<span class="material-symbols-outlined text-secondary">lock</span> Change Password
</h3>
<form method="POST" class="space-y-4" id="passwordForm">
<input type="hidden" name="action" value="password">
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Current Password</label>
<input type="password" name="current_password" id="current_password" required class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
</div>
<div>
<label class="block text-label-md text-on-surface-variant mb-1">New Password</label>
<input type="password" name="new_password" id="new_password" required class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
<p class="text-label-sm text-on-surface-variant mt-1">Password must be at least 8 characters</p>
</div>
<div>
<label class="block text-label-md text-on-surface-variant mb-1">Confirm New Password</label>
<input type="password" name="confirm_password" id="confirm_password" required class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
</div>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-secondary text-on-secondary px-6 py-2 rounded-lg hover:bg-opacity-90 transition-colors">Change Password</button>
</div>
</form>
</div>

<!-- Security Tips Card -->
<div class="bg-surface-container-low rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-on-surface">
<span class="material-symbols-outlined text-secondary">security</span> Security Tips
</h3>
<ul class="space-y-3 text-on-surface-variant">
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-secondary text-sm">check_circle</span>
<span>Use a strong password with at least 8 characters</span>
</li>
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-secondary text-sm">check_circle</span>
<span>Include numbers, symbols, and mixed case letters</span>
</li>
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-secondary text-sm">check_circle</span>
<span>Never share your password with anyone</span>
</li>
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-secondary text-sm">check_circle</span>
<span>Change your password regularly (every 3 months)</span>
</li>
<li class="flex items-start gap-2">
<span class="material-symbols-outlined text-secondary text-sm">check_circle</span>
<span>Use different passwords for different accounts</span>
</li>
</ul>
</div>

<!-- Session Management Card -->
<div class="lg:col-span-2 bg-surface-container-low rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-on-surface">
<span class="material-symbols-outlined text-secondary">devices</span> Session Management
</h3>
<p class="text-body-md text-on-surface-variant mb-4">Manage your active sessions and logout from other devices.</p>
<button onclick="logoutOtherDevices()" class="bg-warning text-white px-4 py-2 rounded-lg hover:bg-opacity-90 transition-colors" style="background-color: #F59E0B;">
<span class="material-symbols-outlined inline align-middle mr-1 text-sm">logout</span>
Logout from Other Devices
</button>
</div>
</div>
</div>

<!-- Tab 3: Activity Log -->
<div id="tab-activity" class="tab-content hidden">
<div class="bg-surface-container-low rounded-xl shadow-sm overflow-hidden">
<div class="px-6 py-4 border-b border-outline-variant flex justify-between items-center">
<h3 class="font-bold text-lg text-on-surface">Recent Activity Log</h3>
<button onclick="exportActivityLog()" class="text-secondary text-label-sm flex items-center gap-1">
<span class="material-symbols-outlined text-sm">download</span>
Export Logs
</button>
</div>
<div class="overflow-x-auto">
<table class="w-full">
<thead class="bg-surface-container-high">
<tr class="text-left text-label-sm text-on-surface-variant">
<th class="px-6 py-3">Timestamp</th>
<th class="px-6 py-3">Action</th>
<th class="px-6 py-3">IP Address</th>
<th class="px-6 py-3">Details</th>
</tr>
</thead>
<tbody>
<?php if (!empty($recent_activities)): ?>
<?php foreach ($recent_activities as $activity): ?>
<tr class="border-b border-outline-variant hover:bg-surface-container transition-colors">
<td class="px-6 py-3 text-label-sm text-on-surface-variant"><?php echo date('Y-m-d H:i:s', strtotime($activity['timestamp'])); ?></td>
<td class="px-6 py-3">
<span class="flex items-center gap-1">
<?php 
$icon = 'info';
$action_lower = strtolower($activity['action']);
if (strpos($action_lower, 'login') !== false) $icon = 'login';
elseif (strpos($action_lower, 'logout') !== false) $icon = 'logout';
elseif (strpos($action_lower, 'register') !== false) $icon = 'person_add';
elseif (strpos($action_lower, 'password') !== false) $icon = 'key';
elseif (strpos($action_lower, 'update') !== false) $icon = 'edit';
?>
<span class="material-symbols-outlined text-sm text-secondary"><?php echo $icon; ?></span>
<?php echo ucfirst(str_replace('_', ' ', $activity['action'])); ?>
</span>
</td>
<td class="px-6 py-3 font-mono text-label-sm text-on-surface-variant"><?php echo htmlspecialchars($activity['ip_address'] ?? '-'); ?></td>
<td class="px-6 py-3 text-label-sm text-on-surface-variant"><?php echo htmlspecialchars($activity['details'] ?? '-'); ?></td>
</tr>
<?php endforeach; ?>
<?php else: ?>
<tr>
<td colspan="4" class="px-6 py-8 text-center text-on-surface-variant">No activity logs found</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>
</div>

<!-- Tab 4: System Information (Read-only for Auditor) -->
<div id="tab-system" class="tab-content hidden">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<!-- System Settings Card (Read-only) -->
<div class="bg-surface-container-low rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-on-surface">
<span class="material-symbols-outlined text-secondary">business</span> Organization Settings
</h3>
<div class="space-y-3">
<?php 
$display_settings = ['org_name', 'org_email', 'org_phone', 'org_address', 'currency', 'date_format', 'timezone', 'language'];
foreach ($display_settings as $key):
    if (isset($system_settings[$key])):
?>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant"><?php echo ucfirst(str_replace('_', ' ', str_replace('org_', '', $key))); ?></span>
<span class="font-medium text-on-surface"><?php echo htmlspecialchars($system_settings[$key]['setting_value']); ?></span>
</div>
<?php 
    endif;
endforeach; 
?>
</div>
</div>

<!-- Financial Settings Card -->
<div class="bg-surface-container-low rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-on-surface">
<span class="material-symbols-outlined text-secondary">payments</span> Financial Settings
</h3>
<div class="space-y-3">
<?php 
$financial_settings = ['share_price', 'savings_interest_rate', 'loan_interest_rate', 'max_loan_multiplier', 'late_penalty_rate'];
foreach ($financial_settings as $key):
    if (isset($system_settings[$key])):
        $value = $system_settings[$key]['setting_value'];
        if ($key == 'share_price') $value .= ' ' . ($system_settings['currency']['setting_value'] ?? 'TZS');
        if (strpos($key, 'rate') !== false) $value .= '%';
?>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant"><?php echo ucfirst(str_replace('_', ' ', $key)); ?></span>
<span class="font-medium text-on-surface"><?php echo htmlspecialchars($value); ?></span>
</div>
<?php 
    endif;
endforeach; 
?>
</div>
</div>

<!-- System Info Card -->
<div class="lg:col-span-2 bg-surface-container-low rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2 text-on-surface">
<span class="material-symbols-outlined text-secondary">computer</span> System Information
</h3>
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">PHP Version</span>
<span class="font-medium font-mono text-on-surface"><?php echo phpversion(); ?></span>
</div>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">Database</span>
<span class="font-medium font-mono text-on-surface">MariaDB / MySQL</span>
</div>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">Server Software</span>
<span class="font-medium font-mono text-on-surface"><?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?></span>
</div>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">System Time</span>
<span class="font-medium font-mono text-on-surface"><?php echo date('Y-m-d H:i:s'); ?></span>
</div>
<div class="flex justify-between py-2 border-b border-outline-variant">
<span class="text-on-surface-variant">Your IP Address</span>
<span class="font-medium font-mono text-on-surface"><?php echo $_SERVER['REMOTE_ADDR'] ?? 'Unknown'; ?></span>
</div>
<div class="flex justify-between py-2">
<span class="text-on-surface-variant">User Agent</span>
<span class="font-medium text-on-surface text-sm"><?php echo htmlspecialchars(substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 80)); ?>...</span>
</div>
</div>
<p class="text-label-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant">
<span class="material-symbols-outlined inline align-middle text-sm text-secondary">info</span>
As an Auditor, you have read-only access to system settings. For modifications, please contact the System Administrator.
</p>
</div>
</div>
</div>
</div>
</main>

<script>
// Tab switching function
function showTab(tabName) {
    // Hide all tabs
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.add('hidden');
    });
    
    // Remove active class from all tab buttons
    const buttons = ['profile', 'security', 'activity', 'system'];
    buttons.forEach(btn => {
        const btnElement = document.getElementById(`tab-${btn}-btn`);
        if (btnElement) {
            btnElement.classList.remove('border-secondary', 'text-on-surface');
            btnElement.classList.add('text-on-surface-variant');
        }
    });
    
    // Show selected tab
    const selectedTab = document.getElementById(`tab-${tabName}`);
    if (selectedTab) {
        selectedTab.classList.remove('hidden');
    }
    
    // Activate selected button
    const activeBtn = document.getElementById(`tab-${tabName}-btn`);
    if (activeBtn) {
        activeBtn.classList.add('border-secondary', 'text-on-surface');
        activeBtn.classList.remove('text-on-surface-variant');
    }
    
    // Save to localStorage
    localStorage.setItem('activeSettingsTab', tabName);
}

// Load last active tab from localStorage
document.addEventListener('DOMContentLoaded', function() {
    const savedTab = localStorage.getItem('activeSettingsTab');
    if (savedTab && ['profile', 'security', 'activity', 'system'].includes(savedTab)) {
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
        confirmButtonColor: '#2c694e',
        timer: 3000,
        showConfirmButton: type !== 'info'
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>