<?php
// dashboard.php - Dashboard based on user role
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

requireLogin();
$user = getCurrentUser();

// Get statistics based on role
if ($user['role'] === 'admin') {
    $stats = getAdminStats();
} elseif ($user['role'] === 'hospital_rep') {
    $stats = getHospitalStats($user['hospital_id']);
} else {
    $stats = getUserStats($user['id'], $user['role']);
}
?>
<?php include 'includes/header.php'; ?>

<div class="container-fluid">
    <div class="row">
        <div class="col-md-3">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Total Claims</h6>
                            <h2><?php echo $stats['total_claims']; ?></h2>
                        </div>
                        <i class="fas fa-file-medical fa-3x text-muted"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Pending Review</h6>
                            <h2><?php echo $stats['pending_review']; ?></h2>
                        </div>
                        <i class="fas fa-clock fa-3x text-muted"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Approved</h6>
                            <h2><?php echo $stats['approved']; ?></h2>
                        </div>
                        <i class="fas fa-check-circle fa-3x text-muted"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Rejected</h6>
                            <h2><?php echo $stats['rejected']; ?></h2>
                        </div>
                        <i class="fas fa-times-circle fa-3x text-muted"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Recent Activity -->
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Recent Claims</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Claim ID</th>
                                    <th>Patient Name</th>
                                    <th>Hospital</th>
                                    <th>Status</th>
                                    <th>Amount</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stats['recent_claims'] as $claim): ?>
                                <tr>
                                    <td><a href="modules/claims/view.php?id=<?php echo $claim['id']; ?>"><?php echo $claim['claim_id']; ?></a></td>
                                    <td><?php echo htmlspecialchars($claim['patient_name']); ?></td>
                                    <td><?php echo htmlspecialchars($claim['hospital_name']); ?></td>
                                    <td><span class="badge bg-<?php echo getStatusBadge($claim['status']); ?>"><?php echo getClaimStatusName($claim['status']); ?></span></td>
                                    <td><?php echo formatCurrency($claim['total_bill_amount']); ?></td>
                                    <td><?php echo date('d/m/Y', strtotime($claim['admission_date'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="list-group">
                        <?php if (hasAnyRole(['admin', 'data_admin'])): ?>
                        <a href="modules/customers/add.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-user-plus me-2"></i> Add New Customer
                        </a>
                        <?php endif; ?>
                        
                        <?php if (hasAnyRole(['admin', 'claim_officer', 'claims_manager'])): ?>
                        <a href="modules/claims/add.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-file-medical me-2"></i> Create New Claim
                        </a>
                        <?php endif; ?>
                        
                        <?php if ($user['role'] === 'hospital_rep'): ?>
                        <a href="modules/documents/upload.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-upload me-2"></i> Upload Documents
                        </a>
                        <?php endif; ?>
                        
                        <?php if (hasAnyRole(['admin', 'claims_manager'])): ?>
                        <a href="modules/reports/index.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-chart-bar me-2"></i> View Reports
                        </a>
                        <?php endif; ?>
                        
                        <a href="modules/claims/index.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-list me-2"></i> View All Claims
                        </a>
                    </div>
                </div>
            </div>
            

        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>