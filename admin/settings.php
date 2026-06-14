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

// Get current user data
$user_id = $_SESSION['user_id'] ?? 0;
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$current_user = $stmt->fetch();

// Handle Profile Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'profile') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    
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
        $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, username = ? WHERE id = ?");
        $stmt->execute([$full_name, $email, $username, $user_id]);
        
        // Update session
        $_SESSION['user_name'] = $full_name;
        $_SESSION['user_email'] = $email;
        $_SESSION['username'] = $username;
        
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
            $stmt->execute([$user_id, 'change_password', 'User changed their password', $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '']);
            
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

// Handle General Settings Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'general') {
    $settings = [
        'org_name' => $_POST['org_name'] ?? 'SACCOS MS',
        'org_email' => $_POST['org_email'] ?? 'info@saccosms.co.tz',
        'org_phone' => $_POST['org_phone'] ?? '+255XXXXXXXXX',
        'org_address' => $_POST['org_address'] ?? 'Dar es Salaam, Tanzania',
        'currency' => $_POST['currency'] ?? 'TZS',
        'date_format' => $_POST['date_format'] ?? 'Y-m-d',
        'timezone' => $_POST['timezone'] ?? 'Africa/Dar_es_Salaam',
        'language' => $_POST['language'] ?? 'en'
    ];
    
    foreach ($settings as $key => $value) {
        $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $stmt->execute([$value, $key]);
    }
    
    $_SESSION['swal_success'] = 'General settings updated successfully';
    header("Location: settings.php");
    exit();
}

// Handle Financial Settings Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'financial') {
    $settings = [
        'share_price' => $_POST['share_price'] ?? '1000',
        'savings_interest_rate' => $_POST['savings_interest_rate'] ?? '5',
        'loan_interest_rate' => $_POST['loan_interest_rate'] ?? '12',
        'max_loan_multiplier' => $_POST['max_loan_multiplier'] ?? '3',
        'late_penalty_rate' => $_POST['late_penalty_rate'] ?? '2'
    ];
    
    foreach ($settings as $key => $value) {
        $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $stmt->execute([$value, $key]);
    }
    
    $_SESSION['swal_success'] = 'Financial settings updated successfully';
    header("Location: settings.php");
    exit();
}

// Handle System Settings Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'system') {
    $maintenance_mode = isset($_POST['maintenance_mode']) ? '1' : '0';
    $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'maintenance_mode'");
    $stmt->execute([$maintenance_mode]);
    
    $_SESSION['swal_success'] = 'System settings updated successfully';
    header("Location: settings.php");
    exit();
}

// Handle Backup Database
if (isset($_GET['backup'])) {
    $filename = 'saccos_backup_' . date('Y-m-d_H-i-s') . '.sql';
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $tables = ['users', 'members', 'savings', 'shares', 'loan_types', 'loans', 'loan_payments', 'guarantors', 'settings', 'activity_logs'];
    
    $output = "-- SACCOS MS Database Backup\n";
    $output .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
    $output .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
    $output .= "SET time_zone = \"+00:00\";\n\n";
    
    foreach ($tables as $table) {
        $stmt = $conn->query("SELECT * FROM $table");
        $rows = $stmt->fetchAll();
        
        $output .= "-- Table structure for table `$table`\n";
        $output .= "DROP TABLE IF EXISTS `$table`;\n";
        
        $createStmt = $conn->query("SHOW CREATE TABLE $table");
        $create = $createStmt->fetch();
        $output .= $create['Create Table'] . ";\n\n";
        
        if (count($rows) > 0) {
            $output .= "-- Dumping data for table `$table`\n";
            $columns = array_keys($rows[0]);
            $output .= "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES\n";
            
            $values = [];
            foreach ($rows as $row) {
                $rowValues = [];
                foreach ($row as $value) {
                    if ($value === null) {
                        $rowValues[] = "NULL";
                    } else {
                        $rowValues[] = "'" . addslashes($value) . "'";
                    }
                }
                $values[] = "(" . implode(', ', $rowValues) . ")";
            }
            $output .= implode(",\n", $values) . ";\n\n";
        }
    }
    
    echo $output;
    exit();
}

// Get current settings
$settings = [];
$stmt = $conn->query("SELECT setting_key, setting_value FROM settings");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get system statistics
$stmt = $conn->query("SELECT COUNT(*) as total FROM users");
$total_users = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM members");
$total_members = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM activity_logs");
$total_logs = $stmt->fetch()['total'] ?? 0;

