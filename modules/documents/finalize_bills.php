<?php
// modules/documents/finalize_bills.php - Finalize bill amounts for a claim
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

$user = getCurrentUser();
$claimId = $_GET['claim_id'] ?? 0;
$error = '';
$success = '';

if (!$claimId) {
    $_SESSION['error'] = 'Claim ID is required';
    header('Location: ../claims/index.php');
    exit();
}

// Get claim details to verify access
$stmt = $conn->prepare("
    SELECT c.*, p.full_name as patient_name, p.sum_insured, p.ipd_coverage_limit
    FROM claims c
    JOIN customers p ON c.customer_id = p.id
    WHERE c.id = ? AND c.deleted_at IS NULL
");
$stmt->execute([$claimId]);
$claim = $stmt->fetch();

if (!$claim) {
    $_SESSION['error'] = 'Claim not found';
    header('Location: ../claims/index.php');
    exit();
}

// Check access: hospital reps can only finalize bills for their hospital
if ($user['role'] === 'hospital_rep' && $claim['hospital_id'] != $user['hospital_id']) {
    $_SESSION['error'] = 'Access denied';
    header('Location: ../claims/index.php');
    exit();
}

// Get all bill documents for this claim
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

// Check if bills are already finalized
$billsFinalized = !empty($claim['bills_finalized_at']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$billsFinalized) {
    if ($user['role'] !== 'hospital_rep') {
        $error = 'Only hospital representatives can finalize bills';
    } else {
        try {
            // Update claim with total bill amount and finalize info
            $updateStmt = $conn->prepare("
                UPDATE claims 
                SET total_bill_amount = ?, bills_finalized_at = NOW(), bills_finalized_by = ?
                WHERE id = ?
            ");
            $updateStmt->execute([$totalBillAmount, $user['id'], $claimId]);
            
            // Log activity
            logActivity($user['id'], 'FINALIZE_BILLS', 'claims', $claimId, null, json_encode([
                'total_bill_amount' => $totalBillAmount,
                'bill_count' => count($billDocuments)
            ]));
            
            // Get customer details to check coverage limits
            $customerStmt = $conn->prepare("SELECT ipd_coverage_limit FROM customers WHERE id = ?");
            $customerStmt->execute([$claim['customer_id']]);
            $customer = $customerStmt->fetch();
            
            // Determine next status based on coverage
            if ($totalBillAmount > $customer['ipd_coverage_limit']) {
                // Total bill exceeds coverage limit - send for revision/enhancement
                updateClaimStatus($claimId, 'CLAIMS_OFFICER_REVIEW', "Bills finalized with total amount: " . formatCurrency($totalBillAmount) . ". Amount exceeds IPD coverage limit of " . formatCurrency($customer['ipd_coverage_limit']), '8. Revision/Enhancement Request');
            } else {
                // Total bill is within coverage - send to Claims Officer for review
                updateClaimStatus($claimId, 'CLAIMS_OFFICER_REVIEW', "Bills finalized with total amount: " . formatCurrency($totalBillAmount) . ". Within coverage limit. Awaiting Claims Officer review.", '6. Notify CO for Review');
            }
            
            $success = 'Bill amounts finalized successfully!';
            
        } catch (Exception $e) {
            $error = 'Error finalizing bills: ' . $e->getMessage();
        }
    }
}

// Get updated claim info
$stmt = $conn->prepare("
    SELECT c.*, p.full_name as patient_name, p.sum_insured, p.ipd_coverage_limit
    FROM claims c
    JOIN customers p ON c.customer_id = p.id
    WHERE c.id = ? AND c.deleted_at IS NULL
");
$stmt->execute([$claimId]);
$claim = $stmt->fetch();

// Update billsFinalized status after possible changes
$billsFinalized = !empty($claim['bills_finalized_at']);
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card">
                <div class="card-header">
                    <h4 class="mb-0"><i class="fas fa-file-invoice-dollar me-2"></i> Finalize Bill Amounts</h4>
                </div>
                <div class="card-body">
                    <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                    <?php endif; ?>
                    
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    
                    <!-- Claim Information -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <h5>Claim Information</h5>
                            <table class="table table-sm">
                                <tr>
                                    <th>Claim ID:</th>
                                    <td><?php echo htmlspecialchars($claim['claim_id']); ?></td>
                                </tr>
                                <tr>
                                    <th>Patient:</th>
                                    <td><?php echo htmlspecialchars($claim['patient_name']); ?></td>
                                </tr>
                                <tr>
                                    <th>Admission Date:</th>
                                    <td><?php echo date('d/m/Y', strtotime($claim['admission_date'])); ?></td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h5>Insurance Information</h5>
                            <table class="table table-sm">
                                <tr>
                                    <th>Sum Insured:</th>
                                    <td><?php echo formatCurrency($claim['sum_insured']); ?></td>
                                </tr>
                                <tr>
                                    <th>IPD Coverage Limit:</th>
                                    <td><?php echo formatCurrency($claim['ipd_coverage_limit']); ?></td>
                                </tr>
                                <tr>
                                    <th>Total Bill Amount:</th>
                                    <td><strong><?php echo formatCurrency($totalBillAmount); ?></strong></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Coverage Check -->
                    <?php if ($totalBillAmount > 0): ?>
                    <?php if ($totalBillAmount > 0): ?>
                    <div class="card mb-4 <?php echo $totalBillAmount > $claim['ipd_coverage_limit'] ? 'border-danger' : 'border-warning'; ?>">
                        <div class="card-body <?php echo $totalBillAmount > $claim['ipd_coverage_limit'] ? 'bg-danger bg-opacity-10' : 'bg-warning bg-opacity-10'; ?>">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-exclamation-triangle me-3 fs-4 <?php echo $totalBillAmount > $claim['ipd_coverage_limit'] ? 'text-danger' : 'text-warning'; ?>"></i>
                                    <div>
                                        <h6 class="mb-0 fw-bold">
                                            <?php if ($totalBillAmount > $claim['ipd_coverage_limit']): ?>
                                                <span class="text-danger">COVERAGE EXCEEDED</span>
                                            <?php else: ?>
                                                <span class="text-warning">Coverage Status</span>
                                            <?php endif; ?>
                                        </h6>
                                        <p class="mb-0 small">
                                            <?php if ($totalBillAmount > $claim['ipd_coverage_limit']): ?>
                                                <strong>WARNING:</strong> Total bill amount (<?php echo formatCurrency($totalBillAmount); ?>) exceeds IPD coverage limit (<?php echo formatCurrency($claim['ipd_coverage_limit']); ?>) by <?php echo formatCurrency($totalBillAmount - $claim['ipd_coverage_limit']); ?>
                                            <?php else: ?>
                                                Total bill amount (<?php echo formatCurrency($totalBillAmount); ?>) is within IPD coverage limit (<?php echo formatCurrency($claim['ipd_coverage_limit']); ?>). Remaining coverage: <?php echo formatCurrency($claim['ipd_coverage_limit'] - $totalBillAmount); ?>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <span class="badge <?php echo $totalBillAmount > $claim['ipd_coverage_limit'] ? 'bg-danger' : 'bg-warning'; ?> fs-6 px-3 py-2">
                                        <?php echo $totalBillAmount > $claim['ipd_coverage_limit'] ? 'EXCEEDS LIMIT' : 'WITHIN LIMIT'; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                    
                    <!-- Bill Documents -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">Bill Documents</h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($billDocuments)): ?>
                            <p class="text-muted">No bill documents uploaded yet.</p>
                            <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>File Name</th>
                                            <th>Uploaded By</th>
                                            <th>Upload Date</th>
                                            <th>Bill Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($billDocuments as $doc): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($doc['file_name']); ?></td>
                                            <td><?php echo getUserFullName($doc['uploaded_by']); ?></td>
                                            <td><?php echo date('d/m/Y H:i', strtotime($doc['uploaded_at'])); ?></td>
                                            <td><strong><?php echo formatCurrency($doc['bill_amount']); ?></strong></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr class="table-primary">
                                            <th colspan="3" class="text-end">Total:</th>
                                            <th><?php echo formatCurrency($totalBillAmount); ?></th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Finalize Action -->
                    <?php if ($user['role'] === 'hospital_rep' && $claim['hospital_id'] == $user['hospital_id']): ?>
                    <?php if (!$billsFinalized): ?>
                        <?php if (count($billDocuments) > 0): ?>
                        <div class="card border-success mb-4">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-lock me-2"></i>Finalize Bills</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-8">
                                        <p class="mb-0">Click the button below to finalize the bills. This will lock the total amount and send the claim for review.</p>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <form method="POST" class="d-inline">
                                            <button type="submit" class="btn btn-success btn-lg px-4 py-2" onclick="return confirm('Are you sure you want to finalize these bills? This action cannot be undone and the claim will be sent for review.')">
                                                <i class="fas fa-lock me-1"></i> Finalize Bills
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="card border-warning mb-4">
                            <div class="card-header bg-warning text-dark">
                                <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>No Bill Documents</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-8">
                                        <p class="mb-0">No bill documents have been uploaded yet. Please upload bill documents before finalizing.</p>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <a href="upload.php?claim_id=<?php echo $claimId; ?>" class="btn btn-warning btn-lg px-4 py-2">
                                            <i class="fas fa-upload me-1"></i> Upload Bills
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php else: ?>
                    <div class="card border-success mb-4">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0"><i class="fas fa-check-circle me-2"></i>Bills Finalized</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-8">
                                    <p class="mb-0">Bills have been successfully finalized on <strong><?php echo date('d/m/Y H:i', strtotime($claim['bills_finalized_at'])); ?></strong> by <strong><?php echo htmlspecialchars(getUserFullName($claim['bills_finalized_by'])); ?></strong></p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <span class="badge bg-success fs-5 px-4 py-2">FINALIZED</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="alert alert-danger">
                        <h6><i class="fas fa-exclamation-triangle me-2"></i>Access Denied</h6>
                        <p class="mb-0">You don't have permission to finalize bills for this claim.</p>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Back Button -->
                    <div class="mt-3">
                        <a href="../claims/view.php?id=<?php echo $claimId; ?>" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-1"></i> Back to Claim
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>