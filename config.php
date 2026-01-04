<?php
// config.php - Configuration file for TPA Claims System

// ============================================
// SESSION CONFIGURATION - MUST BE FIRST
// ============================================

// Only set session config if session hasn't been started
if (session_status() === PHP_SESSION_NONE) {
    // Session security settings
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
    ini_set('session.cookie_samesite', 'Strict');
    
    // Start session
    session_start();
}

// ============================================
// ERROR REPORTING
// ============================================
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ============================================
// APPLICATION SETTINGS
// ============================================
define('APP_NAME', 'TPA Claims Management System');
define('APP_VERSION', '1.0.0');

// Calculate BASE_URL dynamically - always points to application root
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];

// Get the document root and current directory
$documentRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']);
$currentDir = str_replace('\\', '/', __DIR__);

// Calculate the base path from document root
$basePath = str_replace($documentRoot, '', $currentDir);

// Ensure proper formatting
$basePath = '/' . trim($basePath, '/');

// Remove trailing slash if it's the root
if ($basePath === '/') {
    $basePath = '';
}

define('BASE_URL', "{$protocol}://{$host}{$basePath}/");

// ============================================
// FILE UPLOAD SETTINGS
// ============================================
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_FILE_TYPES', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx']);
define('UPLOAD_PATH', __DIR__ . '/assets/uploads/');

// ============================================
// CLAIM WORKFLOW SETTINGS
// ============================================
// Function to get claim statuses from database
define('CLAIM_STATUSES_DB', true);

function getClaimStatuses() {
    global $conn;
    
    // If database connection is not available, return default values
    if (!$conn) {
        return [
            'NEW' => 'New Claim',
            'CLAIMS_OFFICER_REVIEW' => 'Claims Officer Review',
            'AWAITING_HOSPITAL_DOCUMENTS' => 'Awaiting Hospital Documents',
            'MEDICAL_REVIEW' => 'Medical Officer Review',
            'CLAIM_APPROVED' => 'Claim Approved',
            'PARTIALLY_APPROVED' => 'Partially Approved',
            'REJECTED' => 'Rejected',
            'SETTLED' => 'Settled',
            'CLOSED' => 'Closed'
        ];
    }
    
    try {
        $stmt = $conn->query("SELECT code, name FROM claim_statuses WHERE is_active = 1 ORDER BY name");
        $statuses = [];
        while ($row = $stmt->fetch()) {
            $statuses[$row['code']] = $row['name'];
        }
        return $statuses;
    } catch (Exception $e) {
        // If database query fails, return default values
        return [
            'NEW' => 'New Claim',
            'CLAIMS_OFFICER_REVIEW' => 'Claims Officer Review',
            'AWAITING_HOSPITAL_DOCUMENTS' => 'Awaiting Hospital Documents',
            'MEDICAL_REVIEW' => 'Medical Officer Review',
            'CLAIM_APPROVED' => 'Claim Approved',
            'PARTIALLY_APPROVED' => 'Partially Approved',
            'REJECTED' => 'Rejected',
            'SETTLED' => 'Settled',
            'CLOSED' => 'Closed'
        ];
    }
}

define('WORKFLOW_STAGES', [
    '1. Patient Registration at Hospital',
    '2. Talk to agent 1343 (Raise IPD Claim Request)',
    '3. Eligibility Check',
    '4. Create Claim Request',
    '5. Hospital Upload Bills, DC, Lab Reports & Support Document',
    '6. Notify CO for review',
    '7. Treatment & Cost Accumulation',
    '8. Revision/Enhancement Request',
    '9. Medical Officer Review',
    '10. Patient Discharge & Final Bill',
    '11. Final Claim Preparation',
    '12. Claim Manager Approval',
    '13. Shortfall/Query Management',
    '14. Collect Shortfall from Patient',
    '15. Finalization & Closure'
]);

// ============================================
// USER ROLES
// ============================================
define('ROLES', [
    'admin' => 'System Administrator',
    'data_admin' => 'Data Administrator',
    'claims_manager' => 'Claims Manager',
    'medical_officer' => 'Medical Officer',
    'claim_officer' => 'Claim Officer',
    'underwriter' => 'Underwriter',
    'hospital_rep' => 'Hospital Representative'
]);

// ============================================
// IPD COVERAGE DEFAULTS
// ============================================
define('DEFAULT_IPD_COVERAGE', 500000.00);
define('DEFAULT_SUM_INSURED', 500000.00);
define('MINIMUM_COVERAGE', 100000.00);

// ============================================
// SLA SETTINGS (in hours)
// ============================================
define('SLA_NEW_TO_REVIEW', 24);       // 24 hours for initial review
define('SLA_REVIEW_TO_CONFIRMATION', 48); // 48 hours for confirmation
define('SLA_MEDICAL_REVIEW', 72);      // 72 hours for medical review
define('SLA_FINAL_APPROVAL', 24);      // 24 hours for final approval

// ============================================
// SECURITY SETTINGS
// ============================================
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 minutes in seconds
define('SESSION_TIMEOUT', 1800);   // 30 minutes in seconds

