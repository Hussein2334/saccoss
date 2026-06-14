<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Error Reporting - Display errors for development
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Create logs directory if it doesn't exist
$logDir = dirname(__DIR__) . '/logs';
if (!file_exists($logDir)) {
    mkdir($logDir, 0777, true);
}

ini_set('error_log', $logDir . '/error.log');

// Timezone
date_default_timezone_set('Africa/Dar_es_Salaam');

// Define base paths
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL', 'http://localhost/saccoss/');
define('SITE_NAME', 'Tanzania SACCOS Management System');
define('SITE_NAME_SHORT', 'SACCOS MS');

// Upload paths
define('UPLOAD_PATH', BASE_PATH . '/assets/uploads/');
define('MAX_FILE_SIZE', 5242880); // 5MB

// Create upload directory if it doesn't exist
if (!file_exists(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0777, true);
}

// CSRF Protection
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Language Support
$languages = [
    'en' => 'English',
    'sw' => 'Kiswahili'
];

$default_lang = 'en';
$current_lang = $_SESSION['lang'] ?? $_COOKIE['lang'] ?? $default_lang;

// Set language from URL parameter
if (isset($_GET['lang']) && array_key_exists($_GET['lang'], $languages)) {
    $current_lang = $_GET['lang'];
    $_SESSION['lang'] = $current_lang;
    setcookie('lang', $current_lang, time() + (86400 * 30), '/');
}

// Translation function
function __($text, $lang = null) {
    global $current_lang;
    $lang = $lang ?? $current_lang;
    
    $translations = [
        'en' => [
            'Home' => 'Home',
            'About' => 'About',
            'Services' => 'Services',
            'Contact' => 'Contact',
            'Welcome' => 'Welcome',
            'Login' => 'Login',
            'Register' => 'Register',
            'Dashboard' => 'Dashboard',
            'Total Members' => 'Total Members',
            'Total Savings' => 'Total Savings',
            'Total Shares' => 'Total Shares',
            'Total Assets' => 'Total Assets',
        ],
        'sw' => [
            'Home' => 'Nyumbani',
            'About' => 'Kuhusu',
            'Services' => 'Huduma',
            'Contact' => 'Wasiliana',
            'Welcome' => 'Karibu',
            'Login' => 'Ingia',
            'Register' => 'Jisajili',
            'Dashboard' => 'Dashibodi',
            'Total Members' => 'Jumla ya Wanachama',
            'Total Savings' => 'Jumla ya Akiba',
            'Total Shares' => 'Jumla ya Hisa',
            'Total Assets' => 'Jumla ya Mali',
        ]
    ];
    
    return $translations[$lang][$text] ?? $text;
}

