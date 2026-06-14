<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has loan_officer role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'loan_officer') {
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

// Get user info
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user_data = $stmt->fetch();
$user_fullname = $user_data['full_name'] ?? 'Loan Officer';
$user_role_display = 'Loan Officer';

// Get loan types for dropdown
$loan_types_stmt = $conn->query("SELECT * FROM loan_types WHERE is_active = 1 ORDER BY name");
$loan_types = $loan_types_stmt->fetchAll();

// Get members for dropdown
$members_stmt = $conn->query("SELECT id, member_number, first_name, last_name, phone, email FROM members WHERE status = 'active' ORDER BY first_name ASC");
$members = $members_stmt->fetchAll();

// Handle form submission
$error = '';
$success = '';
$selected_member_id = isset($_GET['member']) ? (int)$_GET['member'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $member_id = $_POST['member_id'] ?? 0;
    $loan_type_id = $_POST['loan_type_id'] ?? 0;
    $requested_amount = floatval($_POST['requested_amount'] ?? 0);
    $repayment_period = intval($_POST['repayment_period'] ?? 0);
    $loan_purpose = $_POST['loan_purpose'] ?? '';
    $loan_officer_notes = $_POST['loan_officer_notes'] ?? '';
    $application_date = $_POST['application_date'] ?? date('Y-m-d');
    
    // Get loan type details
    $loan_type_stmt = $conn->prepare("SELECT * FROM loan_types WHERE id = ?");
    $loan_type_stmt->execute([$loan_type_id]);
    $loan_type = $loan_type_stmt->fetch();
    
    $errors = [];
    
    if (!$member_id) $errors[] = 'Please select a member';
    if (!$loan_type_id) $errors[] = 'Please select a loan type';
    if ($requested_amount <= 0) $errors[] = 'Please enter a valid loan amount';
    if ($repayment_period <= 0) $errors[] = 'Please enter repayment period';
    
    if ($loan_type) {
        if ($requested_amount < $loan_type['min_amount']) {
            $errors[] = "Minimum loan amount for {$loan_type['name']} is TZS " . number_format($loan_type['min_amount'], 0);
        }
        if ($requested_amount > $loan_type['max_amount']) {
            $errors[] = "Maximum loan amount for {$loan_type['name']} is TZS " . number_format($loan_type['max_amount'], 0);
        }
        if ($repayment_period < $loan_type['min_period']) {
            $errors[] = "Minimum repayment period is {$loan_type['min_period']} months";
        }
        if ($repayment_period > $loan_type['max_period']) {
            $errors[] = "Maximum repayment period is {$loan_type['max_period']} months";
        }
    }
    
    if (empty($errors)) {
        // Generate unique loan number
        $loan_number = 'LN' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // Calculate monthly installment
        $interest_rate_monthly = ($loan_type['interest_rate'] / 100) / 12;
        if ($interest_rate_monthly > 0) {
            $monthly_installment = $requested_amount * $interest_rate_monthly * pow(1 + $interest_rate_monthly, $repayment_period) / (pow(1 + $interest_rate_monthly, $repayment_period) - 1);
        } else {
            $monthly_installment = $requested_amount / $repayment_period;
        }
        $total_payable = $monthly_installment * $repayment_period;
        
        // Insert loan application
        $insert_stmt = $conn->prepare("INSERT INTO loans (loan_number, member_id, loan_type_id, requested_amount, interest_rate, 
                                        repayment_period, monthly_installment, total_payable, application_date, status, 
                                        loan_purpose, loan_officer_notes, created_by) 
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)");
        
        $insert_stmt->execute([
            $loan_number, $member_id, $loan_type_id, $requested_amount, $loan_type['interest_rate'],
            $repayment_period, $monthly_installment, $total_payable, $application_date,
            $loan_purpose, $loan_officer_notes, $_SESSION['user_id']
        ]);
        
        $_SESSION['swal_success'] = "Loan application #$loan_number has been submitted successfully!";
        header("Location: applications.php");
        exit();
    } else {
        $error = implode('<br>', $errors);
    }
}

