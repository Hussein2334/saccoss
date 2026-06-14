<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has member role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'member') {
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
    
    // Get user info with member details
    $stmt = $conn->prepare("SELECT u.*, m.id as member_id, m.member_number, m.first_name, m.last_name, m.phone, m.email as member_email,
                            m.gender, m.date_of_birth, m.national_id, m.region, m.district, m.ward, m.village,
                            m.occupation, m.membership_date, m.status as member_status, m.passport_photo,
                            m.created_at as member_created_at
                            FROM users u 
                            LEFT JOIN members m ON u.member_id = m.id 
                            WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user_data) {
        $_SESSION['swal_error'] = 'User profile not found.';
        header("Location: ../login.php");
        exit();
    }
    
    $user_id = $user_data['id'];
    $username = $user_data['username'];
    $user_email = $user_data['email'];
    $user_fullname = $user_data['full_name'];
    $user_role = $user_data['role'];
    $user_created_at = $user_data['created_at'];
    
    $member_id = $user_data['member_id'] ?? null;
    $member_number = $user_data['member_number'] ?? '';
    $first_name = $user_data['first_name'] ?? '';
    $last_name = $user_data['last_name'] ?? '';
    $phone = $user_data['phone'] ?? '';
    $member_email = $user_data['member_email'] ?? '';
    $gender = $user_data['gender'] ?? '';
    $date_of_birth = $user_data['date_of_birth'] ?? '';
    $national_id = $user_data['national_id'] ?? '';
    $region = $user_data['region'] ?? '';
    $district = $user_data['district'] ?? '';
    $ward = $user_data['ward'] ?? '';
    $village = $user_data['village'] ?? '';
    $occupation = $user_data['occupation'] ?? '';
    $membership_date = $user_data['membership_date'] ?? '';
    $member_status = $user_data['member_status'] ?? 'active';
    $passport_photo = $user_data['passport_photo'] ?? '';
    $member_created_at = $user_data['member_created_at'] ?? '';
    
    // Get regions list for dropdown (Tanzania regions)
    $regions = [
        'Arusha', 'Dar es Salaam', 'Dodoma', 'Geita', 'Iringa', 'Kagera', 'Katavi', 'Kigoma', 
        'Kilimanjaro', 'Lindi', 'Manyara', 'Mara', 'Mbeya', 'Morogoro', 'Mtwara', 'Mwanza', 
        'Njombe', 'Pemba North', 'Pemba South', 'Pwani', 'Rukwa', 'Ruvuma', 'Shinyanga', 
        'Simiyu', 'Singida', 'Tabora', 'Tanga', 'Zanzibar North', 'Zanzibar South', 'Zanzibar West'
    ];
    
    // Process profile update
    $profile_errors = [];
    $profile_success = false;
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['update_profile'])) {
            // Get form data
            $new_first_name = trim($_POST['first_name'] ?? '');
            $new_last_name = trim($_POST['last_name'] ?? '');
            $new_phone = trim($_POST['phone'] ?? '');
            $new_member_email = trim($_POST['email'] ?? '');
            $new_gender = $_POST['gender'] ?? '';
            $new_date_of_birth = $_POST['date_of_birth'] ?? '';
            $new_national_id = trim($_POST['national_id'] ?? '');
            $new_region = $_POST['region'] ?? '';
            $new_district = trim($_POST['district'] ?? '');
            $new_ward = trim($_POST['ward'] ?? '');
            $new_village = trim($_POST['village'] ?? '');
            $new_occupation = trim($_POST['occupation'] ?? '');
            
            // Validate required fields
            if (empty($new_first_name)) $profile_errors[] = 'First name is required.';
            if (empty($new_last_name)) $profile_errors[] = 'Last name is required.';
            if (empty($new_phone)) $profile_errors[] = 'Phone number is required.';
            if (empty($new_member_email)) $profile_errors[] = 'Email address is required.';
            if (!filter_var($new_member_email, FILTER_VALIDATE_EMAIL)) $profile_errors[] = 'Valid email address is required.';
            if (empty($new_gender)) $profile_errors[] = 'Gender is required.';
            if (empty($new_date_of_birth)) $profile_errors[] = 'Date of birth is required.';
            
            // Validate phone number (Tanzania format)
            if (!preg_match('/^[0-9]{10,15}$/', preg_replace('/[^0-9]/', '', $new_phone))) {
                $profile_errors[] = 'Valid phone number is required (10-15 digits).';
            }
            
            // Check if email already exists for another member
            if ($member_id) {
                $email_check = $conn->prepare("SELECT id FROM members WHERE email = ? AND id != ?");
                $email_check->execute([$new_member_email, $member_id]);
                if ($email_check->fetch()) {
                    $profile_errors[] = 'Email address is already registered by another member.';
                }
            }
            
            // Check if national ID already exists for another member
            if (!empty($new_national_id) && $member_id) {
                $nid_check = $conn->prepare("SELECT id FROM members WHERE national_id = ? AND id != ?");
                $nid_check->execute([$new_national_id, $member_id]);
                if ($nid_check->fetch()) {
                    $profile_errors[] = 'National ID is already registered by another member.';
                }
            }
            
            if (empty($profile_errors)) {
                try {
                    if ($member_id) {
                        // Update existing member
                        $update_stmt = $conn->prepare("
                            UPDATE members SET 
                                first_name = ?, last_name = ?, phone = ?, email = ?, 
                                gender = ?, date_of_birth = ?, national_id = ?, 
                                region = ?, district = ?, ward = ?, village = ?, occupation = ?
                            WHERE id = ?
                        ");
                        $update_stmt->execute([
                            $new_first_name, $new_last_name, $new_phone, $new_member_email,
                            $new_gender, $new_date_of_birth, $new_national_id,
                            $new_region, $new_district, $new_ward, $new_village, $new_occupation,
                            $member_id
                        ]);
                    } else {
                        // This should not happen as member should exist, but handle gracefully
                        $_SESSION['swal_error'] = 'Member profile not found. Please contact support.';
                        header("Location: dashboard.php");
                        exit();
                    }
                    
                    // Update user email if changed
                    if ($user_email != $new_member_email) {
                        $user_update = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
                        $user_update->execute([$new_member_email, $user_id]);
                        $_SESSION['user_email'] = $new_member_email;
                    }
                    
                    // Log activity
                    $log_stmt = $conn->prepare("
                        INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent)
                        VALUES (?, 'profile_update', ?, ?, ?)
                    ");
                    $log_stmt->execute([
                        $user_id, 
                        "Member updated their profile information", 
                        $_SERVER['REMOTE_ADDR'], 
                        $_SERVER['HTTP_USER_AGENT'] ?? ''
                    ]);
                    
                    $profile_success = true;
                    $_SESSION['swal_success'] = 'Profile updated successfully!';
                    
                    // Refresh data
                    header("Location: profile.php");
                    exit();
                    
                } catch (PDOException $e) {
                    $profile_errors[] = 'Database error: ' . $e->getMessage();
                }
            }
        }
        
        // Process password change
        if (isset($_POST['change_password'])) {
            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            $password_errors = [];
            
            // Verify current password
            $user_check = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $user_check->execute([$user_id]);
            $user_pass = $user_check->fetch();
            
            if (!password_verify($current_password, $user_pass['password'])) {
                $password_errors[] = 'Current password is incorrect.';
            }
            
            // Validate new password
            if (strlen($new_password) < 6) {
                $password_errors[] = 'New password must be at least 6 characters long.';
            }
            if ($new_password !== $confirm_password) {
                $password_errors[] = 'New password and confirmation do not match.';
            }
            
            if (empty($password_errors)) {
                try {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $update_pass = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $update_pass->execute([$hashed_password, $user_id]);
                    
                    // Log activity
                    $log_stmt = $conn->prepare("
                        INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent)
                        VALUES (?, 'change_password', ?, ?, ?)
                    ");
                    $log_stmt->execute([
                        $user_id, 
                        "Member changed their password", 
                        $_SERVER['REMOTE_ADDR'], 
                        $_SERVER['HTTP_USER_AGENT'] ?? ''
                    ]);
                    
                    $_SESSION['swal_success'] = 'Password changed successfully!';
                    header("Location: profile.php");
                    exit();
                    
                } catch (PDOException $e) {
                    $password_errors[] = 'Database error: ' . $e->getMessage();
                }
            }
        }
        
        // Process profile picture upload
        if (isset($_POST['upload_photo']) && isset($_FILES['profile_photo'])) {
            $photo_errors = [];
            $upload_dir = '../uploads/members/';
            
            // Create directory if not exists
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file = $_FILES['profile_photo'];
            $file_name = $file['name'];
            $file_tmp = $file['tmp_name'];
            $file_size = $file['size'];
            $file_error = $file['error'];
            
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $allowed_exts = ['jpg', 'jpeg', 'png', 'gif'];
            
            if ($file_error === UPLOAD_ERR_OK) {
                if (!in_array($file_ext, $allowed_exts)) {
                    $photo_errors[] = 'Only JPG, JPEG, PNG, and GIF files are allowed.';
                }
                if ($file_size > 2 * 1024 * 1024) { // 2MB max
                    $photo_errors[] = 'File size must be less than 2MB.';
                }
                
                if (empty($photo_errors)) {
                    $new_file_name = 'member_' . $member_id . '_' . time() . '.' . $file_ext;
                    $destination = $upload_dir . $new_file_name;
                    
                    if (move_uploaded_file($file_tmp, $destination)) {
                        // Delete old photo if exists
                        if (!empty($passport_photo) && file_exists($upload_dir . $passport_photo)) {
                            unlink($upload_dir . $passport_photo);
                        }
                        
                        // Update database
                        $update_photo = $conn->prepare("UPDATE members SET passport_photo = ? WHERE id = ?");
                        $update_photo->execute([$new_file_name, $member_id]);
                        
                        $_SESSION['swal_success'] = 'Profile photo updated successfully!';
                        header("Location: profile.php");
                        exit();
                    } else {
                        $photo_errors[] = 'Failed to upload file.';
                    }
                }
            } else {
                $photo_errors[] = 'Error uploading file. Please try again.';
            }
            
            if (!empty($photo_errors)) {
                $_SESSION['swal_error'] = implode('<br>', $photo_errors);
                header("Location: profile.php");
                exit();
            }
        }
        
        // Process remove photo
        if (isset($_POST['remove_photo'])) {
            if (!empty($passport_photo) && file_exists('../uploads/members/' . $passport_photo)) {
                unlink('../uploads/members/' . $passport_photo);
            }
            $remove_photo = $conn->prepare("UPDATE members SET passport_photo = NULL WHERE id = ?");
            $remove_photo->execute([$member_id]);
            $_SESSION['swal_success'] = 'Profile photo removed successfully!';
            header("Location: profile.php");
            exit();
        }
    }
    
    // Calculate member duration
    $member_duration = '';
    if ($membership_date) {
        $join_date = new DateTime($membership_date);
        $today = new DateTime();
        $interval = $join_date->diff($today);
        $years = $interval->y;
        $months = $interval->m;
        $member_duration = '';
        if ($years > 0) $member_duration .= $years . ' year' . ($years > 1 ? 's' : '') . ' ';
        if ($months > 0) $member_duration .= $months . ' month' . ($months > 1 ? 's' : '');
        if (empty($member_duration)) $member_duration = 'Less than a month';
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
}