// Helper Functions
function redirect($url) {
    header("Location: " . $url);
    exit();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function hasRole($role) {
    return isset($_SESSION['user_role']) && ($_SESSION['user_role'] === $role || $_SESSION['user_role'] === 'admin');
}

function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

function formatMoney($amount) {
    return number_format($amount, 2, '.', ',');
}

function logActivity($userId, $action, $details) {
    try {
        $logFile = dirname(__DIR__) . '/logs/activity.log';
        $logEntry = date('Y-m-d H:i:s') . " | User: $userId | Action: $action | Details: $details | IP: " . ($_SERVER['REMOTE_ADDR'] ?? '') . PHP_EOL;
        file_put_contents($logFile, $logEntry, FILE_APPEND);
    } catch (Exception $e) {
        // Silent fail for logging
    }
}

// Database connection function
function getDbConnection() {
    try {
        $host = 'localhost';
        $dbname = 'saccos_db';
        $username = 'root';
        $password = '';
        
        $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        return $pdo;
    } catch (PDOException $e) {
        // Return null if database doesn't exist yet
        return null;
    }
}

// Function to get setting from database
function getSetting($key, $default = null) {
    $db = getDbConnection();
    if (!$db) return $default;
    
    try {
        $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch();
        return $result['setting_value'] ?? $default;
    } catch (Exception $e) {
        return $default;
    }
}

// Function to get member balance
function getMemberBalance($member_id) {
    $db = getDbConnection();
    if (!$db) return 0;
    
    try {
        $stmt = $db->prepare("SELECT COALESCE(SUM(CASE WHEN deposit_type = 'deposit' THEN amount ELSE -amount END), 0) as balance FROM savings WHERE member_id = ?");
        $stmt->execute([$member_id]);
        $result = $stmt->fetch();
        return $result['balance'] ?? 0;
    } catch (Exception $e) {
        return 0;
    }
}

// Function to get member shares
function getMemberShares($member_id) {
    $db = getDbConnection();
    if (!$db) return 0;
    
    try {
        $stmt = $db->prepare("SELECT COALESCE(SUM(total_amount), 0) as total_shares FROM shares WHERE member_id = ?");
        $stmt->execute([$member_id]);
        $result = $stmt->fetch();
        return $result['total_shares'] ?? 0;
    } catch (Exception $e) {
        return 0;
    }
}

// Function to generate unique numbers
function generateNumber($prefix, $table, $column) {
    $db = getDbConnection();
    if (!$db) return $prefix . date('Ymd') . rand(1000, 9999);
    
    try {
        $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING($column, LENGTH(?) + 1) AS UNSIGNED)) as max_num FROM $table WHERE $column LIKE ?");
        $stmt->execute([$prefix, $prefix . '%']);
        $result = $stmt->fetch();
        $nextNum = ($result['max_num'] ?? 0) + 1;
        return $prefix . str_pad($nextNum, 6, '0', STR_PAD_LEFT);
    } catch (Exception $e) {
        return $prefix . date('YmdHis') . rand(10, 99);
    }
}

// Function to send email
function sendEmail($to, $subject, $message) {
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: " . getSetting('org_email', 'noreply@saccosms.co.tz') . "\r\n";
    
    return mail($to, $subject, $message, $headers);
}

// Function to send SMS (placeholder - implement with actual SMS gateway)
function sendSMS($phone, $message) {
    // Log SMS for now
    $logFile = dirname(__DIR__) . '/logs/sms.log';
    $logEntry = date('Y-m-d H:i:s') . " | To: $phone | Message: $message" . PHP_EOL;
    file_put_contents($logFile, $logEntry, FILE_APPEND);
    return true;
}

