<?php
// modules/insurance-companies/delete.php - Delete Insurance Company
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'data_admin'])) {
    $_SESSION['error'] = 'You do not have permission to access this page';
    header('Location: ../../dashboard.php');
    exit();
}

$id = $_GET['id'] ?? 0;
if (!$id) {
    header('Location: index.php');
    exit();
}

// Check if insurance company has associated records
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM customers WHERE insurance_company_id = ? AND deleted_at IS NULL");
$stmt->execute([$id]);
$customerCount = $stmt->fetch()['count'];

$stmt = $conn->prepare("SELECT COUNT(*) as count FROM claims WHERE insurance_company_id = ? AND deleted_at IS NULL");
$stmt->execute([$id]);
$claimCount = $stmt->fetch()['count'];

if ($customerCount > 0 || $claimCount > 0) {
    $_SESSION['error'] = 'Cannot delete insurance company. It has associated customers or claims.';
    header('Location: index.php');
    exit();
}

// Soft delete
$stmt = $conn->prepare("UPDATE insurance_companies SET deleted_at = NOW() WHERE id = ?");
if ($stmt->execute([$id])) {
    $_SESSION['success'] = 'Insurance company deleted successfully';
} else {
    $_SESSION['error'] = 'Failed to delete insurance company';
}

header('Location: index.php');
exit();
?>