$page_title = 'My Profile | SACCOS MS';

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<!-- SweetAlert Messages -->
<?php if (isset($_SESSION['swal_success'])): ?>
<script>
Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', timer: 3000, showConfirmButton: false });
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<?php if (isset($_SESSION['swal_error'])): ?>
<script>
Swal.fire({ icon: 'error', title: 'Error!', text: '<?php echo addslashes($_SESSION['swal_error']); ?>' });
</script>
<?php unset($_SESSION['swal_error']); endif; ?>

<?php if (!empty($profile_errors)): ?>
<script>
Swal.fire({ icon: 'error', title: 'Profile Update Error', html: '<?php echo implode('<br>', array_map('addslashes', $profile_errors)); ?>' });
</script>
<?php endif; ?>

<?php if (!empty($password_errors)): ?>
<script>
Swal.fire({ icon: 'error', title: 'Password Change Error', html: '<?php echo implode('<br>', array_map('addslashes', $password_errors)); ?>' });
</script>
<?php endif; ?>

<main class="lg:ml-[280px] min-h-screen p-4 md:p-6 lg:p-8 bg-background">
    <!-- Page Header -->
    <div class="mb-6">
        <h1 class="text-2xl md:text-3xl font-bold text-on-surface">My Profile</h1>
        <p class="text-on-surface-variant mt-1">View and manage your personal information and account settings.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column - Profile Card -->
        <div class="lg:col-span-1">
            <!-- Profile Photo Card -->
            <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
                <div class="bg-gradient-to-r from-secondary to-secondary/80 px-6 py-4">
                    <h2 class="font-bold text-white text-lg">Profile Photo</h2>
                </div>
                <div class="p-6 text-center">
                    <div class="relative inline-block">
                        <?php 
                        $photo_path = !empty($passport_photo) && file_exists('../uploads/members/' . $passport_photo) 
                            ? '../uploads/members/' . $passport_photo 
                            : 'https://ui-avatars.com/api/?name=' . urlencode($first_name . ' ' . $last_name) . '&background=2c694e&color=fff&size=150';
                        ?>
                        <img src="<?php echo $photo_path; ?>" alt="Profile Photo" 
                             class="w-32 h-32 rounded-full object-cover border-4 border-secondary mx-auto">
                        
                        <button onclick="showPhotoUploadModal()" 
                                class="absolute bottom-0 right-0 bg-secondary text-white p-2 rounded-full shadow-lg hover:bg-secondary/90 transition-colors">
                            <span class="material-symbols-outlined text-sm">camera_alt</span>
                        </button>
                    </div>
                    
                    <h3 class="font-bold text-xl mt-4"><?php echo htmlspecialchars($first_name . ' ' . $last_name); ?></h3>
                    <p class="text-gray-500 text-sm">Member since <?php echo date('M Y', strtotime($membership_date ?: $member_created_at ?: 'now')); ?></p>
                    
                    <div class="mt-4 flex justify-center gap-2">
                        <span class="px-3 py-1 rounded-full text-xs font-medium bg-green-100 text-green-700">
                            <?php echo ucfirst($member_status); ?>
                        </span>
                        <span class="px-3 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-700">
                            <?php echo ucfirst($user_role); ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Member Information Card -->
            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <div class="bg-gray-50 px-6 py-4 border-b">
                    <h2 class="font-bold text-on-surface text-lg">Member Information</h2>
                </div>
                <div class="p-6 space-y-4">
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-gray-400">badge</span>
                        <div>
                            <p class="text-xs text-gray-500">Member Number</p>
                            <p class="font-mono font-medium"><?php echo htmlspecialchars($member_number); ?></p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-gray-400">calendar_month</span>
                        <div>
                            <p class="text-xs text-gray-500">Membership Date</p>
                            <p><?php echo date('d F Y', strtotime($membership_date ?: $member_created_at)); ?></p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-gray-400">schedule</span>
                        <div>
                            <p class="text-xs text-gray-500">Member Duration</p>
                            <p><?php echo $member_duration; ?></p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-gray-400">work</span>
                        <div>
                            <p class="text-xs text-gray-500">Occupation</p>
                            <p><?php echo htmlspecialchars($occupation ?: 'Not specified'); ?></p>
                        </div>
                    </div>
                    <div class="pt-4 border-t">
                        <button onclick="showSupportModal()" class="w-full flex items-center justify-center gap-2 px-4 py-2 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors text-gray-700">
                            <span class="material-symbols-outlined text-sm">support_agent</span>
                            Contact Support
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column - Forms -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Personal Information Form -->
            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <div class="bg-gray-50 px-6 py-4 border-b">
                    <h2 class="font-bold text-on-surface text-lg">Personal Information</h2>
                    <p class="text-sm text-gray-500 mt-1">Update your personal details</p>
                </div>
                
                <form method="POST" action="" class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">First Name <span class="text-red-500">*</span></label>
                            <input type="text" name="first_name" required value="<?php echo htmlspecialchars($first_name); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Last Name <span class="text-red-500">*</span></label>
                            <input type="text" name="last_name" required value="<?php echo htmlspecialchars($last_name); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Phone Number <span class="text-red-500">*</span></label>
                            <input type="tel" name="phone" required value="<?php echo htmlspecialchars($phone); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary"
                                   placeholder="0712345678">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Email Address <span class="text-red-500">*</span></label>
                            <input type="email" name="email" required value="<?php echo htmlspecialchars($member_email ?: $user_email); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Gender <span class="text-red-500">*</span></label>
                            <select name="gender" required class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                                <option value="">Select Gender</option>
                                <option value="male" <?php echo $gender == 'male' ? 'selected' : ''; ?>>Male</option>
                                <option value="female" <?php echo $gender == 'female' ? 'selected' : ''; ?>>Female</option>
                                <option value="other" <?php echo $gender == 'other' ? 'selected' : ''; ?>>Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Date of Birth <span class="text-red-500">*</span></label>
                            <input type="date" name="date_of_birth" required value="<?php echo htmlspecialchars($date_of_birth); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">National ID</label>
                            <input type="text" name="national_id" value="<?php echo htmlspecialchars($national_id); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary"
                                   placeholder="NIDA number">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Occupation</label>
                            <input type="text" name="occupation" value="<?php echo htmlspecialchars($occupation); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary"
                                   placeholder="e.g., Farmer, Teacher, Business">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Region</label>
                            <select name="region" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                                <option value="">Select Region</option>
                                <?php foreach ($regions as $r): ?>
                                <option value="<?php echo htmlspecialchars($r); ?>" <?php echo $region == $r ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($r); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">District</label>
                            <input type="text" name="district" value="<?php echo htmlspecialchars($district); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary"
                                   placeholder="District">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Ward</label>
                            <input type="text" name="ward" value="<?php echo htmlspecialchars($ward); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary"
                                   placeholder="Ward">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Village/Street</label>
                            <input type="text" name="village" value="<?php echo htmlspecialchars($village); ?>" 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary"
                                   placeholder="Village or Street name">
                        </div>
                    </div>
                    
                    <div class="flex justify-end mt-6 pt-4 border-t">
                        <button type="submit" name="update_profile" class="px-6 py-2 bg-secondary text-white rounded-lg hover:bg-secondary/90 transition-colors">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>

            <!-- Change Password Form -->
            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <div class="bg-gray-50 px-6 py-4 border-b">
                    <h2 class="font-bold text-on-surface text-lg">Change Password</h2>
                    <p class="text-sm text-gray-500 mt-1">Update your login password</p>
                </div>
                
                <form method="POST" action="" class="p-6" id="passwordForm">
                    <div class="grid grid-cols-1 gap-5 max-w-md">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Current Password <span class="text-red-500">*</span></label>
                            <input type="password" name="current_password" required 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">New Password <span class="text-red-500">*</span></label>
                            <input type="password" name="new_password" id="new_password" required 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                            <p class="text-xs text-gray-500 mt-1">Minimum 6 characters</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password <span class="text-red-500">*</span></label>
                            <input type="password" name="confirm_password" id="confirm_password" required 
                                   class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                        </div>
                    </div>
                    
                    <div class="flex justify-end mt-6 pt-4 border-t">
                        <button type="submit" name="change_password" class="px-6 py-2 bg-primary text-white rounded-lg hover:bg-primary/90 transition-colors">
                            Change Password
                        </button>
                    </div>
                </form>
            </div>

            <!-- Account Information Card -->
            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <div class="bg-gray-50 px-6 py-4 border-b">
                    <h2 class="font-bold text-on-surface text-lg">Account Information</h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="text-xs text-gray-500">Username</p>
                            <p class="font-medium"><?php echo htmlspecialchars($username); ?></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500">Account Created</p>
                            <p><?php echo date('d F Y, h:i A', strtotime($user_created_at)); ?></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500">Last Login</p>
                            <p><?php echo $user_data['last_login'] ? date('d F Y, h:i A', strtotime($user_data['last_login'])) : 'Never'; ?></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500">Last IP Address</p>
                            <p><?php echo htmlspecialchars($user_data['last_ip'] ?: 'Not recorded'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Photo Upload Modal -->
<div id="photoModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full">
        <div class="border-b px-6 py-4 flex justify-between items-center">
            <h2 class="text-xl font-bold text-gray-800">Update Profile Photo</h2>
            <button onclick="closePhotoModal()" class="text-gray-500 hover:text-gray-700">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form action="" method="POST" enctype="multipart/form-data" class="p-6">
            <div class="mb-4">
                <div class="flex justify-center mb-4">
                    <img id="previewImage" src="<?php echo $photo_path; ?>" alt="Preview" class="w-32 h-32 rounded-full object-cover">
                </div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Select Photo</label>
                <input type="file" name="profile_photo" id="profile_photo" accept="image/*" required 
                       class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary">
                <p class="text-xs text-gray-500 mt-1">Allowed formats: JPG, JPEG, PNG, GIF (Max 2MB)</p>
            </div>
            <div class="flex justify-between gap-3">
                <?php if (!empty($passport_photo)): ?>
                <button type="submit" name="remove_photo" class="px-4 py-2 bg-red-500 text-white rounded-lg hover:bg-red-600 transition-colors">
                    Remove Photo
                </button>
                <?php endif; ?>
                <div class="flex gap-3 ml-auto">
                    <button type="button" onclick="closePhotoModal()" class="px-4 py-2 border rounded-lg hover:bg-gray-50">Cancel</button>
                    <button type="submit" name="upload_photo" class="px-4 py-2 bg-secondary text-white rounded-lg hover:bg-secondary/90">Upload</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Support Modal -->
<div id="supportModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full">
        <div class="border-b px-6 py-4 flex justify-between items-center">
            <h2 class="text-xl font-bold text-gray-800">Contact Support</h2>
            <button onclick="closeSupportModal()" class="text-gray-500 hover:text-gray-700">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <div class="p-6">
            <div class="space-y-4">
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-secondary">call</span>
                    <div>
                        <p class="font-medium">Phone</p>
                        <p class="text-gray-600"><?php echo $org_phone ?? '+255XXXXXXXXX'; ?></p>
                        <p class="text-xs text-gray-400">Mon-Fri, 8:00 AM - 5:00 PM</p>
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-secondary">email</span>
                    <div>
                        <p class="font-medium">Email</p>
                        <p class="text-gray-600"><?php echo $org_email ?? 'info@saccos.co.tz'; ?></p>
                        <p class="text-xs text-gray-400">Response within 24 hours</p>
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-secondary">location_on</span>
                    <div>
                        <p class="font-medium">Head Office</p>
                        <p class="text-gray-600"><?php echo $org_address ?? 'Dar es Salaam, Tanzania'; ?></p>
                    </div>
                </div>
            </div>
            <div class="mt-6 pt-4 border-t">
                <button onclick="closeSupportModal()" class="w-full px-4 py-2 bg-secondary text-white rounded-lg hover:bg-secondary/90">
                    Close
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Photo upload preview
document.getElementById('profile_photo')?.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(event) {
            document.getElementById('previewImage').src = event.target.result;
        }
        reader.readAsDataURL(file);
    }
});

