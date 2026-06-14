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

// Get current page for active navigation
$current_page = basename($_SERVER['PHP_SELF']);
$page_title = 'Loans Audit | SACCOS MS';
$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? 'en';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get user info
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch();
    $user_fullname = $user_data['full_name'] ?? $_SESSION['user_name'] ?? 'Auditor User';
    $user_role_display = ucfirst($user_data['role'] ?? 'Auditor');
    
    // Get loans with member and loan type info
    $loans_query = "SELECT l.*, 
                    m.member_number, m.first_name, m.last_name, m.phone,
                    lt.name as loan_type_name,
                    CONCAT(u1.full_name) as approved_by_name,
                    CONCAT(u2.full_name) as created_by_name,
                    (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_paid,
                    (SELECT COUNT(*) FROM loan_payments WHERE loan_id = l.id) as payment_count
                    FROM loans l
                    JOIN members m ON l.member_id = m.id
                    JOIN loan_types lt ON l.loan_type_id = lt.id
                    LEFT JOIN users u1 ON l.approved_by = u1.id
                    LEFT JOIN users u2 ON l.created_by = u2.id
                    ORDER BY l.created_at DESC";
    
    $loans_stmt = $conn->prepare($loans_query);
    $loans_stmt->execute();
    $loans = $loans_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get loan statistics for dashboard
    $stats_query = "SELECT 
                    COUNT(*) as total_loans,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_loans,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_loans,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_loans,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_loans,
                    SUM(CASE WHEN status = 'defaulted' THEN 1 ELSE 0 END) as defaulted_loans,
                    SUM(approved_amount) as total_approved_amount,
                    COALESCE(SUM(approved_amount - (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = loans.id)), 0) as total_outstanding
                    FROM loans";
    $stats_stmt = $conn->prepare($stats_query);
    $stats_stmt->execute();
    $stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Handle loan details modal data
    $selected_loan = null;
    if (isset($_GET['view']) && is_numeric($_GET['view'])) {
        $detail_query = "SELECT l.*, 
                        m.member_number, m.first_name, m.last_name, m.phone, m.email, m.national_id,
                        lt.name as loan_type_name, lt.interest_rate as base_interest_rate,
                        CONCAT(u1.full_name) as approved_by_name,
                        CONCAT(u2.full_name) as created_by_name
                        FROM loans l
                        JOIN members m ON l.member_id = m.id
                        JOIN loan_types lt ON l.loan_type_id = lt.id
                        LEFT JOIN users u1 ON l.approved_by = u1.id
                        LEFT JOIN users u2 ON l.created_by = u2.id
                        WHERE l.id = ?";
        $detail_stmt = $conn->prepare($detail_query);
        $detail_stmt->execute([$_GET['view']]);
        $selected_loan = $detail_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($selected_loan) {
            // Get payments for this loan
            $payments_query = "SELECT * FROM loan_payments WHERE loan_id = ? ORDER BY payment_date DESC";
            $payments_stmt = $conn->prepare($payments_query);
            $payments_stmt->execute([$_GET['view']]);
            $loan_payments = $payments_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get guarantors
            $guarantors_query = "SELECT g.*, m.member_number, m.first_name, m.last_name 
                                FROM guarantors g
                                LEFT JOIN members m ON g.member_id = m.id
                                WHERE g.loan_id = ?";
            $guarantors_stmt = $conn->prepare($guarantors_query);
            $guarantors_stmt->execute([$_GET['view']]);
            $loan_guarantors = $guarantors_stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $loans = [];
    $stats = ['total_loans' => 0, 'pending_loans' => 0, 'approved_loans' => 0, 'active_loans' => 0, 'completed_loans' => 0, 'defaulted_loans' => 0, 'total_approved_amount' => 0, 'total_outstanding' => 0];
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
        .status-pending { @apply bg-yellow-100 text-yellow-800; }
        .status-under_review { @apply bg-blue-100 text-blue-800; }
        .status-approved { @apply bg-green-100 text-green-800; }
        .status-active { @apply bg-indigo-100 text-indigo-800; }
        .status-completed { @apply bg-emerald-100 text-emerald-800; }
        .status-defaulted { @apply bg-red-100 text-red-800; }
        .status-rejected { @apply bg-gray-100 text-gray-800; }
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
            <h1 class="text-headline-md font-bold text-on-surface">Loans Audit Overview</h1>
            <p class="text-body-md text-on-surface-variant mt-1">Monitor and audit loan applications, disbursements, and repayments</p>
        </div>
        <div class="flex gap-2">
            <button onclick="exportLoanData()" class="flex items-center gap-2 px-4 py-2 bg-surface-container-high rounded-lg hover:bg-surface-container-highest transition-colors">
                <span class="material-symbols-outlined text-on-surface-variant">download</span>
                <span class="text-label-md text-on-surface">Export Report</span>
            </button>
        </div>
    </div>

    <?php if (isset($error_message)): ?>
        <div class="bg-error-container text-on-error-container p-4 rounded-lg mb-6">
            <?php echo htmlspecialchars($error_message); ?>
        </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-7 gap-4 mb-8">
        <div class="bg-surface-container-low rounded-xl p-4 text-center">
            <span class="material-symbols-outlined text-on-surface-variant text-2xl">receipt_long</span>
            <p class="text-headline-md font-bold text-on-surface mt-1"><?php echo number_format($stats['total_loans'] ?? 0); ?></p>
            <p class="text-label-sm text-on-surface-variant">Total Loans</p>
        </div>
        <div class="bg-surface-container-low rounded-xl p-4 text-center">
            <span class="material-symbols-outlined text-status-pending text-2xl">hourglass_empty</span>
            <p class="text-headline-md font-bold text-on-surface mt-1"><?php echo number_format($stats['pending_loans'] ?? 0); ?></p>
            <p class="text-label-sm text-on-surface-variant">Pending</p>
        </div>
        <div class="bg-surface-container-low rounded-xl p-4 text-center">
            <span class="material-symbols-outlined text-status-active text-2xl">check_circle</span>
            <p class="text-headline-md font-bold text-on-surface mt-1"><?php echo number_format($stats['approved_loans'] ?? 0); ?></p>
            <p class="text-label-sm text-on-surface-variant">Approved</p>
        </div>
        <div class="bg-surface-container-low rounded-xl p-4 text-center">
            <span class="material-symbols-outlined text-status-approved text-2xl">trending_up</span>
            <p class="text-headline-md font-bold text-on-surface mt-1"><?php echo number_format($stats['active_loans'] ?? 0); ?></p>
            <p class="text-label-sm text-on-surface-variant">Active</p>
        </div>
        <div class="bg-surface-container-low rounded-xl p-4 text-center">
            <span class="material-symbols-outlined text-emerald-600 text-2xl">done_all</span>
            <p class="text-headline-md font-bold text-on-surface mt-1"><?php echo number_format($stats['completed_loans'] ?? 0); ?></p>
            <p class="text-label-sm text-on-surface-variant">Completed</p>
        </div>
        <div class="bg-surface-container-low rounded-xl p-4 text-center">
            <span class="material-symbols-outlined text-status-overdue text-2xl">warning</span>
            <p class="text-headline-md font-bold text-on-surface mt-1"><?php echo number_format($stats['defaulted_loans'] ?? 0); ?></p>
            <p class="text-label-sm text-on-surface-variant">Defaulted</p>
        </div>
        <div class="bg-surface-container-low rounded-xl p-4 text-center">
            <span class="material-symbols-outlined text-on-surface-variant text-2xl">payments</span>
            <p class="text-headline-md font-bold text-secondary mt-1"><?php echo number_format($stats['total_outstanding'] ?? 0); ?></p>
            <p class="text-label-sm text-on-surface-variant">Outstanding</p>
        </div>
    </div>

    <!-- Filters and Search -->
    <div class="bg-surface-container-low rounded-xl p-4 mb-6">
        <div class="flex flex-col md:flex-row gap-4">
            <div class="flex-1">
                <input type="text" id="searchInput" placeholder="Search by loan number, member name, or phone..." 
                       class="w-full px-4 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
            </div>
            <div class="w-full md:w-48">
                <select id="statusFilter" class="w-full px-4 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
                    <option value="all">All Statuses</option>
                    <option value="pending">Pending</option>
                    <option value="under_review">Under Review</option>
                    <option value="approved">Approved</option>
                    <option value="active">Active</option>
                    <option value="completed">Completed</option>
                    <option value="defaulted">Defaulted</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
            <div class="w-full md:w-48">
                <input type="date" id="dateFilter" class="w-full px-4 py-2 rounded-lg border border-outline-variant bg-surface focus:outline-none focus:ring-2 focus:ring-secondary">
            </div>
        </div>
    </div>

    <!-- Loans Table -->
    <div class="bg-surface-container-low rounded-xl overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-surface-container-high">
                    <tr class="text-left text-label-md text-on-surface-variant border-b border-outline-variant">
                        <th class="px-4 py-3">Loan Number</th>
                        <th class="px-4 py-3">Member</th>
                        <th class="px-4 py-3">Loan Type</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Application Date</th>
                        <th class="px-4 py-3">Disbursement</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody id="loansTableBody">
                    <?php foreach ($loans as $loan): ?>
                    <tr class="border-b border-outline-variant hover:bg-surface-container transition-colors loan-row"
                        data-status="<?php echo htmlspecialchars($loan['status']); ?>"
                        data-date="<?php echo htmlspecialchars($loan['application_date']); ?>"
                        data-search="<?php echo strtolower($loan['loan_number'] . ' ' . $loan['first_name'] . ' ' . $loan['last_name'] . ' ' . $loan['phone']); ?>">
                        <td class="px-4 py-3 font-mono text-label-md text-on-surface"><?php echo htmlspecialchars($loan['loan_number']); ?></td>
                        <td class="px-4 py-3">
                            <div>
                                <p class="font-label-md text-on-surface"><?php echo htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']); ?></p>
                                <p class="font-label-sm text-on-surface-variant"><?php echo htmlspecialchars($loan['member_number']); ?></p>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-label-md text-on-surface"><?php echo htmlspecialchars($loan['loan_type_name']); ?></td>
                        <td class="px-4 py-3">
                            <p class="font-label-md text-on-surface"><?php echo number_format($loan['approved_amount'] ?? $loan['requested_amount'], 0); ?></p>
                            <p class="font-label-sm text-on-surface-variant">Paid: <?php echo number_format($loan['total_paid'] ?? 0, 0); ?></p>
                        </td>
                        <td class="px-4 py-3">
                            <span class="status-badge status-<?php echo str_replace('_', '', $loan['status']); ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $loan['status'])); ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-label-md text-on-surface-variant"><?php echo date('d M Y', strtotime($loan['application_date'])); ?></td>
                        <td class="px-4 py-3 text-label-md text-on-surface-variant">
                            <?php echo $loan['disbursement_date'] ? date('d M Y', strtotime($loan['disbursement_date'])) : '-'; ?>
                        </td>
                        <td class="px-4 py-3">
                            <button onclick="viewLoanDetails(<?php echo $loan['id']; ?>)" class="text-secondary hover:text-secondary-fixed-dim transition-colors">
                                <span class="material-symbols-outlined">visibility</span>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($loans)): ?>
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-on-surface-variant">No loan records found</td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Export Modal -->
    <div id="exportModal" class="fixed inset-0 bg-black/50 hidden items-center justify-center z-50">
        <div class="bg-surface rounded-xl p-6 w-full max-w-md">
            <h3 class="text-headline-sm font-bold text-on-surface mb-4">Export Loan Data</h3>
            <form id="exportForm">
                <div class="mb-4">
                    <label class="block text-label-md text-on-surface-variant mb-2">Date Range</label>
                    <div class="grid grid-cols-2 gap-3">
                        <input type="date" name="start_date" class="px-3 py-2 rounded-lg border border-outline-variant bg-surface">
                        <input type="date" name="end_date" class="px-3 py-2 rounded-lg border border-outline-variant bg-surface">
                    </div>
                </div>
                <div class="mb-4">
                    <label class="block text-label-md text-on-surface-variant mb-2">Status Filter</label>
                    <select name="export_status" class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface">
                        <option value="all">All Loans</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="active">Active</option>
                        <option value="completed">Completed</option>
                        <option value="defaulted">Defaulted</option>
                    </select>
                </div>
                <div class="flex gap-3 mt-6">
                    <button type="button" onclick="closeExportModal()" class="flex-1 px-4 py-2 border border-outline rounded-lg">Cancel</button>
                    <button type="submit" class="flex-1 px-4 py-2 bg-secondary text-on-secondary rounded-lg">Download CSV</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Loan Details Modal -->
    <?php if ($selected_loan): ?>
    <div id="detailsModal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 overflow-y-auto">
        <div class="bg-surface rounded-xl w-full max-w-4xl m-4 max-h-[90vh] overflow-y-auto">
            <div class="sticky top-0 bg-surface border-b border-outline-variant px-6 py-4 flex justify-between items-center">
                <h2 class="text-headline-sm font-bold text-on-surface">Loan Details: <?php echo htmlspecialchars($selected_loan['loan_number']); ?></h2>
                <button onclick="closeDetailsModal()" class="text-on-surface-variant hover:text-on-surface">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="p-6">
                <!-- Loan Summary -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <div class="bg-surface-container-low rounded-lg p-4">
                        <h3 class="font-bold text-on-surface mb-3">Loan Information</h3>
                        <div class="space-y-2">
                            <div class="flex justify-between"><span class="text-on-surface-variant">Loan Type:</span><span class="font-medium"><?php echo htmlspecialchars($selected_loan['loan_type_name']); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Requested Amount:</span><span class="font-medium"><?php echo number_format($selected_loan['requested_amount'], 0); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Approved Amount:</span><span class="font-medium"><?php echo number_format($selected_loan['approved_amount'] ?? $selected_loan['requested_amount'], 0); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Interest Rate:</span><span class="font-medium"><?php echo $selected_loan['interest_rate']; ?>%</span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Repayment Period:</span><span class="font-medium"><?php echo $selected_loan['repayment_period']; ?> months</span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Monthly Installment:</span><span class="font-medium"><?php echo number_format($selected_loan['monthly_installment'] ?? 0, 0); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Total Payable:</span><span class="font-medium"><?php echo number_format($selected_loan['total_payable'] ?? 0, 0); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Status:</span><span class="status-badge status-<?php echo str_replace('_', '', $selected_loan['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $selected_loan['status'])); ?></span></div>
                        </div>
                    </div>
                    <div class="bg-surface-container-low rounded-lg p-4">
                        <h3 class="font-bold text-on-surface mb-3">Member & Processing</h3>
                        <div class="space-y-2">
                            <div class="flex justify-between"><span class="text-on-surface-variant">Member:</span><span class="font-medium"><?php echo htmlspecialchars($selected_loan['first_name'] . ' ' . $selected_loan['last_name']); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Member Number:</span><span class="font-medium"><?php echo htmlspecialchars($selected_loan['member_number']); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Phone:</span><span class="font-medium"><?php echo htmlspecialchars($selected_loan['phone']); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Application Date:</span><span class="font-medium"><?php echo date('d M Y', strtotime($selected_loan['application_date'])); ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Approval Date:</span><span class="font-medium"><?php echo $selected_loan['approval_date'] ? date('d M Y', strtotime($selected_loan['approval_date'])) : '-'; ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Disbursement Date:</span><span class="font-medium"><?php echo $selected_loan['disbursement_date'] ? date('d M Y', strtotime($selected_loan['disbursement_date'])) : '-'; ?></span></div>
                            <div class="flex justify-between"><span class="text-on-surface-variant">Approved By:</span><span class="font-medium"><?php echo htmlspecialchars($selected_loan['approved_by_name'] ?? 'N/A'); ?></span></div>
                        </div>
                    </div>
                </div>

                <!-- Notes Section -->
                <?php if ($selected_loan['loan_officer_notes'] || $selected_loan['manager_notes'] || $selected_loan['rejection_reason']): ?>
                <div class="mb-6">
                    <h3 class="font-bold text-on-surface mb-3">Notes & Comments</h3>
                    <div class="bg-surface-container-low rounded-lg p-4 space-y-2">
                        <?php if ($selected_loan['loan_officer_notes']): ?>
                        <div><span class="text-on-surface-variant font-medium">Loan Officer:</span> <?php echo nl2br(htmlspecialchars($selected_loan['loan_officer_notes'])); ?></div>
                        <?php endif; ?>
                        <?php if ($selected_loan['manager_notes']): ?>
                        <div><span class="text-on-surface-variant font-medium">Manager:</span> <?php echo nl2br(htmlspecialchars($selected_loan['manager_notes'])); ?></div>
                        <?php endif; ?>
                        <?php if ($selected_loan['rejection_reason']): ?>
                        <div><span class="text-on-surface-variant font-medium">Rejection Reason:</span> <?php echo nl2br(htmlspecialchars($selected_loan['rejection_reason'])); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Guarantors -->
                <?php if (!empty($loan_guarantors)): ?>
                <div class="mb-6">
                    <h3 class="font-bold text-on-surface mb-3">Guarantors</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-surface-container-high">
                                <tr class="text-left text-label-sm">
                                    <th class="px-3 py-2">Name</th>
                                    <th class="px-3 py-2">Member Number</th>
                                    <th class="px-3 py-2">Phone</th>
                                    <th class="px-3 py-2">Relationship</th>
                                    <th class="px-3 py-2">Amount Guaranteed</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($loan_guarantors as $guarantor): ?>
                                <tr class="border-b border-outline-variant">
                                    <td class="px-3 py-2"><?php echo htmlspecialchars($guarantor['full_name'] ?? $guarantor['first_name'] . ' ' . $guarantor['last_name']); ?></td>
                                    <td class="px-3 py-2"><?php echo htmlspecialchars($guarantor['member_number'] ?? '-'); ?></td>
                                    <td class="px-3 py-2"><?php echo htmlspecialchars($guarantor['phone'] ?? '-'); ?></td>
                                    <td class="px-3 py-2"><?php echo htmlspecialchars($guarantor['relationship'] ?? '-'); ?></td>
                                    <td class="px-3 py-2"><?php echo number_format($guarantor['amount_guaranteed'] ?? 0, 0); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Payment History -->
                <div>
                    <h3 class="font-bold text-on-surface mb-3">Payment History</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-surface-container-high">
                                <tr class="text-left text-label-sm">
                                    <th class="px-3 py-2">Payment Number</th>
                                    <th class="px-3 py-2">Date</th>
                                    <th class="px-3 py-2">Amount</th>
                                    <th class="px-3 py-2">Principal</th>
                                    <th class="px-3 py-2">Interest</th>
                                    <th class="px-3 py-2">Penalty</th>
                                    <th class="px-3 py-2">Method</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($loan_payments)): ?>
                                    <?php foreach ($loan_payments as $payment): ?>
                                    <tr class="border-b border-outline-variant">
                                        <td class="px-3 py-2 font-mono"><?php echo htmlspecialchars($payment['payment_number']); ?></td>
                                        <td class="px-3 py-2"><?php echo date('d M Y', strtotime($payment['payment_date'])); ?></td>
                                        <td class="px-3 py-2"><?php echo number_format($payment['amount'], 0); ?></td>
                                        <td class="px-3 py-2"><?php echo number_format($payment['principal_amount'] ?? 0, 0); ?></td>
                                        <td class="px-3 py-2"><?php echo number_format($payment['interest_amount'] ?? 0, 0); ?></td>
                                        <td class="px-3 py-2"><?php echo number_format($payment['penalty_amount'] ?? 0, 0); ?></td>
                                        <td class="px-3 py-2"><?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="7" class="px-3 py-4 text-center text-on-surface-variant">No payment records found</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="sticky bottom-0 bg-surface border-t border-outline-variant px-6 py-4 flex justify-end">
                <button onclick="closeDetailsModal()" class="px-4 py-2 bg-secondary text-on-secondary rounded-lg">Close</button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</main>

<script>
// Filter functionality
const searchInput = document.getElementById('searchInput');
const statusFilter = document.getElementById('statusFilter');
const dateFilter = document.getElementById('dateFilter');
const loanRows = document.querySelectorAll('.loan-row');

function filterTable() {
    const searchTerm = searchInput.value.toLowerCase();
    const statusValue = statusFilter.value;
    const dateValue = dateFilter.value;
    
    loanRows.forEach(row => {
        const searchData = row.dataset.search || '';
        const rowStatus = row.dataset.status;
        const rowDate = row.dataset.date;
        
        let matchesSearch = searchTerm === '' || searchData.includes(searchTerm);
        let matchesStatus = statusValue === 'all' || rowStatus === statusValue;
        let matchesDate = dateValue === '' || rowDate >= dateValue;
        
        if (matchesSearch && matchesStatus && matchesDate) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

searchInput.addEventListener('input', filterTable);
statusFilter.addEventListener('change', filterTable);
dateFilter.addEventListener('change', filterTable);

function viewLoanDetails(loanId) {
    window.location.href = 'loans.php?view=' + loanId;
}

function closeDetailsModal() {
    window.location.href = 'loans.php';
}

// Export functionality
function exportLoanData() {
    document.getElementById('exportModal').classList.remove('hidden');
    document.getElementById('exportModal').classList.add('flex');
}

function closeExportModal() {
    document.getElementById('exportModal').classList.add('hidden');
    document.getElementById('exportModal').classList.remove('flex');
}

document.getElementById('exportForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const startDate = document.querySelector('input[name="start_date"]').value;
    const endDate = document.querySelector('input[name="end_date"]').value;
    const status = document.querySelector('select[name="export_status"]').value;
    
    let url = 'export_loans.php?format=csv';
    if (startDate) url += '&start_date=' + startDate;
    if (endDate) url += '&end_date=' + endDate;
    if (status !== 'all') url += '&status=' + status;
    
    window.location.href = url;
    closeExportModal();
});

// Close modal on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeDetailsModal();
        closeExportModal();
    }
});

// Show notification if needed
<?php if (isset($_GET['exported'])): ?>
showNotification('Loan data exported successfully!', 'success');
<?php endif; ?>
</script>

<?php if (isset($selected_loan)): ?>
<script>
    document.getElementById('detailsModal').scrollIntoView({ behavior: 'smooth' });
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
</body>
</html>