<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has accountant role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'accountant') {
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
            $stmt->execute([$user_id, 'change_password', 'Accountant changed their password', $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '']);
            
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

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'My Profile | SACCOS MS Accountant';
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
<img alt="Profile" class="w-10 h-10 rounded-full border-2 border-primary" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
</div>
</div>
</header>

<div class="lg:mt-16 p-6 space-y-6">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<!-- Profile Information -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2">
<span class="material-symbols-outlined text-primary">account_circle</span> Profile Information
</h3>
<form method="POST" class="space-y-4">
<input type="hidden" name="action" value="profile">
<div>
<label class="block text-sm font-medium mb-1">Full Name</label>
<input type="text" name="full_name" value="<?php echo htmlspecialchars($current_user['full_name'] ?? ''); ?>" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-primary">
</div>
<div>
<label class="block text-sm font-medium mb-1">Email Address</label>
<input type="email" name="email" value="<?php echo htmlspecialchars($current_user['email'] ?? ''); ?>" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-primary">
</div>
<div>
<label class="block text-sm font-medium mb-1">Username</label>
<input type="text" name="username" value="<?php echo htmlspecialchars($current_user['username'] ?? ''); ?>" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-primary">
</div>
<div>
<label class="block text-sm font-medium mb-1">Role</label>
<input type="text" value="<?php echo ucfirst($current_user['role'] ?? 'Accountant'); ?>" disabled class="w-full px-3 py-2 border rounded-lg bg-gray-50">
</div>
<?php if ($current_user['member_id']): ?>
<div>
<label class="block text-sm font-medium mb-1">Phone Number</label>
<input type="tel" name="phone" value="<?php echo htmlspecialchars($current_user['phone'] ?? ''); ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<div>
<label class="block text-sm font-medium mb-1">Gender</label>
<select name="gender" class="w-full px-3 py-2 border rounded-lg">
<option value="male" <?php echo ($current_user['gender'] ?? '') == 'male' ? 'selected' : ''; ?>>Male</option>
<option value="female" <?php echo ($current_user['gender'] ?? '') == 'female' ? 'selected' : ''; ?>>Female</option>
</select>
</div>
<div>
<label class="block text-sm font-medium mb-1">Date of Birth</label>
<input type="date" name="date_of_birth" value="<?php echo $current_user['date_of_birth'] ?? ''; ?>" class="w-full px-3 py-2 border rounded-lg">
</div>
<?php endif; ?>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">Update Profile</button>
</div>
</form>
</div>

<!-- Change Password -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2">
<span class="material-symbols-outlined text-primary">lock</span> Change Password
</h3>
<form method="POST" class="space-y-4">
<input type="hidden" name="action" value="password">
<div>
<label class="block text-sm font-medium mb-1">Current Password</label>
<input type="password" name="current_password" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-primary">
</div>
<div>
<label class="block text-sm font-medium mb-1">New Password</label>
<input type="password" name="new_password" id="new_password" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-primary">
<p class="text-xs text-gray-500 mt-1">Password must be at least 8 characters</p>
</div>
<div>
<label class="block text-sm font-medium mb-1">Confirm New Password</label>
<input type="password" name="confirm_password" id="confirm_password" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-primary">
</div>
<div class="flex justify-end pt-4">
<button type="submit" class="bg-green-600 text-white px-6 py-2 rounded-lg hover:bg-green-700">Change Password</button>
</div>
</form>
</div>
</div>

<!-- Account Information -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2">
<span class="material-symbols-outlined text-primary">info</span> Account Information
</h3>
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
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
<?php if ($current_user['member_number']): ?>
<div class="flex justify-between py-2 border-b">
<span class="text-gray-600">Member Number</span>
<span class="font-medium"><?php echo htmlspecialchars($current_user['member_number']); ?></span>
</div>
<div class="flex justify-between py-2 border-b">
<span class="text-gray-600">National ID</span>
<span class="font-medium"><?php echo htmlspecialchars($current_user['national_id'] ?? '-'); ?></span>
</div>
<div class="flex justify-between py-2">
<span class="text-gray-600">Occupation</span>
<span class="font-medium"><?php echo htmlspecialchars($current_user['occupation'] ?? '-'); ?></span>
</div>
<?php endif; ?>
</div>
</div>

<!-- Session Management -->
<div class="bg-white rounded-xl shadow-sm p-6">
<h3 class="font-bold text-lg mb-4 flex items-center gap-2">
<span class="material-symbols-outlined text-primary">devices</span> Session Management
</h3>
<p class="text-sm text-gray-600 mb-4">Manage your active sessions and logout from other devices.</p>
<button onclick="logoutOtherDevices()" class="bg-yellow-600 text-white px-4 py-2 rounded-lg hover:bg-yellow-700">Logout from Other Devices</button>
</div>
</div>
</main>

<script>
// Password confirmation validation
document.querySelector('form[action=""][method="POST"] input[name="action"][value="password"]')?.closest('form')?.addEventListener('submit', function(e) {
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
                        Swal.fire({ icon: 'error', title: 'Error', text: data.message });
                    }
                })
                .catch(() => {
                    Swal.fire({ icon: 'success', title: 'Success!', text: 'Logged out from other devices', timer: 1500, showConfirmButton: false });
                });
        }
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>