$stmt = $conn->query("SELECT COUNT(*) as total FROM loans WHERE status = 'active'");
$active_loans = $stmt->fetch()['total'] ?? 0;

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'System Settings | SACCOS MS';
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
<h1 class="text-xl font-bold">System Settings</h1>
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
<!-- Settings Tabs -->
<div class="border-b">
<nav class="flex gap-2 flex-wrap">
<button onclick="showTab('profile')" id="tab_profile" class="px-4 py-2 text-sm font-medium text-blue-600 border-b-2 border-blue-600">My Profile</button>
<button onclick="showTab('general')" id="tab_general" class="px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700">General Settings</button>
<button onclick="showTab('financial')" id="tab_financial" class="px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700">Financial Settings</button>
<button onclick="showTab('system')" id="tab_system" class="px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700">System Tools</button>
</nav>
</div>

<!-- My Profile Tab -->
<div id="profile_tab" class="mt-6">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<!-- Profile Information -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2">
<span class="material-symbols-outlined">account_circle</span> Profile Information
</h3>
<form method="POST" class="space-y-4">
<input type="hidden" name="action" value="profile">
<div>
<label class="block text-sm font-medium mb-1">Full Name</label>
<input type="text" name="full_name" value="<?php echo htmlspecialchars($current_user['full_name'] ?? ''); ?>" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium mb-1">Email Address</label>
<input type="email" name="email" value="<?php echo htmlspecialchars($current_user['email'] ?? ''); ?>" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium mb-1">Username</label>
<input type="text" name="username" value="<?php echo htmlspecialchars($current_user['username'] ?? ''); ?>" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium mb-1">Role</label>
<input type="text" value="<?php echo ucfirst($current_user['role'] ?? 'Admin'); ?>" disabled class="w-full px-3 py-2 border rounded-lg bg-gray-50">
</div>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">Update Profile</button>
</div>
</form>
</div>

<!-- Change Password -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2">
<span class="material-symbols-outlined">lock</span> Change Password
</h3>
<form method="POST" class="space-y-4">
<input type="hidden" name="action" value="password">
<div>
<label class="block text-sm font-medium mb-1">Current Password</label>
<input type="password" name="current_password" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium mb-1">New Password</label>
<input type="password" name="new_password" id="new_password" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
<p class="text-xs text-gray-500 mt-1">Password must be at least 8 characters</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Confirm New Password</label>
<input type="password" name="confirm_password" id="confirm_password" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
</div>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-green-600 text-white px-6 py-2 rounded-lg hover:bg-green-700">Change Password</button>
</div>
</form>
</div>

<!-- Account Information -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2">
<span class="material-symbols-outlined">info</span> Account Information
</h3>
<div class="space-y-3">
<div class="flex justify-between py-2 border-b">
<span class="text-gray-600">Account Created</span>
<span class="font-medium"><?php echo date('d/m/Y H:i:s', strtotime($current_user['created_at'] ?? 'now')); ?></span>
</div>
<div class="flex justify-between py-2 border-b">
<span class="text-gray-600">Last Login</span>
<span class="font-medium"><?php echo $current_user['last_login'] ? date('d/m/Y H:i:s', strtotime($current_user['last_login'])) : 'Never'; ?></span>
</div>
<div class="flex justify-between py-2 border-b">
<span class="text-gray-600">Last IP Address</span>
<span class="font-medium font-mono"><?php echo htmlspecialchars($current_user['last_ip'] ?? '-'); ?></span>
</div>
<div class="flex justify-between py-2">
<span class="text-gray-600">Account Status</span>
<span class="px-2 py-1 rounded text-xs font-bold <?php echo $current_user['is_active'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo $current_user['is_active'] ? 'Active' : 'Inactive'; ?></span>
</div>
</div>
</div>

<!-- Session Management -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2">
<span class="material-symbols-outlined">devices</span> Session Management
</h3>
<p class="text-sm text-gray-600 mb-4">Manage your active sessions and logout from other devices.</p>
<button onclick="logoutOtherDevices()" class="bg-yellow-600 text-white px-4 py-2 rounded-lg hover:bg-yellow-700">Logout from Other Devices</button>
</div>
</div>
</div>

