<?php
// reset_password.php
session_start();

// Database connection
$host = 'localhost';
$dbname = 'saccos_db';
$user = 'root';
$pass = '';

error_reporting(E_ALL);
ini_set('display_errors', 1);

function getDB() {
    global $host, $dbname, $user, $pass;
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        return $pdo;
    } catch (PDOException $e) {
        return null;
    }
}

// Validate token
function validateToken($token) {
    $db = getDB();
    if (!$db) return null;
    
    try {
        $stmt = $db->prepare("SELECT * FROM password_resets WHERE token = ? AND used = 0 AND expires_at > NOW()");
        $stmt->execute([$token]);
        return $stmt->fetch();
    } catch (Exception $e) {
        return null;
    }
}

// Update password
function updatePassword($email, $password) {
    $db = getDB();
    if (!$db) return false;
    
    try {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE email = ?");
        return $stmt->execute([$hashed, $email]);
    } catch (Exception $e) {
        return false;
    }
}

// Mark token as used
function markTokenUsed($token) {
    $db = getDB();
    if (!$db) return false;
    
    try {
        $stmt = $db->prepare("UPDATE password_resets SET used = 1 WHERE token = ?");
        return $stmt->execute([$token]);
    } catch (Exception $e) {
        return false;
    }
}

$token = $_GET['token'] ?? '';
$resetData = validateToken($token);
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $resetData) {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    
    if (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $email = $resetData['email'];
        
        if (updatePassword($email, $password)) {
            markTokenUsed($token);
            $success = true;
        } else {
            $error = 'Failed to reset password. Please try again.';
        }
    }
}

