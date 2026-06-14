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

// Include database connection
$host = 'localhost';
$dbname = 'saccos_db';
$user = 'root';
$pass = '';

$page_title = 'Financial Reports | SACCOS MS';
$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'en';
$active_report = isset($_GET['report']) ? $_GET['report'] : 'dashboard';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get user info
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch();
    $user_fullname = $user_data['full_name'] ?? $_SESSION['user_name'] ?? 'Auditor User';
    $user_role_display = ucfirst($user_data['role'] ?? 'Auditor');
    
    // Get date filters
    $start_date = isset($_GET['start_date']) && $_GET['start_date'] ? $_GET['start_date'] : date('Y-m-01');
    $end_date = isset($_GET['end_date']) && $_GET['end_date'] ? $_GET['end_date'] : date('Y-m-d');
    $year = isset($_GET['year']) ? $_GET['year'] : date('Y');
    
    // ============ MEMBERSHIP STATISTICS ============
    $member_stats_query = "SELECT 
                            COUNT(*) as total_members,
                            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_members,
                            SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) as suspended_members,
                            SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_members,
                            SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) as male_members,
                            SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) as female_members,
                            SUM(CASE WHEN DATE_FORMAT(membership_date, '%Y') = :year THEN 1 ELSE 0 END) as new_members_year
                            FROM members";
    $member_stmt = $conn->prepare($member_stats_query);
    $member_stmt->bindValue(':year', $year);
    $member_stmt->execute();
    $member_stats = $member_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Monthly membership growth
    $monthly_members_query = "SELECT 
                                DATE_FORMAT(membership_date, '%Y-%m') as month,
                                COUNT(*) as new_members
                                FROM members
                                WHERE DATE_FORMAT(membership_date, '%Y') = :year
                                GROUP BY DATE_FORMAT(membership_date, '%Y-%m')
                                ORDER BY month ASC";
    $monthly_members_stmt = $conn->prepare($monthly_members_query);
    $monthly_members_stmt->bindValue(':year', $year);
    $monthly_members_stmt->execute();
    $monthly_members = $monthly_members_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // ============ SAVINGS STATISTICS ============
    $savings_stats_query = "SELECT 
                            COUNT(DISTINCT member_id) as members_with_savings,
                            SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE 0 END) as total_deposits,
                            SUM(CASE WHEN deposit_type = 'withdrawal' THEN amount ELSE 0 END) as total_withdrawals,
                            (SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE 0 END) - SUM(CASE WHEN deposit_type = 'withdrawal' THEN amount ELSE 0 END)) as net_savings
                            FROM savings
                            WHERE deposit_date BETWEEN :start_date AND :end_date";
    $savings_stmt = $conn->prepare($savings_stats_query);
    $savings_stmt->bindValue(':start_date', $start_date);
    $savings_stmt->bindValue(':end_date', $end_date);
    $savings_stmt->execute();
    $savings_stats = $savings_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Monthly savings trend
    $monthly_savings_query = "SELECT 
                                DATE_FORMAT(deposit_date, '%Y-%m') as month,
                                SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE 0 END) as deposits,
                                SUM(CASE WHEN deposit_type = 'withdrawal' THEN amount ELSE 0 END) as withdrawals
                                FROM savings
                                WHERE DATE_FORMAT(deposit_date, '%Y') = :year
                                GROUP BY DATE_FORMAT(deposit_date, '%Y-%m')
                                ORDER BY month ASC";
    $monthly_savings_stmt = $conn->prepare($monthly_savings_query);
    $monthly_savings_stmt->bindValue(':year', $year);
    $monthly_savings_stmt->execute();
    $monthly_savings = $monthly_savings_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // ============ SHARES STATISTICS ============
    $shares_stats_query = "SELECT 
                            COUNT(DISTINCT member_id) as members_with_shares,
                            SUM(number_of_shares) as total_shares,
                            SUM(total_amount) as total_share_capital
                            FROM shares";
    $shares_stmt = $conn->prepare($shares_stats_query);
    $shares_stmt->execute();
    $shares_stats = $shares_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get share price from settings
    $share_price_query = "SELECT setting_value FROM settings WHERE setting_key = 'share_price'";
    $share_price_stmt = $conn->prepare($share_price_query);
    $share_price_stmt->execute();
    $share_price = $share_price_stmt->fetchColumn();
    $share_price = $share_price ? floatval($share_price) : 1000;
    
    // ============ LOANS STATISTICS ============
    $loans_stats_query = "SELECT 
                            COUNT(*) as total_loans,
                            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_loans,
                            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_loans,
                            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_loans,
                            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_loans,
                            SUM(CASE WHEN status = 'defaulted' THEN 1 ELSE 0 END) as defaulted_loans,
                            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_loans,
                            SUM(requested_amount) as total_requested,
                            SUM(approved_amount) as total_approved,
                            COALESCE(SUM(approved_amount - (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = loans.id)), 0) as total_outstanding
                            FROM loans";
    $loans_stmt = $conn->prepare($loans_stats_query);
    $loans_stmt->execute();
    $loans_stats = $loans_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Loans by type
    $loans_by_type_query = "SELECT 
                            lt.name as loan_type,
                            COUNT(l.id) as count,
                            SUM(l.approved_amount) as total_amount
                            FROM loans l
                            JOIN loan_types lt ON l.loan_type_id = lt.id
                            WHERE l.status IN ('approved', 'active', 'completed')
                            GROUP BY lt.id, lt.name
                            ORDER BY total_amount DESC";
    $loans_by_type_stmt = $conn->prepare($loans_by_type_query);
    $loans_by_type_stmt->execute();
    $loans_by_type = $loans_by_type_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Loan performance by month
    $monthly_loans_query = "SELECT 
                            DATE_FORMAT(application_date, '%Y-%m') as month,
                            COUNT(*) as applications,
                            SUM(approved_amount) as approved_amount,
                            SUM(CASE WHEN status = 'completed' THEN approved_amount ELSE 0 END) as repaid_amount
                            FROM loans
                            WHERE DATE_FORMAT(application_date, '%Y') = :year
                            GROUP BY DATE_FORMAT(application_date, '%Y-%m')
                            ORDER BY month ASC";
    $monthly_loans_stmt = $conn->prepare($monthly_loans_query);
    $monthly_loans_stmt->bindValue(':year', $year);
    $monthly_loans_stmt->execute();
    $monthly_loans = $monthly_loans_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // ============ PAYMENT STATISTICS ============
    $payment_stats_query = "SELECT 
                            COUNT(*) as total_payments,
                            SUM(amount) as total_collected,
                            SUM(penalty_amount) as total_penalties,
                            AVG(amount) as avg_payment
                            FROM loan_payments
                            WHERE payment_date BETWEEN :start_date AND :end_date";
    $payment_stmt = $conn->prepare($payment_stats_query);
    $payment_stmt->bindValue(':start_date', $start_date);
    $payment_stmt->bindValue(':end_date', $end_date);
    $payment_stmt->execute();
    $payment_stats = $payment_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Top loan defaulters (members with highest outstanding)
    $top_defaulters_query = "SELECT 
                            m.member_number,
                            m.first_name,
                            m.last_name,
                            m.phone,
                            SUM(l.approved_amount - COALESCE(lp.total_paid, 0)) as outstanding
                            FROM loans l
                            JOIN members m ON l.member_id = m.id
                            LEFT JOIN (SELECT loan_id, SUM(amount) as total_paid FROM loan_payments GROUP BY loan_id) lp ON l.id = lp.loan_id
                            WHERE l.status = 'active' OR l.status = 'defaulted'
                            GROUP BY l.member_id, m.member_number, m.first_name, m.last_name, m.phone
                            HAVING outstanding > 0
                            ORDER BY outstanding DESC
                            LIMIT 10";
    $top_defaulters_stmt = $conn->prepare($top_defaulters_query);
    $top_defaulters_stmt->execute();
    $top_defaulters = $top_defaulters_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Recent activity logs for audit trail
    $recent_activities_query = "SELECT 
                                al.*,
                                u.username,
                                u.full_name,
                                u.role
                                FROM activity_logs al
                                LEFT JOIN users u ON al.user_id = u.id
                                ORDER BY al.timestamp DESC
                                LIMIT 50";
    $recent_activities_stmt = $conn->prepare($recent_activities_query);
    $recent_activities_stmt->execute();
    $recent_activities = $recent_activities_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // ============ FINANCIAL SUMMARY ============
    $financial_summary = [
        'total_assets' => ($savings_stats['net_savings'] ?? 0) + ($shares_stats['total_share_capital'] ?? 0),
        'total_liabilities' => $loans_stats['total_outstanding'] ?? 0,
        'net_position' => (($savings_stats['net_savings'] ?? 0) + ($shares_stats['total_share_capital'] ?? 0)) - ($loans_stats['total_outstanding'] ?? 0),
        'collection_rate' => $loans_stats['total_approved'] > 0 ? 
                            (($loans_stats['total_approved'] - $loans_stats['total_outstanding']) / $loans_stats['total_approved']) * 100 : 0
    ];
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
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
        .stat-card {
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px -5px rgba(0,0,0,0.1);
        }
        .report-tab {
            transition: all 0.2s ease;
        }
        .report-tab.active {
            background: #2c694e;
            color: white;
        }
    </style>