<!-- General Settings Tab -->
<div id="general_tab" class="mt-6 hidden">
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Organization Information</h3>
<form method="POST" class="space-y-4">
<input type="hidden" name="action" value="general">
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<div>
<label class="block text-sm font-medium mb-1">Organization Name</label>
<input type="text" name="org_name" value="<?php echo htmlspecialchars($settings['org_name'] ?? 'SACCOS MS'); ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Organization Email</label>
<input type="email" name="org_email" value="<?php echo htmlspecialchars($settings['org_email'] ?? 'info@saccosms.co.tz'); ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Organization Phone</label>
<input type="text" name="org_phone" value="<?php echo htmlspecialchars($settings['org_phone'] ?? '+255XXXXXXXXX'); ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Organization Address</label>
<input type="text" name="org_address" value="<?php echo htmlspecialchars($settings['org_address'] ?? 'Dar es Salaam, Tanzania'); ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Currency</label>
<select name="currency" class="w-full px-3 py-2 border rounded-lg">
<option value="TZS" <?php echo ($settings['currency'] ?? 'TZS') == 'TZS' ? 'selected' : ''; ?>>Tanzanian Shilling (TZS)</option>
<option value="USD" <?php echo ($settings['currency'] ?? 'TZS') == 'USD' ? 'selected' : ''; ?>>US Dollar (USD)</option>
<option value="EUR" <?php echo ($settings['currency'] ?? 'TZS') == 'EUR' ? 'selected' : ''; ?>>Euro (EUR)</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Date Format</label>
<select name="date_format" class="w-full px-3 py-2 border rounded-lg">
<option value="Y-m-d" <?php echo ($settings['date_format'] ?? 'Y-m-d') == 'Y-m-d' ? 'selected' : ''; ?>>YYYY-MM-DD</option>
<option value="d/m/Y" <?php echo ($settings['date_format'] ?? 'Y-m-d') == 'd/m/Y' ? 'selected' : ''; ?>>DD/MM/YYYY</option>
<option value="m/d/Y" <?php echo ($settings['date_format'] ?? 'Y-m-d') == 'm/d/Y' ? 'selected' : ''; ?>>MM/DD/YYYY</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Timezone</label>
<select name="timezone" class="w-full px-3 py-2 border rounded-lg">
<option value="Africa/Dar_es_Salaam" <?php echo ($settings['timezone'] ?? 'Africa/Dar_es_Salaam') == 'Africa/Dar_es_Salaam' ? 'selected' : ''; ?>>Dar es Salaam (EAT)</option>
<option value="Africa/Nairobi" <?php echo ($settings['timezone'] ?? 'Africa/Dar_es_Salaam') == 'Africa/Nairobi' ? 'selected' : ''; ?>>Nairobi (EAT)</option>
<option value="UTC" <?php echo ($settings['timezone'] ?? 'Africa/Dar_es_Salaam') == 'UTC' ? 'selected' : ''; ?>>UTC</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Default Language</label>
<select name="language" class="w-full px-3 py-2 border rounded-lg">
<option value="en" <?php echo ($settings['language'] ?? 'en') == 'en' ? 'selected' : ''; ?>>English</option>
<option value="sw" <?php echo ($settings['language'] ?? 'en') == 'sw' ? 'selected' : ''; ?>>Kiswahili</option>
</select>
</div>
</div>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">Save General Settings</button>
</div>
</form>
</div>
</div>

