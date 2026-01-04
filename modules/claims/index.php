<?php
// modules/claims/index.php - Claims listing
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();
$user = getCurrentUser();

// Get filters
$status = $_GET['status'] ?? '';
$hospital = $_GET['hospital'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$where = ['c.deleted_at IS NULL'];
$params = [];

// Hospital reps can only see their hospital's claims
if ($user['role'] === 'hospital_rep') {
    $where[] = 'c.hospital_id = ?';
    $params[] = $user['hospital_id'];
}

// Filter by status
if (!empty($status)) {
    $where[] = 'c.status = ?';
    $params[] = $status;
}

// Filter by hospital (for admins)
if (!empty($hospital) && $user['role'] !== 'hospital_rep') {
    $where[] = 'c.hospital_id = ?';
    $params[] = $hospital;
}

// Search
if (!empty($search)) {
    $where[] = '(c.claim_id LIKE ? OR p.full_name LIKE ? OR p.policy_number LIKE ?)';
    $searchTerm = "%{$search}%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Get claims
$sql = "
    SELECT 
        c.*,
        p.full_name as patient_name,
        p.policy_number,
        ic.name as insurance_company_name,
        h.name as hospital_name,
        u.full_name as created_by_name
    FROM claims c
    JOIN customers p ON c.customer_id = p.id
    JOIN insurance_companies ic ON c.insurance_company_id = ic.id
    JOIN hospitals h ON c.hospital_id = h.id
    JOIN users u ON c.created_by = u.id
    {$whereClause}
    ORDER BY c.created_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$claims = $stmt->fetchAll();

// Get hospitals for filter
$hospitals = getHospitals();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Claims Management</h1>
        <?php if (hasAnyRole(['admin', 'claim_officer', 'claims_manager'])): ?>
        <a href="add.php" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New Claim
        </a>
        <?php endif; ?>
    </div>
    
    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <?php foreach (getClaimStatuses() as $key => $label): ?>
                        <option value="<?php echo $key; ?>" <?php echo ($status === $key) ? 'selected' : ''; ?>>
                            <?php echo $label; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <?php if ($user['role'] !== 'hospital_rep'): ?>
                <div class="col-md-3">
                    <label class="form-label">Hospital</label>
                    <select name="hospital" class="form-select">
                        <option value="">All Hospitals</option>
                        <?php foreach ($hospitals as $hospitalItem): ?>
                        <option value="<?php echo $hospitalItem['id']; ?>" <?php echo ($hospital == $hospitalItem['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($hospitalItem['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                
                <div class="col-md-4">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" placeholder="Search by Claim ID, Patient Name, Policy No..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Claims Table -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Claim ID</th>
                            <th>Patient</th>
                            <th>Insurance</th>
                            <th>Hospital</th>
                            <th>Admission Date</th>
                            <th>Bill Amount</th>
                            <th>Status</th>
                            <th>Stage</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($claims)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-4">No claims found</td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($claims as $claim): ?>
                        <tr>
                            <td>
                                <strong><?php echo $claim['claim_id']; ?></strong>
                                
                            </td>
                            <td>
                                <?php echo htmlspecialchars($claim['patient_name']); ?>
                                <br><small class="text-muted"><?php echo $claim['policy_number']; ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($claim['insurance_company_name']); ?></td>
                            <td><?php echo htmlspecialchars($claim['hospital_name']); ?></td>
                            <td><?php echo formatDate($claim['admission_date']); ?></td>
                            <td class="text-end"><?php echo formatCurrency($claim['total_bill_amount']); ?></td>
                            <td>
                                <span class="badge bg-<?php echo getStatusBadge($claim['status']); ?>">
                                    <?php echo getClaimStatusName($claim['status']); ?>
                                </span>
                                <?php if ($claim['eligibility_status'] === 'not_eligible'): ?>
                                <br><small class="text-danger">Not Eligible</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <small><?php echo $claim['current_stage']; ?></small>
                                <?php if ($claim['status'] === 'MEDICAL_REVIEW'): ?>
                                <br><small class="text-warning">Awaiting Medical Review</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a href="view.php?id=<?php echo $claim['id']; ?>" class="btn btn-outline-primary" title="View">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="workflow.php?id=<?php echo $claim['id']; ?>" class="btn btn-outline-success" title="Workflow">
                                        <i class="fas fa-project-diagram"></i>
                                    </a>
                                    <?php if ($user['role'] === 'hospital_rep' && $claim['hospital_id'] == $user['hospital_id']): ?>
                                    <a href="../documents/upload.php?claim_id=<?php echo $claim['id']; ?>" class="btn btn-outline-info" title="Upload Documents">
                                        <i class="fas fa-upload"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>