</head>
<body class="bg-background text-on-surface font-body-md overflow-x-hidden pb-20 lg:pb-0">

<?php include 'includes/header.php'; ?>
<?php include 'includes/sidebar.php'; ?>

<!-- Main Content Area -->
<main class="lg:ml-[280px] min-h-screen p-4 md:p-6 lg:p-8">
    <!-- Page Header -->
    <div class="mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-headline-md font-bold text-on-surface">Financial Reports & Analytics</h1>
            <p class="text-body-md text-on-surface-variant mt-1">Comprehensive audit reports and financial insights</p>
        </div>
        <div class="flex gap-2">
            <button onclick="exportReport()" class="flex items-center gap-2 px-4 py-2 bg-secondary text-on-secondary rounded-lg hover:bg-opacity-90 transition-colors">
                <span class="material-symbols-outlined">download</span>
                <span class="text-label-md">Export Report</span>
            </button>
        </div>
    </div>

    <!-- Date Filter Bar -->
    <div class="bg-surface-container-low rounded-xl p-4 mb-6">
        <form method="GET" action="" class="flex flex-wrap gap-4 items-end">
            <input type="hidden" name="report" value="<?php echo $active_report; ?>">
            <div>
                <label class="block text-label-sm text-on-surface-variant mb-1">Start Date</label>
                <input type="date" name="start_date" value="<?php echo $start_date; ?>" 
                       class="px-3 py-2 rounded-lg border border-outline-variant bg-surface">
            </div>
            <div>
                <label class="block text-label-sm text-on-surface-variant mb-1">End Date</label>
                <input type="date" name="end_date" value="<?php echo $end_date; ?>" 
                       class="px-3 py-2 rounded-lg border border-outline-variant bg-surface">
            </div>
            <div>
                <label class="block text-label-sm text-on-surface-variant mb-1">Year</label>
                <select name="year" class="px-3 py-2 rounded-lg border border-outline-variant bg-surface">
                    <?php for($y = date('Y'); $y >= date('Y')-5; $y--): ?>
                        <option value="<?php echo $y; ?>" <?php echo $year == $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="px-4 py-2 bg-primary text-on-primary rounded-lg">Apply Filters</button>
            </div>
        </form>
    </div>

    <!-- Report Navigation Tabs -->
    <div class="flex flex-wrap gap-2 mb-6 border-b border-outline-variant pb-2">
        <a href="?report=dashboard&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
           class="report-tab px-4 py-2 rounded-lg <?php echo $active_report == 'dashboard' ? 'active bg-secondary text-white' : 'bg-surface-container-low text-on-surface-variant hover:bg-surface-container'; ?>">
            <span class="material-symbols-outlined inline align-middle mr-1 text-sm">dashboard</span>
            Dashboard
        </a>
        <a href="?report=members&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
           class="report-tab px-4 py-2 rounded-lg <?php echo $active_report == 'members' ? 'active bg-secondary text-white' : 'bg-surface-container-low text-on-surface-variant hover:bg-surface-container'; ?>">
            <span class="material-symbols-outlined inline align-middle mr-1 text-sm">group</span>
            Members
        </a>
        <a href="?report=savings&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
           class="report-tab px-4 py-2 rounded-lg <?php echo $active_report == 'savings' ? 'active bg-secondary text-white' : 'bg-surface-container-low text-on-surface-variant hover:bg-surface-container'; ?>">
            <span class="material-symbols-outlined inline align-middle mr-1 text-sm">account_balance_wallet</span>
            Savings
        </a>
        <a href="?report=loans&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
           class="report-tab px-4 py-2 rounded-lg <?php echo $active_report == 'loans' ? 'active bg-secondary text-white' : 'bg-surface-container-low text-on-surface-variant hover:bg-surface-container'; ?>">
            <span class="material-symbols-outlined inline align-middle mr-1 text-sm">payments</span>
            Loans
        </a>
        <a href="?report=audit&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&year=<?php echo $year; ?>" 
           class="report-tab px-4 py-2 rounded-lg <?php echo $active_report == 'audit' ? 'active bg-secondary text-white' : 'bg-surface-container-low text-on-surface-variant hover:bg-surface-container'; ?>">
            <span class="material-symbols-outlined inline align-middle mr-1 text-sm">history</span>
            Audit Trail
        </a>
    </div>

    <?php if ($active_report == 'dashboard'): ?>
    <!-- DASHBOARD REPORT -->
    <div>
        <!-- Key Metrics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
            <div class="stat-card bg-surface-container-low rounded-xl p-5">
                <div class="flex items-center justify-between mb-3">
                    <span class="material-symbols-outlined text-secondary text-3xl">groups</span>
                    <span class="text-label-sm text-on-surface-variant">Total Members</span>
                </div>
                <p class="text-headline-lg font-bold text-on-surface"><?php echo number_format($member_stats['total_members'] ?? 0); ?></p>
                <p class="text-label-sm text-on-surface-variant mt-1">
                    <span class="text-status-approved">+<?php echo number_format($member_stats['new_members_year'] ?? 0); ?></span> new this year
                </p>
            </div>
            <div class="stat-card bg-surface-container-low rounded-xl p-5">
                <div class="flex items-center justify-between mb-3">
                    <span class="material-symbols-outlined text-secondary text-3xl">savings</span>
                    <span class="text-label-sm text-on-surface-variant">Total Savings</span>
                </div>
                <p class="text-headline-lg font-bold text-on-surface"><?php echo number_format($savings_stats['net_savings'] ?? 0, 0); ?></p>
                <p class="text-label-sm text-on-surface-variant mt-1">Period: <?php echo date('M d', strtotime($start_date)); ?> - <?php echo date('M d, Y', strtotime($end_date)); ?></p>
            </div>
            <div class="stat-card bg-surface-container-low rounded-xl p-5">
                <div class="flex items-center justify-between mb-3">
                    <span class="material-symbols-outlined text-secondary text-3xl">pie_chart</span>
                    <span class="text-label-sm text-on-surface-variant">Share Capital</span>
                </div>
                <p class="text-headline-lg font-bold text-on-surface"><?php echo number_format($shares_stats['total_share_capital'] ?? 0, 0); ?></p>
                <p class="text-label-sm text-on-surface-variant mt-1"><?php echo number_format($shares_stats['total_shares'] ?? 0); ?> shares @ <?php echo number_format($share_price, 0); ?></p>
            </div>
            <div class="stat-card bg-surface-container-low rounded-xl p-5">
                <div class="flex items-center justify-between mb-3">
                    <span class="material-symbols-outlined text-secondary text-3xl">payments</span>
                    <span class="text-label-sm text-on-surface-variant">Outstanding Loans</span>
                </div>
                <p class="text-headline-lg font-bold text-on-surface"><?php echo number_format($loans_stats['total_outstanding'] ?? 0, 0); ?></p>
                <p class="text-label-sm text-on-surface-variant mt-1"><?php echo number_format($loans_stats['active_loans'] ?? 0); ?> active loans</p>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <!-- Monthly Savings vs Loans Chart -->
            <div class="bg-surface-container-low rounded-xl p-5">
                <h3 class="font-bold text-on-surface mb-4">Monthly Financial Activity (<?php echo $year; ?>)</h3>
                <canvas id="monthlyActivityChart" height="250"></canvas>
            </div>
            
            <!-- Loans by Type Chart -->
            <div class="bg-surface-container-low rounded-xl p-5">
                <h3 class="font-bold text-on-surface mb-4">Loan Distribution by Type</h3>
                <canvas id="loansByTypeChart" height="250"></canvas>
            </div>
        </div>

        <!-- Financial Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
            <div class="bg-primary-container rounded-xl p-5 text-white">
                <p class="text-label-sm opacity-80">Total Assets (Savings + Shares)</p>
                <p class="text-headline-lg font-bold mt-1"><?php echo number_format($financial_summary['total_assets'], 0); ?></p>
            </div>
            <div class="bg-error-container rounded-xl p-5">
                <p class="text-label-sm text-on-error-container opacity-80">Total Liabilities (Outstanding Loans)</p>
                <p class="text-headline-lg font-bold text-on-error-container mt-1"><?php echo number_format($financial_summary['total_liabilities'], 0); ?></p>
            </div>
            <div class="bg-secondary-container rounded-xl p-5">
                <p class="text-label-sm text-on-secondary-container opacity-80">Net Position</p>
                <p class="text-headline-lg font-bold text-on-secondary-container mt-1"><?php echo number_format($financial_summary['net_position'], 0); ?></p>
                <p class="text-label-sm mt-1">Collection Rate: <?php echo number_format($financial_summary['collection_rate'], 1); ?>%</p>
            </div>
        </div>

        <!-- Top Defaulters -->
        <div class="bg-surface-container-low rounded-xl overflow-hidden">
            <div class="px-5 py-4 border-b border-outline-variant">
                <h3 class="font-bold text-on-surface">Top Outstanding Loans (Risk Monitoring)</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-surface-container-high">
                        <tr class="text-left text-label-sm text-on-surface-variant">
                            <th class="px-5 py-3">Member</th>
                            <th class="px-5 py-3">Member Number</th>
                            <th class="px-5 py-3">Phone</th>
                            <th class="px-5 py-3 text-right">Outstanding Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($top_defaulters)): ?>
                            <?php foreach ($top_defaulters as $defaulter): ?>
                            <tr class="border-b border-outline-variant">
                                <td class="px-5 py-3 font-medium"><?php echo htmlspecialchars($defaulter['first_name'] . ' ' . $defaulter['last_name']); ?></td>
                                <td class="px-5 py-3"><?php echo htmlspecialchars($defaulter['member_number']); ?></td>
                                <td class="px-5 py-3"><?php echo htmlspecialchars($defaulter['phone']); ?></td>
                                <td class="px-5 py-3 text-right font-medium text-status-overdue"><?php echo number_format($defaulter['outstanding'], 0); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" class="px-5 py-8 text-center text-on-surface-variant">No outstanding loans with risk flags</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($active_report == 'members'): ?>
    <!-- MEMBERSHIP REPORT -->
    <div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
            <div class="bg-surface-container-low rounded-xl p-5 text-center">
                <span class="material-symbols-outlined text-secondary text-3xl">groups</span>
                <p class="text-headline-lg font-bold mt-2"><?php echo number_format($member_stats['total_members'] ?? 0); ?></p>
                <p class="text-label-sm text-on-surface-variant">Total Members</p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-5 text-center">
                <span class="material-symbols-outlined text-status-approved text-3xl">check_circle</span>
                <p class="text-headline-lg font-bold mt-2"><?php echo number_format($member_stats['active_members'] ?? 0); ?></p>
                <p class="text-label-sm text-on-surface-variant">Active Members</p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-5 text-center">
                <span class="material-symbols-outlined text-status-active text-3xl">male</span>
                <p class="text-headline-lg font-bold mt-2"><?php echo number_format($member_stats['male_members'] ?? 0); ?></p>
                <p class="text-label-sm text-on-surface-variant">Male</p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-5 text-center">
                <span class="material-symbols-outlined text-status-active text-3xl">female</span>
                <p class="text-headline-lg font-bold mt-2"><?php echo number_format($member_stats['female_members'] ?? 0); ?></p>
                <p class="text-label-sm text-on-surface-variant">Female</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <div class="bg-surface-container-low rounded-xl p-5">
                <h3 class="font-bold text-on-surface mb-4">Monthly Membership Growth (<?php echo $year; ?>)</h3>
                <canvas id="membershipGrowthChart" height="250"></canvas>
            </div>
            <div class="bg-surface-container-low rounded-xl p-5">
                <h3 class="font-bold text-on-surface mb-4">Gender Distribution</h3>
                <canvas id="genderDistributionChart" height="250"></canvas>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($active_report == 'savings'): ?>
    <!-- SAVINGS REPORT -->
    <div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
            <div class="bg-surface-container-low rounded-xl p-5">
                <p class="text-label-sm text-on-surface-variant">Total Deposits</p>
                <p class="text-headline-lg font-bold text-status-approved"><?php echo number_format($savings_stats['total_deposits'] ?? 0, 0); ?></p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-5">
                <p class="text-label-sm text-on-surface-variant">Total Withdrawals</p>
                <p class="text-headline-lg font-bold text-status-overdue"><?php echo number_format($savings_stats['total_withdrawals'] ?? 0, 0); ?></p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-5">
                <p class="text-label-sm text-on-surface-variant">Net Savings</p>
                <p class="text-headline-lg font-bold text-secondary"><?php echo number_format($savings_stats['net_savings'] ?? 0, 0); ?></p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-5">
                <p class="text-label-sm text-on-surface-variant">Members with Savings</p>
                <p class="text-headline-lg font-bold"><?php echo number_format($savings_stats['members_with_savings'] ?? 0); ?></p>
            </div>
        </div>

        <div class="bg-surface-container-low rounded-xl p-5">
            <h3 class="font-bold text-on-surface mb-4">Monthly Savings Trend (<?php echo $year; ?>)</h3>
            <canvas id="savingsTrendChart" height="300"></canvas>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($active_report == 'loans'): ?>
    <!-- LOANS REPORT -->
    <div>
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4 mb-8">
            <div class="bg-surface-container-low rounded-xl p-3 text-center">
                <p class="text-label-sm text-on-surface-variant">Total Loans</p>
                <p class="text-headline-md font-bold"><?php echo number_format($loans_stats['total_loans'] ?? 0); ?></p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-3 text-center">
                <p class="text-label-sm text-on-surface-variant">Pending</p>
                <p class="text-headline-md font-bold text-status-pending"><?php echo number_format($loans_stats['pending_loans'] ?? 0); ?></p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-3 text-center">
                <p class="text-label-sm text-on-surface-variant">Active</p>
                <p class="text-headline-md font-bold text-status-active"><?php echo number_format($loans_stats['active_loans'] ?? 0); ?></p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-3 text-center">
                <p class="text-label-sm text-on-surface-variant">Completed</p>
                <p class="text-headline-md font-bold text-status-approved"><?php echo number_format($loans_stats['completed_loans'] ?? 0); ?></p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-3 text-center">
                <p class="text-label-sm text-on-surface-variant">Defaulted</p>
                <p class="text-headline-md font-bold text-status-overdue"><?php echo number_format($loans_stats['defaulted_loans'] ?? 0); ?></p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-3 text-center">
                <p class="text-label-sm text-on-surface-variant">Collection Rate</p>
                <p class="text-headline-md font-bold"><?php echo number_format($financial_summary['collection_rate'], 1); ?>%</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <div class="bg-surface-container-low rounded-xl p-5">
                <h3 class="font-bold text-on-surface mb-4">Monthly Loan Activity (<?php echo $year; ?>)</h3>
                <canvas id="loanActivityChart" height="250"></canvas>
            </div>
            <div class="bg-surface-container-low rounded-xl p-5">
                <h3 class="font-bold text-on-surface mb-4">Loan Portfolio by Type</h3>
                <canvas id="loanPortfolioChart" height="250"></canvas>
            </div>
        </div>

        <!-- Payment Collection Summary -->
        <div class="bg-surface-container-low rounded-xl p-5">
            <h3 class="font-bold text-on-surface mb-4">Payment Collection Summary (<?php echo date('M d', strtotime($start_date)); ?> - <?php echo date('M d, Y', strtotime($end_date)); ?>)</h3>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <p class="text-label-sm text-on-surface-variant">Total Payments</p>
                    <p class="text-headline-md font-bold"><?php echo number_format($payment_stats['total_payments'] ?? 0); ?></p>
                </div>
                <div>
                    <p class="text-label-sm text-on-surface-variant">Amount Collected</p>
                    <p class="text-headline-md font-bold text-status-approved"><?php echo number_format($payment_stats['total_collected'] ?? 0, 0); ?></p>
                </div>
                <div>
                    <p class="text-label-sm text-on-surface-variant">Penalties Collected</p>
                    <p class="text-headline-md font-bold text-status-overdue"><?php echo number_format($payment_stats['total_penalties'] ?? 0, 0); ?></p>
                </div>
                <div>
                    <p class="text-label-sm text-on-surface-variant">Average Payment</p>
                    <p class="text-headline-md font-bold"><?php echo number_format($payment_stats['avg_payment'] ?? 0, 0); ?></p>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($active_report == 'audit'): ?>
    <!-- AUDIT TRAIL REPORT -->
    <div class="bg-surface-container-low rounded-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-outline-variant flex justify-between items-center">
            <h3 class="font-bold text-on-surface">Recent Activity Logs (Last 50 records)</h3>
            <button onclick="exportAuditLogs()" class="text-secondary text-label-sm flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">download</span>
                Export Logs
            </button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-surface-container-high">
                    <tr class="text-left text-label-sm text-on-surface-variant">
                        <th class="px-5 py-3">Timestamp</th>
                        <th class="px-5 py-3">User</th>
                        <th class="px-5 py-3">Role</th>
                        <th class="px-5 py-3">Action</th>
                        <th class="px-5 py-3">IP Address</th>
                        <th class="px-5 py-3">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_activities as $activity): ?>
                    <tr class="border-b border-outline-variant">
                        <td class="px-5 py-3 text-label-sm"><?php echo date('Y-m-d H:i:s', strtotime($activity['timestamp'])); ?></td>
                        <td class="px-5 py-3"><?php echo htmlspecialchars($activity['username'] ?? 'System'); ?></td>
                        <td class="px-5 py-3">
                            <span class="px-2 py-1 rounded-full text-xs font-medium bg-surface-container-high"><?php echo ucfirst($activity['role'] ?? 'System'); ?></span>
                        </td>
                        <td class="px-5 py-3">
                            <span class="flex items-center gap-1">
                                <?php 
                                $icon = 'info';
                                if (strpos($activity['action'], 'login') !== false) $icon = 'login';
                                elseif (strpos($activity['action'], 'logout') !== false) $icon = 'logout';
                                elseif (strpos($activity['action'], 'register') !== false) $icon = 'person_add';
                                elseif (strpos($activity['action'], 'password') !== false) $icon = 'key';
                                ?>
                                <span class="material-symbols-outlined text-sm"><?php echo $icon; ?></span>
                                <?php echo ucfirst(str_replace('_', ' ', $activity['action'])); ?>
                            </span>
                        </td>
                        <td class="px-5 py-3 font-mono text-label-sm"><?php echo htmlspecialchars($activity['ip_address'] ?? '-'); ?></td>
                        <td class="px-5 py-3 text-label-sm text-on-surface-variant"><?php echo htmlspecialchars($activity['details'] ?? '-'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</main>

<script>
// Chart data preparation
<?php
// Prepare data for charts
$months = [];
$savings_deposits = [];
$savings_withdrawals = [];
$loan_applications = [];
$loan_approved = [];
$loan_repaid = [];

for ($m = 1; $m <= 12; $m++) {
    $month_key = sprintf("%04d-%02d", $year, $m);
    $months[] = date('M', mktime(0, 0, 0, $m, 1));
    
    // Savings data
    $deposit = 0;
    $withdrawal = 0;
    foreach ($monthly_savings as $ms) {
        if ($ms['month'] == $month_key) {
            $deposit = floatval($ms['deposits']);
            $withdrawal = floatval($ms['withdrawals']);
            break;
        }
    }
    $savings_deposits[] = $deposit;
    $savings_withdrawals[] = $withdrawal;
    
    // Loan data
    $applications = 0;
    $approved = 0;
    $repaid = 0;
    foreach ($monthly_loans as $ml) {
        if ($ml['month'] == $month_key) {
            $applications = intval($ml['applications']);
            $approved = floatval($ml['approved_amount']);
            $repaid = floatval($ml['repaid_amount']);
            break;
        }
    }
    $loan_applications[] = $applications;
    $loan_approved[] = $approved;
    $loan_repaid[] = $repaid;
}

// Membership growth data
$membership_data = [];
for ($m = 1; $m <= 12; $m++) {
    $month_key = sprintf("%04d-%02d", $year, $m);
    $count = 0;
    foreach ($monthly_members as $mm) {
        if ($mm['month'] == $month_key) {
            $count = intval($mm['new_members']);
            break;
        }
    }
    $membership_data[] = $count;
}

// Loans by type data
$loan_types_labels = [];
$loan_types_values = [];
foreach ($loans_by_type as $lt) {
    $loan_types_labels[] = $lt['loan_type'];
    $loan_types_values[] = floatval($lt['total_amount']);
}
?>
const months = <?php echo json_encode($months); ?>;
const savingsDeposits = <?php echo json_encode($savings_deposits); ?>;
const savingsWithdrawals = <?php echo json_encode($savings_withdrawals); ?>;
const loanApplications = <?php echo json_encode($loan_applications); ?>;
const loanApproved = <?php echo json_encode($loan_approved); ?>;
const loanRepaid = <?php echo json_encode($loan_repaid); ?>;
const membershipData = <?php echo json_encode($membership_data); ?>;
const loanTypesLabels = <?php echo json_encode($loan_types_labels); ?>;
const loanTypesValues = <?php echo json_encode($loan_types_values); ?>;

// Monthly Activity Chart
const activityCtx = document.getElementById('monthlyActivityChart');
if (activityCtx) {
    new Chart(activityCtx, {
        type: 'line',
        data: {
            labels: months,
            datasets: [
                {
                    label: 'Savings Deposits',
                    data: savingsDeposits,
                    borderColor: '#2c694e',
                    backgroundColor: 'rgba(44, 105, 78, 0.1)',
                    tension: 0.4,
                    fill: true
                },
                {
                    label: 'Loan Approvals',
                    data: loanApproved,
                    borderColor: '#0D6EFD',
                    backgroundColor: 'rgba(13, 110, 253, 0.1)',
                    tension: 0.4,
                    fill: true
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
}

// Loans by Type Chart
const loansTypeCtx = document.getElementById('loansByTypeChart');
if (loansTypeCtx) {
    new Chart(loansTypeCtx, {
        type: 'doughnut',
        data: {
            labels: loanTypesLabels,
            datasets: [{
                data: loanTypesValues,
                backgroundColor: ['#2c694e', '#0D6EFD', '#F59E0B', '#DC3545', '#6f42c1', '#20c997']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
}

// Membership Growth Chart
const membershipCtx = document.getElementById('membershipGrowthChart');
if (membershipCtx) {
    new Chart(membershipCtx, {
        type: 'bar',
        data: {
            labels: months,
            datasets: [{
                label: 'New Members',
                data: membershipData,
                backgroundColor: '#2c694e',
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
}

// Gender Distribution Chart
const genderCtx = document.getElementById('genderDistributionChart');
if (genderCtx) {
    new Chart(genderCtx, {
        type: 'pie',
        data: {
            labels: ['Male', 'Female'],
            datasets: [{
                data: [<?php echo $member_stats['male_members'] ?? 0; ?>, <?php echo $member_stats['female_members'] ?? 0; ?>],
                backgroundColor: ['#0D6EFD', '#DC3545']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
}

// Savings Trend Chart
const savingsTrendCtx = document.getElementById('savingsTrendChart');
if (savingsTrendCtx) {
    new Chart(savingsTrendCtx, {
        type: 'bar',
        data: {
            labels: months,
            datasets: [
                {
                    label: 'Deposits',
                    data: savingsDeposits,
                    backgroundColor: '#2c694e',
                    borderRadius: 8
                },
                {
                    label: 'Withdrawals',
                    data: savingsWithdrawals,
                    backgroundColor: '#DC3545',
                    borderRadius: 8
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
}

// Loan Activity Chart
const loanActivityCtx = document.getElementById('loanActivityChart');
if (loanActivityCtx) {
    new Chart(loanActivityCtx, {
        type: 'line',
        data: {
            labels: months,
            datasets: [
                {
                    label: 'Applications',
                    data: loanApplications,
                    borderColor: '#F59E0B',
                    backgroundColor: 'rgba(245, 158, 11, 0.1)',
                    tension: 0.4,
                    fill: true
                },
                {
                    label: 'Approved Amount',
                    data: loanApproved,
                    borderColor: '#2c694e',
                    backgroundColor: 'rgba(44, 105, 78, 0.1)',
                    tension: 0.4,
                    fill: true
                },
                {
                    label: 'Repaid Amount',
                    data: loanRepaid,
                    borderColor: '#0D6EFD',
                    backgroundColor: 'rgba(13, 110, 253, 0.1)',
                    tension: 0.4,
                    fill: true
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
}

// Loan Portfolio Chart
const portfolioCtx = document.getElementById('loanPortfolioChart');
if (portfolioCtx) {
    new Chart(portfolioCtx, {
        type: 'bar',
        data: {
            labels: loanTypesLabels,
            datasets: [{
                label: 'Total Amount (TZS)',
                data: loanTypesValues,
                backgroundColor: '#2c694e',
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
}

// Export functions
function exportReport() {
    const reportType = '<?php echo $active_report; ?>';
    const startDate = '<?php echo $start_date; ?>';
    const endDate = '<?php echo $end_date; ?>';
    window.location.href = `export_report.php?type=${reportType}&start_date=${startDate}&end_date=${endDate}&year=<?php echo $year; ?>`;
}

function exportAuditLogs() {
    window.location.href = 'export_audit.php';
}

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

<?php include 'includes/footer.php'; ?>
</body>
</html>