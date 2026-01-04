<?php
// includes/auth.php - Authentication functions

// IMPORTANT: Session is already started in config.php
// DO NOT call session_start() here

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Get current user
function getCurrentUser() {
    if (!isLoggedIn()) return null;
    
    global $conn;
    $stmt = $conn->prepare("
        SELECT u.*, h.name as hospital_name 
        FROM users u 
        LEFT JOIN hospitals h ON u.hospital_id = h.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}

// Check user role
function hasRole($role) {
    $user = getCurrentUser();
    return $user && $user['role'] === $role;
}

// Check if user has any of the given roles
function hasAnyRole($roles) {
    $user = getCurrentUser();
    return $user && in_array($user['role'], $roles);
}

// Login function
function login($username, $password) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password'])) {
        // Update last login
        $updateStmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $updateStmt->execute([$user['id']]);
        
        // Set session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['hospital_id'] = $user['hospital_id'];
        
        // Log login activity
        logActivity($user['id'], 'LOGIN', 'users', $user['id'], null, json_encode(['ip' => $_SERVER['REMOTE_ADDR']]));
        
        return true;
    }
    
    return false;
}

// Logout function
function logout() {
    if (isLoggedIn()) {
        logActivity($_SESSION['user_id'], 'LOGOUT', 'users', $_SESSION['user_id']);
    }
    
    session_unset();
    session_destroy();
    
    // Clear session cookie
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/');
    }
}

// Activity logging
function logActivity($userId, $action, $table = null, $recordId = null, $oldValue = null, $newValue = null) {
    global $conn;
    
    $stmt = $conn->prepare("
        INSERT INTO audit_logs (user_id, action, table_name, record_id, old_value, new_value, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $stmt->execute([
        $userId,
        $action,
        $table,
        $recordId,
        $oldValue,
        $newValue,
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);
}

// Redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
        header('Location: ' . BASE_URL . 'login.php');
        exit();
    }
}

// Redirect based on role
function redirectByRole() {
    if (!isLoggedIn()) return;
    
    $user = getCurrentUser();
    $dashboard = getDashboardByRole($user['role']);
    
    header('Location: ' . BASE_URL . $dashboard);
    exit();
}

// Get dashboard page by role
function getDashboardByRole($role) {
    switch ($role) {
        case 'hospital_rep':
            return 'modules/claims/index.php?hospital=1';
        case 'admin':
            return 'dashboard.php';
        case 'data_admin':
            return 'modules/customers/index.php';
        case 'claims_manager':
            return 'modules/claims/index.php';
        case 'medical_officer':
            return 'modules/claims/index.php?status=MEDICAL_REVIEW';
        case 'claim_officer':
            return 'modules/claims/index.php?status=CLAIMS_OFFICER_REVIEW';
        case 'underwriter':
            return 'modules/claims/index.php?status=AWAITING_HOSPITAL_DOCUMENTS';
        default:
            return 'dashboard.php';
    }
}



// Check hospital access
function checkHospitalAccess($hospitalId) {
    $user = getCurrentUser();
    
    if ($user['role'] === 'hospital_rep' && $user['hospital_id'] != $hospitalId) {
        return false;
    }
    
    return true;
}

// Get user's hospital ID
function getUserHospitalId() {
    $user = getCurrentUser();
    return $user ? $user['hospital_id'] : null;
}
?>