<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has member role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'member') {
    header("Location: ../../login.php");
    exit();
}

// Get current page for active navigation
$current_page = basename($_SERVER['PHP_SELF']);
$page_title = $page_title ?? 'Member Dashboard | SACCOS MS';
$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'en';

// Database connection
$host = 'localhost';
$dbname = 'saccos_db';
$user = 'root';
$pass = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get user info with member details
    $stmt = $conn->prepare("SELECT u.*, m.id as member_id, m.member_number, m.first_name, m.last_name, m.phone, m.gender, 
                            m.date_of_birth, m.national_id, m.region, m.district, m.ward, m.village, m.occupation,
                            m.membership_date, m.status as member_status, m.passport_photo
                            FROM users u 
                            LEFT JOIN members m ON u.member_id = m.id 
                            WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch();
    
    $user_fullname = $user_data['full_name'] ?? $_SESSION['user_name'] ?? 'Member';
    $user_role_display = 'Member';
    $member_id = $user_data['member_id'] ?? null;
    $member_number = $user_data['member_number'] ?? '';
    
    // Store in session for reuse
    $_SESSION['user_fullname'] = $user_fullname;
    $_SESSION['user_role_display'] = $user_role_display;
    $_SESSION['member_id'] = $member_id;
    $_SESSION['member_number'] = $member_number;
    
} catch (PDOException $e) {
    $user_fullname = $_SESSION['user_fullname'] ?? $_SESSION['user_name'] ?? 'Member';
    $user_role_display = 'Member';
    $member_id = $_SESSION['member_id'] ?? null;
    $member_number = $_SESSION['member_number'] ?? '';
}
?>
<!DOCTYPE html>
<html class="light" lang="<?php echo $current_lang; ?>">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title><?php echo $page_title; ?></title>
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono:wght@400&amp;display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script id="tailwind-config">
      tailwind.config = {
        darkMode: "class",
        theme: {
          extend: {
            "colors": {
                    "on-secondary-fixed-variant": "#0e5138",
                    "surface-dim": "#d9dadb",
                    "tertiary": "#001221",
                    "on-tertiary-fixed": "#001d31",
                    "on-tertiary": "#ffffff",
                    "surface-dark": "#1B263B",
                    "on-tertiary-container": "#7290ac",
                    "on-background": "#191c1d",
                    "error": "#ba1a1a",
                    "surface-container": "#edeeef",
                    "primary": "#051125",
                    "inverse-on-surface": "#f0f1f2",
                    "outline-variant": "#c5c6cd",
                    "tertiary-container": "#032840",
                    "on-surface": "#191c1d",
                    "secondary": "#2c694e",
                    "surface-container-low": "#f3f4f5",
                    "secondary-fixed-dim": "#95d4b3",
                    "on-secondary-container": "#316e52",
                    "on-tertiary-fixed-variant": "#2b4963",
                    "on-error": "#ffffff",
                    "on-secondary-fixed": "#002114",
                    "surface-tint": "#545e76",
                    "on-primary-fixed-variant": "#3c475d",
                    "primary-container": "#1b263b",
                    "error-container": "#ffdad6",
                    "outline": "#75777d",
                    "secondary-container": "#aeeecb",
                    "surface-container-lowest": "#ffffff",
                    "on-primary": "#ffffff",
                    "on-error-container": "#93000a",
                    "tertiary-fixed-dim": "#abcae8",
                    "status-overdue": "#DC3545",
                    "surface-bright": "#f8f9fa",
                    "status-approved": "#2D6A4F",
                    "surface-container-highest": "#e1e3e4",
                    "primary-fixed": "#d7e2ff",
                    "surface": "#f8f9fa",
                    "background": "#f8f9fa",
                    "inverse-primary": "#bbc6e2",
                    "on-primary-fixed": "#101b30",
                    "on-secondary": "#ffffff",
                    "surface-variant": "#e1e3e4",
                    "on-surface-variant": "#45474d",
                    "surface-card-dark": "#243046",
                    "status-pending": "#F59E0B",
                    "tertiary-fixed": "#cce5ff",
                    "on-primary-container": "#828da7",
                    "inverse-surface": "#2e3132",
                    "surface-container-high": "#e7e8e9",
                    "status-active": "#0D6EFD",
                    "secondary-fixed": "#b1f0ce",
                    "primary-fixed-dim": "#bbc6e2"
            },
            "borderRadius": {
                    "DEFAULT": "0.125rem",
                    "lg": "0.25rem",
                    "xl": "0.5rem",
                    "full": "0.75rem"
            },
            "spacing": {
                    "gutter": "24px",
                    "stack-sm": "12px",
                    "margin-page": "32px",
                    "base": "8px",
                    "stack-md": "24px",
                    "margin-mobile": "16px",
                    "stack-lg": "48px"
            },
            "fontFamily": {
                    "body-lg": ["Inter"],
                    "body-md": ["Inter"],
                    "headline-lg-mobile": ["Inter"],
                    "body-sm": ["Inter"],
                    "headline-sm": ["Inter"],
                    "label-md": ["Inter"],
                    "headline-lg": ["Inter"],
                    "label-sm": ["Inter"],
                    "data-mono": ["jetbrainsMono"],
                    "headline-md": ["Inter"]
            }
          }
        }
      }
    </script>
<style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        #side-nav::-webkit-scrollbar {
            width: 4px;
        }
        #side-nav::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
        }
        @media (max-width: 1023px) {
            .mobile-bottom-nav {
                box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
            }
        }
        .status-badge {
            @apply px-2 py-1 rounded-full text-xs font-medium;
        }
        .status-active { @apply bg-green-100 text-green-700; }
        .status-pending { @apply bg-yellow-100 text-yellow-700; }
        .status-approved { @apply bg-blue-100 text-blue-700; }
        .status-completed { @apply bg-gray-100 text-gray-700; }
    </style>
</head>
<body class="bg-background text-on-surface font-body-md overflow-x-hidden pb-20 lg:pb-0">