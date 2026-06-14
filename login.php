<?php
require_once __DIR__ . '/config/config.php';

// If already logged in, redirect to dashboard
if (isset($_SESSION['user_id'])) {
    // Redirect based on role
    $role = $_SESSION['user_role'] ?? 'member';
    switch($role) {
        case 'admin':
            header("Location: admin/dashboard.php");
            break;
        case 'manager':
            header("Location: manager/dashboard.php");
            break;
        case 'accountant':
            header("Location: accountant/dashboard.php");
            break;
        case 'loan_officer':
            header("Location: loan_officer/dashboard.php");
            break;
        case 'auditor':
            header("Location: auditor/dashboard.php");
            break;
        default:
            header("Location: member/dashboard.php");
    }
    exit();
}

$page_title = 'Login | SACCOS MS';
$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'en';
$message = '';
$message_type = '';

// Handle language switching
if (isset($_GET['lang'])) {
    $lang = $_GET['lang'];
    if ($lang == 'sw') {
        $_SESSION['lang'] = 'sw';
        setcookie('lang', 'sw', time() + (86400 * 30), '/');
    } else {
        $_SESSION['lang'] = 'en';
        setcookie('lang', 'en', time() + (86400 * 30), '/');
    }
    header("Location: login.php");
    exit();
}

$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'en';

// Generate CSRF token
$csrf_token = generateCSRFToken();

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = t('invalid_token');
        $message_type = 'error';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);
        
        if (empty($username) || empty($password)) {
            $message = t('fill_fields');
            $message_type = 'error';
        } else {
            try {
                // Database connection
                $host = 'localhost';
                $dbname = 'saccos_db';
                $user = 'root';
                $pass = '';
                
                $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
                $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                
                // Check user credentials
                $stmt = $conn->prepare("SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1");
                $stmt->execute([$username, $username]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($password, $user['password'])) {
                    // Set session
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_name'] = $user['full_name'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['member_id'] = $user['member_id'];
                    
                    // Update last login
                    $updateStmt = $conn->prepare("UPDATE users SET last_login = NOW(), last_ip = ? WHERE id = ?");
                    $updateStmt->execute([$_SERVER['REMOTE_ADDR'] ?? '', $user['id']]);
                    
                    // Handle remember me
                    if ($remember) {
                        $token = bin2hex(random_bytes(32));
                        $updateStmt = $conn->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
                        $updateStmt->execute([$token, $user['id']]);
                        setcookie('remember_token', $token, time() + (86400 * 30), '/');
                    }
                    
                    // Log activity
                    $logStmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
                    $logStmt->execute([
                        $user['id'],
                        'login',
                        "User logged in successfully. Role: " . $user['role'],
                        $_SERVER['REMOTE_ADDR'] ?? '',
                        $_SERVER['HTTP_USER_AGENT'] ?? ''
                    ]);
                    
                    // Redirect based on role
                    $role = $user['role'];
                    switch($role) {
                        case 'admin':
                            header("Location: admin/dashboard.php");
                            break;
                        case 'manager':
                            header("Location: manager/dashboard.php");
                            break;
                        case 'accountant':
                            header("Location: accountant/dashboard.php");
                            break;
                        case 'loan_officer':
                            header("Location: loan_officer/dashboard.php");
                            break;
                        case 'auditor':
                            header("Location: auditor/dashboard.php");
                            break;
                        default:
                            header("Location: member/dashboard.php");
                    }
                    exit();
                } else {
                    // Check if account exists but is inactive
                    $stmt = $conn->prepare("SELECT is_active FROM users WHERE username = ? OR email = ?");
                    $stmt->execute([$username, $username]);
                    $inactiveUser = $stmt->fetch();
                    
                    if ($inactiveUser && $inactiveUser['is_active'] == 0) {
                        $message = t('account_inactive');
                    } else {
                        $message = t('login_failed');
                    }
                    $message_type = 'error';
                    
                    // Log failed attempt
                    $logStmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent) VALUES (NULL, 'login_failed', ?, ?, ?)");
                    $logStmt->execute([
                        "Failed login attempt for: $username",
                        $_SERVER['REMOTE_ADDR'] ?? '',
                        $_SERVER['HTTP_USER_AGENT'] ?? ''
                    ]);
                }
            } catch (Exception $e) {
                $message = 'System error. Please try again.';
                $message_type = 'error';
                error_log("Login error: " . $e->getMessage());
            }
        }
    }
}

