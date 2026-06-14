<?php
// Start session and include config
require_once __DIR__ . '/config/config.php';

// If already logged in, redirect to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$message = '';
$message_type = '';
$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'en';

// Handle language switching - NO REDIRECT, just set session and continue
if (isset($_GET['lang'])) {
    $lang = $_GET['lang'];
    if ($lang == 'sw') {
        $_SESSION['lang'] = 'sw';
        setcookie('lang', 'sw', time() + (86400 * 30), '/');
        $current_lang = 'sw';
    } else {
        $_SESSION['lang'] = 'en';
        setcookie('lang', 'en', time() + (86400 * 30), '/');
        $current_lang = 'en';
    }
    // Remove lang parameter from URL and refresh
    header("Location: register.php");
    exit();
}

$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'en';

// Generate CSRF token
$csrf_token = generateCSRFToken();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = 'Invalid security token. Please refresh the page.';
        $message_type = 'error';
    } else {
        // Get form data
        $fullname = trim($_POST['fullname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $nida = trim($_POST['nida'] ?? '');
        $gender = $_POST['gender'] ?? '';
        $dob = $_POST['dob'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $terms = isset($_POST['terms']);
        
        // Validation
        $errors = [];
        
        if (empty($fullname)) $errors[] = 'Full name is required';
        if (empty($email)) $errors[] = 'Email address is required';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address';
        
        if (empty($phone)) $errors[] = 'Phone number is required';
        else {
            $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
            if (strlen($cleanPhone) < 9) $errors[] = 'Please enter a valid phone number';
        }
        
        if (empty($gender)) $errors[] = 'Please select gender';
        if (empty($dob)) $errors[] = 'Date of birth is required';
        if (empty($password)) $errors[] = 'Password is required';
        elseif (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters';
        if ($password !== $confirm_password) $errors[] = 'Passwords do not match';
        if (!$terms) $errors[] = 'You must agree to the Terms of Service';
        
        // If no errors, proceed with registration
        if (empty($errors)) {
            try {
                // Direct database connection
                $host = 'localhost';
                $dbname = 'saccos_db';
                $user = 'root';
                $pass = '';
                
                $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
                $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                
                // Check if email exists
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) $errors[] = 'Email address already registered';
                
                // Check if phone exists
                $stmt = $conn->prepare("SELECT id FROM members WHERE phone = ?");
                $stmt->execute([$cleanPhone]);
                if ($stmt->fetch()) $errors[] = 'Phone number already registered';
                
                // Check if NIDA exists (if provided)
                if (!empty($nida)) {
                    $stmt = $conn->prepare("SELECT id FROM members WHERE national_id = ?");
                    $stmt->execute([$nida]);
                    if ($stmt->fetch()) $errors[] = 'NIDA number already registered. Please use a different NIDA or contact support.';
                }
                
                if (empty($errors)) {
                    // Split name
                    $nameParts = explode(' ', $fullname, 2);
                    $firstName = $nameParts[0];
                    $lastName = $nameParts[1] ?? '';
                    
                    // Generate username
                    $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $firstName)) . rand(100, 999);
                    
                    // Generate member number
                    $member_number = 'M' . date('Y') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
                    
                    // Start transaction
                    $conn->beginTransaction();
                    
                    // Insert member - Fix: Allow NULL for national_id
                    $stmt = $conn->prepare("INSERT INTO members (member_number, first_name, last_name, gender, date_of_birth, national_id, phone, email, membership_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), 'active')");
                    $stmt->execute([
                        $member_number,
                        $firstName,
                        $lastName,
                        $gender,
                        $dob,
                        !empty($nida) ? $nida : null,
                        $cleanPhone,
                        $email
                    ]);
                    $member_id = $conn->lastInsertId();
                    
                    // Create user account
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO users (username, email, password, full_name, role, member_id, is_active) VALUES (?, ?, ?, ?, 'member', ?, 1)");
                    $stmt->execute([
                        $username,
                        $email,
                        $hashedPassword,
                        $fullname,
                        $member_id
                    ]);
                    $user_id = $conn->lastInsertId();
                    
                    // Log registration
                    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([
                        $user_id,
                        'register',
                        "New member registered: $fullname ($member_number)",
                        $_SERVER['REMOTE_ADDR'] ?? '',
                        $_SERVER['HTTP_USER_AGENT'] ?? ''
                    ]);
                    
                    $conn->commit();
                    
                    $message = "Registration successful! Your member number is: $member_number";
                    $message_type = 'success';
                    
                    // Clear POST data
                    $_POST = [];
                }
            } catch (Exception $e) {
                if (isset($conn)) $conn->rollBack();
                // Check for duplicate NIDA error
                if (strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'national_id') !== false) {
                    $errors[] = 'This NIDA number is already registered in our system. Please use a different NIDA or contact support.';
                } else {
                    $errors[] = 'Registration failed: ' . $e->getMessage();
                }
            }
        }
        
        if (!empty($errors)) {
            $message = implode('<br>', $errors);
            $message_type = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html class="light" lang="<?php echo $current_lang; ?>">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Register | SACCOS Management System</title>
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono&amp;display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script id="tailwind-config">
        tailwind.config = {
          darkMode: "class",
          theme: {
            extend: {
              "colors": {
                "surface-container-lowest": "#ffffff",
                "inverse-primary": "#bbc6e2",
                "tertiary-fixed-dim": "#abcae8",
                "outline": "#75777d",
                "on-secondary-fixed-variant": "#0e5138",
                "status-pending": "#F59E0B",
                "surface-variant": "#e1e3e4",
                "surface-container-highest": "#e1e3e4",
                "outline-variant": "#c5c6cd",
                "status-overdue": "#DC3545",
                "on-tertiary-fixed-variant": "#2b4963",
                "error-container": "#ffdad6",
                "surface-card-dark": "#243046",
                "primary-fixed-dim": "#bbc6e2",
                "surface-container-low": "#f3f4f5",
                "on-surface-variant": "#45474d",
                "inverse-on-surface": "#f0f1f2",
                "on-error-container": "#93000a",
                "on-secondary": "#ffffff",
                "tertiary-container": "#032840",
                "surface-tint": "#545e76",
                "on-tertiary-container": "#7290ac",
                "secondary-fixed-dim": "#95d4b3",
                "secondary-fixed": "#b1f0ce",
                "on-primary-fixed": "#101b30",
                "on-secondary-container": "#316e52",
                "error": "#ba1a1a",
                "status-active": "#0D6EFD",
                "surface-dark": "#1B263B",
                "on-background": "#191c1d",
                "surface-container-high": "#e7e8e9",
                "on-tertiary-fixed": "#001d31",
                "surface-container": "#edeeef",
                "on-primary": "#ffffff",
                "on-error": "#ffffff",
                "tertiary": "#001221",
                "on-secondary-fixed": "#002114",
                "surface-bright": "#f8f9fa",
                "secondary-container": "#aeeecb",
                "primary-fixed": "#d7e2ff",
                "primary": "#051125",
                "on-primary-container": "#828da7",
                "inverse-surface": "#2e3132",
                "primary-container": "#1b263b",
                "background": "#f8f9fa",
                "on-surface": "#191c1d",
                "secondary": "#2c694e",
                "tertiary-fixed": "#cce5ff",
                "surface-dim": "#d9dadb",
                "on-tertiary": "#ffffff",
                "status-approved": "#2D6A4F",
                "on-primary-fixed-variant": "#3c475d",
                "surface": "#f8f9fa"
              },
              "borderRadius": {
                "DEFAULT": "0.125rem",
                "lg": "0.25rem",
                "xl": "0.5rem",
                "full": "0.75rem"
              },
              "spacing": {
                "base": "8px",
                "gutter": "24px",
                "margin-page": "32px",
                "stack-sm": "12px",
                "margin-mobile": "16px",
                "stack-md": "24px",
                "stack-lg": "48px"
              },
              "fontFamily": {
                "headline-md": ["Inter"],
                "label-sm": ["Inter"],
                "headline-sm": ["Inter"],
                "body-sm": ["Inter"],
                "headline-lg": ["Inter"],
                "body-lg": ["Inter"],
                "headline-lg-mobile": ["Inter"],
                "body-md": ["Inter"],
                "data-mono": ["jetbrainsMono"],
                "label-md": ["Inter"]
              },
              "fontSize": {
                "headline-md": ["24px", {"lineHeight": "32px", "fontWeight": "600"}],
                "label-sm": ["12px", {"lineHeight": "16px", "letterSpacing": "0.02em", "fontWeight": "500"}],
                "headline-sm": ["20px", {"lineHeight": "28px", "fontWeight": "600"}],
                "body-sm": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                "headline-lg": ["32px", {"lineHeight": "40px", "letterSpacing": "-0.02em", "fontWeight": "700"}],
                "body-lg": ["18px", {"lineHeight": "28px", "fontWeight": "400"}],
                "headline-lg-mobile": ["24px", {"lineHeight": "32px", "fontWeight": "700"}],
                "body-md": ["16px", {"lineHeight": "24px", "fontWeight": "400"}],
                "data-mono": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                "label-md": ["14px", {"lineHeight": "20px", "letterSpacing": "0.01em", "fontWeight": "600"}]
              }
            },
          },
        }
    </script>
<style>
        body {
            background-color: #f8f9fa;
            color: #191c1d;
            font-family: 'Inter', sans-serif;
        }
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
            vertical-align: middle;
        }
        .form-focus-ring:focus {
            outline: none;
            border-color: #051125;
            box-shadow: 0 0 0 2px rgba(5, 17, 37, 0.1);
        }
        .glass-effect {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-0 md:p-gutter">
<main class="w-full max-w-[1200px] min-h-[800px] flex flex-col md:flex-row bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden border border-outline-variant">
<!-- Left Column: Branding & Mission -->
<section class="relative w-full md:w-5/12 bg-primary p-margin-page flex flex-col justify-between text-on-primary">
<div class="relative z-10">
<div class="flex items-center gap-stack-sm mb-stack-lg">
<div class="w-10 h-10 bg-secondary flex items-center justify-center rounded-lg">
<span class="material-symbols-outlined text-white" style="font-variation-settings: 'FILL' 1;">account_balance</span>
</div>
<div>
<h1 class="font-headline-sm text-headline-sm tracking-tight">SACCOS MS</h1>
<p class="font-label-sm text-label-sm text-secondary-fixed opacity-80">Tanzania Cooperative System</p>
</div>
</div>
<div class="space-y-stack-md">
<h2 class="font-headline-lg text-headline-lg leading-tight">Empowering Tanzanian Communities Through Secure Finance.</h2>
<p class="font-body-md text-body-md text-on-primary-container leading-relaxed">
                        Join over 500 cooperatives across the nation. Manage your savings, apply for loans, and grow your shares with the most trusted financial management platform in Tanzania.
                    </p>
</div>
</div>
<div class="relative z-10 mt-stack-lg">
<div class="glass-effect p-gutter rounded-xl">
<div class="flex items-center gap-stack-sm mb-stack-sm">
<span class="material-symbols-outlined text-secondary-fixed">verified_user</span>
<span class="font-label-md text-label-md uppercase tracking-wider text-secondary-fixed">NIDA Integrated</span>
</div>
<p class="font-body-sm text-body-sm opacity-90">
                        Our system is directly linked with the National Identification Authority (NIDA) to ensure seamless and secure member verification.
                    </p>
</div>
<div class="mt-stack-lg flex items-center justify-between text-on-primary/60">
<span class="font-label-sm text-label-sm">© 2026 SACCOS Management System</span>
<div class="flex gap-stack-sm">
<span class="material-symbols-outlined text-sm">security</span>
<span class="material-symbols-outlined text-sm">public</span>
</div>
</div>
</div>
</section>
<!-- Right Column: Registration Form -->
<section class="w-full md:w-7/12 p-margin-page md:p-stack-lg overflow-y-auto max-h-screen">
<!-- Top Utility: Language Toggle -->
<div class="flex justify-end mb-stack-lg">
<div class="inline-flex bg-surface-container-low p-1 rounded-full border border-outline-variant">
<a href="?lang=en" class="lang-btn px-4 py-1.5 rounded-full font-label-md text-label-md <?php echo $current_lang == 'en' ? 'bg-primary text-on-primary shadow-sm' : 'text-on-surface-variant hover:bg-surface-container'; ?> transition-all duration-200">EN</a>
<a href="?lang=sw" class="lang-btn px-4 py-1.5 rounded-full font-label-md text-label-md <?php echo $current_lang == 'sw' ? 'bg-primary text-on-primary shadow-sm' : 'text-on-surface-variant hover:bg-surface-container'; ?> transition-all duration-200">SW</a>
</div>
</div>
<div class="max-w-[480px] mx-auto">
<header class="mb-stack-lg">
<h3 class="font-headline-md text-headline-md text-primary mb-2"><?php echo $current_lang == 'sw' ? 'Fungua Akaunti' : 'Create Account'; ?></h3>
<p class="font-body-md text-body-md text-on-surface-variant"><?php echo $current_lang == 'sw' ? 'Jaza maelezo hapa chini kujiandikisha kwenye wasifu wako wa SACCOS.' : 'Fill in the details below to register your SACCOS profile.'; ?></p>
</header>
<form class="space-y-stack-md" method="POST" action="">
<input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

<!-- Name & Email -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-stack-md">
<div class="space-y-1.5">
<label class="font-label-md text-label-md text-on-surface-variant" for="fullname"><?php echo $current_lang == 'sw' ? 'Jina Kamili' : 'Full Name'; ?></label>
<input class="w-full p-3 bg-surface-container-low border border-outline-variant rounded-lg font-body-md text-body-md form-focus-ring transition-all" id="fullname" name="fullname" value="<?php echo htmlspecialchars($_POST['fullname'] ?? ''); ?>" placeholder="John Joseph Magu" required type="text"/>
</div>
<div class="space-y-1.5">
<label class="font-label-md text-label-md text-on-surface-variant" for="email"><?php echo $current_lang == 'sw' ? 'Barua pepe' : 'Email Address'; ?></label>
<input class="w-full p-3 bg-surface-container-low border border-outline-variant rounded-lg font-body-md text-body-md form-focus-ring transition-all" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" placeholder="john@example.co.tz" required type="email"/>
</div>
</div>
<!-- Phone & NIDA -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-stack-md">
<div class="space-y-1.5">
<label class="font-label-md text-label-md text-on-surface-variant" for="phone"><?php echo $current_lang == 'sw' ? 'Nambari ya Simu' : 'Phone Number'; ?></label>
<div class="relative">
<span class="absolute left-3 top-1/2 -translate-y-1/2 font-body-md text-on-surface-variant text-sm">+255</span>
<input class="w-full p-3 pl-12 bg-surface-container-low border border-outline-variant rounded-lg font-body-md text-body-md form-focus-ring transition-all" id="phone" name="phone" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" placeholder="712 345 678" required type="tel"/>
</div>
</div>
<div class="space-y-1.5">
<label class="font-label-md text-label-md text-on-surface-variant" for="nida"><?php echo $current_lang == 'sw' ? 'Nambari ya NIDA (Si Lazima)' : 'NIDA Number (Optional)'; ?></label>
<input class="w-full p-3 bg-surface-container-low border border-outline-variant rounded-lg font-body-md text-body-md form-focus-ring transition-all" id="nida" name="nida" value="<?php echo htmlspecialchars($_POST['nida'] ?? ''); ?>" placeholder="19900101-XXXXX-XXXXX-XX" type="text"/>
<p class="text-xs text-red-500 mt-1"><?php echo $current_lang == 'sw' ? 'Kumbuka: Kama tayari umejisajili na NIDA hii, tafadhali tumia NIDA tofauti au wasiliana na usaidizi.' : 'Note: If you already registered with this NIDA, please use a different NIDA or contact support.'; ?></p>
</div>
</div>
<!-- Gender & DOB -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-stack-md">
<div class="space-y-1.5">
<label class="font-label-md text-label-md text-on-surface-variant" for="gender"><?php echo $current_lang == 'sw' ? 'Jinsia' : 'Gender'; ?></label>
<select class="w-full p-3 bg-surface-container-low border border-outline-variant rounded-lg font-body-md text-body-md form-focus-ring transition-all" id="gender" name="gender">
<option value=""><?php echo $current_lang == 'sw' ? 'Chagua Jinsia' : 'Select Gender'; ?></option>
<option value="male" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'male') ? 'selected' : ''; ?>><?php echo $current_lang == 'sw' ? 'Me' : 'Male (Mume)'; ?></option>
<option value="female" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'female') ? 'selected' : ''; ?>><?php echo $current_lang == 'sw' ? 'Ke' : 'Female (Mke)'; ?></option>
</select>
</div>
<div class="space-y-1.5">
<label class="font-label-md text-label-md text-on-surface-variant" for="dob"><?php echo $current_lang == 'sw' ? 'Tarehe ya Kuzaliwa' : 'Date of Birth'; ?></label>
<input class="w-full p-3 bg-surface-container-low border border-outline-variant rounded-lg font-body-md text-body-md form-focus-ring transition-all" id="dob" name="dob" value="<?php echo htmlspecialchars($_POST['dob'] ?? ''); ?>" required type="date"/>
</div>
</div>
<!-- Password -->
<div class="space-y-1.5">
<label class="font-label-md text-label-md text-on-surface-variant" for="password"><?php echo $current_lang == 'sw' ? 'Nenosiri' : 'Password'; ?></label>
<div class="relative">
<input class="w-full p-3 bg-surface-container-low border border-outline-variant rounded-lg font-body-md text-body-md form-focus-ring transition-all" id="password" name="password" placeholder="••••••••" required type="password"/>
<button class="absolute right-3 top-1/2 -translate-y-1/2 text-on-surface-variant hover:text-primary" id="togglePassword" type="button">
<span class="material-symbols-outlined">visibility</span>
</button>
</div>
<p class="font-label-sm text-label-sm text-on-surface-variant/70"><?php echo $current_lang == 'sw' ? 'Lazima iwe na angalau herufi 8.' : 'Must be at least 8 characters long.'; ?></p>
</div>
<!-- Confirm Password -->
<div class="space-y-1.5">
<label class="font-label-md text-label-md text-on-surface-variant" for="confirm_password"><?php echo $current_lang == 'sw' ? 'Thibitisha Nenosiri' : 'Confirm Password'; ?></label>
<div class="relative">
<input class="w-full p-3 bg-surface-container-low border border-outline-variant rounded-lg font-body-md text-body-md form-focus-ring transition-all" id="confirm_password" name="confirm_password" placeholder="••••••••" required type="password"/>
<button class="absolute right-3 top-1/2 -translate-y-1/2 text-on-surface-variant hover:text-primary" id="toggleConfirmPassword" type="button">
<span class="material-symbols-outlined">visibility</span>
</button>
</div>
</div>
<!-- Terms -->
<div class="flex items-start gap-stack-sm py-2">
<input class="mt-1 rounded border-outline-variant text-secondary focus:ring-secondary cursor-pointer" id="terms" name="terms" type="checkbox" <?php echo isset($_POST['terms']) ? 'checked' : ''; ?>/>
<label class="font-body-sm text-body-sm text-on-surface-variant" for="terms">
                            <?php echo $current_lang == 'sw' ? 'Nakubali Masharti ya Huduma na Sera ya Faragha ya Mfumo wa Usimamizi wa SACCOS.' : 'I agree to the Terms of Service and Privacy Policy of the SACCOS Management System.'; ?>
                        </label>