if (!$resetData && !$success) {
    $error = 'Invalid or expired reset link. Please request a new password reset.';
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Create New Password | SACCOS MS Tanzania</title>
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono&amp;display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<script id="tailwind-config">
      tailwind.config = {
        darkMode: "class",
        theme: {
          extend: {
            "colors": {
                    "on-secondary-fixed": "#002114",
                    "on-primary": "#ffffff",
                    "surface-container-high": "#e7e8e9",
                    "secondary-fixed": "#b1f0ce",
                    "inverse-on-surface": "#f0f1f2",
                    "error-container": "#ffdad6",
                    "on-error": "#ffffff",
                    "surface-bright": "#f8f9fa",
                    "secondary-container": "#aeeecb",
                    "on-tertiary-container": "#7290ac",
                    "tertiary-container": "#032840",
                    "surface-dark": "#1B263B",
                    "on-primary-container": "#828da7",
                    "on-tertiary-fixed": "#001d31",
                    "inverse-primary": "#bbc6e2",
                    "surface-card-dark": "#243046",
                    "on-primary-fixed-variant": "#3c475d",
                    "primary": "#051125",
                    "secondary-fixed-dim": "#95d4b3",
                    "inverse-surface": "#2e3132",
                    "surface-container-highest": "#e1e3e4",
                    "surface-tint": "#545e76",
                    "on-background": "#191c1d",
                    "on-surface-variant": "#45474d",
                    "status-pending": "#F59E0B",
                    "tertiary": "#001221",
                    "surface-variant": "#e1e3e4",
                    "outline": "#75777d",
                    "surface-container": "#edeeef",
                    "on-secondary": "#ffffff",
                    "on-secondary-container": "#316e52",
                    "primary-fixed": "#d7e2ff",
                    "on-tertiary": "#ffffff",
                    "on-surface": "#191c1d",
                    "tertiary-fixed-dim": "#abcae8",
                    "surface": "#f8f9fa",
                    "error": "#ba1a1a",
                    "surface-container-lowest": "#ffffff",
                    "status-active": "#0D6EFD",
                    "on-tertiary-fixed-variant": "#2b4963",
                    "surface-dim": "#d9dadb",
                    "on-primary-fixed": "#101b30",
                    "surface-container-low": "#f3f4f5",
                    "primary-container": "#1b263b",
                    "status-overdue": "#DC3545",
                    "secondary": "#2c694e",
                    "primary-fixed-dim": "#bbc6e2",
                    "outline-variant": "#c5c6cd",
                    "tertiary-fixed": "#cce5ff",
                    "status-approved": "#2D6A4F",
                    "background": "#f8f9fa",
                    "on-error-container": "#93000a",
                    "on-primary-fixed-variant": "#3c475d"
            },
            "borderRadius": {
                    "DEFAULT": "0.125rem",
                    "lg": "0.25rem",
                    "xl": "0.5rem",
                    "full": "0.75rem"
            },
            "spacing": {
                    "stack-sm": "12px",
                    "margin-page": "32px",
                    "stack-md": "24px",
                    "gutter": "24px",
                    "base": "8px",
                    "margin-mobile": "16px",
                    "stack-lg": "48px"
            },
            "fontFamily": {
                    "headline-md": ["Inter"],
                    "body-md": ["Inter"],
                    "body-sm": ["Inter"],
                    "body-lg": ["Inter"],
                    "headline-sm": ["Inter"],
                    "headline-lg-mobile": ["Inter"],
                    "label-sm": ["Inter"],
                    "headline-lg": ["Inter"],
                    "data-mono": ["jetbrainsMono"],
                    "label-md": ["Inter"]
            },
            "fontSize": {
                    "headline-md": ["24px", {"lineHeight": "32px", "fontWeight": "600"}],
                    "body-md": ["16px", {"lineHeight": "24px", "fontWeight": "400"}],
                    "body-sm": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                    "body-lg": ["18px", {"lineHeight": "28px", "fontWeight": "400"}],
                    "headline-sm": ["20px", {"lineHeight": "28px", "fontWeight": "600"}],
                    "headline-lg-mobile": ["24px", {"lineHeight": "32px", "fontWeight": "700"}],
                    "label-sm": ["12px", {"lineHeight": "16px", "letterSpacing": "0.02em", "fontWeight": "500"}],
                    "headline-lg": ["32px", {"lineHeight": "40px", "letterSpacing": "-0.02em", "fontWeight": "700"}],
                    "data-mono": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                    "label-md": ["14px", {"lineHeight": "20px", "letterSpacing": "0.01em", "fontWeight": "600"}]
            }
          },
        },
      }
    </script>
<style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        .form-focus-ring:focus {
            outline: none;
            box-shadow: 0 0 0 2px #051125;
        }
        .password-strength {
            height: 4px;
            transition: all 0.3s ease;
        }
    </style>
</head>
<body class="bg-background font-body-md text-on-surface antialiased overflow-hidden">
<main class="flex min-h-screen">
<!-- Left Sidebar -->
<section class="hidden lg:flex lg:w-2/5 xl:w-1/3 bg-primary-container relative flex-col justify-between p-margin-page overflow-hidden">
<div class="absolute inset-0 opacity-10 pointer-events-none"></div>
<div class="relative z-10">
<div class="flex items-center gap-3 mb-12">
<div class="bg-on-primary-fixed-variant p-2 rounded-lg">
<span class="material-symbols-outlined text-primary-fixed text-[32px]">account_balance</span>
</div>
<div>
<h1 class="font-headline-md text-headline-md text-on-primary tracking-tight">SACCOS MS</h1>
<p class="font-label-sm text-label-sm text-on-primary-container uppercase tracking-widest">Tanzania</p>
</div>
</div>
<div class="space-y-6 max-w-sm">
<h2 class="font-headline-lg text-headline-lg text-white leading-tight">Create New Password</h2>
<p class="font-body-md text-body-md text-on-primary-container">
                        Choose a strong, unique password for your account. Make sure it's something you can remember but others can't guess.
                    </p>
<div class="pt-8 space-y-4">
<div class="flex items-start gap-4">
<span class="material-symbols-outlined text-secondary-fixed mt-1">lock</span>
<div>
<p class="font-label-md text-label-md text-white">Minimum 6 characters</p>
<p class="font-body-sm text-body-sm text-on-primary-container">Use a mix of letters, numbers, and symbols</p>
</div>
</div>
<div class="flex items-start gap-4">
<span class="material-symbols-outlined text-secondary-fixed mt-1">shield_lock</span>
<div>
<p class="font-label-md text-label-md text-white">Password encrypted</p>
<p class="font-body-sm text-body-sm text-on-primary-container">Your password is hashed and securely stored</p>
</div>
</div>
</div>
</div>
</div>
<div class="relative z-10 border-t border-on-primary-fixed-variant/30 pt-6">
<p class="font-label-sm text-label-sm text-on-primary-container">© 2024 SACCOS Management System. All rights reserved.</p>
</div>
</section>

<!-- Right Side: Reset Form -->
<section class="flex-1 bg-surface flex flex-col justify-center items-center px-6 lg:px-margin-page relative">
<div class="lg:hidden absolute top-8 left-8 flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-2xl">account_balance</span>
<span class="font-headline-sm text-headline-sm text-primary">SACCOS MS</span>
</div>

<div class="w-full max-w-[420px] space-y-8">
<div class="space-y-2 text-center lg:text-left">
<h2 class="font-headline-lg text-headline-lg text-primary">Create New Password</h2>
<p class="font-body-md text-body-md text-on-surface-variant">
                        Enter your new password below to reset your account access.
                    </p>
</div>

<?php if ($error): ?>
<div class="bg-red-50 border-l-4 border-red-500 p-4 rounded">
    <div class="flex items-center">
        <span class="material-symbols-outlined text-red-500 mr-2">error</span>
        <p class="text-red-700 text-sm"><?php echo htmlspecialchars($error); ?></p>
    </div>
    <?php if (strpos($error, 'expired') !== false || strpos($error, 'Invalid') !== false): ?>
    <div class="mt-3">
        <a href="forgot_password.php" class="text-red-600 hover:underline text-sm">Request new reset link →</a>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="bg-green-50 border-l-4 border-green-500 p-4 rounded">
    <div class="flex items-center">
        <span class="material-symbols-outlined text-green-500 mr-2">check_circle</span>
        <div>
            <p class="text-green-700 text-sm font-medium">Password reset successful!</p>
            <p class="text-green-600 text-xs mt-1">Redirecting to login page...</p>
        </div>
    </div>
</div>
<script>
    setTimeout(function() {
        window.location.href = 'login.php';
    }, 3000);
</script>
<?php endif; ?>

<?php if (!$success && $resetData): ?>
<form method="POST" action="" id="resetForm">
<div class="space-y-5">
<div>
<label class="font-label-md text-label-md text-on-surface block mb-2">New Password</label>
<div class="relative">
<div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-outline">
<span class="material-symbols-outlined text-xl">lock</span>
</div>
<input type="password" name="password" id="password" required
       class="w-full pl-10 pr-4 py-3 bg-white border border-outline-variant rounded text-on-surface font-body-md transition-all form-focus-ring"
       placeholder="Enter new password">
</div>
<div class="mt-2">
<div class="password-strength bg-gray-200 rounded-full overflow-hidden">
<div id="strengthBar" class="h-full w-0 transition-all duration-300"></div>
</div>
<p id="strengthText" class="text-xs mt-1 text-gray-500">Password strength</p>
</div>
</div>

<div>
<label class="font-label-md text-label-md text-on-surface block mb-2">Confirm New Password</label>
<div class="relative">
<div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-outline">
<span class="material-symbols-outlined text-xl">lock</span>
</div>
<input type="password" name="confirm_password" id="confirm_password" required
       class="w-full pl-10 pr-4 py-3 bg-white border border-outline-variant rounded text-on-surface font-body-md transition-all form-focus-ring"
       placeholder="Confirm new password">
</div>
<p id="matchMessage" class="text-xs mt-1"></p>
</div>

<div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
<div class="flex items-start gap-3">
<span class="material-symbols-outlined text-yellow-600">info</span>
<div class="text-xs text-yellow-800">
<p class="font-medium mb-1">Password Requirements:</p>
<ul class="space-y-1">
<li>✓ Minimum 6 characters</li>
<li>✓ Use a mix of letters and numbers</li>
<li>✓ Avoid common passwords</li>
</ul>
</div>
</div>
</div>

<button type="submit" id="submitBtn"
        class="w-full bg-status-approved hover:bg-secondary text-white font-label-md text-label-md py-3.5 rounded shadow-sm transition-all duration-200 flex justify-center items-center gap-2">
<span>Reset Password</span>
<span class="material-symbols-outlined text-lg">check_circle</span>
</button>
</div>
</form>
<?php endif; ?>

<div class="text-center mt-6">
<a class="inline-flex items-center gap-2 text-primary font-label-md text-label-md hover:underline transition-all" href="login.php">
<span class="material-symbols-outlined text-base">arrow_back</span>
Back to Login
</a>
</div>

<div class="pt-8 border-t border-outline-variant mt-6">
<div class="flex flex-wrap justify-center items-center gap-8 opacity-60">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-xl">lock</span>
<span class="font-label-sm text-label-sm uppercase tracking-tighter">SSL Secured</span>
</div>
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-xl">shield_lock</span>
<span class="font-label-sm text-label-sm uppercase tracking-tighter">Encrypted</span>
</div>
</div>
</div>
</div>
</section>
</main>

<script>
    // Password strength checker
    const passwordInput = document.getElementById('password');
    const confirmInput = document.getElementById('confirm_password');
    const strengthBar = document.getElementById('strengthBar');
    const strengthText = document.getElementById('strengthText');
    const matchMessage = document.getElementById('matchMessage');
    
    function checkPasswordStrength(password) {
        let strength = 0;
        if (password.length >= 6) strength++;
        if (password.length >= 8) strength++;
        if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength++;
        if (password.match(/\d/)) strength++;
        if (password.match(/[^a-zA-Z\d]/)) strength++;
        
        let percent = Math.min(strength * 20, 100);
        let color, text;
        
        if (percent <= 20) { color = '#ef4444'; text = 'Weak'; }
        else if (percent <= 40) { color = '#f59e0b'; text = 'Fair'; }
        else if (percent <= 60) { color = '#eab308'; text = 'Good'; }
        else if (percent <= 80) { color = '#3b82f6'; text = 'Strong'; }
        else { color = '#10b981'; text = 'Very Strong'; }
        
        strengthBar.style.width = percent + '%';
        strengthBar.style.backgroundColor = color;
        strengthText.innerHTML = text;
        strengthText.style.color = color;
    }
    
    function checkMatch() {
        const password = passwordInput.value;
        const confirm = confirmInput.value;
        
        if (confirm.length === 0) {
            matchMessage.innerHTML = '';
            return;
        }
        
        if (password === confirm) {
            matchMessage.innerHTML = '✓ Passwords match';
            matchMessage.style.color = '#10b981';
        } else {
            matchMessage.innerHTML = '✗ Passwords do not match';
            matchMessage.style.color = '#ef4444';
        }
    }
    
    passwordInput?.addEventListener('input', function() {
        checkPasswordStrength(this.value);
        checkMatch();
    });
    
    confirmInput?.addEventListener('input', checkMatch);
    
    document.getElementById('resetForm')?.addEventListener('submit', function(e) {
        const password = passwordInput.value;
        const confirm = confirmInput.value;
        
        if (password.length < 6) {
            e.preventDefault();
            alert('Password must be at least 6 characters long.');
            return;
        }
        
        if (password !== confirm) {
            e.preventDefault();
            alert('Passwords do not match.');
            return;
        }
        
        const btn = document.getElementById('submitBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined animate-spin">progress_activity</span> Resetting...';
    });
</script>
</body>
</html>