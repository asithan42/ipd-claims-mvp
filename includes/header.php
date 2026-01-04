<?php
// includes/header.php - Common header template

// Include configuration (which starts session)
require_once __DIR__ . '/../config.php';

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);

// Get current user if logged in
if ($isLoggedIn) {
    require_once __DIR__ . '/../includes/db.php';
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT u.*, h.name as hospital_name 
        FROM users u 
        LEFT JOIN hospitals h ON u.hospital_id = h.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    
    // Define roles array for display
    $roles = [
        'admin' => 'System Administrator',
        'data_admin' => 'Data Administrator',
        'claims_manager' => 'Claims Manager',
        'medical_officer' => 'Medical Officer',
        'claim_officer' => 'Claim Officer',
        'underwriter' => 'Underwriter',
        'hospital_rep' => 'Hospital Representative'
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo defined('APP_NAME') ? APP_NAME : 'TPA Claims System'; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <link href="<?php echo BASE_URL; ?>assets/css/style.css" rel="stylesheet">
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?php echo BASE_URL; ?>assets/images/favicon.ico">
    
    <style>
        /* Inline styles for critical elements */
        .navbar-brand { font-weight: 600; letter-spacing: 0.02em; }
        .table th { font-weight: 600; }
        .badge { font-weight: 500; }
        body { background-color: #f3f4f6; min-height: 100vh; }
        .main-content { min-height: 70vh; padding-top: 1rem; padding-bottom: 2rem; }
    </style>
</head>
<body>
    <!-- Navigation -->
    <?php if ($isLoggedIn): ?>
    <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom shadow-sm">
        <div class="container-fluid">
            <a class="navbar-brand" href="<?php echo BASE_URL; ?>dashboard.php">
                <img src="<?php echo BASE_URL; ?>assets/system_img/bima-logo.png" alt="BIMA Logo" style="height: 30px; margin-right: 10px;">
                <?php echo defined('APP_NAME') ? APP_NAME : 'TPA Claims System'; ?>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo BASE_URL; ?>dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                    </li>
                    
                    <?php 
                    // Check permissions for Master Data
                    $hasMasterAccess = false;
                    if (isset($user['role']) && in_array($user['role'], ['admin', 'data_admin'])) {
                        $hasMasterAccess = true;
                    }
                    ?>
                    
                    <?php if ($hasMasterAccess): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="masterDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-database"></i> Master Data
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>modules/insurance-companies/index.php">Insurance Companies</a></li>
                            <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>modules/hospitals/index.php">Hospitals</a></li>
                            <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>modules/customers/index.php">Customers</a></li>
                            <?php if (isset($user['role']) && in_array($user['role'], ['admin', 'data_admin'])): ?>
                            <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>modules/claim_statuses/manage.php">Claim Statuses</a></li>
                            <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>modules/claim_statuses/workflow_config.php">Workflow Configuration</a></li>
                            <?php endif; ?>
                            <?php if (isset($user['role']) && $user['role'] === 'admin'): ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>modules/users/index.php">Users</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php endif; ?>
                    
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo BASE_URL; ?>modules/claims/index.php"><i class="fas fa-file-medical"></i> Claims</a>
                    </li>
                    
                    <?php if (isset($user['role']) && $user['role'] === 'hospital_rep'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo BASE_URL; ?>modules/documents/upload.php"><i class="fas fa-upload"></i> Upload Documents</a>
                    </li>
                    <?php endif; ?>
                    
                    <?php 
                    // Check permissions for Reports
                    $hasReportAccess = false;
                    if (isset($user['role']) && in_array($user['role'], ['admin', 'claims_manager'])) {
                        $hasReportAccess = true;
                    }
                    ?>
                    
                    <?php if ($hasReportAccess): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo BASE_URL; ?>modules/reports/index.php"><i class="fas fa-chart-bar"></i> Reports</a>
                    </li>
                    <?php endif; ?>
                    
                </ul>
                
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user me-1"></i><?php echo isset($user['full_name']) ? htmlspecialchars($user['full_name']) : 'User'; ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>profile.php"><i class="fas fa-user-circle me-2"></i>Profile</a></li>
                            <?php if (isset($user['hospital_name'])): ?>
                            <li><a class="dropdown-item" href="<?php echo BASE_URL; ?>modules/hospitals/index.php"><i class="fas fa-hospital me-2"></i><?php echo htmlspecialchars($user['hospital_name']); ?></a></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="<?php echo BASE_URL; ?>logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <?php endif; ?>
    
    <div class="container-fluid mt-3">
        <!-- Breadcrumb -->
        <?php if ($isLoggedIn): ?>
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
                <?php
                $currentPage = basename($_SERVER['PHP_SELF']);
                if ($currentPage !== 'dashboard.php') {
                    $pageName = str_replace(['.php', '_', '-'], ['', ' ', ' '], $currentPage);
                    echo '<li class="breadcrumb-item active">' . ucwords($pageName) . '</li>';
                }
                ?>
            </ol>
        </nav>
        <?php endif; ?>
        
        <!-- Alerts -->
        <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo $_SESSION['error']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['error']); endif; ?>
        
        <?php if (isset($_SESSION['warning'])): ?>
        <div class="alert alert-warning alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-2"></i><?php echo $_SESSION['warning']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['warning']); endif; ?>
        
        <?php if (isset($_SESSION['info'])): ?>
        <div class="alert alert-info alert-dismissible fade show">
            <i class="fas fa-info-circle me-2"></i><?php echo $_SESSION['info']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['info']); endif; ?>
        
        <!-- Main Content -->
        <main class="main-content">