// ============================================
// EMAIL SETTINGS (if needed)
// ============================================
define('SMTP_HOST', 'localhost');
define('SMTP_PORT', 25);
define('SMTP_USERNAME', '');
define('SMTP_PASSWORD', '');
define('FROM_EMAIL', 'noreply@tpa-claims.com');
define('FROM_NAME', 'TPA Claims System');

// ============================================
// DATABASE CONFIGURATION
// ============================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'tpa_claims');
define('DB_CHARSET', 'utf8mb4');

// ============================================
// DEBUG MODE
// ============================================
define('DEBUG_MODE', true);

// ============================================
// HELPER FUNCTIONS
// ============================================

/**
 * Check if the application is running in development mode
 */
function isDevMode() {
    return DEBUG_MODE;
}

/**
 * Get the current year for copyright
 */
function getCurrentYear() {
    return date('Y');
}

/**
 * Generate a CSRF token
 */
function generateCsrfToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function verifyCsrfToken($token) {
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        return false;
    }
    return true;
}

/**
 * Redirect with message
 */
function redirect($url, $type = 'success', $message = '') {
    if ($message) {
        $_SESSION[$type] = $message;
    }
    header("Location: " . $url);
    exit();
}

/**
 * Sanitize input
 */
function sanitizeInput($data) {
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $data[$key] = sanitizeInput($value);
        }
        return $data;
    }
    
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Validate email
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Validate phone number (Indian format)
 */
function isValidPhone($phone) {
    return preg_match('/^[6-9]\d{9}$/', $phone);
}

/**
 * Get client IP address
 */
function getClientIP() {
    $ip = '';
    
    if (isset($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
    } elseif (isset($_SERVER['HTTP_X_FORWARDED'])) {
        $ip = $_SERVER['HTTP_X_FORWARDED'];
    } elseif (isset($_SERVER['HTTP_FORWARDED_FOR'])) {
        $ip = $_SERVER['HTTP_FORWARDED_FOR'];
    } elseif (isset($_SERVER['HTTP_FORWARDED'])) {
        $ip = $_SERVER['HTTP_FORWARDED'];
    } elseif (isset($_SERVER['REMOTE_ADDR'])) {
        $ip = $_SERVER['REMOTE_ADDR'];
    }
    
    return $ip;
}

/**
 * Log activity (if audit logging is enabled)
 */
function logSystemActivity($userId, $action, $details = '') {
    if (!isDevMode()) {
        return; // Only log in dev mode
    }
    
    $logFile = __DIR__ . '/logs/system.log';
    $timestamp = date('Y-m-d H:i:s');
    $ip = getClientIP();
    
    $logMessage = "[{$timestamp}] [IP: {$ip}] [User: {$userId}] [Action: {$action}] [Details: {$details}]\n";
    
    // Create logs directory if it doesn't exist
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
}

// ============================================
// CHECK FOR REQUIRED EXTENSIONS
// ============================================
$requiredExtensions = ['pdo_mysql', 'mbstring', 'gd', 'fileinfo'];
$missingExtensions = [];

foreach ($requiredExtensions as $extension) {
    if (!extension_loaded($extension)) {
        $missingExtensions[] = $extension;
    }
}

if (!empty($missingExtensions)) {
    die("The following PHP extensions are required but not loaded: " . 
        implode(', ', $missingExtensions) . 
        ". Please enable them in your php.ini file.");
}

// ============================================
// CREATE UPLOAD DIRECTORY IF NOT EXISTS
// ============================================
if (!is_dir(UPLOAD_PATH)) {
    if (!mkdir(UPLOAD_PATH, 0755, true)) {
        die("Failed to create upload directory: " . UPLOAD_PATH);
    }
    
    // Create .htaccess for upload directory
    $htaccessContent = <<<HTACCESS
# Deny access to all files in this directory
Order Deny,Allow
Deny from all

# Allow only specific file types
<FilesMatch "\.(pdf|jpg|jpeg|png|doc|docx)$">
    Order Allow,Deny
    Allow from all
</FilesMatch>

<FilesMatch "\.(php|php5|php7|phtml|html|htm)$">
    Order Deny,Allow
    Deny from all
</FilesMatch>

# Prevent directory listing
Options -Indexes
HTACCESS;
    
    file_put_contents(UPLOAD_PATH . '.htaccess', $htaccessContent);
}

// ============================================
// SET TIMEZONE
// ============================================
date_default_timezone_set('Asia/Kolkata');

// ============================================
// SET CONTENT TYPE AND CHARSET
// ============================================
header('Content-Type: text/html; charset=utf-8');

// ============================================
// SECURITY HEADERS
// ============================================
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// ============================================
// REGISTER SHUTDOWN FUNCTION FOR ERRORS
// ============================================
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (isDevMode()) {
            echo "<h1>Fatal Error</h1>";
            echo "<pre>" . print_r($error, true) . "</pre>";
        } else {
            error_log("Fatal Error: " . print_r($error, true));
            echo "<h1>Something went wrong. Please try again later.</h1>";
        }
    }
});
?>