</div>
<!-- Submit -->
<button class="w-full py-4 bg-primary hover:bg-primary-container text-on-primary font-label-md text-headline-sm rounded-lg transition-all duration-300 shadow-lg shadow-primary/10 active:scale-[0.98] mt-stack-md" type="submit">
                        <?php echo $current_lang == 'sw' ? 'Maliza Usajili' : 'Complete Registration'; ?>
                    </button>
</form>
<div class="mt-stack-lg pt-stack-md border-t border-outline-variant text-center">
<p class="font-body-md text-body-md text-on-surface-variant">
                        <?php echo $current_lang == 'sw' ? 'Tayari una akaunti ya mwanachama?' : 'Already have a member account?'; ?> 
                        <a class="text-secondary font-label-md hover:underline ml-1" href="login.php"><?php echo $current_lang == 'sw' ? 'Ingia hapa' : 'Login here'; ?></a>
</p>
</div>
</div>
</section>
</main>

<?php if ($message && $message_type == 'success'): ?>
<script>
Swal.fire({
    icon: 'success',
    title: '<?php echo $current_lang == 'sw' ? 'Usajili Umefanikiwa!' : 'Registration Successful!'; ?>',
    html: '<?php echo addslashes($message); ?>',
    confirmButtonColor: '#2c694e'
}).then(() => {
    window.location.href = 'login.php';
});
</script>
<?php elseif ($message && $message_type == 'error'): ?>
<script>
Swal.fire({
    icon: 'error',
    title: '<?php echo $current_lang == 'sw' ? 'Usajili Umeshindiwa' : 'Registration Failed'; ?>',
    html: '<?php echo addslashes($message); ?>',
    confirmButtonColor: '#2c694e'
});
</script>
<?php endif; ?>

<script>
// Password Toggle Logic for Password field
const togglePassword = document.getElementById('togglePassword');
const passwordInput = document.getElementById('password');

if (togglePassword) {
    togglePassword.addEventListener('click', () => {
        const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        passwordInput.setAttribute('type', type);
        const icon = togglePassword.querySelector('.material-symbols-outlined');
        icon.textContent = type === 'password' ? 'visibility' : 'visibility_off';
    });
}

// Password Toggle Logic for Confirm Password field
const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
const confirmPasswordInput = document.getElementById('confirm_password');

if (toggleConfirmPassword) {
    toggleConfirmPassword.addEventListener('click', () => {
        const type = confirmPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        confirmPasswordInput.setAttribute('type', type);
        const icon = toggleConfirmPassword.querySelector('.material-symbols-outlined');
        icon.textContent = type === 'password' ? 'visibility' : 'visibility_off';
    });
}

// NIDA Format Helper
const nidaInput = document.getElementById('nida');
if (nidaInput) {
    nidaInput.addEventListener('input', (e) => {
        let value = e.target.value.replace(/\D/g, '');
        if (value.length > 20) value = value.slice(0, 20);
        e.target.value = value;
    });
}
</script>
</body>
</html>