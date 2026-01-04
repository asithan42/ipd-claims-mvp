<?php
// modules/claims/workflow.php - Workflow management
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

$claimId = $_GET['id'] ?? 0;
if (!$claimId) {
    header('Location: index.php');
    exit();
}

// Get claim details
$sql = "
    SELECT c.*, p.full_name as patient_name, h.name as hospital_name
    FROM claims c
    JOIN customers p ON c.customer_id = p.id
    JOIN hospitals h ON c.hospital_id = h.id
    WHERE c.id = ? AND c.deleted_at IS NULL
";
$stmt = $conn->prepare($sql);
$stmt->execute([$claimId]);
$claim = $stmt->fetch();

if (!$claim) {
    $_SESSION['error'] = 'Claim not found';
    header('Location: index.php');
    exit();
}

// Check hospital access
if (!checkHospitalAccess($claim['hospital_id'])) {
    $_SESSION['error'] = 'Access denied';
    header('Location: index.php');
    exit();
}

$user = getCurrentUser();

// Process workflow actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];
    $notes = $_POST['notes'] ?? '';
    $amount = $_POST['amount'] ?? 0;
    
    switch ($action) {
        case 'check_eligibility':
            // Check eligibility
            $eligibility = checkEligibility($claim['customer_id'], $claim['admission_date']);
            
            $newStatus = $eligibility['eligible'] ? 'CLAIMS_OFFICER_REVIEW' : 'REJECTED';
            $stage = $eligibility['eligible'] ? '3. Eligibility Check - Passed' : '3. Eligibility Check - Failed';
            
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], $newStatus, $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to ' . $newStatus;
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            
            // Update eligibility fields
            $updateSql = "
                UPDATE claims 
                SET eligibility_status = ?, eligibility_checked_by = ?, eligibility_checked_at = NOW(),
                    status = ?, current_stage = ?
                WHERE id = ?
            ";
            $updateStmt = $conn->prepare($updateSql);
            $updateStmt->execute([
                $eligibility['eligible'] ? 'eligible' : 'not_eligible',
                $user['id'],
                $newStatus,
                $stage,
                $claimId
            ]);
            
            $notes .= "\nEligibility Check: " . ($eligibility['eligible'] ? 'PASSED' : 'FAILED');
            if (!$eligibility['eligible']) {
                $notes .= "\nReasons: " . implode(', ', $eligibility['reasons']);
            }
            
            updateClaimStatus($claimId, $newStatus, $notes, $stage);
            break;
            
        case 'issue_urn':
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], 'AWAITING_HOSPITAL_DOCUMENTS', $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to AWAITING_HOSPITAL_DOCUMENTS';
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            updateClaimStatus($claimId, 'AWAITING_HOSPITAL_DOCUMENTS', $notes, '4. Create Claim Request');
            break;
            
        case 'hospital_upload':
            // When hospital uploads documents, log in history but don't change status
            $historyStmt = $conn->prepare("INSERT INTO claim_status_history (claim_id, from_status, to_status, stage_changed, changed_by, notes, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $historyStmt->execute([$claimId, $claim['status'], $claim['status'], '5. Hospital Upload Complete', $user['id'], $notes, $_SERVER['REMOTE_ADDR']]);
            break;
            
        case 'medical_review':
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], 'MEDICAL_REVIEW', $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to MEDICAL_REVIEW';
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            updateClaimStatus($claimId, 'MEDICAL_REVIEW', $notes, '9. Medical Officer Review');
            break;
            
        case 'medical_approval':
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], 'CLAIM_APPROVED', $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to CLAIM_APPROVED';
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            updateClaimStatus($claimId, 'CLAIM_APPROVED', $notes, 'Medical Approval Complete');
            break;
            
        case 'claim_manager_approval':
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], 'CLAIM_APPROVED', $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to CLAIM_APPROVED';
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            updateClaimStatus($claimId, 'CLAIM_APPROVED', $notes, '12. Claim Manager Approval');
            break;
            
        case 'partial_approval':
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], 'PARTIALLY_APPROVED', $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to PARTIALLY_APPROVED';
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            $updateStmt = $conn->prepare("UPDATE claims SET approved_amount = ?, patient_payable = ? WHERE id = ?");
            $updateStmt->execute([$amount, $claim['total_bill_amount'] - $amount, $claimId]);
            updateClaimStatus($claimId, 'PARTIALLY_APPROVED', $notes, 'Partial Approval');
            break;
            
        case 'final_settlement':
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], 'SETTLED', $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to SETTLED';
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            updateClaimStatus($claimId, 'SETTLED', $notes, '13. Shortfall/Query Management - Settled');
            break;
            
        case 'close_claim':
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], 'CLOSED', $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to CLOSED';
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            updateClaimStatus($claimId, 'CLOSED', $notes, '15. Finalization & Closure');
            break;
            
        case 'reject':
            // Check if transition is allowed
            if (!isStatusTransitionAllowed($claim['status'], 'REJECTED', $user['role'])) {
                $_SESSION['error'] = 'You do not have permission to change status from ' . $claim['status'] . ' to REJECTED';
                header('Location: workflow.php?id=' . $claimId);
                exit();
            }
            updateClaimStatus($claimId, 'REJECTED', $notes, 'Claim Rejected');
            break;
    }
    
    $_SESSION['success'] = 'Workflow updated successfully';
    header('Location: workflow.php?id=' . $claimId);
    exit();
}