// Translations
$translations = [
    'en' => [
        'page_title' => 'Login | SACCOS MS',
        'brand_name' => 'SACCOS MS',
        'hero_title' => 'Empowering Tanzanian Communities Through Secure Finance',
        'hero_desc' => 'Manage your shares, loans, and savings with confidence. Our institutional-grade security ensures your cooperative\'s growth is protected by the latest financial technology.',
        'encryption' => 'Bank-Level Encryption',
        'members_support' => 'Supporting 50,000+ Members',
        'welcome_back' => 'Welcome Back',
        'enter_details' => 'Please enter your details to access your account.',
        'email_username' => 'Email Address / Username',
        'password' => 'Password',
        'forgot_password' => 'Forgot Password?',
        'remember_me' => 'Remember this device for 30 days',
        'login' => 'Login',
        'authenticating' => 'Authenticating...',
        'no_account' => 'Don\'t have an account?',
        'register_here' => 'Register here',
        'pci_compliant' => 'PCI Compliant',
        'ssl_secured' => 'SSL Secured',
        'copyright' => '© 2026 SACCOS Management System. Tanzania.',
        'login_failed' => 'Invalid username or password.',
        'fill_fields' => 'Please fill in all fields.',
        'invalid_token' => 'Invalid security token. Please refresh the page.',
        'too_many_attempts' => 'Too many login attempts. Please try again later.',
        'account_inactive' => 'Your account is inactive. Please contact administrator.'
    ],
    'sw' => [
        'page_title' => 'Ingia | SACCOS MS',
        'brand_name' => 'SACCOS MS',
        'hero_title' => 'Kuwezesha Jumuiya za Tanzania Kupitia Fedha Salama',
        'hero_desc' => 'Dhibiti hisa zako, mikopo, na akiba kwa ujasiri. Usalama wetu wa kiwango cha kitaasisi unahakikisha ukuaji wa ushirika wako unalindwa na teknolojia ya kisasa ya kifedha.',
        'encryption' => 'Usimbaji Ficho wa Benki',
        'members_support' => 'Kusaidia Wanachama 50,000+',
        'welcome_back' => 'Karibu Tena',
        'enter_details' => 'Tafadhali ingiza maelezo yako kufikia akaunti yako.',
        'email_username' => 'Barua pepe / Jina la mtumiaji',
        'password' => 'Nenosiri',
        'forgot_password' => 'Umesahau Nenosiri?',
        'remember_me' => 'Nikumbukie kifaa hiki kwa siku 30',
        'login' => 'Ingia',
        'authenticating' => 'Inathibitisha...',
        'no_account' => 'Huna akaunti?',
        'register_here' => 'Jisajili hapa',
        'pci_compliant' => 'Inatii PCI',
        'ssl_secured' => 'Salama ya SSL',
        'copyright' => '© 2026 Mfumo wa Usimamizi wa SACCOS. Tanzania.',
        'login_failed' => 'Jina la mtumiaji au nenosiri si sahihi.',
        'fill_fields' => 'Tafadhali jaza sehemu zote.',
        'invalid_token' => 'Tokeni isiyo sahihi. Tafadhali onyesha upya ukurasa.',
        'too_many_attempts' => 'Majaribio mengi ya kuingia. Tafadhali jaribu tena baadaye.',
        'account_inactive' => 'Akaunti yako haifanyi kazi. Tafadhali wasiliana na msimamizi.'
    ]
];

function t($key) {
    global $translations, $current_lang;
    return $translations[$current_lang][$key] ?? $translations['en'][$key] ?? $key;
}
?>
<!DOCTYPE html>
<html class="light" lang="<?php echo $current_lang; ?>">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title><?php echo t('page_title'); ?></title>
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono&amp;display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8f9fa;
        }
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-in {
            animation: fadeIn 0.5s ease-out;
        }
    </style>