// Now include header after all redirects
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$page_title = 'New Loan Application | SACCOS MS';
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
<h1 class="text-xl font-bold">New Loan Application</h1>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-3 pl-4 border-l">
<div class="hidden sm:block text-right">
<p class="font-medium"><?php echo htmlspecialchars($user_fullname); ?></p>
<p class="text-sm text-gray-500"><?php echo $user_role_display; ?></p>
</div>
<img alt="Profile" class="w-10 h-10 rounded-full border-2" src="https://ui-avatars.com/api/?name=<?php echo urlencode($user_fullname); ?>&background=2c694e&color=fff"/>
</div>
</div>
</header>

<div class="lg:mt-16 p-6">
<div class="max-w-3xl mx-auto">
<!-- Form Card -->
<div class="bg-white rounded-xl shadow-sm overflow-hidden">
<div class="p-6 border-b bg-gray-50">
<h2 class="text-xl font-bold text-gray-800">Create New Loan Application</h2>
<p class="text-sm text-gray-500 mt-1">Fill in the details below to submit a new loan application</p>
</div>

<?php if ($error): ?>
<div class="m-6 p-3 bg-red-50 border border-red-200 text-red-600 rounded-lg text-sm">
<?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" action="" class="p-6 space-y-6" id="loanForm">
<!-- Member Selection -->
<div>
<h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
<span class="material-symbols-outlined text-green-600">person</span>
Member Information
</h3>
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Select Member *</label>
<select name="member_id" id="member_id" required class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
<option value="">-- Select Member --</option>
<?php foreach ($members as $member): ?>
<option value="<?php echo $member['id']; ?>" <?php echo $selected_member_id == $member['id'] ? 'selected' : ''; ?> 
        data-phone="<?php echo htmlspecialchars($member['phone']); ?>" 
        data-email="<?php echo htmlspecialchars($member['email']); ?>"
        data-name="<?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>"
        data-number="<?php echo htmlspecialchars($member['member_number']); ?>">
    <?php echo htmlspecialchars($member['member_number'] . ' - ' . $member['first_name'] . ' ' . $member['last_name']); ?>
</option>
<?php endforeach; ?>
</select>
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Member Phone</label>
<input type="text" id="member_phone" readonly class="w-full px-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-gray-600">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Member Email</label>
<input type="text" id="member_email" readonly class="w-full px-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-gray-600">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Member Number</label>
<input type="text" id="member_number" readonly class="w-full px-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-gray-600">
</div>
</div>
</div>

<!-- Loan Details -->
<div class="border-t pt-6">
<h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
<span class="material-symbols-outlined text-blue-600">credit_card</span>
Loan Details
</h3>
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Loan Type *</label>
<select name="loan_type_id" id="loan_type_id" required class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500" onchange="updateLoanTypeInfo()">
<option value="">-- Select Loan Type --</option>
<?php foreach ($loan_types as $type): ?>
<option value="<?php echo $type['id']; ?>" 
        data-min="<?php echo $type['min_amount']; ?>"
        data-max="<?php echo $type['max_amount']; ?>"
        data-rate="<?php echo $type['interest_rate']; ?>"
        data-min-period="<?php echo $type['min_period']; ?>"
        data-max-period="<?php echo $type['max_period']; ?>"
        data-desc="<?php echo htmlspecialchars($type['description'] ?? ''); ?>"
        data-name-sw="<?php echo htmlspecialchars($type['name_sw'] ?? ''); ?>">
    <?php echo htmlspecialchars($type['name']); ?> (<?php echo $type['interest_rate']; ?>% interest)
</option>
<?php endforeach; ?>
</select>
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Application Date</label>
<input type="date" name="application_date" value="<?php echo date('Y-m-d'); ?>" class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Requested Amount (TZS) *</label>
<input type="number" name="requested_amount" id="requested_amount" required 
       class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500"
       onkeyup="calculateInstallment()" onchange="calculateInstallment()" step="1000">
<p class="text-xs text-gray-500 mt-1" id="amount_range"></p>
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Repayment Period (Months) *</label>
<input type="number" name="repayment_period" id="repayment_period" required 
       class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500"
       onkeyup="calculateInstallment()" onchange="calculateInstallment()">