// Check if database exists and create tables if not
function initializeDatabase() {
    $db = getDbConnection();
    if (!$db) {
        // Try to create database
        try {
            $pdo = new PDO("mysql:host=localhost;charset=utf8mb4", 'root', '');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS saccos_db");
            $pdo->exec("USE saccos_db");
            
            // Create tables
            $sql = "
            CREATE TABLE IF NOT EXISTS users (
                id INT PRIMARY KEY AUTO_INCREMENT,
                username VARCHAR(50) UNIQUE NOT NULL,
                email VARCHAR(100) UNIQUE NOT NULL,
                password VARCHAR(255) NOT NULL,
                full_name VARCHAR(100) NOT NULL,
                role ENUM('admin','manager','accountant','loan_officer','auditor','member') DEFAULT 'member',
                member_id INT NULL,
                is_active BOOLEAN DEFAULT TRUE,
                remember_token VARCHAR(255),
                last_login DATETIME,
                last_ip VARCHAR(45),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
            
            CREATE TABLE IF NOT EXISTS members (
                id INT PRIMARY KEY AUTO_INCREMENT,
                member_number VARCHAR(20) UNIQUE NOT NULL,
                first_name VARCHAR(50) NOT NULL,
                last_name VARCHAR(50) NOT NULL,
                gender ENUM('male','female','other') NOT NULL,
                date_of_birth DATE,
                national_id VARCHAR(20),
                phone VARCHAR(15) NOT NULL,
                email VARCHAR(100),
                region VARCHAR(50),
                district VARCHAR(50),
                ward VARCHAR(50),
                village VARCHAR(100),
                occupation VARCHAR(100),
                membership_date DATE NOT NULL,
                status ENUM('active','suspended','inactive') DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
            
            CREATE TABLE IF NOT EXISTS savings (
                id INT PRIMARY KEY AUTO_INCREMENT,
                receipt_number VARCHAR(50) UNIQUE NOT NULL,
                member_id INT NOT NULL,
                amount DECIMAL(15,2) NOT NULL,
                deposit_date DATE NOT NULL,
                deposit_type ENUM('deposit','withdrawal') DEFAULT 'deposit',
                payment_method ENUM('cash','bank_transfer','mobile_money','cheque') DEFAULT 'cash',
                transaction_reference VARCHAR(100),
                notes TEXT,
                recorded_by INT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
            );
            
            CREATE TABLE IF NOT EXISTS shares (
                id INT PRIMARY KEY AUTO_INCREMENT,
                share_number VARCHAR(50) UNIQUE NOT NULL,
                member_id INT NOT NULL,
                share_value DECIMAL(15,2) NOT NULL,
                number_of_shares INT NOT NULL,
                total_amount DECIMAL(15,2) NOT NULL,
                purchase_date DATE NOT NULL,
                payment_status ENUM('paid','pending','partial') DEFAULT 'paid',
                transaction_reference VARCHAR(100),
                recorded_by INT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
            );
            
            CREATE TABLE IF NOT EXISTS loans (
                id INT PRIMARY KEY AUTO_INCREMENT,
                loan_number VARCHAR(50) UNIQUE NOT NULL,
                member_id INT NOT NULL,
                loan_type VARCHAR(50),
                requested_amount DECIMAL(15,2) NOT NULL,
                approved_amount DECIMAL(15,2),
                interest_rate DECIMAL(5,2) NOT NULL,
                repayment_period INT NOT NULL,
                monthly_installment DECIMAL(15,2),
                application_date DATE NOT NULL,
                approval_date DATE,
                status ENUM('pending','under_review','approved','rejected','active','completed') DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
            );
            
            CREATE TABLE IF NOT EXISTS settings (
                id INT PRIMARY KEY AUTO_INCREMENT,
                setting_key VARCHAR(100) UNIQUE NOT NULL,
                setting_value TEXT,
                setting_type ENUM('text','number','boolean') DEFAULT 'text',
                description TEXT,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            );
            
            CREATE TABLE IF NOT EXISTS password_resets (
                id INT PRIMARY KEY AUTO_INCREMENT,
                email VARCHAR(100) NOT NULL,
                token VARCHAR(255) NOT NULL,
                expires_at DATETIME NOT NULL,
                used BOOLEAN DEFAULT FALSE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
            ";
            
            $pdo->exec($sql);
            
            // Insert default admin if not exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = 'admin'");
            $stmt->execute();
            if (!$stmt->fetch()) {
                $hashedPassword = password_hash('Admin@123', PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, email, password, full_name, role) VALUES ('admin', 'admin@saccos.co.tz', ?, 'System Administrator', 'admin')");
                $stmt->execute([$hashedPassword]);
            }
            
            // Insert default settings
            $settings = [
                ['org_name', 'Tanzania SACCOS', 'text', 'Organization Name'],
                ['org_email', 'info@saccos.co.tz', 'text', 'Organization Email'],
                ['org_phone', '+255XXXXXXXXX', 'text', 'Organization Phone'],
                ['currency', 'TZS', 'text', 'Currency'],
                ['share_price', '1000', 'number', 'Share Price per Unit']
            ];
            
            foreach ($settings as $setting) {
                $stmt = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value, setting_type, description) VALUES (?, ?, ?, ?)");
                $stmt->execute($setting);
            }
            
            return true;
        } catch (PDOException $e) {
            error_log("Database initialization error: " . $e->getMessage());
            return false;
        }
    }
    return true;
}

// Initialize database on first run
initializeDatabase();
?>