<script id="tailwind-config">
        tailwind.config = {
          darkMode: "class",
          theme: {
            extend: {
              "colors": {
                      "secondary-fixed": "#b1f0ce",
                      "surface-container-highest": "#e1e3e4",
                      "outline": "#75777d",
                      "surface": "#f8f9fa",
                      "tertiary-container": "#032840",
                      "primary-container": "#1b263b",
                      "on-secondary-container": "#316e52",
                      "inverse-on-surface": "#f0f1f2",
                      "error": "#ba1a1a",
                      "on-primary-fixed-variant": "#3c475d",
                      "surface-card-dark": "#243046",
                      "primary-fixed": "#d7e2ff",
                      "on-primary": "#ffffff",
                      "on-tertiary-fixed": "#001d31",
                      "surface-container-high": "#e7e8e9",
                      "primary": "#051125",
                      "on-error": "#ffffff",
                      "on-primary-fixed": "#101b30",
                      "on-secondary-fixed-variant": "#0e5138",
                      "surface-container-low": "#f3f4f5",
                      "on-error-container": "#93000a",
                      "on-tertiary-fixed-variant": "#2b4963",
                      "on-surface": "#191c1d",
                      "error-container": "#ffdad6",
                      "on-primary-container": "#828da7",
                      "surface-container-lowest": "#ffffff",
                      "tertiary": "#001221",
                      "surface-container": "#edeeef",
                      "on-surface-variant": "#45474d",
                      "secondary": "#2c694e",
                      "on-tertiary": "#ffffff",
                      "surface-bright": "#f8f9fa",
                      "secondary-container": "#aeeecb",
                      "tertiary-fixed-dim": "#abcae8",
                      "status-approved": "#2D6A4F",
                      "primary-fixed-dim": "#bbc6e2",
                      "status-overdue": "#DC3545",
                      "outline-variant": "#c5c6cd",
                      "surface-dim": "#d9dadb",
                      "on-tertiary-container": "#7290ac",
                      "on-secondary-fixed": "#002114",
                      "inverse-primary": "#bbc6e2",
                      "surface-variant": "#e1e3e4",
                      "inverse-surface": "#2e3132",
                      "status-pending": "#F59E0B",
                      "surface-tint": "#545e76",
                      "background": "#f8f9fa",
                      "tertiary-fixed": "#cce5ff",
                      "status-active": "#0D6EFD",
                      "on-background": "#191c1d",
                      "surface-dark": "#1B263B",
                      "secondary-fixed-dim": "#95d4b3",
                      "on-secondary": "#ffffff"
              },
              "borderRadius": {
                      "DEFAULT": "0.125rem",
                      "lg": "0.25rem",
                      "xl": "0.5rem",
                      "full": "0.75rem"
              },
              "spacing": {
                      "stack-md": "24px",
                      "margin-page": "32px",
                      "stack-lg": "48px",
                      "margin-mobile": "16px",
                      "stack-sm": "12px",
                      "gutter": "24px",
                      "base": "8px"
              },
              "fontFamily": {
                      "headline-sm": ["Inter"],
                      "label-sm": ["Inter"],
                      "label-md": ["Inter"],
                      "headline-md": ["Inter"],
                      "headline-lg": ["Inter"],
                      "body-lg": ["Inter"],
                      "data-mono": ["jetbrainsMono"],
                      "body-sm": ["Inter"],
                      "body-md": ["Inter"]
              },
              "fontSize": {
                      "headline-sm": ["20px", {"lineHeight": "28px", "fontWeight": "600"}],
                      "label-sm": ["12px", {"lineHeight": "16px", "letterSpacing": "0.02em", "fontWeight": "500"}],
                      "label-md": ["14px", {"lineHeight": "20px", "letterSpacing": "0.01em", "fontWeight": "600"}],
                      "headline-md": ["24px", {"lineHeight": "32px", "fontWeight": "600"}],
                      "headline-lg": ["32px", {"lineHeight": "40px", "letterSpacing": "-0.02em", "fontWeight": "700"}],
                      "body-lg": ["18px", {"lineHeight": "28px", "fontWeight": "400"}],
                      "data-mono": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                      "body-sm": ["14px", {"lineHeight": "20px", "fontWeight": "400"}],
                      "body-md": ["16px", {"lineHeight": "24px", "fontWeight": "400"}]
              }
            },
          },
        }
    </script>
