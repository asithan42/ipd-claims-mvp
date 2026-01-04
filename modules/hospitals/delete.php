<?php
// modules/hospitals/delete.php - Delete Hospital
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

// Check if hospital has associated records
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM claims WHERE hospital_id = ? AND deleted_at IS NULL");
$stmt->execute([$id]);
$claimCount = $stmt->fetch()['count'];

$stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE hospital_id = ?");
$stmt->execute([$id]);
$userCount = $stmt->fetch()['count'];

if ($claimCount > 0 || $userCount > 0) {
    $_SESSION['error'] = 'Cannot delete hospital. It has associated claims or users.';
    header('Location: index.php');
    exit();
}

// Soft delete
$stmt = $conn->prepare("UPDATE hospitals SET deleted_at = NOW() WHERE id = ?");
if ($stmt->execute([$id])) {
    $_SESSION['success'] = 'Hospital deleted successfully';
} else {
    $_SESSION['error'] = 'Failed to delete hospital';
}

header('Location: index.php');
exit();
?>