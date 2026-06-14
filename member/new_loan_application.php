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
    $stmt = $conn->prepare("SELECT u.*, m.id as member_id, m.member_number, m.first_name, m.last_name, m.phone, m.email,
                            m.gender, m.date_of_birth, m.national_id, m.region, m.district, m.occupation,
                            m.membership_date, m.status as member_status
                            FROM users u 
                            LEFT JOIN members m ON u.member_id = m.id 
                            WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch();
    
    $user_fullname = $user_data['full_name'] ?? $_SESSION['user_name'] ?? 'Member';
    $user_role_display = 'Member';
    $member_id = $user_data['member_id'] ?? null;
    $member_number = $user_data['member_number'] ?? '';
    $member_name = $user_data['first_name'] . ' ' . $user_data['last_name'];
    $member_email = $user_data['email'] ?? '';
    $member_phone = $user_data['phone'] ?? '';
    
    if (!$member_id) {
        $_SESSION['swal_error'] = 'Member profile not found. Please contact support.';
        header("Location: profile.php");
        exit();
    }
    
    // Get member's savings balance
    $savings_stmt = $conn->prepare("
        SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as savings_balance
        FROM savings 
        WHERE member_id = ?
    ");
    $savings_stmt->execute([$member_id]);
    $savings_balance = $savings_stmt->fetch()['savings_balance'] ?? 0;
    
    // Get member's shares total
    $shares_stmt = $conn->prepare("
        SELECT COALESCE(SUM(total_amount), 0) as shares_total
        FROM shares 
        WHERE member_id = ?
    ");
    $shares_stmt->execute([$member_id]);
    $shares_total = $shares_stmt->fetch()['shares_total'] ?? 0;
    
    // Get member's active loans
    $active_loans_stmt = $conn->prepare("
        SELECT COUNT(*) as active_count, 
               COALESCE(SUM(approved_amount), 0) as total_outstanding
        FROM loans 
        WHERE member_id = ? AND status IN ('active', 'approved')
    ");
    $active_loans_stmt->execute([$member_id]);
    $active_loans = $active_loans_stmt->fetch();
    
    // Get system settings for loan limits
    $settings_stmt = $conn->query("SELECT setting_key, setting_value FROM settings");
    $settings = [];
    while ($row = $settings_stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    $max_loan_multiplier = $settings['max_loan_multiplier'] ?? 3;
    $default_interest_rate = $settings['loan_interest_rate'] ?? 12;
    
    // Calculate maximum loan eligibility based on savings and shares
    $total_security = $savings_balance + $shares_total;
    $max_eligible = $total_security * $max_loan_multiplier;
    
    // Get all active loan types
    $loan_types_stmt = $conn->prepare("
        SELECT * FROM loan_types 
        WHERE is_active = 1 
        ORDER BY min_amount ASC
    ");
    $loan_types_stmt->execute();
    $loan_types = $loan_types_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get member's existing guarantors (members who can guarantee)
    $guarantor_candidates_stmt = $conn->prepare("
        SELECT m.id, m.member_number, m.first_name, m.last_name, m.phone, m.occupation
        FROM members m
        WHERE m.status = 'active' AND m.id != ?
        ORDER BY m.first_name ASC
        LIMIT 50
    ");
    $guarantor_candidates_stmt->execute([$member_id]);
    $guarantor_candidates = $guarantor_candidates_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Process loan application submission
    $errors = [];
    $success = false;
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_loan'])) {
        // Get form data
        $loan_type_id = $_POST['loan_type_id'] ?? 0;
        $requested_amount = floatval($_POST['requested_amount'] ?? 0);
        $repayment_period = intval($_POST['repayment_period'] ?? 0);
        $loan_purpose = trim($_POST['loan_purpose'] ?? '');
        $selected_guarantors = $_POST['guarantors'] ?? [];
        
        // Validate loan type
        $loan_type = null;
        foreach ($loan_types as $lt) {
            if ($lt['id'] == $loan_type_id) {
                $loan_type = $lt;
                break;
            }
        }
        
        if (!$loan_type) {
            $errors[] = 'Please select a valid loan type.';
        }
        
        // Validate amount
        if ($requested_amount < $loan_type['min_amount']) {
            $errors[] = 'Requested amount cannot be less than minimum amount of TZS ' . number_format($loan_type['min_amount'], 0);
        }
        if ($requested_amount > $loan_type['max_amount']) {
            $errors[] = 'Requested amount cannot exceed maximum amount of TZS ' . number_format($loan_type['max_amount'], 0);
        }
        if ($requested_amount > $max_eligible) {
            $errors[] = 'Requested amount exceeds your eligibility limit of TZS ' . number_format($max_eligible, 0) . ' based on your savings and shares.';
        }
        
        // Validate period
        if ($repayment_period < $loan_type['min_period']) {
            $errors[] = 'Repayment period cannot be less than ' . $loan_type['min_period'] . ' months.';
        }
        if ($repayment_period > $loan_type['max_period']) {
            $errors[] = 'Repayment period cannot exceed ' . $loan_type['max_period'] . ' months.';
        }
        
        // Validate loan purpose
        if (empty($loan_purpose)) {
            $errors[] = 'Please state the purpose of the loan.';
        }
        
        // Validate guarantors (minimum 1, maximum 3)
        if (count($selected_guarantors) < 1) {
            $errors[] = 'Please select at least one guarantor for your loan.';
        }
        if (count($selected_guarantors) > 3) {
            $errors[] = 'Maximum of 3 guarantors allowed.';
        }
        
        // Check if member has any overdue loans
        $overdue_stmt = $conn->prepare("
            SELECT COUNT(*) as overdue_count 
            FROM loans 
            WHERE member_id = ? AND status = 'defaulted'
        ");
        $overdue_stmt->execute([$member_id]);
        $overdue = $overdue_stmt->fetch();
        if ($overdue['overdue_count'] > 0) {
            $errors[] = 'You have overdue loans. Please clear them before applying for a new loan.';
        }
        
        // Check if member has pending applications
        $pending_stmt = $conn->prepare("
            SELECT COUNT(*) as pending_count 
            FROM loans 
            WHERE member_id = ? AND status IN ('pending', 'under_review')
        ");
        $pending_stmt->execute([$member_id]);
        $pending = $pending_stmt->fetch();
        if ($pending['pending_count'] > 0) {
            $errors[] = 'You already have a pending loan application. Please wait for it to be processed.';
        }
        
        if (empty($errors)) {
            try {
                // Calculate monthly installment using loan amortization formula
                $monthly_interest_rate = ($loan_type['interest_rate'] / 100) / 12;
                if ($monthly_interest_rate > 0) {
                    $monthly_installment = $requested_amount * $monthly_interest_rate * pow(1 + $monthly_interest_rate, $repayment_period) / (pow(1 + $monthly_interest_rate, $repayment_period) - 1);
                } else {
                    $monthly_installment = $requested_amount / $repayment_period;
                }
                $total_payable = $monthly_installment * $repayment_period;
                
                // Generate unique loan number
                $loan_number = 'LN' . date('Ymd') . rand(1000, 9999);
                
                // Insert loan application
                $insert_stmt = $conn->prepare("
                    INSERT INTO loans (
                        loan_number, member_id, loan_type_id, requested_amount, interest_rate, 
                        repayment_period, monthly_installment, total_payable, application_date, 
                        loan_purpose, status, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, 'pending', ?)
                ");
                $insert_stmt->execute([
                    $loan_number, $member_id, $loan_type_id, $requested_amount, $loan_type['interest_rate'],
                    $repayment_period, $monthly_installment, $total_payable,
                    $loan_purpose, $_SESSION['user_id']
                ]);
                
                $loan_id = $conn->lastInsertId();
                
                // Insert guarantors
                $guarantor_stmt = $conn->prepare("
                    INSERT INTO guarantors (loan_id, member_id, full_name, phone, national_id, relationship, amount_guaranteed)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                
                foreach ($selected_guarantors as $guarantor_id) {
                    // Get guarantor details
                    $guarantor_info_stmt = $conn->prepare("
                        SELECT first_name, last_name, phone, national_id 
                        FROM members WHERE id = ?
                    ");
                    $guarantor_info_stmt->execute([$guarantor_id]);
                    $guarantor = $guarantor_info_stmt->fetch();
                    
                    if ($guarantor) {
                        $guarantor_stmt->execute([
                            $loan_id, $guarantor_id, 
                            $guarantor['first_name'] . ' ' . $guarantor['last_name'],
                            $guarantor['phone'], $guarantor['national_id'], 
                            'Guarantor', $requested_amount
                        ]);
                    }
                }
                
                // Log activity
                $log_stmt = $conn->prepare("
                    INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent)
                    VALUES (?, 'loan_application', ?, ?, ?)
                ");
                $log_stmt->execute([
                    $_SESSION['user_id'], 
                    "Member applied for loan of TZS " . number_format($requested_amount, 0) . " (Loan #: $loan_number)", 
                    $_SERVER['REMOTE_ADDR'], 
                    $_SERVER['HTTP_USER_AGENT'] ?? ''
                ]);
                
                $_SESSION['swal_success'] = 'Your loan application has been submitted successfully. Your application number is ' . $loan_number;
                header("Location: my_loans.php");
                exit();
                
            } catch (PDOException $e) {
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }
    }
    
    // Pre-calculate for selected loan type (AJAX will be used)
    $selected_loan_type = isset($_POST['loan_type_id']) ? intval($_POST['loan_type_id']) : ($loan_types[0]['id'] ?? 0);
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $loan_types = [];
    $savings_balance = 0;
    $shares_total = 0;
    $max_eligible = 0;
    $active_loans = ['active_count' => 0, 'total_outstanding' => 0];
}

$page_title = 'New Loan Application | SACCOS MS';

include 'includes/header.php';
include 'includes/sidebar.php';
?>

<!-- SweetAlert Messages -->
<?php if (isset($_SESSION['swal_success'])): ?>
<script>
Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', timer: 3000, showConfirmButton: false });
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<?php if (!empty($errors)): ?>
<script>
Swal.fire({ 
    icon: 'error', 
    title: 'Application Error', 
    html: '<?php echo implode('<br>', array_map('addslashes', $errors)); ?>'
});
</script>
<?php endif; ?>

<main class="lg:ml-[280px] min-h-screen p-4 md:p-6 lg:p-8 bg-background">
    <!-- Page Header -->
    <div class="mb-6">
        <h1 class="text-2xl md:text-3xl font-bold text-on-surface">New Loan Application</h1>
        <p class="text-on-surface-variant mt-1">Apply for a loan by completing the application form below.</p>
    </div>

    <!-- Eligibility Summary -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
        <div class="bg-gradient-to-r from-secondary to-secondary/80 rounded-xl p-4 text-white">
            <p class="text-sm opacity-80">Savings Balance</p>
            <p class="text-xl font-bold">TZS <?php echo number_format($savings_balance, 0); ?></p>
        </div>
        <div class="bg-gradient-to-r from-primary to-primary/80 rounded-xl p-4 text-white">
            <p class="text-sm opacity-80">Shares Value</p>
            <p class="text-xl font-bold">TZS <?php echo number_format($shares_total, 0); ?></p>
        </div>
        <div class="bg-gradient-to-r from-blue-600 to-blue-500 rounded-xl p-4 text-white">
            <p class="text-sm opacity-80">Maximum Eligibility</p>
            <p class="text-xl font-bold">TZS <?php echo number_format($max_eligible, 0); ?></p>
            <p class="text-xs opacity-70">(<?php echo $max_loan_multiplier; ?>x Savings + Shares)</p>
        </div>
        <div class="bg-gradient-to-r from-orange-500 to-orange-400 rounded-xl p-4 text-white">
            <p class="text-sm opacity-80">Active Loans</p>
            <p class="text-xl font-bold"><?php echo $active_loans['active_count']; ?></p>
            <p class="text-xs opacity-70">Outstanding: TZS <?php echo number_format($active_loans['total_outstanding'], 0); ?></p>
        </div>
    </div>

    <!-- Loan Application Form -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h2 class="font-bold text-on-surface text-lg flex items-center gap-2">
                <span class="material-symbols-outlined text-secondary">description</span>
                Loan Application Form
            </h2>
        </div>
        
        <form method="POST" action="" class="p-6" id="loanApplicationForm">
            <!-- Loan Type Selection -->
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Select Loan Type <span class="text-red-500">*</span></label>
                <select name="loan_type_id" id="loan_type_id" required class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" onchange="updateLoanTypeDetails()">
                    <option value="">-- Select Loan Type --</option>
                    <?php foreach ($loan_types as $loan_type): ?>
                    <option value="<?php echo $loan_type['id']; ?>" 
                            data-min="<?php echo $loan_type['min_amount']; ?>"
                            data-max="<?php echo $loan_type['max_amount']; ?>"
                            data-interest="<?php echo $loan_type['interest_rate']; ?>"
                            data-min-period="<?php echo $loan_type['min_period']; ?>"
                            data-max-period="<?php echo $loan_type['max_period']; ?>"
                            <?php echo ($selected_loan_type == $loan_type['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($loan_type['name']); ?> - <?php echo $loan_type['interest_rate']; ?>% interest
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Loan Type Details Card -->
            <div id="loanTypeDetails" class="mb-6 p-4 bg-blue-50 rounded-lg hidden">
                <h3 class="font-semibold text-blue-800 mb-2">Loan Type Information</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                    <div><span class="text-gray-600">Min Amount:</span> <strong id="detail_min">-</strong></div>
                    <div><span class="text-gray-600">Max Amount:</span> <strong id="detail_max">-</strong></div>
                    <div><span class="text-gray-600">Interest Rate:</span> <strong id="detail_interest">-</strong></div>
                    <div><span class="text-gray-600">Repayment Period:</span> <strong id="detail_period">-</strong></div>
                </div>
                <div class="mt-2 text-sm text-blue-700" id="detail_description"></div>
            </div>

            <!-- Loan Amount -->
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Requested Amount (TZS) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-500">TZS</span>
                    <input type="number" name="requested_amount" id="requested_amount" required 
                           min="1000" step="1000" class="w-full border rounded-lg pl-12 pr-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary"
                           placeholder="Enter amount" value="<?php echo htmlspecialchars($_POST['requested_amount'] ?? ''); ?>"
                           oninput="calculateLoan()">
                </div>
                <div class="flex justify-between mt-1">
                    <p class="text-xs text-gray-500" id="amount_hint"></p>
                    <p class="text-xs text-gray-500">Max eligible: TZS <?php echo number_format($max_eligible, 0); ?></p>
                </div>
            </div>

            <!-- Repayment Period -->
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Repayment Period (Months) <span class="text-red-500">*</span></label>
                <div class="flex items-center gap-3">
                    <input type="range" name="repayment_period_range" id="repayment_period_range" 
                           min="1" max="120" step="1" class="flex-1"
                           oninput="updatePeriodValue(this.value)">
                    <input type="number" name="repayment_period" id="repayment_period" required 
                           class="w-24 border rounded-lg px-3 py-2 text-center focus:outline-none focus:ring-2 focus:ring-secondary"
                           value="<?php echo htmlspecialchars($_POST['repayment_period'] ?? 12); ?>"
                           oninput="updatePeriodRange(this.value)">
                    <span class="text-gray-500">months</span>
                </div>
                <p class="text-xs text-gray-500 mt-1" id="period_hint"></p>
            </div>

            <!-- Loan Calculator Results -->
            <div class="mb-6 p-4 bg-gray-50 rounded-lg">
                <h3 class="font-semibold text-gray-700 mb-3 flex items-center gap-2">
                    <span class="material-symbols-outlined text-secondary">calculate</span>
                    Loan Calculator
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <p class="text-xs text-gray-500">Monthly Installment</p>
                        <p class="text-xl font-bold text-secondary" id="monthly_installment">TZS 0</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">Total Interest</p>
                        <p class="text-xl font-bold text-orange-600" id="total_interest">TZS 0</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">Total Payable</p>
                        <p class="text-xl font-bold text-primary" id="total_payable">TZS 0</p>
                    </div>
                </div>
            </div>

            <!-- Loan Purpose -->
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Loan Purpose <span class="text-red-500">*</span></label>
                <textarea name="loan_purpose" rows="3" required class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-secondary" 
                          placeholder="Please describe how you intend to use the loan funds..."><?php echo htmlspecialchars($_POST['loan_purpose'] ?? ''); ?></textarea>
            </div>

            <!-- Guarantors Selection -->
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Select Guarantors (Minimum 1, Maximum 3) <span class="text-red-500">*</span></label>
                <div class="border rounded-lg p-3 max-h-60 overflow-y-auto">
                    <?php if (empty($guarantor_candidates)): ?>
                    <p class="text-gray-500 text-sm text-center py-4">No other members available as guarantors.</p>
                    <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($guarantor_candidates as $candidate): ?>
                        <label class="flex items-center gap-3 p-2 hover:bg-gray-50 rounded cursor-pointer">
                            <input type="checkbox" name="guarantors[]" value="<?php echo $candidate['id']; ?>" 
                                   class="guarantor-checkbox w-4 h-4 text-secondary rounded"
                                   <?php echo (isset($_POST['guarantors']) && in_array($candidate['id'], $_POST['guarantors'])) ? 'checked' : ''; ?>>
                            <div class="flex-1">
                                <span class="font-medium"><?php echo htmlspecialchars($candidate['first_name'] . ' ' . $candidate['last_name']); ?></span>
                                <span class="text-xs text-gray-500 ml-2">(<?php echo htmlspecialchars($candidate['member_number']); ?>)</span>
                                <p class="text-xs text-gray-400"><?php echo htmlspecialchars($candidate['phone'] ?? ''); ?> | <?php echo htmlspecialchars($candidate['occupation'] ?? ''); ?></p>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <p class="text-xs text-gray-500 mt-1" id="guarantor_count_hint"></p>
            </div>

            <!-- Terms and Conditions -->
            <div class="mb-6 p-4 bg-yellow-50 rounded-lg border border-yellow-200">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="accept_terms" required class="mt-1 w-4 h-4 text-secondary rounded">
                    <div class="text-sm">
                        <span class="font-medium">I confirm that the information provided is true and correct.</span>
                        <p class="text-gray-600 mt-1">I understand that:</p>
                        <ul class="list-disc list-inside text-gray-600 mt-1 space-y-1">
                            <li>False information may lead to loan rejection or legal action</li>
                            <li>Loan approval is subject to verification and guarantor confirmation</li>
                            <li>Interest rates and terms are as per SACCOS policies</li>
                            <li>Monthly installments must be paid on or before the due date</li>
                            <li>Late payments will incur penalty charges</li>
                        </ul>
                    </div>
                </label>
            </div>

            <!-- Submit Buttons -->
            <div class="flex justify-end gap-3 pt-4 border-t">
                <a href="my_loans.php" class="px-4 py-2 border rounded-lg hover:bg-gray-50 transition-colors">Cancel</a>
                <button type="submit" name="apply_loan" class="px-6 py-2 bg-secondary text-white rounded-lg hover:bg-secondary/90 transition-colors">
                    Submit Application
                </button>
            </div>
        </form>
    </div>

    <!-- Loan Application Tips -->
    <div class="mt-6 grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl p-4 shadow-sm">
            <div class="flex items-center gap-3 mb-2">
                <span class="material-symbols-outlined text-green-600">check_circle</span>
                <h3 class="font-semibold">Tips for Approval</h3>
            </div>
            <ul class="text-sm text-gray-600 space-y-1 list-disc list-inside">
                <li>Maintain regular savings deposits</li>
                <li>Pay existing loans on time</li>
                <li>Provide clear loan purpose</li>
                <li>Choose reliable guarantors</li>
            </ul>
        </div>
        <div class="bg-white rounded-xl p-4 shadow-sm">
            <div class="flex items-center gap-3 mb-2">
                <span class="material-symbols-outlined text-blue-600">schedule</span>
                <h3 class="font-semibold">Processing Time</h3>
            </div>
            <p class="text-sm text-gray-600">Loan applications are typically processed within 3-5 business days after submission and guarantor verification.</p>
        </div>
        <div class="bg-white rounded-xl p-4 shadow-sm">
            <div class="flex items-center gap-3 mb-2">
                <span class="material-symbols-outlined text-orange-600">attach_money</span>
                <h3 class="font-semibold">Need Help?</h3>
            </div>
            <p class="text-sm text-gray-600">Contact our loan officers at <strong><?php echo $settings['org_phone'] ?? '+255XXXXXXXXX'; ?></strong> or visit any branch for assistance.</p>
        </div>
    </div>
</main>

<script>
// Store loan types data for JavaScript
const loanTypes = <?php echo json_encode($loan_types); ?>;

// Max eligible amount
const maxEligible = <?php echo $max_eligible; ?>;

// DOM Elements
const loanTypeSelect = document.getElementById('loan_type_id');
const requestedAmount = document.getElementById('requested_amount');
const repaymentPeriod = document.getElementById('repayment_period');
const repaymentPeriodRange = document.getElementById('repayment_period_range');
const monthlyInstallmentSpan = document.getElementById('monthly_installment');
const totalInterestSpan = document.getElementById('total_interest');
const totalPayableSpan = document.getElementById('total_payable');
const amountHint = document.getElementById('amount_hint');
const periodHint = document.getElementById('period_hint');
const loanTypeDetails = document.getElementById('loanTypeDetails');
const guarantorCheckboxes = document.querySelectorAll('.guarantor-checkbox');
const guarantorCountHint = document.getElementById('guarantor_count_hint');

// Current selected loan type data
let currentLoanType = null;

// Update loan type details when selection changes
function updateLoanTypeDetails() {
    const selectedId = parseInt(loanTypeSelect.value);
    if (selectedId && loanTypes.length > 0) {
        currentLoanType = loanTypes.find(lt => lt.id === selectedId);
        if (currentLoanType) {
            // Show details card
            loanTypeDetails.classList.remove('hidden');
            document.getElementById('detail_min').innerText = 'TZS ' + formatNumber(currentLoanType.min_amount);
            document.getElementById('detail_max').innerText = 'TZS ' + formatNumber(currentLoanType.max_amount);
            document.getElementById('detail_interest').innerText = currentLoanType.interest_rate + '%';
            document.getElementById('detail_period').innerText = currentLoanType.min_period + ' - ' + currentLoanType.max_period + ' months';
            document.getElementById('detail_description').innerHTML = currentLoanType.description || 'No description available.';
            
            // Update amount min/max attributes
            requestedAmount.min = currentLoanType.min_amount;
            requestedAmount.max = Math.min(currentLoanType.max_amount, maxEligible);
            
            // Update period range
            repaymentPeriod.min = currentLoanType.min_period;
            repaymentPeriod.max = currentLoanType.max_period;
            repaymentPeriodRange.min = currentLoanType.min_period;
            repaymentPeriodRange.max = currentLoanType.max_period;
            
            // Update hints
            amountHint.innerHTML = `Range: TZS ${formatNumber(currentLoanType.min_amount)} - TZS ${formatNumber(Math.min(currentLoanType.max_amount, maxEligible))}`;
            periodHint.innerHTML = `Range: ${currentLoanType.min_period} - ${currentLoanType.max_period} months`;
            
            // Validate current values
            validateAmount();
            validatePeriod();
            
            // Recalculate loan
            calculateLoan();
        }
    } else {
        loanTypeDetails.classList.add('hidden');
    }
}

// Validate amount against loan type limits
function validateAmount() {
    const amount = parseFloat(requestedAmount.value);
    if (currentLoanType) {
        if (amount < currentLoanType.min_amount) {
            requestedAmount.setCustomValidity(`Minimum amount is TZS ${formatNumber(currentLoanType.min_amount)}`);
        } else if (amount > Math.min(currentLoanType.max_amount, maxEligible)) {
            requestedAmount.setCustomValidity(`Maximum amount is TZS ${formatNumber(Math.min(currentLoanType.max_amount, maxEligible))}`);
        } else {
            requestedAmount.setCustomValidity('');
        }
    }
    requestedAmount.reportValidity();
}

// Validate period against loan type limits
function validatePeriod() {
    const period = parseInt(repaymentPeriod.value);
    if (currentLoanType) {
        if (period < currentLoanType.min_period) {
            repaymentPeriod.setCustomValidity(`Minimum period is ${currentLoanType.min_period} months`);
            repaymentPeriodRange.setCustomValidity(`Minimum period is ${currentLoanType.min_period} months`);
        } else if (period > currentLoanType.max_period) {
            repaymentPeriod.setCustomValidity(`Maximum period is ${currentLoanType.max_period} months`);
            repaymentPeriodRange.setCustomValidity(`Maximum period is ${currentLoanType.max_period} months`);
        } else {
            repaymentPeriod.setCustomValidity('');
            repaymentPeriodRange.setCustomValidity('');
        }
    }
}

// Update period range value
function updatePeriodValue(value) {
    repaymentPeriod.value = value;
    repaymentPeriodRange.value = value;
    validatePeriod();
    calculateLoan();
}

// Update period input value
function updatePeriodRange(value) {
    let intValue = parseInt(value);
    if (currentLoanType) {
        intValue = Math.max(currentLoanType.min_period, Math.min(currentLoanType.max_period, intValue));
    }
    repaymentPeriod.value = intValue;
    repaymentPeriodRange.value = intValue;
    validatePeriod();
    calculateLoan();
}

// Calculate loan installment
function calculateLoan() {
    const amount = parseFloat(requestedAmount.value);
    const period = parseInt(repaymentPeriod.value);
    let interestRate = currentLoanType ? currentLoanType.interest_rate : <?php echo $default_interest_rate; ?>;
    
    if (isNaN(amount) || isNaN(period) || amount <= 0 || period <= 0 || !currentLoanType) {
        monthlyInstallmentSpan.innerText = 'TZS 0';
        totalInterestSpan.innerText = 'TZS 0';
        totalPayableSpan.innerText = 'TZS 0';
        return;
    }
    
    // Monthly interest rate
    const monthlyRate = (interestRate / 100) / 12;
    let monthlyInstallment, totalPayable, totalInterest;
    
    if (monthlyRate > 0) {
        monthlyInstallment = amount * monthlyRate * Math.pow(1 + monthlyRate, period) / (Math.pow(1 + monthlyRate, period) - 1);
        totalPayable = monthlyInstallment * period;
    } else {
        monthlyInstallment = amount / period;
        totalPayable = amount;
    }
    totalInterest = totalPayable - amount;
    
    monthlyInstallmentSpan.innerText = 'TZS ' + formatNumber(Math.round(monthlyInstallment));
    totalInterestSpan.innerText = 'TZS ' + formatNumber(Math.round(totalInterest));
    totalPayableSpan.innerText = 'TZS ' + formatNumber(Math.round(totalPayable));
}

// Update guarantor count hint
function updateGuarantorCount() {
    const checkedCount = document.querySelectorAll('.guarantor-checkbox:checked').length;
    if (guarantorCountHint) {
        if (checkedCount < 1) {
            guarantorCountHint.innerHTML = '<span class="text-red-500">⚠ Please select at least 1 guarantor</span>';
        } else if (checkedCount > 3) {
            guarantorCountHint.innerHTML = '<span class="text-red-500">⚠ Maximum 3 guarantors allowed</span>';
        } else {
            guarantorCountHint.innerHTML = '<span class="text-green-600">✓ ' + checkedCount + ' guarantor(s) selected</span>';
        }
    }
    
    // Limit checkbox selection to max 3
    if (checkedCount > 3) {
        document.querySelectorAll('.guarantor-checkbox:checked').forEach((cb, index) => {
            if (index >= 3) cb.checked = false;
        });
        updateGuarantorCount();
    }
}

// Format number with commas
function formatNumber(num) {
    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

// Event listeners
loanTypeSelect.addEventListener('change', updateLoanTypeDetails);
requestedAmount.addEventListener('input', () => {
    validateAmount();
    calculateLoan();
});
repaymentPeriod.addEventListener('input', () => {
    updatePeriodRange(repaymentPeriod.value);
});
guarantorCheckboxes.forEach(cb => {
    cb.addEventListener('change', updateGuarantorCount);
});

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    updateLoanTypeDetails();
    calculateLoan();
    updateGuarantorCount();
    
    // If there's a selected loan type from POST, trigger calculation
    <?php if (isset($_POST['loan_type_id']) && $_POST['loan_type_id']): ?>
    // Already handled
    <?php endif; ?>
});

// Form validation before submit
document.getElementById('loanApplicationForm').addEventListener('submit', function(e) {
    const checkedCount = document.querySelectorAll('.guarantor-checkbox:checked').length;
    if (checkedCount < 1) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Guarantors Required',
            text: 'Please select at least one guarantor for your loan application.'
        });
        return false;
    }
    if (checkedCount > 3) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Too Many Guarantors',
            text: 'Maximum of 3 guarantors allowed.'
        });
        return false;
    }
    return true;
});
</script>

<style>
/* Custom range input styling */
input[type="range"] {
    -webkit-appearance: none;
    height: 6px;
    background: #e5e7eb;
    border-radius: 5px;
    outline: none;
}

input[type="range"]::-webkit-slider-thumb {
    -webkit-appearance: none;
    width: 18px;
    height: 18px;
    background: #2c694e;
    border-radius: 50%;
    cursor: pointer;
    border: none;
}

input[type="range"]::-webkit-slider-thumb:hover {
    background: #1e4d38;
}

/* Number input spinner removal */
input[type="number"]::-webkit-inner-spin-button,
input[type="number"]::-webkit-outer-spin-button {
    opacity: 0.5;
}
</style>

<?php include 'includes/footer.php'; ?>