</head>
<body class="bg-surface text-on-surface">
<main class="flex flex-col md:flex-row min-h-screen">
<!-- Left Sidebar: Brand & Trust (Split-screen) -->
<section class="hidden md:flex md:w-[40%] bg-primary-container relative flex-col justify-between p-stack-lg overflow-hidden">
<!-- Subtle Atmospheric Background -->
<div class="absolute inset-0 opacity-10 pointer-events-none">
<div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_var(--tw-gradient-stops))] from-secondary-container via-transparent to-transparent"></div>
</div>
<!-- Logo Area -->
<div class="relative z-10">
<div class="flex items-center gap-3">
<div class="w-10 h-10 bg-secondary flex items-center justify-center rounded-lg">
<span class="material-symbols-outlined text-white" data-icon="account_balance">account_balance</span>
</div>
<h1 class="font-headline-md text-headline-md text-on-primary"><?php echo t('brand_name'); ?></h1>
</div>
</div>
<!-- Value Proposition -->
<div class="relative z-10 mb-stack-lg">
<h2 class="font-headline-lg text-headline-lg text-on-primary mb-stack-sm leading-tight">
                    <?php echo t('hero_title'); ?>
                </h2>
<p class="font-body-lg text-body-lg text-on-primary-container">
                    <?php echo t('hero_desc'); ?>
                </p>
<div class="mt-stack-md flex flex-col gap-4">
<div class="flex items-center gap-3 text-secondary-fixed">
<span class="material-symbols-outlined" data-icon="verified_user">verified_user</span>
<span class="font-label-md text-label-md"><?php echo t('encryption'); ?></span>
</div>
<div class="flex items-center gap-3 text-secondary-fixed">
<span class="material-symbols-outlined" data-icon="group">group</span>
<span class="font-label-md text-label-md"><?php echo t('members_support'); ?></span>
</div>
</div>
</div>
<!-- Sidebar Graphic -->
<div class="relative z-10 w-full h-64 rounded-xl overflow-hidden shadow-2xl">
<img class="w-full h-full object-cover" alt="Financial Dashboard" src="https://lh3.googleusercontent.com/aida-public/AB6AXuA6GftlD6sWIWFvi5kF7Dk_0m-Y1qkvqQ_nPP1ks_nu-KD28TefSLoYXSdt7mqwSTZABML4s6FvO_PZco0iFIyJpY2lBe3YJhVSaxcZ43zLFCnFoOIUquG7FLVSfuqRzdAIuwdI9IFFOA0WpqtWp5KtwvSX9uMXbBDQ_bQPFVUKOQT9GBtC26GPbNdehWRoXEJPLIELJ-_R5TA97m6_1NnLKlfU0P3Vbx3YU-V_NwLzO-tEe9BYQ8c"/>
</div>
</section>

<!-- Right Side: Login Form -->
<section class="flex-1 flex flex-col relative bg-surface">
<!-- Utility Top Bar (Language Toggle) -->
<header class="h-16 flex items-center justify-end px-gutter">
<div class="flex bg-surface-container-high p-1 rounded-full border border-outline-variant">
<a href="?lang=en" class="px-4 py-1.5 rounded-full font-label-md text-label-md <?php echo $current_lang == 'en' ? 'bg-white text-primary shadow-sm' : 'text-on-surface-variant hover:text-on-surface'; ?> transition-all duration-200">EN</a>
<a href="?lang=sw" class="px-4 py-1.5 rounded-full font-label-md text-label-md <?php echo $current_lang == 'sw' ? 'bg-white text-primary shadow-sm' : 'text-on-surface-variant hover:text-on-surface'; ?> transition-all duration-200">SW</a>
</div>
</header>

<!-- Main Content Container -->
<div class="flex-1 flex items-center justify-center p-gutter">
<div class="w-full max-w-[440px] animate-in fade-in slide-in-from-bottom-4 duration-700">
<!-- Form Header -->
<div class="mb-stack-md">
<h3 class="font-headline-lg text-headline-lg text-primary mb-2"><?php echo t('welcome_back'); ?></h3>
<p class="font-body-md text-body-md text-on-surface-variant"><?php echo t('enter_details'); ?></p>
</div>

<!-- Display error/success message -->
<?php if ($message): ?>
<div class="mb-4 p-3 rounded-lg <?php echo $message_type == 'success' ? 'bg-green-100 text-green-700 border border-green-200' : 'bg-red-100 text-red-700 border border-red-200'; ?> text-center">
    <?php echo $message; ?>
</div>
<?php endif; ?>

<!-- Login Form - Direct POST without API -->
<form method="POST" action="">
<input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

