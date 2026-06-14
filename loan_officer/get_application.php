<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'loan_officer') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$id = $_GET['id'] ?? 0;

if (!$id) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Invalid ID']);
    exit();
}

$host = 'localhost';
$dbname = 'saccos_db';
$user = 'root';
$pass = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $stmt = $conn->prepare("SELECT l.*, 
                            m.member_number, m.first_name, m.last_name, m.phone, m.email, m.national_id, m.occupation, m.gender, m.date_of_birth,
                            lt.name as loan_type_name, lt.description as loan_type_description, lt.interest_rate as base_rate,
                            lt.min_period, lt.max_period, lt.min_amount, lt.max_amount,
                            CONCAT(u.full_name) as created_by_name
                            FROM loans l
                            JOIN members m ON l.member_id = m.id
                            JOIN loan_types lt ON l.loan_type_id = lt.id
                            LEFT JOIN users u ON l.created_by = u.id
                            WHERE l.id = ?");
    $stmt->execute([$id]);
    $app = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$app) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Application not found']);
        exit();
    }
    
    ob_start();
    ?>
    <div class="space-y-6">
        <!-- Two Column Layout -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Loan Information -->
            <div class="bg-gray-50 rounded-lg p-4">
                <h3 class="font-bold text-gray-800 mb-3 flex items-center gap-2">
                    <span class="material-symbols-outlined text-green-600">credit_card</span>
                    Loan Information
                </h3>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between"><span class="text-gray-500">Loan Number:</span><span class="font-medium font-mono"><?php echo htmlspecialchars($app['loan_number']); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Loan Type:</span><span class="font-medium"><?php echo htmlspecialchars($app['loan_type_name']); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Requested Amount:</span><span class="font-medium">TZS <?php echo number_format($app['requested_amount'], 0); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Approved Amount:</span><span class="font-medium"><?php echo $app['approved_amount'] ? 'TZS ' . number_format($app['approved_amount'], 0) : 'Pending'; ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Interest Rate:</span><span class="font-medium"><?php echo $app['interest_rate']; ?>%</span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Repayment Period:</span><span class="font-medium"><?php echo $app['repayment_period']; ?> months</span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Monthly Installment:</span><span class="font-medium">TZS <?php echo number_format($app['monthly_installment'] ?? 0, 0); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Application Date:</span><span class="font-medium"><?php echo date('d M Y', strtotime($app['application_date'])); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Status:</span>
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium 
                            <?php echo $app['status'] == 'pending' ? 'bg-amber-100 text-amber-700' : 
                                    ($app['status'] == 'approved' ? 'bg-green-100 text-green-700' : 
                                    ($app['status'] == 'rejected' ? 'bg-red-100 text-red-700' : 'bg-blue-100 text-blue-700')); ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $app['status'])); ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <!-- Member Information -->
            <div class="bg-gray-50 rounded-lg p-4">
                <h3 class="font-bold text-gray-800 mb-3 flex items-center gap-2">
                    <span class="material-symbols-outlined text-green-600">person</span>
                    Member Information
                </h3>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between"><span class="text-gray-500">Member Number:</span><span class="font-medium"><?php echo htmlspecialchars($app['member_number']); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Full Name:</span><span class="font-medium"><?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Gender:</span><span class="font-medium"><?php echo ucfirst($app['gender'] ?? 'N/A'); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Phone:</span><span class="font-medium"><?php echo htmlspecialchars($app['phone']); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Email:</span><span class="font-medium"><?php echo htmlspecialchars($app['email'] ?? 'N/A'); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">National ID:</span><span class="font-medium"><?php echo htmlspecialchars($app['national_id'] ?? 'N/A'); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Occupation:</span><span class="font-medium"><?php echo htmlspecialchars($app['occupation'] ?? 'N/A'); ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Date of Birth:</span><span class="font-medium"><?php echo $app['date_of_birth'] ? date('d M Y', strtotime($app['date_of_birth'])) : 'N/A'; ?></span></div>
                </div>
            </div>
        </div>
        
        <!-- Loan Purpose -->
        <?php if ($app['loan_purpose']): ?>
        <div class="bg-gray-50 rounded-lg p-4">
            <h3 class="font-bold text-gray-800 mb-2 flex items-center gap-2">
                <span class="material-symbols-outlined text-green-600">description</span>
                Loan Purpose
            </h3>
            <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($app['loan_purpose'])); ?></p>
        </div>
        <?php endif; ?>
        
        <!-- Officer Notes -->
        <?php if ($app['loan_officer_notes']): ?>
        <div class="bg-gray-50 rounded-lg p-4">
            <h3 class="font-bold text-gray-800 mb-2 flex items-center gap-2">
                <span class="material-symbols-outlined text-green-600">note</span>
                Officer Notes
            </h3>
            <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($app['loan_officer_notes'])); ?></p>
        </div>
        <?php endif; ?>
        
        <!-- Rejection Reason -->
        <?php if ($app['rejection_reason']): ?>
        <div class="bg-red-50 rounded-lg p-4 border border-red-200">
            <h3 class="font-bold text-red-700 mb-2 flex items-center gap-2">
                <span class="material-symbols-outlined text-red-600">cancel</span>
                Rejection Reason
            </h3>
            <p class="text-red-600"><?php echo nl2br(htmlspecialchars($app['rejection_reason'])); ?></p>
        </div>
        <?php endif; ?>
        
        <!-- Action Buttons -->
        <div class="flex justify-end gap-3 pt-4 border-t">
            <?php if ($app['status'] == 'pending'): ?>
            <button onclick="closeViewModal(); openReviewModal(<?php echo $app['id']; ?>, '<?php echo htmlspecialchars($app['loan_number']); ?>', <?php echo $app['requested_amount']; ?>)" 
                    class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors flex items-center gap-2">
                <span class="material-symbols-outlined text-sm">rate_review</span>
                Review Application
            </button>
            <?php endif; ?>
            <button onclick="closeViewModal()" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">Close</button>
        </div>
    </div>
    <?php
    $html = ob_get_clean();
    
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'html' => $html]);
    
} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>