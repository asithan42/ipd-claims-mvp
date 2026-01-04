<?php
// modules/claim_statuses/index.php - Redirect to manage page
require_once '../../includes/auth.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'data_admin'])) {
    $_SESSION['error'] = 'You do not have permission to manage claim statuses';
    header('Location: ../../dashboard.php');
    exit();
}

// Redirect to the management page
header('Location: manage.php');
exit();
?>