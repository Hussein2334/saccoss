<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has auditor role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'auditor') {
    header("Location: login.php");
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
    
    // Get filter parameters
    $start_date = isset($_GET['start_date']) && $_GET['start_date'] ? $_GET['start_date'] : null;
    $end_date = isset($_GET['end_date']) && $_GET['end_date'] ? $_GET['end_date'] : null;
    $status = isset($_GET['status']) && $_GET['status'] !== 'all' ? $_GET['status'] : null;
    $format = isset($_GET['format']) ? $_GET['format'] : 'csv';
    
    // Build query
    $query = "SELECT 
                l.loan_number,
                l.requested_amount,
                l.approved_amount,
                l.interest_rate,
                l.repayment_period,
                l.monthly_installment,
                l.total_payable,
                l.application_date,
                l.approval_date,
                l.disbursement_date,
                l.due_date,
                l.status,
                l.rejection_reason,
                l.loan_officer_notes,
                l.manager_notes,
                l.created_at,
                m.member_number,
                m.first_name,
                m.last_name,
                m.gender,
                m.date_of_birth,
                m.national_id,
                m.phone,
                m.email,
                m.region,
                m.district,
                m.ward,
                m.village,
                m.occupation,
                m.membership_date,
                lt.name as loan_type_name,
                lt.description as loan_type_description,
                lt.min_amount as loan_type_min,
                lt.max_amount as loan_type_max,
                lt.interest_rate as loan_type_interest_rate,
                (SELECT COALESCE(SUM(amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_paid,
                (SELECT COUNT(*) FROM loan_payments WHERE loan_id = l.id) as payment_count,
                (SELECT COALESCE(SUM(penalty_amount), 0) FROM loan_payments WHERE loan_id = l.id) as total_penalties,
                (SELECT MAX(payment_date) FROM loan_payments WHERE loan_id = l.id) as last_payment_date,
                CONCAT(u1.full_name) as approved_by_name,
                CONCAT(u2.full_name) as created_by_name
                FROM loans l
                JOIN members m ON l.member_id = m.id
                JOIN loan_types lt ON l.loan_type_id = lt.id
                LEFT JOIN users u1 ON l.approved_by = u1.id
                LEFT JOIN users u2 ON l.created_by = u2.id
                WHERE 1=1";
    
    $params = [];
    
    if ($start_date) {
        $query .= " AND l.application_date >= :start_date";
        $params[':start_date'] = $start_date;
    }
    
    if ($end_date) {
        $query .= " AND l.application_date <= :end_date";
        $params[':end_date'] = $end_date;
    }
    
    if ($status) {
        $query .= " AND l.status = :status";
        $params[':status'] = $status;
    }
    
    $query .= " ORDER BY l.application_date DESC";
    
    $stmt = $conn->prepare($query);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $loans = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Prepare data for export
    $export_data = [];
    foreach ($loans as $loan) {
        // Calculate outstanding balance
        $total_paid = floatval($loan['total_paid'] ?? 0);
        $approved_amount = floatval($loan['approved_amount'] ?? $loan['requested_amount'] ?? 0);
        $outstanding = $approved_amount - $total_paid;
        
        // Calculate repayment progress percentage
        $progress_percent = $approved_amount > 0 ? ($total_paid / $approved_amount) * 100 : 0;
        
        $export_data[] = [
            'Loan Number' => $loan['loan_number'],
            'Member Number' => $loan['member_number'],
            'Member Name' => $loan['first_name'] . ' ' . $loan['last_name'],
            'Gender' => ucfirst($loan['gender'] ?? ''),
            'Phone' => $loan['phone'],
            'Email' => $loan['email'],
            'National ID' => $loan['national_id'],
            'Region' => $loan['region'],
            'District' => $loan['district'],
            'Occupation' => $loan['occupation'],
            'Loan Type' => $loan['loan_type_name'],
            'Requested Amount' => number_format($loan['requested_amount'], 2),
            'Approved Amount' => number_format($loan['approved_amount'] ?? $loan['requested_amount'], 2),
            'Interest Rate (%)' => $loan['interest_rate'],
            'Repayment Period (Months)' => $loan['repayment_period'],
            'Monthly Installment' => number_format($loan['monthly_installment'] ?? 0, 2),
            'Total Payable' => number_format($loan['total_payable'] ?? 0, 2),
            'Total Paid' => number_format($total_paid, 2),
            'Outstanding Balance' => number_format($outstanding, 2),
            'Repayment Progress (%)' => number_format($progress_percent, 2),
            'Number of Payments' => $loan['payment_count'] ?? 0,
            'Total Penalties' => number_format($loan['total_penalties'] ?? 0, 2),
            'Last Payment Date' => $loan['last_payment_date'] ? date('Y-m-d', strtotime($loan['last_payment_date'])) : 'N/A',
            'Status' => ucfirst(str_replace('_', ' ', $loan['status'])),
            'Application Date' => date('Y-m-d', strtotime($loan['application_date'])),
            'Approval Date' => $loan['approval_date'] ? date('Y-m-d', strtotime($loan['approval_date'])) : 'N/A',
            'Disbursement Date' => $loan['disbursement_date'] ? date('Y-m-d', strtotime($loan['disbursement_date'])) : 'N/A',
            'Due Date' => $loan['due_date'] ? date('Y-m-d', strtotime($loan['due_date'])) : 'N/A',
            'Membership Date' => date('Y-m-d', strtotime($loan['membership_date'])),
            'Approved By' => $loan['approved_by_name'] ?? 'N/A',
            'Created By' => $loan['created_by_name'] ?? 'N/A',
            'Rejection Reason' => $loan['rejection_reason'] ?? 'N/A',
            'Loan Officer Notes' => $loan['loan_officer_notes'] ?? 'N/A',
            'Manager Notes' => $loan['manager_notes'] ?? 'N/A',
            'Created At' => date('Y-m-d H:i:s', strtotime($loan['created_at']))
        ];
    }
    
    // Export based on format
    if ($format === 'csv') {
        // Set headers for CSV download
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="loans_export_' . date('Y-m-d_H-i-s') . '.csv"');
        
        // Create output stream
        $output = fopen('php://output', 'w');
        
        // Add UTF-8 BOM for Excel compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Add headers
        if (!empty($export_data)) {
            fputcsv($output, array_keys($export_data[0]));
            
            // Add data rows
            foreach ($export_data as $row) {
                fputcsv($output, $row);
            }
        } else {
            fputcsv($output, ['No data found for the selected filters']);
        }
        
        // Add summary row
        fputcsv($output, []);
        fputcsv($output, ['Export Summary']);
        fputcsv($output, ['Export Date', date('Y-m-d H:i:s')]);
        fputcsv($output, ['Total Records', count($export_data)]);
        if ($start_date) fputcsv($output, ['Start Date', $start_date]);
        if ($end_date) fputcsv($output, ['End Date', $end_date]);
        if ($status) fputcsv($output, ['Status Filter', ucfirst(str_replace('_', ' ', $status))]);
        
        fclose($output);
        exit();
        
    } elseif ($format === 'json') {
        // Set headers for JSON download
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="loans_export_' . date('Y-m-d_H-i-s') . '.json"');
        
        $output = [
            'export_date' => date('Y-m-d H:i:s'),
            'filters' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
                'status' => $status
            ],
            'total_records' => count($export_data),
            'data' => $export_data
        ];
        
        echo json_encode($output, JSON_PRETTY_PRINT);
        exit();
    }
    
} catch (PDOException $e) {
    // Log error and show user-friendly message
    error_log("Export error: " . $e->getMessage());
    
    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="error_export.csv"');
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Error', 'Failed to export data: ' . $e->getMessage()]);
        fclose($output);
    } else {
        echo json_encode(['error' => 'Failed to export data: ' . $e->getMessage()]);
    }
    exit();
}
?>