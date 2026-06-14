<?php
// forgot_password.php
session_start();

// Database connection
$db_host = 'localhost';
$db_name = 'saccos_db';
$db_user = 'root';
$db_pass = '';

// Error Reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Create logs directory if not exists
$logDir = __DIR__ . '/logs';
if (!file_exists($logDir)) {
    mkdir($logDir, 0777, true);
}

// Load PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/config/phpmailer/PHPMailer.php';
require_once __DIR__ . '/config/phpmailer/SMTP.php';
require_once __DIR__ . '/config/phpmailer/Exception.php';

// Database connection function
function getDB() {
    global $db_host, $db_name, $db_user, $db_pass;
    try {
        $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        return $pdo;
    } catch (PDOException $e) {
        error_log("Database connection error: " . $e->getMessage());
        return null;
    }
}

// Generate secure token
function generateToken($length = 64) {
    return bin2hex(random_bytes($length));
}

// Get user by email
function getUserByEmail($email) {
    $db = getDB();
    if (!$db) return null;
    
    try {
        $stmt = $db->prepare("SELECT u.id, u.email, u.full_name, u.username, u.role, 
                              m.id as member_id, m.first_name, m.last_name 
                              FROM users u 
                              LEFT JOIN members m ON u.member_id = m.id 
                              WHERE u.email = ? AND u.is_active = 1");
        $stmt->execute([$email]);
        return $stmt->fetch();
    } catch (Exception $e) {
        error_log("getUserByEmail error: " . $e->getMessage());
        return null;
    }
}

// Create password reset token - MUDA WA 24 HOURS
function createResetToken($email) {
    $db = getDB();
    if (!$db) return ['success' => false, 'error' => 'Database connection failed'];
    
    try {
        // Clean old expired tokens (zaidi ya 24 hours)
        $cleanup = $db->prepare("DELETE FROM password_resets WHERE expires_at < DATE_SUB(NOW(), INTERVAL 24 HOUR) OR used = 1");
        $cleanup->execute();
        
        // Create new token
        $token = generateToken();
        $expiresAt = date('Y-m-d H:i:s', time() + 86400); // 24 HOURS = 86400 seconds
        
        $stmt = $db->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$email, $token, $expiresAt]);
        
        return ['success' => true, 'token' => $token];
        
    } catch (Exception $e) {
        error_log("createResetToken error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Failed to create reset token'];
    }
}