<p class="text-xs text-gray-500 mt-1" id="period_range"></p>
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Interest Rate (%)</label>
<input type="text" id="interest_rate" readonly class="w-full px-3 py-2 rounded-lg border border-gray-300 bg-gray-50">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Monthly Installment (TZS)</label>
<input type="text" id="monthly_installment_display" readonly class="w-full px-3 py-2 rounded-lg border border-gray-300 bg-gray-50 font-bold text-green-600">
<input type="hidden" name="monthly_installment" id="monthly_installment">
</div>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Total Payable (TZS)</label>
<input type="text" id="total_payable" readonly class="w-full px-3 py-2 rounded-lg border border-gray-300 bg-gray-50">
</div>
</div>
</div>

<!-- Loan Type Info Card -->
<div id="loanTypeInfo" class="hidden bg-blue-50 rounded-lg p-4 border border-blue-200">
<div class="flex items-start gap-2">
<span class="material-symbols-outlined text-blue-600">info</span>
<div>
<p class="font-medium text-blue-800" id="loanTypeName"></p>
<p class="text-sm text-blue-600" id="loanTypeDesc"></p>
<p class="text-sm text-blue-600 mt-1" id="loanTypeNameSw"></p>
</div>
</div>
</div>

<!-- Additional Information -->
<div class="border-t pt-6">
<h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
<span class="material-symbols-outlined text-purple-600">description</span>
Additional Information
</h3>
<div>
<label class="block text-sm font-medium text-gray-700 mb-1">Loan Purpose</label>
<textarea name="loan_purpose" rows="3" class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Describe the purpose of this loan..."></textarea>
</div>
<div class="mt-4">
<label class="block text-sm font-medium text-gray-700 mb-1">Officer Notes (Internal)</label>
<textarea name="loan_officer_notes" rows="2" class="w-full px-3 py-2 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Any internal notes for management..."></textarea>
</div>
</div>

<!-- Info Box -->
<div class="bg-amber-50 rounded-lg p-4 border border-amber-200">
<div class="flex items-start gap-3">
<span class="material-symbols-outlined text-amber-600">info</span>
<div>
<p class="font-medium text-amber-800">Important Notes:</p>
<ul class="text-sm text-amber-700 mt-1 space-y-1">
<li>• All loan applications will be reviewed by management before approval</li>
<li>• Ensure member has sufficient savings for loan guarantee (3x savings requirement)</li>
<li>• Interest rates are calculated on a reducing balance method</li>
<li>• Late payments will incur penalty charges as per policy</li>
</ul>
</div>
</div>
</div>

<!-- Form Actions -->
<div class="border-t pt-6 flex gap-3 justify-end">
<a href="applications.php" class="px-6 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">Cancel</a>
<button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors flex items-center gap-2">
<span class="material-symbols-outlined">send</span>
Submit Application
</button>
</div>
</form>
</div>
</div>
</div>
</main>

<script>
// Member selection - update contact info
document.getElementById('member_id')?.addEventListener('change', function() {
    const selected = this.options[this.selectedIndex];
    const phone = selected.getAttribute('data-phone') || '';
    const email = selected.getAttribute('data-email') || '';
    const memberNumber = selected.getAttribute('data-number') || '';
    document.getElementById('member_phone').value = phone;
    document.getElementById('member_email').value = email;
    document.getElementById('member_number').value = memberNumber;
});

// Loan type information
function updateLoanTypeInfo() {
    const select = document.getElementById('loan_type_id');
    const selected = select.options[select.selectedIndex];
    
    if (select.value) {
        const minAmount = parseFloat(selected.getAttribute('data-min')) || 0;
        const maxAmount = parseFloat(selected.getAttribute('data-max')) || 0;
        const rate = parseFloat(selected.getAttribute('data-rate')) || 0;
        const minPeriod = parseInt(selected.getAttribute('data-min-period')) || 1;
        const maxPeriod = parseInt(selected.getAttribute('data-max-period')) || 12;
        const desc = selected.getAttribute('data-desc') || '';
        const nameSw = selected.getAttribute('data-name-sw') || '';
        
        document.getElementById('amount_range').innerHTML = `Range: TZS ${formatNumber(minAmount)} - ${formatNumber(maxAmount)}`;
        document.getElementById('period_range').innerHTML = `Range: ${minPeriod} - ${maxPeriod} months`;
        document.getElementById('interest_rate').value = rate + '%';
        
        // Set input limits
        document.getElementById('requested_amount').min = minAmount;
        document.getElementById('requested_amount').max = maxAmount;
        document.getElementById('repayment_period').min = minPeriod;
        document.getElementById('repayment_period').max = maxPeriod;
        
        // Show info card
        document.getElementById('loanTypeName').innerHTML = selected.text.split('(')[0].trim();
        if (desc) {
            document.getElementById('loanTypeDesc').innerHTML = desc;
        }
        if (nameSw) {
            document.getElementById('loanTypeNameSw').innerHTML = nameSw;
        }
        document.getElementById('loanTypeInfo').classList.remove('hidden');
        
        calculateInstallment();
    } else {
        document.getElementById('amount_range').innerHTML = '';
        document.getElementById('period_range').innerHTML = '';
        document.getElementById('interest_rate').value = '';
        document.getElementById('loanTypeInfo').classList.add('hidden');
    }
}