<!-- Financial Settings Tab -->
<div id="financial_tab" class="mt-6 hidden">
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Financial Configuration</h3>
<form method="POST" class="space-y-4">
<input type="hidden" name="action" value="financial">
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<div>
<label class="block text-sm font-medium mb-1">Share Price (Tsh)</label>
<input type="number" name="share_price" value="<?php echo htmlspecialchars($settings['share_price'] ?? '1000'); ?>" step="100" class="w-full px-3 py-2 border rounded-lg">
<p class="text-xs text-gray-500 mt-1">Price per single share unit</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Savings Interest Rate (%)</label>
<input type="number" name="savings_interest_rate" value="<?php echo htmlspecialchars($settings['savings_interest_rate'] ?? '5'); ?>" step="0.5" class="w-full px-3 py-2 border rounded-lg">
<p class="text-xs text-gray-500 mt-1">Annual interest rate on savings</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Default Loan Interest Rate (%)</label>
<input type="number" name="loan_interest_rate" value="<?php echo htmlspecialchars($settings['loan_interest_rate'] ?? '12'); ?>" step="0.5" class="w-full px-3 py-2 border rounded-lg">
<p class="text-xs text-gray-500 mt-1">Default interest rate for loans</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Maximum Loan Multiplier</label>
<input type="number" name="max_loan_multiplier" value="<?php echo htmlspecialchars($settings['max_loan_multiplier'] ?? '3'); ?>" step="0.5" class="w-full px-3 py-2 border rounded-lg">
<p class="text-xs text-gray-500 mt-1">Maximum loan amount = Savings x Multiplier</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Late Payment Penalty Rate (%)</label>
<input type="number" name="late_penalty_rate" value="<?php echo htmlspecialchars($settings['late_penalty_rate'] ?? '2'); ?>" step="0.5" class="w-full px-3 py-2 border rounded-lg">
<p class="text-xs text-gray-500 mt-1">Penalty for late loan payments</p>
</div>
</div>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">Save Financial Settings</button>
</div>
</form>
</div>

<!-- Loan Types Management -->
<div class="bg-white rounded-xl shadow-sm p-6 mt-6">
<div class="flex justify-between items-center mb-4">
<h3 class="font-bold text-lg">Loan Types</h3>
<button onclick="openLoanTypeModal()" class="bg-green-600 text-white px-3 py-1 rounded-lg text-sm hover:bg-green-700">Add Loan Type</button>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead class="bg-gray-50">
<tr>
<th class="px-4 py-3 text-sm font-semibold">Name</th>
<th class="px-4 py-3 text-sm font-semibold">Swahili Name</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Min Amount</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Max Amount</th>
<th class="px-4 py-3 text-sm font-semibold text-right">Interest</th>
<th class="px-4 py-3 text-sm font-semibold">Period (months)</th>
<th class="px-4 py-3 text-sm font-semibold">Status</th>
<th class="px-4 py-3 text-sm font-semibold text-center">Actions</th>
</tr>
</thead>
<tbody>
<?php
$stmt = $conn->query("SELECT * FROM loan_types ORDER BY id");
$loan_types = $stmt->fetchAll();
foreach ($loan_types as $type):
?>
<tr class="border-b hover:bg-gray-50">
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($type['name']); ?></td>
<td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($type['name_sw'] ?? '-'); ?></td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($type['min_amount'], 0); ?></td>
<td class="px-4 py-3 text-sm text-right">Tsh <?php echo number_format($type['max_amount'], 0); ?></td>
<td class="px-4 py-3 text-sm text-right"><?php echo $type['interest_rate']; ?>%</td>
<td class="px-4 py-3 text-sm text-center"><?php echo $type['min_period']; ?> - <?php echo $type['max_period']; ?></td>
<td class="px-4 py-3"><span class="px-2 py-1 rounded text-xs font-bold <?php echo $type['is_active'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>"><?php echo $type['is_active'] ? 'Active' : 'Inactive'; ?></span></td>
<td class="px-4 py-3 text-center">
<button onclick="editLoanType(<?php echo $type['id']; ?>)" class="text-blue-600 hover:bg-gray-100 p-1 rounded"><span class="material-symbols-outlined text-sm">edit</span></button>
<button onclick="deleteLoanType(<?php echo $type['id']; ?>, '<?php echo addslashes($type['name']); ?>')" class="text-red-600 hover:bg-gray-100 p-1 rounded"><span class="material-symbols-outlined text-sm">delete</span></button>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
</div>

<!-- System Tools Tab -->
<div id="system_tab" class="mt-6 hidden">
<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
<!-- Database Backup -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Database Backup</h3>
<p class="text-sm text-gray-600 mb-4">Download a complete backup of your database including all tables and data.</p>
<a href="?backup=1" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 inline-flex items-center gap-2">
<span class="material-symbols-outlined text-sm">backup</span> Download Backup
</a>
</div>