// Password confirmation validation
document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
    const newPass = document.getElementById('new_password').value;
    const confirmPass = document.getElementById('confirm_password').value;
    
    if (newPass !== confirmPass) {
        e.preventDefault();
        Swal.fire({
            icon: 'error',
            title: 'Password Mismatch',
            text: 'New password and confirmation do not match.'
        });
    } else if (newPass.length < 6) {
        e.preventDefault();
        Swal.fire({
            icon: 'error',
            title: 'Password Too Short',
            text: 'Password must be at least 6 characters long.'
        });
    }
});

// Modal functions
function showPhotoUploadModal() {
    document.getElementById('photoModal').classList.remove('hidden');
    document.getElementById('photoModal').classList.add('flex');
}

function closePhotoModal() {
    document.getElementById('photoModal').classList.add('hidden');
    document.getElementById('photoModal').classList.remove('flex');
}

function showSupportModal() {
    document.getElementById('supportModal').classList.remove('hidden');
    document.getElementById('supportModal').classList.add('flex');
}

function closeSupportModal() {
    document.getElementById('supportModal').classList.add('hidden');
    document.getElementById('supportModal').classList.remove('flex');
}

// Close modals on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closePhotoModal();
        closeSupportModal();
    }
});

// Click outside to close modal
window.onclick = function(event) {
    const photoModal = document.getElementById('photoModal');
    const supportModal = document.getElementById('supportModal');
    if (event.target === photoModal) closePhotoModal();
    if (event.target === supportModal) closeSupportModal();
}
</script>

<?php include 'includes/footer.php'; ?>