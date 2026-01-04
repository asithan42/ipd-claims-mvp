<?php
// modules/claims/view.php - View claim details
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
    SELECT 
        c.*,
        p.full_name as patient_name,
        p.date_of_birth,
        p.gender,
        p.policy_number,
        p.sum_insured,
        p.remaining_balance,
        ic.name as insurance_company_name,
        p.ipd_coverage_limit,
        h.name as hospital_name,
        h.address as hospital_address,
        h.phone as hospital_phone,
        uc.full_name as created_by_name,
        ue.full_name as eligibility_checked_by_name,
        um.full_name as medical_review_by_name,
        ua.full_name as claim_manager_name
    FROM claims c
    JOIN customers p ON c.customer_id = p.id
    JOIN insurance_companies ic ON c.insurance_company_id = ic.id
    JOIN hospitals h ON c.hospital_id = h.id
    JOIN users uc ON c.created_by = uc.id
    LEFT JOIN users ue ON c.eligibility_checked_by = ue.id
    LEFT JOIN users um ON c.medical_review_by = um.id
    LEFT JOIN users ua ON c.claim_manager_approved_by = ua.id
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

// Get documents
$docStmt = $conn->prepare("
    SELECT d.*, u.full_name as uploaded_by_name 
    FROM documents d
    JOIN users u ON d.uploaded_by = u.id
    WHERE d.claim_id = ?
    ORDER BY d.uploaded_at DESC
");
$docStmt->execute([$claimId]);
$documents = $docStmt->fetchAll();

// Get status history
$historyStmt = $conn->prepare("
    SELECT h.*, u.full_name as changed_by_name 
    FROM claim_status_history h
    JOIN users u ON h.changed_by = u.id
    WHERE h.claim_id = ?
    ORDER BY h.changed_at DESC
");
$historyStmt->execute([$claimId]);
$history = $historyStmt->fetchAll();

$user = getCurrentUser();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <!-- Claim Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Claim Details</h1>
            <p class="text-muted mb-0">Claim ID: <?php echo $claim['claim_id']; ?></p>
        </div>
        <div class="d-flex gap-2">
            <a href="workflow.php?id=<?php echo $claimId; ?>" class="btn btn-success">
                <i class="fas fa-project-diagram me-1"></i> Workflow
            </a>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>
    
    <div class="row">
        <!-- Left Column - Claim Info -->
        <div class="col-lg-8">
            <!-- Status Card -->
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Claim Status</h5>
                    <span class="badge bg-<?php echo getStatusBadge($claim['status']); ?> fs-6">
                        <?php echo getClaimStatusName($claim['status']); ?>
                    </span>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Current Stage:</strong> <?php echo $claim['current_stage']; ?></p>
                            <p><strong>Eligibility:</strong> 
                                <span class="badge bg-<?php echo $claim['eligibility_status'] === 'eligible' ? 'success' : 'danger'; ?>">
                                    <?php echo ucfirst($claim['eligibility_status']); ?>
                                </span>
                            </p>

                        </div>
                        <div class="col-md-6">
                            <p><strong>Created:</strong> <?php echo date('d/m/Y H:i', strtotime($claim['created_at'])); ?></p>
                            <p><strong>Created By:</strong> <?php echo $claim['created_by_name']; ?></p>
                            <?php if ($claim['eligibility_checked_by']): ?>
                            <p><strong>Eligibility Checked By:</strong> <?php echo $claim['eligibility_checked_by_name']; ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Patient & Hospital Info -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="mb-0">Patient Information</h5>
                        </div>
                        <div class="card-body">
                            <p><strong>Name:</strong> <?php echo htmlspecialchars($claim['patient_name']); ?></p>
                            <p><strong>Policy No:</strong> <?php echo $claim['policy_number']; ?></p>
                            <p><strong>Date of Birth:</strong> <?php echo formatDate($claim['date_of_birth']); ?></p>
                            <p><strong>Gender:</strong> <?php echo ucfirst($claim['gender']); ?></p>
                            <p><strong>Insurance:</strong> <?php echo htmlspecialchars($claim['insurance_company_name']); ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="mb-0">Hospital Information</h5>
                        </div>
                        <div class="card-body">
                            <p><strong>Hospital:</strong> <?php echo htmlspecialchars($claim['hospital_name']); ?></p>
                            <p><strong>Admission Date:</strong> <?php echo formatDate($claim['admission_date']); ?></p>
                            <?php if ($claim['discharge_date']): ?>
                            <p><strong>Discharge Date:</strong> <?php echo formatDate($claim['discharge_date']); ?></p>
                            <?php endif; ?>
                            <p><strong>Doctor:</strong> <?php echo htmlspecialchars($claim['doctor_name']); ?></p>
                            <p><strong>Diagnosis:</strong> <?php echo nl2br(htmlspecialchars($claim['diagnosis'])); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Financial Details -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Financial Details</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="text-center p-3 border rounded">
                                <h6 class="text-muted">Total Bill Amount</h6>
                                <h3 class="text-primary"><?php echo formatCurrency($claim['total_bill_amount']); ?></h3>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-center p-3 border rounded">
                                <h6 class="text-muted">IPD Coverage Limit</h6>
                                <h3 class="text-success"><?php echo formatCurrency($claim['ipd_coverage_limit']); ?></h3>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-center p-3 border rounded">
                                <h6 class="text-muted">Remaining Balance</h6>
                                <h3 class="text-info"><?php echo formatCurrency($claim['remaining_balance']); ?></h3>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($claim['approved_amount'] > 0): ?>
                    <div class="row mt-3">
                        <div class="col-md-4">
                            <p><strong>Approved Amount:</strong> <?php echo formatCurrency($claim['approved_amount']); ?></p>
                        </div>
                        <div class="col-md-4">
                            <p><strong>Patient Payable:</strong> <?php echo formatCurrency($claim['patient_payable']); ?></p>
                        </div>
                        <div class="col-md-4">
                            <?php
                            $shortfall = calculateShortfall($claimId);
                            if ($shortfall > 0): ?>
                            <div class="alert alert-warning">
                                <strong>Shortfall:</strong> <?php echo formatCurrency($shortfall); ?>
                                <br><small>Patient responsibility</small>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Documents Section -->
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Documents</h5>
                    <?php if (($user['role'] === 'hospital_rep' && $claim['hospital_id'] == $user['hospital_id']) || hasAnyRole(['admin', 'data_admin'])): ?>
                    <a href="../documents/upload.php?claim_id=<?php echo $claimId; ?>" class="btn btn-sm btn-primary">
                        <i class="fas fa-upload me-1"></i> Upload Document
                    </a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (empty($documents)): ?>
                    <p class="text-muted text-center">No documents uploaded yet</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>File Name</th>
                                    <th>Uploaded By</th>
                                    <th>Date</th>
                                    <th>Bill Amount</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($documents as $doc): ?>
                                <tr>
                                    <td><?php echo ucfirst(str_replace('_', ' ', $doc['document_type'])); ?></td>
                                    <td><?php echo htmlspecialchars($doc['file_name']); ?></td>
                                    <td><?php echo $doc['uploaded_by_name']; ?></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($doc['uploaded_at'])); ?></td>
                                    <td>
                                        <?php if ($doc['is_bill_document'] && $doc['bill_amount']): ?>
                                            <strong><?php echo formatCurrency($doc['bill_amount']); ?></strong>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="../../assets/uploads/<?php echo $doc['file_path']; ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        <a href="../../assets/uploads/<?php echo $doc['file_path']; ?>" download class="btn btn-sm btn-outline-success">
                                            <i class="fas fa-download"></i> Download
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Right Column - Actions & History -->
        <div class="col-lg-4">
            <!-- Bill Summary for Hospital Reps -->
            <?php if ($user['role'] === 'hospital_rep' && $claim['hospital_id'] == $user['hospital_id']): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Bill Summary</h5>
                </div>
                <div class="card-body">
                    <?php
                    // Get bill documents for this claim
                    $billStmt = $conn->prepare("
                        SELECT * FROM documents 
                        WHERE claim_id = ? AND is_bill_document = 1 
                        ORDER BY uploaded_at DESC
                    ");
                    $billStmt->execute([$claimId]);
                    $billDocuments = $billStmt->fetchAll();
                    
                    // Calculate total bill amount
                    $totalBillAmount = 0;
                    foreach ($billDocuments as $doc) {
                        if ($doc['bill_amount']) {
                            $totalBillAmount += $doc['bill_amount'];
                        }
                    }
                    
                    // Check if bills are finalized
                    $billsFinalized = isset($claim['bills_finalized_at']) && !empty($claim['bills_finalized_at']);
                    ?>
                    
                    <div class="mb-3">
                        <div class="d-flex justify-content-between">
                            <span>Total Bills:</span>
                            <strong><?php echo count($billDocuments); ?></strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span>Total Amount:</span>
                            <strong><?php echo formatCurrency($totalBillAmount); ?></strong>
                        </div>
                        <?php if ($billsFinalized): ?>
                        <div class="d-flex justify-content-between">
                            <span>Finalized:</span>
                            <span class="text-success">Yes</span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span>Finalized On:</span>
                            <span><?php echo date('d/m/Y H:i', strtotime($claim['bills_finalized_at'])); ?></span>
                        </div>
                        <?php else: ?>
                        <div class="d-flex justify-content-between">
                            <span>Status:</span>
                            <span class="text-warning">Pending</span>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!$billsFinalized && count($billDocuments) > 0): ?>
                    <a href="../documents/finalize_bills.php?claim_id=<?php echo $claimId; ?>" class="btn btn-success btn-sm w-100">
                        <i class="fas fa-lock me-1"></i> Finalize Bills
                    </a>
                    <?php elseif (!$billsFinalized && count($billDocuments) === 0): ?>
                    <div class="alert alert-warning p-2">
                        <small>Upload bill documents first</small>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Quick Actions -->
            <?php if (hasAnyRole(['admin', 'claims_manager', 'medical_officer', 'claim_officer'])): ?>
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <?php if ($claim['status'] === 'NEW' && hasAnyRole(['admin', 'claim_officer'])): ?>
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=CLAIMS_OFFICER_REVIEW" class="btn btn-success">
                            <i class="fas fa-check-circle me-1"></i> Mark for Initial Review
                        </a>
                        <?php endif; ?>
                        
                        <?php if ($claim['status'] === 'CLAIMS_OFFICER_REVIEW' && hasAnyRole(['admin', 'claim_officer'])): ?>
                        <!-- Check if bills are finalized -->
                        <?php if (isset($claim['bills_finalized_at']) && $claim['bills_finalized_at']): ?>
                        <!-- Bills are finalized - check if amount exceeds coverage -->
                        <?php $customerIpdLimit = getCustomerIpdLimit($claim['customer_id']); ?>
                        <?php if ($claim['total_bill_amount'] > $customerIpdLimit): ?>
                        <!-- Amount exceeds coverage - offer revision or medical review -->
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=MEDICAL_REVIEW" class="btn btn-warning">
                            <i class="fas fa-stethoscope me-1"></i> Send for Medical Review (despite excess)
                        </a>
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=CLAIM_APPROVED" class="btn btn-success">
                            <i class="fas fa-check-circle me-1"></i> Approve Within Limit
                        </a>
                        <?php else: ?>
                        <!-- Amount within coverage - offer both options -->
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=MEDICAL_REVIEW" class="btn btn-warning">
                            <i class="fas fa-stethoscope me-1"></i> Send for Medical Review
                        </a>
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=CLAIM_APPROVED" class="btn btn-success">
                            <i class="fas fa-check-circle me-1"></i> Approve & Proceed
                        </a>
                        <?php endif; ?>
                        <?php else: ?>
                        <!-- Bills not yet finalized - offer to send to hospital -->
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=AWAITING_HOSPITAL_DOCUMENTS" class="btn btn-info">
                            <i class="fas fa-hospital me-1"></i> Send to Hospital for Bills
                        </a>
                        <?php endif; ?>
                        <?php endif; ?>
                        
                        <?php if ($claim['status'] === 'AWAITING_HOSPITAL_DOCUMENTS' && hasAnyRole(['admin', 'medical_officer'])): ?>
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=MEDICAL_REVIEW" class="btn btn-warning">
                            <i class="fas fa-stethoscope me-1"></i> Send for Medical Review
                        </a>
                        <?php endif; ?>
                        
                        <?php if ($claim['status'] === 'MEDICAL_REVIEW' && hasAnyRole(['admin', 'medical_officer'])): ?>
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=CLAIM_APPROVED" class="btn btn-success">
                            <i class="fas fa-thumbs-up me-1"></i> Medical Approval
                        </a>
                        <?php endif; ?>
                        
                        <?php if ($claim['status'] === 'CLAIM_APPROVED' && hasAnyRole(['admin', 'claims_manager'])): ?>
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=SETTLED" class="btn btn-primary">
                            <i class="fas fa-file-invoice-dollar me-1"></i> Mark as Settled
                        </a>
                        <?php endif; ?>
                        
                        <?php if (in_array($claim['status'], ['NEW', 'CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', 'MEDICAL_REVIEW']) && hasAnyRole(['admin', 'claims_manager', 'claim_officer', 'medical_officer'])): ?>
                        <a href="status_update.php?id=<?php echo $claimId; ?>&status=REJECTED" class="btn btn-danger">
                            <i class="fas fa-times-circle me-1"></i> Reject Claim
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Status History -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Status History</h5>
                </div>
                <div class="card-body">
                    <div class="timeline">
                        <?php if (empty($history)): ?>
                        <p class="text-muted text-center">No history available</p>
                        <?php else: ?>
                        <?php foreach ($history as $item): ?>
                        <div class="timeline-item mb-3">
                            <div class="timeline-marker"></div>
                            <div class="timeline-content">
                                <h6 class="mb-1"><?php echo $item['stage_changed'] ?? 'Status Changed'; ?></h6>
                                <p class="text-muted small mb-1">
                                    <?php echo date('d/m/Y H:i', strtotime($item['changed_at'])); ?>
                                    by <?php echo $item['changed_by_name']; ?>
                                </p>
                                <?php if ($item['from_status'] || $item['to_status']): ?>
                                <p class="mb-1">
                                    <span class="badge bg-secondary"><?php echo $item['from_status']; ?></span>
                                    <i class="fas fa-arrow-right mx-2"></i>
                                    <span class="badge bg-<?php echo getStatusBadge($item['to_status']); ?>"><?php echo $item['to_status']; ?></span>
                                </p>
                                <?php endif; ?>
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
</div>

<style>
.timeline {
    position: relative;
    padding-left: 30px;
}
.timeline-item {
    position: relative;
}
.timeline-marker {
    position: absolute;
    left: -30px;
    top: 5px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background-color: #0d6efd;
}
.timeline-content {
    padding-bottom: 10px;
    border-bottom: 1px solid #dee2e6;
}
.timeline-item:last-child .timeline-content {
    border-bottom: none;
}
</style>

<?php include '../../includes/footer.php'; ?>