<!-- Email/Username -->
<div>
<label class="block font-label-md text-label-md text-on-surface mb-2" for="identifier"><?php echo t('email_username'); ?></label>
<div class="relative">
<span class="absolute left-3 top-1/2 -translate-y-1/2 material-symbols-outlined text-outline" data-icon="person">person</span>
<input class="w-full pl-11 pr-4 py-3 rounded-lg border border-outline-variant bg-surface-container-lowest text-on-surface focus:ring-2 focus:ring-primary focus:border-primary transition-all duration-200" id="identifier" name="username" type="text" placeholder="e.g. john.doe@example.com" required autocomplete="username" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"/>
</div>
</div>

<!-- Password -->
<div>
<div class="flex justify-between items-center mb-2">
<label class="font-label-md text-label-md text-on-surface" for="password"><?php echo t('password'); ?></label>
<a class="font-label-md text-label-md text-secondary hover:underline" href="forgot_password.php"><?php echo t('forgot_password'); ?></a>
</div>
<div class="relative">
<span class="absolute left-3 top-1/2 -translate-y-1/2 material-symbols-outlined text-outline" data-icon="lock">lock</span>
<input class="w-full pl-11 pr-12 py-3 rounded-lg border border-outline-variant bg-surface-container-lowest text-on-surface focus:ring-2 focus:ring-primary focus:border-primary transition-all duration-200" id="password" name="password" type="password" placeholder="••••••••" required autocomplete="current-password"/>
<button type="button" id="togglePassword" class="absolute right-3 top-1/2 -translate-y-1/2 text-outline hover:text-on-surface">
<span class="material-symbols-outlined" data-icon="visibility">visibility</span>
</button>
</div>
</div>

<!-- Remember Me -->
<div class="flex items-center py-2">
<input class="w-4 h-4 rounded text-secondary border-outline-variant focus:ring-secondary" id="remember" name="remember" type="checkbox"/>
<label class="ml-2 font-body-sm text-body-sm text-on-surface-variant select-none" for="remember"><?php echo t('remember_me'); ?></label>
</div>

<!-- Primary CTA -->
<button type="submit" id="loginBtn" class="w-full py-4 bg-secondary hover:bg-on-secondary-container text-white font-label-md text-label-md rounded-lg shadow-md transition-all duration-300 hover:scale-[1.01] active:scale-[0.99] flex items-center justify-center gap-2">
<span><?php echo t('login'); ?></span>
<span class="material-symbols-outlined text-[18px]" data-icon="login">login</span>
</button>

<!-- Secondary Action -->
<div class="pt-stack-sm text-center">
<p class="font-body-md text-body-md text-on-surface-variant">
                                <?php echo t('no_account'); ?> 
                                <a class="text-secondary font-label-md hover:underline" href="register.php"><?php echo t('register_here'); ?></a>
</p>
</div>
</form>

<!-- Footer Trust Tags -->
<div class="mt-stack-lg flex flex-wrap justify-center gap-x-gutter gap-y-2 opacity-50 grayscale hover:grayscale-0 transition-all duration-500">
<div class="flex items-center gap-1">
<span class="material-symbols-outlined text-[16px]" data-icon="shield">shield</span>
<span class="font-label-sm text-label-sm uppercase tracking-wider"><?php echo t('pci_compliant'); ?></span>
</div>
<div class="flex items-center gap-1">
<span class="material-symbols-outlined text-[16px]" data-icon="gpp_good">gpp_good</span>
<span class="font-label-sm text-label-sm uppercase tracking-wider"><?php echo t('ssl_secured'); ?></span>
</div>
</div>
</div>
</div>

<!-- Mobile Footer -->
<footer class="md:hidden p-gutter text-center border-t border-outline-variant">
<p class="font-label-sm text-label-sm text-on-surface-variant"><?php echo t('copyright'); ?></p>
</footer>
</section>
</main>

<script>
// Toggle password visibility
const togglePassword = document.getElementById('togglePassword');
const passwordInput = document.getElementById('password');

if (togglePassword) {
    togglePassword.addEventListener('click', function() {
        const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        passwordInput.setAttribute('type', type);
        const icon = this.querySelector('.material-symbols-outlined');
        icon.textContent = type === 'password' ? 'visibility' : 'visibility_off';
    });
}

// Auto-hide message after 5 seconds
<?php if ($message): ?>
setTimeout(function() {
    const msgDiv = document.querySelector('.bg-red-100, .bg-green-100');
    if (msgDiv) {
        msgDiv.style.display = 'none';
    }
}, 5000);
<?php endif; ?>
</script>
</body>
</html>