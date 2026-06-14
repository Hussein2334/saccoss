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
    
    // Check if form was submitted
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header("Location: my_savings.php");
        exit();
    }
    
    $action = $_POST['action'] ?? '';
    $member_id = $_POST['member_id'] ?? 0;
    $amount = floatval($_POST['amount'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $transaction_reference = $_POST['transaction_reference'] ?? '';
    $notes = $_POST['notes'] ?? '';
    
    // Verify member belongs to the logged in user
    $verify_stmt = $conn->prepare("
        SELECT m.id, m.member_number 
        FROM members m 
        JOIN users u ON u.member_id = m.id 
        WHERE u.id = ? AND m.id = ?
    ");
    $verify_stmt->execute([$_SESSION['user_id'], $member_id]);
    $member = $verify_stmt->fetch();
    
    if (!$member) {
        $_SESSION['swal_error'] = 'Invalid member account.';
        header("Location: my_savings.php");
        exit();
    }
    
    // Validate amount
    if ($amount <= 0) {
        $_SESSION['swal_error'] = 'Please enter a valid amount.';
        header("Location: my_savings.php");
        exit();
    }
    
    if ($action === 'deposit') {
        // Check minimum deposit
        if ($amount < 1000) {
            $_SESSION['swal_error'] = 'Minimum deposit amount is TZS 1,000.';
            header("Location: my_savings.php");
            exit();
        }
        
        // Generate receipt number
        $receipt_number = 'RCP' . date('YmdHis') . rand(100, 999);
        
        // Insert deposit
        $insert_stmt = $conn->prepare("
            INSERT INTO savings (receipt_number, member_id, amount, deposit_date, deposit_type, payment_method, transaction_reference, notes, recorded_by)
            VALUES (?, ?, ?, CURDATE(), 'deposit', ?, ?, ?, ?)
        ");
        $insert_stmt->execute([$receipt_number, $member_id, $amount, $payment_method, $transaction_reference, $notes, $_SESSION['user_id']]);
        
        // Log activity
        $log_stmt = $conn->prepare("
            INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent)
            VALUES (?, 'savings_deposit', ?, ?, ?)
        ");
        $log_stmt->execute([$_SESSION['user_id'], "Member deposited TZS " . number_format($amount, 0) . " via " . $payment_method, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT'] ?? '']);
        
        $_SESSION['swal_success'] = 'Deposit of TZS ' . number_format($amount, 0) . ' was successful. Receipt: ' . $receipt_number;
        
    } elseif ($action === 'withdrawal') {
        // Check if member has sufficient balance
        $balance_stmt = $conn->prepare("
            SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as balance
            FROM savings 
            WHERE member_id = ?
        ");
        $balance_stmt->execute([$member_id]);
        $balance = $balance_stmt->fetch()['balance'] ?? 0;
        
        if ($amount > $balance) {
            $_SESSION['swal_error'] = 'Insufficient balance. Available balance: TZS ' . number_format($balance, 0);
            header("Location: my_savings.php");
            exit();
        }
        
        if ($amount < 1000) {
            $_SESSION['swal_error'] = 'Minimum withdrawal amount is TZS 1,000.';
            header("Location: my_savings.php");
            exit();
        }
        
        // Generate receipt number
        $receipt_number = 'WDR' . date('YmdHis') . rand(100, 999);
        
        // Insert withdrawal
        $insert_stmt = $conn->prepare("
            INSERT INTO savings (receipt_number, member_id, amount, deposit_date, deposit_type, payment_method, transaction_reference, notes, recorded_by)
            VALUES (?, ?, ?, CURDATE(), 'withdrawal', ?, ?, ?, ?)
        ");
        $insert_stmt->execute([$receipt_number, $member_id, $amount, $payment_method, $transaction_reference, $notes, $_SESSION['user_id']]);
        
        // Log activity
        $log_stmt = $conn->prepare("
            INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent)
            VALUES (?, 'savings_withdrawal', ?, ?, ?)
        ");
        $log_stmt->execute([$_SESSION['user_id'], "Member requested withdrawal of TZS " . number_format($amount, 0) . " via " . $payment_method, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT'] ?? '']);
        
        $_SESSION['swal_success'] = 'Withdrawal request of TZS ' . number_format($amount, 0) . ' has been submitted for processing.';
        
    } else {
        $_SESSION['swal_error'] = 'Invalid action.';
    }
    
} catch (PDOException $e) {
    $_SESSION['swal_error'] = 'Database error: ' . $e->getMessage();
}

header("Location: my_savings.php");
exit();
?>