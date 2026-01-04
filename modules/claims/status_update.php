<?php
// modules/claims/status_update.php - Update claim status
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

$claimId = $_GET['id'] ?? 0;
$newStatus = $_GET['status'] ?? '';

if (!$claimId || !$newStatus) {
    $_SESSION['error'] = 'Invalid request';
    header('Location: index.php');
    exit();
}

// Get claim details
$stmt = $conn->prepare("SELECT * FROM claims WHERE id = ? AND deleted_at IS NULL");
$stmt->execute([$claimId]);
$claim = $stmt->fetch();

if (!$claim) {
    $_SESSION['error'] = 'Claim not found';
    header('Location: index.php');
    exit();
}

// Check permissions based on status and role
$user = getCurrentUser();
$allowed = false;
$stage = 'Status Updated';

switch ($newStatus) {
    case 'CLAIMS_OFFICER_REVIEW':
        $allowed = hasAnyRole(['admin', 'claim_officer']) && $claim['status'] === 'NEW';
        $stage = '3. Eligibility Check - Passed';
        break;
    case 'AWAITING_HOSPITAL_DOCUMENTS':
        $allowed = hasAnyRole(['admin', 'claim_officer']) && $claim['status'] === 'CLAIMS_OFFICER_REVIEW';
        $stage = '4. Create Claim Request';
        break;
    case 'MEDICAL_REVIEW':
        $allowed = (hasAnyRole(['admin', 'medical_officer']) && $claim['status'] === 'AWAITING_HOSPITAL_DOCUMENTS') ||
                   (hasAnyRole(['admin', 'claim_officer']) && $claim['status'] === 'CLAIMS_OFFICER_REVIEW' && !$claim['bills_finalized_at']) ||
                   (hasAnyRole(['admin', 'claim_officer']) && $claim['status'] === 'CLAIMS_OFFICER_REVIEW' && !empty($claim['bills_finalized_at']) && $claim['total_bill_amount'] <= getCustomerIpdLimit($claim['customer_id']));
        $stage = '9. Medical Officer Review';
        break;
    case 'CLAIM_APPROVED':
        $allowed = (hasAnyRole(['admin', 'medical_officer']) && $claim['status'] === 'MEDICAL_REVIEW') ||
                   (hasAnyRole(['admin', 'claim_officer']) && $claim['status'] === 'CLAIMS_OFFICER_REVIEW' && !$claim['bills_finalized_at']) ||
                   (hasAnyRole(['admin', 'claim_officer']) && $claim['status'] === 'CLAIMS_OFFICER_REVIEW' && !empty($claim['bills_finalized_at']) && $claim['total_bill_amount'] <= getCustomerIpdLimit($claim['customer_id']));
        $stage = $claim['status'] === 'MEDICAL_REVIEW' ? 'Medical Approval Complete' : '10. Patient Discharge & Final Bill';
        break;
    case 'SETTLED':
        $allowed = hasAnyRole(['admin', 'claims_manager']) && $claim['status'] === 'CLAIM_APPROVED';
        $stage = '12. Claim Manager Approval - Settled';
        break;
    case 'REJECTED':
        $allowed = hasAnyRole(['admin', 'claims_manager', 'claim_officer', 'medical_officer']) && 
                   in_array($claim['status'], ['NEW', 'CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', 'MEDICAL_REVIEW']);
        $stage = 'Claim Rejected';
        break;
    default:
        $allowed = false;
}

if (!$allowed) {
    $_SESSION['error'] = 'You do not have permission to perform this action';
    header('Location: view.php?id=' . $claimId);
    exit();
}

// Update status
$notes = "Status changed from {$claim['status']} to {$newStatus} via quick action";
if (updateClaimStatus($claimId, $newStatus, $notes, $stage)) {
    $_SESSION['success'] = 'Claim status updated successfully';
} else {
    $_SESSION['error'] = 'Failed to update claim status';
}

header('Location: view.php?id=' . $claimId);
exit();
?>