// Get workflow history
$historyStmt = $conn->prepare("
    SELECT * FROM claim_status_history 
    WHERE claim_id = ? 
    ORDER BY changed_at ASC
");
$historyStmt->execute([$claimId]);
$workflowHistory = $historyStmt->fetchAll();

// Define workflow stages with status
$workflowStages = [
    '1. Patient Registration at Hospital' => ['status' => 'completed', 'role' => 'hospital'],
    '2. Talk to agent 1343 (Raise IPD Claim Request)' => ['status' => 'completed', 'role' => 'agent'],
    '3. Eligibility Check' => ['status' => $claim['eligibility_status'] !== 'pending' ? 'completed' : 'pending', 'role' => 'claim_officer'],
    '4. Create Claim Request' => ['status' => 'completed', 'role' => 'claim_officer'],
    '5. Hospital Upload Bills, DC, Lab Reports & Support Document' => ['status' => 'pending', 'role' => 'hospital'],
    '6. Notify CO for review' => ['status' => $claim['status'] === 'CLAIMS_OFFICER_REVIEW' && $claim['current_stage'] === '6. Notify CO for Review' ? 'active' : 'pending', 'role' => 'system'],
    '7. Treatment & Cost Accumulation' => ['status' => isset($claim['bills_finalized_at']) && $claim['bills_finalized_at'] ? 'completed' : 'pending', 'role' => 'hospital'],
    '8. Bills Finalized by Hospital' => ['status' => isset($claim['bills_finalized_at']) && $claim['bills_finalized_at'] ? 'completed' : 'pending', 'role' => 'hospital'],
    '9. Revision/Enhancement Request' => ['status' => isset($claim['bills_finalized_at']) && $claim['bills_finalized_at'] && $claim['total_bill_amount'] > getCustomerIpdLimit($claim['customer_id']) ? 'active' : 'pending', 'role' => 'hospital'],
    '10. Medical Officer Review' => ['status' => $claim['status'] === 'MEDICAL_REVIEW' ? 'active' : 'pending', 'role' => 'medical_officer'],
    '11. Patient Discharge & Final Bill' => ['status' => 'pending', 'role' => 'hospital'],
    '12. Final Claim Preparation' => ['status' => 'pending', 'role' => 'claim_officer'],
    '13. Claim Manager Approval' => ['status' => 'pending', 'role' => 'claims_manager'],
    '14. Shortfall/Query Management' => ['status' => 'pending', 'role' => 'claim_officer'],
    '15. Collect Shortfall from Patient' => ['status' => 'pending', 'role' => 'hospital'],
    '16. Finalization & Closure' => ['status' => 'pending', 'role' => 'claims_manager']
];
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Claim Workflow</h1>
            <p class="text-muted mb-0">
                Claim ID: <?php echo $claim['claim_id']; ?> | 
                Patient: <?php echo htmlspecialchars($claim['patient_name']); ?> | 
                Hospital: <?php echo htmlspecialchars($claim['hospital_name']); ?>
            </p>
        </div>
        <div>
            <a href="view.php?id=<?php echo $claimId; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i> Back to Claim
            </a>
        </div>
    </div>
    
    <!-- Actions Based on Current Status -->
    <div class="row">
        <div class="col-lg-8">
            <!-- Available Actions -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Available Actions</h5>
                </div>
                <div class="card-body">
                    <?php if ($claim['status'] === 'NEW' && hasAnyRole(['admin', 'claim_officer']) && isStatusTransitionAllowed('NEW', 'CLAIMS_OFFICER_REVIEW', $user['role'])): ?>
                    <!-- Eligibility Check -->
                    <div class="action-card mb-3">
                        <h6><i class="fas fa-clipboard-check text-success me-2"></i>Check Eligibility</h6>
                        <p class="text-muted small">Verify patient eligibility based on policy terms</p>
                        <form method="POST" class="mt-2">
                            <input type="hidden" name="action" value="check_eligibility">
                            <div class="mb-2">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="2" placeholder="Enter eligibility notes..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-success">Check Eligibility</button>
                        </form>
                    </div>
                    <?php endif; ?>
                    

                    
                    <?php if ($claim['status'] === 'CLAIMS_OFFICER_REVIEW' && hasAnyRole(['admin', 'claim_officer']) && isset($claim['bills_finalized_at']) && !empty($claim['bills_finalized_at']) && isStatusTransitionAllowed('CLAIMS_OFFICER_REVIEW', 'MEDICAL_REVIEW', $user['role'])): ?>
                    <!-- Bills Finalized - Check Coverage -->
                    <?php $customerIpdLimit = getCustomerIpdLimit($claim['customer_id']); ?>
                    <?php if ($claim['total_bill_amount'] > $customerIpdLimit): ?>
                    <!-- Amount exceeds coverage - revision needed -->
                    <div class="action-card mb-3 border-warning">
                        <h6><i class="fas fa-exclamation-triangle text-warning me-2"></i>Amount Exceeds Coverage Limit</h6>
                        <p class="text-muted small">Total bill (<?php echo formatCurrency($claim['total_bill_amount']); ?>) exceeds coverage (<?php echo formatCurrency($customerIpdLimit); ?>) by <?php echo formatCurrency($claim['total_bill_amount'] - $customerIpdLimit); ?></p>
                        <div class="mt-2">
                            <a href="status_update.php?id=<?php echo $claimId; ?>&status=MEDICAL_REVIEW" class="btn btn-warning btn-sm me-2">Send for Medical Review</a>
                            <a href="status_update.php?id=<?php echo $claimId; ?>&status=CLAIM_APPROVED" class="btn btn-success btn-sm">Approve Within Limit</a>
                        </div>
                    </div>
                    <?php else: ?>
                    <!-- Amount within coverage - normal flow -->
                    <div class="action-card mb-3">
                        <h6><i class="fas fa-check-circle text-success me-2"></i>Amount Within Coverage</h6>
                        <p class="text-muted small">Total bill (<?php echo formatCurrency($claim['total_bill_amount']); ?>) is within coverage limit (<?php echo formatCurrency($customerIpdLimit); ?>)</p>
                        <div class="mt-2">
                            <a href="status_update.php?id=<?php echo $claimId; ?>&status=MEDICAL_REVIEW" class="btn btn-primary btn-sm me-2">Send for Medical Review</a>
                            <a href="status_update.php?id=<?php echo $claimId; ?>&status=CLAIM_APPROVED" class="btn btn-success btn-sm">Approve & Proceed</a>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php if ($user['role'] === 'hospital_rep' && $claim['hospital_id'] == $user['hospital_id'] && isset($claim['bills_finalized_at']) && $claim['status'] === 'CLAIMS_OFFICER_REVIEW' && $claim['bills_finalized_at'] && $claim['total_bill_amount'] > getCustomerIpdLimit($claim['customer_id'])): ?>
                    <!-- Revision/Enhancement Request -->
                    <div class="action-card mb-3 border-warning">
                        <h6><i class="fas fa-exclamation-triangle text-warning me-2"></i>Revision/Enhancement Required</h6>
                        <p class="text-muted small">Total bill amount (<?php echo formatCurrency($claim['total_bill_amount']); ?>) exceeds coverage limit (<?php echo formatCurrency(getCustomerIpdLimit($claim['customer_id'])); ?>)</p>
                        <div class="alert alert-warning">
                            <p class="mb-1"><strong>Action Required:</strong></p>
                            <ul class="mb-0">
                                <li>Revise treatment/bill to fit within coverage limits</li>
                                <li>Request enhancement for additional coverage if justified</li>
                                <li>Collect shortfall amount from patient</li>
                            </ul>
                        </div>
                        <a href="../documents/upload.php?claim_id=<?php echo $claimId; ?>" class="btn btn-warning btn-sm mb-2 d-block">Upload Revised Documents</a>
                        <a href="../documents/finalize_bills.php?claim_id=<?php echo $claimId; ?>" class="btn btn-info btn-sm mb-2 d-block">View & Adjust Bills</a>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($user['role'] === 'hospital_rep' && $claim['hospital_id'] == $user['hospital_id'] && in_array($claim['status'], ['AWAITING_HOSPITAL_DOCUMENTS', 'CLAIMS_OFFICER_REVIEW']) && (!isset($claim['bills_finalized_at']) || !$claim['bills_finalized_at']) && (isStatusTransitionAllowed('AWAITING_HOSPITAL_DOCUMENTS', 'CLAIMS_OFFICER_REVIEW', $user['role']) || $claim['status'] === 'AWAITING_HOSPITAL_DOCUMENTS')): ?>
                    <!-- Hospital Document Upload -->
                    <div class="action-card mb-3">
                        <h6><i class="fas fa-upload text-info me-2"></i>Complete Document Upload</h6>
                        <p class="text-muted small">Upload documents and mark as complete</p>
                        <a href="../documents/upload.php?claim_id=<?php echo $claimId; ?>" class="btn btn-info btn-sm mb-2 d-block">Upload Documents</a>
                        <form method="POST" class="mt-2">
                            <input type="hidden" name="action" value="hospital_upload">
                            <div class="mb-2">
                                <label class="form-label">Upload Notes</label>
                                <textarea name="notes" class="form-control" rows="2" placeholder="Enter upload summary..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-info">Complete Upload & Notify CO</button>
                        </form>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($user['role'] === 'hospital_rep' && $claim['hospital_id'] == $user['hospital_id'] && $claim['status'] === 'CLAIMS_OFFICER_REVIEW' && (!isset($claim['bills_finalized_at']) || !$claim['bills_finalized_at'])): ?>
                    <!-- Finalize Bills -->
                    <div class="action-card mb-3">
                        <h6><i class="fas fa-file-invoice-dollar text-success me-2"></i>Finalize Bill Amounts</h6>
                        <p class="text-muted small">Calculate and finalize total bill amount</p>
                        <a href="../documents/finalize_bills.php?claim_id=<?php echo $claimId; ?>" class="btn btn-success btn-sm mb-2 d-block">View & Finalize Bills</a>
                        <p class="small text-muted mb-0">Upload multiple bills with amounts and finalize the total</p>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($claim['status'] === 'MEDICAL_REVIEW' && hasAnyRole(['admin', 'medical_officer']) && isStatusTransitionAllowed('MEDICAL_REVIEW', 'CLAIM_APPROVED', $user['role'])): ?>
                    <!-- Medical Review -->
                    <div class="action-card mb-3">
                        <h6><i class="fas fa-stethoscope text-warning me-2"></i>Medical Review</h6>
                        <p class="text-muted small">Review medical documents and provide approval</p>
                        <form method="POST" class="mt-2">
                            <input type="hidden" name="action" value="medical_approval">
                            <div class="mb-2">
                                <label class="form-label">Medical Notes</label>
                                <textarea name="notes" class="form-control" rows="3" placeholder="Enter medical review findings..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-warning">Approve Medically</button>
                        </form>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($claim['status'] === 'CLAIM_APPROVED' && hasAnyRole(['admin', 'claims_manager']) && isStatusTransitionAllowed('CLAIM_APPROVED', 'SETTLED', $user['role'])): ?>
                    <!-- Claim Manager Approval -->
                    <div class="action-card mb-3">
                        <h6><i class="fas fa-user-tie text-primary me-2"></i>Claim Manager Approval</h6>
                        <p class="text-muted small">Final approval from claim manager</p>
                        <form method="POST" class="mt-2">
                            <input type="hidden" name="action" value="claim_manager_approval">
                            <div class="row">
                                <div class="col-md-6">
                                    <label class="form-label">Approved Amount</label>
                                    <input type="number" name="amount" class="form-control" step="0.01" min="0" value="<?php echo $claim['total_bill_amount']; ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-control" rows="2" placeholder="Approval notes..."></textarea>
                                </div>
                            </div>
                            <div class="mt-2">
                                <button type="submit" name="approval_type" value="full" class="btn btn-success">Full Approval</button>
                                <button type="submit" name="approval_type" value="partial" class="btn btn-warning">Partial Approval</button>
                            </div>
                        </form>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (in_array($claim['status'], ['CLAIM_APPROVED', 'PARTIALLY_APPROVED']) && hasAnyRole(['admin', 'claim_officer']) && (isStatusTransitionAllowed('CLAIM_APPROVED', 'SETTLED', $user['role']) || isStatusTransitionAllowed('PARTIALLY_APPROVED', 'SETTLED', $user['role']))) : ?>
                    <!-- Final Settlement -->
                    <div class="action-card mb-3">
                        <h6><i class="fas fa-file-invoice-dollar text-success me-2"></i>Final Settlement</h6>
                        <p class="text-muted small">Mark claim as settled after payment</p>
                        <form method="POST" class="mt-2">
                            <input type="hidden" name="action" value="final_settlement">
                            <div class="mb-2">
                                <label class="form-label">Settlement Notes</label>
                                <textarea name="notes" class="form-control" rows="2" placeholder="Enter settlement details..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-success">Mark as Settled</button>
                        </form>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($claim['status'] === 'SETTLED' && hasAnyRole(['admin', 'claims_manager']) && isStatusTransitionAllowed('SETTLED', 'CLOSED', $user['role'])): ?>
                    <!-- Close Claim -->
                    <div class="action-card mb-3">
                        <h6><i class="fas fa-lock text-dark me-2"></i>Close Claim</h6>
                        <p class="text-muted small">Finalize and close the claim</p>
                        <form method="POST" class="mt-2">
                            <input type="hidden" name="action" value="close_claim">
                            <div class="mb-2">
                                <label class="form-label">Closure Notes</label>
                                <textarea name="notes" class="form-control" rows="2" placeholder="Enter closure remarks..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-dark">Close Claim</button>
                        </form>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Rejection Action (Available for certain roles) -->
                    <?php if (in_array($claim['status'], ['NEW', 'CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', 'MEDICAL_REVIEW']) && hasAnyRole(['admin', 'claims_manager', 'claim_officer', 'medical_officer']) && isStatusTransitionAllowed($claim['status'], 'REJECTED', $user['role'])): ?>
                    <div class="action-card border-danger">
                        <h6><i class="fas fa-times-circle text-danger me-2"></i>Reject Claim</h6>
                        <p class="text-muted small">Reject claim with reason</p>
                        <form method="POST" class="mt-2">
                            <input type="hidden" name="action" value="reject">
                            <div class="mb-2">
                                <label class="form-label">Rejection Reason *</label>
                                <textarea name="notes" class="form-control" rows="3" required placeholder="Enter detailed rejection reason..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-danger">Reject Claim</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-lg-4">
            <!-- Workflow History -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Workflow History</h5>
                </div>
                <div class="card-body">
                    <div class="timeline">
                        <?php if (empty($workflowHistory)): ?>
                        <p class="text-muted text-center">No workflow history</p>
                        <?php else: ?>
                        <?php foreach ($workflowHistory as $item): ?>
                        <div class="timeline-item mb-3">
                            <div class="timeline-marker"></div>
                            <div class="timeline-content">
                                <h6 class="mb-1"><?php echo $item['stage_changed']; ?></h6>
                                <p class="text-muted small mb-1">
                                    <?php echo date('d/m/Y H:i', strtotime($item['changed_at'])); ?>
                                </p>
                                <?php if ($item['notes']): ?>
                                <p class="small mb-0"><?php echo nl2br(htmlspecialchars($item['notes'])); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Workflow Visualization -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">IPD Claims Workflow Process</h5>
        </div>
        <div class="card-body">
            <div class="workflow-diagram">
                <?php 
                $currentStageIndex = array_search($claim['current_stage'], array_keys($workflowStages));
                $currentStageIndex = $currentStageIndex !== false ? $currentStageIndex : 0;
                
                $i = 0;
                foreach ($workflowStages as $stage => $stageInfo):
                    $status = $stageInfo['status'];
                    $isCurrent = ($i === $currentStageIndex);
                    $isCompleted = ($status === 'completed' || $i < $currentStageIndex);
                    $isActive = ($status === 'active' || $isCurrent);
                ?>
                <div class="workflow-step <?php echo $isActive ? 'active' : ($isCompleted ? 'completed' : ''); ?>">
                    <div class="step-number"><?php echo $i + 1; ?></div>
                    <div class="step-content">
                        <h6><?php echo $stage; ?></h6>
                        <small class="text-muted">Role: <?php echo ucfirst(str_replace('_', ' ', $stageInfo['role'])); ?></small>
                        <?php if ($isCurrent): ?>
                        <div class="badge bg-info mt-1">Current</div>
                        <?php endif; ?>
                    </div>
                    <?php if ($i < count($workflowStages) - 1): ?>
                    <div class="step-connector"></div>
                    <?php endif; ?>
                </div>
                <?php $i++; endforeach; ?>
            </div>
        </div>
    </div>
</div>

<style>
.workflow-diagram {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    justify-content: center;
}
.workflow-step {
    display: flex;
    flex-direction: column;
    align-items: center;
    width: 180px;
    text-align: center;
    position: relative;
}
.workflow-step.completed .step-number {
    background-color: #28a745;
    color: white;
}
.workflow-step.active .step-number {
    background-color: #0d6efd;
    color: white;
    box-shadow: 0 0 0 5px rgba(13, 110, 253, 0.2);
}
.workflow-step:not(.completed):not(.active) .step-number {
    background-color: #e9ecef;
    color: #6c757d;
}
.step-number {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    margin-bottom: 10px;
    transition: all 0.3s;
}
.step-content {
    padding: 10px;
    background: white;
    border-radius: 8px;
    border: 1px solid #dee2e6;
    width: 100%;
}
.step-connector {
    position: absolute;
    top: 20px;
    right: -10px;
    width: 20px;
    height: 2px;
    background-color: #dee2e6;
}
.workflow-step.completed .step-connector {
    background-color: #28a745;
}
.action-card {
    padding: 15px;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    margin-bottom: 15px;
}
</style>

<?php include '../../includes/footer.php'; ?>