// Send password reset email
function sendResetEmail($email, $name, $token) {
    $resetLink = (isset($_SERVER['HTTPS']) ? "https://" : "http://") . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . "/reset_password.php?token=" . urlencode($token);
    
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'husseinali2334@gmail.com';
        $mail->Password   = 'ayajnyhbtqmsfzcs';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        
        // Disable SSL verification
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );
        
        // Timeout settings
        $mail->Timeout = 60;
        
        // Recipients
        $mail->setFrom('husseinali2334@gmail.com', 'SACCOS Tanzania');
        $mail->addAddress($email, $name);
        
        // Content
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = 'SACCOS Tanzania - Password Reset Request';
        
        $mail->Body = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Password Reset</title>
            <style>
                body { font-family: Arial, sans-serif; }
                .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 8px; overflow: hidden; }
                .header { background: linear-gradient(135deg, #051125 0%, #1b263b 100%); color: white; padding: 30px 20px; text-align: center; }
                .content { padding: 30px; }
                .button { display: inline-block; padding: 12px 30px; background-color: #2c694e; color: white; text-decoration: none; border-radius: 5px; margin: 20px 0; }
                .warning { background: #fff3cd; border-left: 4px solid #ffc107; padding: 15px; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>SACCOS Tanzania</h1>
                    <p>Secure Password Reset</p>
                </div>
                <div class='content'>
                    <h2>Hello " . htmlspecialchars($name) . ",</h2>
                    <p>Click the button below to reset your password:</p>
                    <div style='text-align: center;'>
                        <a href='" . $resetLink . "' class='button'>Reset My Password</a>
                    </div>
                    <div class='warning'>
                        <strong>⚠️ Security Notice:</strong>
                        <ul>
                            <li>This link expires in 24 hours</li>
                            <li>If you didn't request this, ignore this email</li>
                        </ul>
                    </div>
                    <p>Or copy this link: <br>" . $resetLink . "</p>
                </div>
                <div class='footer'>
                    <p>&copy; " . date('Y') . " SACCOS Tanzania</p>
                </div>
            </div>
        </body>
        </html>";
        
        $mail->AltBody = "Hello " . $name . ",\n\nReset your password: " . $resetLink . "\n\nThis link expires in 24 hours.";
        
        $mail->send();
        error_log("SUCCESS: Email sent to $email at " . date('Y-m-d H:i:s'));
        return true;
        
    } catch (Exception $e) {
        error_log("FAILED: " . $mail->ErrorInfo);
        error_log("Exception: " . $e->getMessage());
        $GLOBALS['smtp_error'] = $mail->ErrorInfo;
        return false;
    }
}

// Process form submission
$error = '';
$success = '';
$showToast = false;
$smtp_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    
    if (empty($email)) {
        $error = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $user = getUserByEmail($email);
        
        if ($user) {
            $result = createResetToken($email);
            
            if ($result['success']) {
                $name = $user['full_name'] ?: ($user['first_name'] . ' ' . $user['last_name']);
                if (empty(trim($name))) $name = $user['username'];
                
                if (sendResetEmail($email, $name, $result['token'])) {
                    $showToast = true;
                    $success = true;
                } else {
                    $error = 'Failed to send email. Please try again later.';
                }
            } else {
                $error = $result['error'];
            }
        } else {
            // Email not found in database - show error message
            $error = 'Email address not found in our system. Please enter a valid registered email.';
        }
    }
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Reset Password | SACCOS MS Tanzania</title>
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
        .animate-spin {
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body class="bg-background font-body-md text-on-surface antialiased overflow-hidden">
<main class="flex min-h-screen">
<!-- Left Sidebar: Brand & Trust -->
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
<h2 class="font-headline-lg text-headline-lg text-white leading-tight">Securing your financial future.</h2>
<p class="font-body-md text-body-md text-on-primary-container">
                        Your account security is our top priority. We use industry-standard encryption and multi-factor authentication to ensure your savings and investments remain protected at all times.
                    </p>
<div class="pt-8 space-y-4">
<div class="flex items-start gap-4">
<span class="material-symbols-outlined text-secondary-fixed mt-1">verified_user</span>
<div>
<p class="font-label-md text-label-md text-white">Bank-Grade Encryption</p>
<p class="font-body-sm text-body-sm text-on-primary-container">All data transmissions are protected by 256-bit SSL technology.</p>
</div>
</div>
<div class="flex items-start gap-4">
<span class="material-symbols-outlined text-secondary-fixed mt-1">policy</span>
<div>
<p class="font-label-md text-label-md text-white">Regulated Security</p>
<p class="font-body-sm text-body-sm text-on-primary-container">Compliant with BOT and local financial security mandates.</p>
</div>
</div>
</div>
</div>
</div>
<div class="relative z-10 border-t border-on-primary-fixed-variant/30 pt-6">
<p class="font-label-sm text-label-sm text-on-primary-container">© 2024 SACCOS Management System. All rights reserved.</p>
</div>
</section>

<!-- Right Side: Recovery Form -->
<section class="flex-1 bg-surface flex flex-col justify-center items-center px-6 lg:px-margin-page relative">
<!-- Mobile Logo -->
<div class="lg:hidden absolute top-8 left-8 flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-2xl">account_balance</span>
<span class="font-headline-sm text-headline-sm text-primary">SACCOS MS</span>
</div>

<div class="w-full max-w-[420px] space-y-8 animate-in fade-in slide-in-from-bottom-4 duration-700">
<div class="space-y-2 text-center lg:text-left">
<h2 class="font-headline-lg text-headline-lg text-primary">Reset Your Password</h2>
<p class="font-body-md text-body-md text-on-surface-variant">
                        Enter the email address associated with your account and we'll send you instructions to reset your password.
                    </p>
</div>

<?php if ($error): ?>
<div class="bg-red-50 border-l-4 border-red-500 p-4 rounded">
    <div class="flex items-center">
        <span class="material-symbols-outlined text-red-500 mr-2">error</span>
        <p class="text-red-700 text-sm"><?php echo htmlspecialchars($error); ?></p>
    </div>
</div>
<?php endif; ?>

<form class="space-y-6" method="POST" action="" id="recoveryForm">
<div class="space-y-2">
<label class="font-label-md text-label-md text-on-surface block" for="email">Email Address</label>
<div class="relative group">
<div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-outline group-focus-within:text-primary transition-colors">
<span class="material-symbols-outlined text-xl">mail</span>
</div>
<input class="w-full pl-10 pr-4 py-3 bg-white border border-outline-variant rounded text-on-surface font-body-md placeholder:text-outline-variant transition-all form-focus-ring" 
       id="email" name="email" placeholder="john.doe@example.com" required="" type="email"
       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"/>
</div>
</div>
<button class="w-full bg-status-approved hover:bg-secondary text-white font-label-md text-label-md py-3.5 rounded shadow-sm transition-all duration-200 active:scale-[0.98] flex justify-center items-center gap-2" 
        id="submitBtn" type="submit">
<span>Send Reset Link</span>
<span class="material-symbols-outlined text-lg">arrow_forward</span>
</button>
</form>

<div class="text-center space-y-8">
<a class="inline-flex items-center gap-2 text-primary font-label-md text-label-md hover:underline transition-all" href="login.php">
<span class="material-symbols-outlined text-base">arrow_back</span>
                        Back to Login
                    </a>

<div class="pt-12 border-t border-outline-variant">
<div class="flex flex-wrap justify-center items-center gap-8 opacity-60 grayscale hover:grayscale-0 transition-all duration-500">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-xl">lock</span>
<span class="font-label-sm text-label-sm uppercase tracking-tighter">SSL Secured</span>
</div>
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-xl">shield_lock</span>
<span class="font-label-sm text-label-sm uppercase tracking-tighter">PCI Compliant</span>
</div>
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-xl">gpp_maybe</span>
<span class="font-label-sm text-label-sm uppercase tracking-tighter">Verified</span>
</div>
</div>
</div>
</div>
</div>
</section>
</main>

<!-- Success Toast Notification -->
<div class="fixed bottom-8 right-8 bg-surface-card-dark text-on-primary p-6 rounded-xl shadow-2xl border-l-4 border-status-approved translate-y-32 transition-transform duration-500 z-50 max-w-md <?php echo $showToast ? '' : 'hidden'; ?>" id="successToast">
<div class="flex items-start gap-4">
<span class="material-symbols-outlined text-secondary-fixed-dim text-3xl">check_circle</span>
<div>
<p class="font-headline-sm text-headline-sm mb-1">Check your inbox</p>
<p class="font-body-sm text-body-sm text-on-primary-container">We've sent a secure reset link to your email. The link expires in 24 hours.</p>
</div>
</div>
</div>

<script>
        document.getElementById('recoveryForm')?.addEventListener('submit', function(e) {
            const email = document.getElementById('email').value;
            if (!email) {
                e.preventDefault();
                alert('Please enter your email address');
                return;
            }
            
            const btn = document.getElementById('submitBtn');
            btn.disabled = true;
            btn.innerHTML = '<span class="material-symbols-outlined animate-spin">progress_activity</span> Sending...';
        });
        
        <?php if ($showToast): ?>
        const toast = document.getElementById('successToast');
        setTimeout(() => {
            toast.classList.remove('translate-y-32');
        }, 100);
        
        setTimeout(() => {
            toast.classList.add('translate-y-32');
        }, 5000);
        <?php endif; ?>
        
        document.addEventListener('DOMContentLoaded', () => {});
    </script>
</body>
</html>