// Calculate monthly installment
function calculateInstallment() {
    const amount = parseFloat(document.getElementById('requested_amount')?.value) || 0;
    const period = parseInt(document.getElementById('repayment_period')?.value) || 0;
    const select = document.getElementById('loan_type_id');
    const selected = select?.options[select.selectedIndex];
    const rate = parseFloat(selected?.getAttribute('data-rate')) || 0;
    
    if (amount > 0 && period > 0 && rate > 0) {
        const monthlyRate = rate / 100 / 12;
        let monthlyPayment = 0;
        
        if (monthlyRate > 0) {
            monthlyPayment = amount * monthlyRate * Math.pow(1 + monthlyRate, period) / (Math.pow(1 + monthlyRate, period) - 1);
        } else {
            monthlyPayment = amount / period;
        }
        
        const totalPayable = monthlyPayment * period;
        
        document.getElementById('monthly_installment_display').value = 'TZS ' + formatNumber(Math.round(monthlyPayment));
        document.getElementById('monthly_installment').value = monthlyPayment.toFixed(2);
        document.getElementById('total_payable').value = 'TZS ' + formatNumber(Math.round(totalPayable));
    } else {
        document.getElementById('monthly_installment_display').value = '';
        document.getElementById('monthly_installment').value = '';
        document.getElementById('total_payable').value = '';
    }
}

// Format number with commas
function formatNumber(num) {
    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

// Form validation before submit
document.getElementById('loanForm')?.addEventListener('submit', function(e) {
    const amount = parseFloat(document.getElementById('requested_amount')?.value);
    const period = parseInt(document.getElementById('repayment_period')?.value);
    const minAmount = parseFloat(document.getElementById('requested_amount')?.min);
    const maxAmount = parseFloat(document.getElementById('requested_amount')?.max);
    const minPeriod = parseInt(document.getElementById('repayment_period')?.min);
    const maxPeriod = parseInt(document.getElementById('repayment_period')?.max);
    
    if (amount < minAmount) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Invalid Amount', text: `Minimum loan amount is TZS ${formatNumber(minAmount)}` });
        return false;
    }
    
    if (amount > maxAmount) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Invalid Amount', text: `Maximum loan amount is TZS ${formatNumber(maxAmount)}` });
        return false;
    }
    
    if (period < minPeriod || period > maxPeriod) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Invalid Period', text: `Repayment period must be between ${minPeriod} and ${maxPeriod} months` });
        return false;
    }
    
    const memberId = document.getElementById('member_id')?.value;
    if (!memberId) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Missing Information', text: 'Please select a member' });
        return false;
    }
    
    const loanTypeId = document.getElementById('loan_type_id')?.value;
    if (!loanTypeId) {
        e.preventDefault();
        Swal.fire({ icon: 'error', title: 'Missing Information', text: 'Please select a loan type' });
        return false;
    }
    
    Swal.fire({
        title: 'Confirm Submission',
        text: 'Are you sure you want to submit this loan application?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#3085d6',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Yes, Submit',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (!result.isConfirmed) {
            e.preventDefault();
        }
    });
});

// Auto calculate on page load if member is preselected
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('member_id')?.value) {
        const event = new Event('change');
        document.getElementById('member_id').dispatchEvent(event);
    }
    if (document.getElementById('loan_type_id')?.value) {
        updateLoanTypeInfo();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>