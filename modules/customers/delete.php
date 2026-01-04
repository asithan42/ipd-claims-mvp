<?php
// modules/customers/delete.php - Delete Customer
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

// Check if customer has associated claims
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM claims WHERE customer_id = ? AND deleted_at IS NULL");
$stmt->execute([$id]);
$claimCount = $stmt->fetch()['count'];

if ($claimCount > 0) {
    $_SESSION['error'] = 'Cannot delete customer. Customer has associated claims.';
    header('Location: index.php');
    exit();
}

// Soft delete
$stmt = $conn->prepare("UPDATE customers SET deleted_at = NOW() WHERE id = ?");
if ($stmt->execute([$id])) {
    $_SESSION['success'] = 'Customer deleted successfully';
} else {
    $_SESSION['error'] = 'Failed to delete customer';
}

header('Location: index.php');
exit();
?>