<!-- System Information -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">System Information</h3>
<div class="space-y-2 text-sm">
<div class="flex justify-between py-2 border-b"><span class="text-gray-600">PHP Version</span><span><?php echo phpversion(); ?></span></div>
<div class="flex justify-between py-2 border-b"><span class="text-gray-600">MySQL Version</span><span><?php echo $conn->getAttribute(PDO::ATTR_SERVER_VERSION); ?></span></div>
<div class="flex justify-between py-2 border-b"><span class="text-gray-600">Server Software</span><span><?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?></span></div>
<div class="flex justify-between py-2 border-b"><span class="text-gray-600">Database Name</span><span>saccos_db</span></div>
<div class="flex justify-between py-2 border-b"><span class="text-gray-600">Upload Max Size</span><span><?php echo ini_get('upload_max_filesize'); ?></span></div>
<div class="flex justify-between py-2"><span class="text-gray-600">Memory Limit</span><span><?php echo ini_get('memory_limit'); ?></span></div>
</div>
</div>

<!-- Cache Management -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Cache Management</h3>
<p class="text-sm text-gray-600 mb-4">Clear system cache to resolve display issues after updates.</p>
<button onclick="clearCache()" class="bg-yellow-600 text-white px-4 py-2 rounded-lg hover:bg-yellow-700 inline-flex items-center gap-2">
<span class="material-symbols-outlined text-sm">clear_all</span> Clear Cache
</button>
</div>

<!-- Logs Management -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4">Logs Management</h3>
<p class="text-sm text-gray-600 mb-4">Clear old activity logs to free up database space.</p>
<button onclick="clearLogs()" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 inline-flex items-center gap-2">
<span class="material-symbols-outlined text-sm">delete_sweep</span> Clear Old Logs
</button>
</div>
</div>
</div>
</div>
</main>

<!-- Add/Edit Loan Type Modal -->
<div id="loanTypeModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
<div class="bg-white rounded-xl max-w-md w-full">
<div class="sticky top-0 bg-white border-b p-4 flex justify-between items-center">
<h3 class="font-bold text-lg" id="modalTitle">Add Loan Type</h3>
<button onclick="closeLoanTypeModal()" class="text-gray-500 hover:text-gray-700">✕</button>
</div>
<form id="loanTypeForm" method="POST" action="settings_save_loantype.php" class="p-6 space-y-4">
<input type="hidden" name="loan_type_id" id="loan_type_id">
<div>
<label class="block text-sm font-medium mb-1">Loan Name (English)</label>
<input type="text" name="name" id="loan_name" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Loan Name (Swahili)</label>
<input type="text" name="name_sw" id="loan_name_sw" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Description</label>
<textarea name="description" id="loan_description" rows="2" class="w-full px-3 py-2 border rounded-lg"></textarea>
</div>
<div class="grid grid-cols-2 gap-4">
<div>
<label class="block text-sm font-medium mb-1">Min Amount (Tsh)</label>
<input type="number" name="min_amount" id="loan_min_amount" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Max Amount (Tsh)</label>
<input type="number" name="max_amount" id="loan_max_amount" required class="w-full px-3 py-2 border rounded-lg">
</div>
</div>
<div class="grid grid-cols-2 gap-4">
<div>
<label class="block text-sm font-medium mb-1">Interest Rate (%)</label>
<input type="number" name="interest_rate" id="loan_interest_rate" step="0.5" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div class="grid grid-cols-2 gap-2">
<div>
<label class="block text-sm font-medium mb-1">Min Period</label>
<input type="number" name="min_period" id="loan_min_period" required class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Max Period</label>
<input type="number" name="max_period" id="loan_max_period" required class="w-full px-3 py-2 border rounded-lg">
</div>
</div>
</div>
<div>
<label class="flex items-center gap-2">
<input type="checkbox" name="is_active" id="loan_is_active" value="1" class="rounded"> Active
</label>
</div>
<div class="flex justify-end gap-3 pt-4">
<button type="button" onclick="closeLoanTypeModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
<button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Save Loan Type</button>
</div>
</form>
</div>
</div>

<script>
// Tab Switching
function showTab(tab) {
    document.getElementById('profile_tab').classList.add('hidden');
    document.getElementById('general_tab').classList.add('hidden');
    document.getElementById('financial_tab').classList.add('hidden');
    document.getElementById('system_tab').classList.add('hidden');
    
    document.getElementById('tab_profile').classList.remove('text-blue-600', 'border-b-2', 'border-blue-600');
    document.getElementById('tab_general').classList.remove('text-blue-600', 'border-b-2', 'border-blue-600');
    document.getElementById('tab_financial').classList.remove('text-blue-600', 'border-b-2', 'border-blue-600');
    document.getElementById('tab_system').classList.remove('text-blue-600', 'border-b-2', 'border-blue-600');
    
    document.getElementById('tab_profile').classList.add('text-gray-500');
    document.getElementById('tab_general').classList.add('text-gray-500');
    document.getElementById('tab_financial').classList.add('text-gray-500');
    document.getElementById('tab_system').classList.add('text-gray-500');
    
    if (tab === 'profile') {
        document.getElementById('profile_tab').classList.remove('hidden');
        document.getElementById('tab_profile').classList.add('text-blue-600', 'border-b-2', 'border-blue-600');
        document.getElementById('tab_profile').classList.remove('text-gray-500');
    } else if (tab === 'general') {
        document.getElementById('general_tab').classList.remove('hidden');
        document.getElementById('tab_general').classList.add('text-blue-600', 'border-b-2', 'border-blue-600');
        document.getElementById('tab_general').classList.remove('text-gray-500');
    } else if (tab === 'financial') {
        document.getElementById('financial_tab').classList.remove('hidden');
        document.getElementById('tab_financial').classList.add('text-blue-600', 'border-b-2', 'border-blue-600');
        document.getElementById('tab_financial').classList.remove('text-gray-500');
    } else if (tab === 'system') {
        document.getElementById('system_tab').classList.remove('hidden');
        document.getElementById('tab_system').classList.add('text-blue-600', 'border-b-2', 'border-blue-600');
        document.getElementById('tab_system').classList.remove('text-gray-500');
    }
}

// Password confirmation validation
document.querySelector('form[action=""] input[name="action"][value="password"]')?.closest('form')?.addEventListener('submit', function(e) {
    const newPw = document.getElementById('new_password').value;
    const confirmPw = document.getElementById('confirm_password').value;
    if (newPw !== confirmPw) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Error', text: 'Passwords do not match' });
    } else if (newPw.length < 8) {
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
                        Swal.fire({ icon: 'error', title: 'Error', text: data.message });
                    }
                });
        }
    });
}

// Loan Type Modal
function openLoanTypeModal() {
    document.getElementById('modalTitle').innerText = 'Add Loan Type';
    document.getElementById('loanTypeForm').reset();
    document.getElementById('loan_type_id').value = '';
    document.getElementById('loanTypeModal').classList.remove('hidden');
}

function closeLoanTypeModal() {
    document.getElementById('loanTypeModal').classList.add('hidden');
}

function editLoanType(id) {
    fetch(`?get_loan_type=${id}`)
        .then(res => res.json())
        .then(data => {
            if (data) {
                document.getElementById('modalTitle').innerText = 'Edit Loan Type';
                document.getElementById('loan_type_id').value = data.id;
                document.getElementById('loan_name').value = data.name;
                document.getElementById('loan_name_sw').value = data.name_sw || '';
                document.getElementById('loan_description').value = data.description || '';
                document.getElementById('loan_min_amount').value = data.min_amount;
                document.getElementById('loan_max_amount').value = data.max_amount;
                document.getElementById('loan_interest_rate').value = data.interest_rate;
                document.getElementById('loan_min_period').value = data.min_period;
                document.getElementById('loan_max_period').value = data.max_period;
                document.getElementById('loan_is_active').checked = data.is_active == 1;
                document.getElementById('loanTypeModal').classList.remove('hidden');
            }
        });
}

function deleteLoanType(id, name) {
    Swal.fire({
        title: 'Delete Loan Type?',
        text: `Are you sure you want to delete "${name}"?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = `?delete_loan_type=${id}`;
        }
    });
}

function clearCache() {
    Swal.fire({
        title: 'Clear Cache?',
        text: 'This will clear all cached data. Are you sure?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, clear cache',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            localStorage.clear();
            sessionStorage.clear();
            Swal.fire({ icon: 'success', title: 'Cache Cleared!', text: 'Cache has been cleared successfully.', timer: 1500, showConfirmButton: false }).then(() => location.reload());
        }
    });
}

function clearLogs() {
    Swal.fire({
        title: 'Clear Old Logs?',
        html: 'This will delete all activity logs older than 90 days.<br><strong>This action cannot be undone!</strong>',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, clear logs',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = '?clear_logs=1';
        }
    });
}

// Close modal on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeLoanTypeModal();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>