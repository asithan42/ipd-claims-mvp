<?php
// modules/reports/index.php - Reports Dashboard
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'claims_manager'])) {
    $_SESSION['error'] = 'You do not have permission to access this page';
    header('Location: ../../dashboard.php');
    exit();
}

// Default date range: current month
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');

// Fetch report data
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_claims,
        SUM(total_bill_amount) as total_bill_amount,
        SUM(approved_amount) as total_approved_amount,
        SUM(patient_payable) as total_patient_payable,
        AVG(DATEDIFF(COALESCE(discharge_date, CURDATE()), admission_date)) as avg_hospital_stay
    FROM claims 
    WHERE admission_date BETWEEN ? AND ? 
    AND deleted_at IS NULL
");
$stmt->execute([$startDate, $endDate]);
$overallStats = $stmt->fetch();

// Claims by status
$stmt = $conn->prepare("
    SELECT status, COUNT(*) as count 
    FROM claims 
    WHERE admission_date BETWEEN ? AND ? 
    AND deleted_at IS NULL
    GROUP BY status
");
$stmt->execute([$startDate, $endDate]);
$statusStats = $stmt->fetchAll();

// Claims by hospital
$stmt = $conn->prepare("
    SELECT h.name, COUNT(c.id) as count 
    FROM claims c
    JOIN hospitals h ON c.hospital_id = h.id
    WHERE c.admission_date BETWEEN ? AND ? 
    AND c.deleted_at IS NULL
    GROUP BY c.hospital_id
    ORDER BY count DESC
");
$stmt->execute([$startDate, $endDate]);
$hospitalStats = $stmt->fetchAll();

// Claims by insurance company
$stmt = $conn->prepare("
    SELECT ic.name, COUNT(c.id) as count 
    FROM claims c
    JOIN insurance_companies ic ON c.insurance_company_id = ic.id
    WHERE c.admission_date BETWEEN ? AND ? 
    AND c.deleted_at IS NULL
    GROUP BY c.insurance_company_id
    ORDER BY count DESC
");
$stmt->execute([$startDate, $endDate]);
$insuranceStats = $stmt->fetchAll();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <h1 class="h3 mb-4">Claims Reports</h1>

    <!-- Date Filter -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Start Date</label>
                    <input type="date" name="start_date" class="form-control" value="<?php echo $startDate; ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">End Date</label>
                    <input type="date" name="end_date" class="form-control" value="<?php echo $endDate; ?>">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">Generate Report</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Overall Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card mb-3">
                <div class="card-body">
                    <h6 class="card-title">Total Claims</h6>
                    <h2><?php echo $overallStats['total_claims']; ?></h2>
                    <small>Period: <?php echo date('d/m/Y', strtotime($startDate)); ?> to <?php echo date('d/m/Y', strtotime($endDate)); ?></small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card mb-3">
                <div class="card-body">
                    <h6 class="card-title">Total Bill Amount</h6>
                    <h2><?php echo formatCurrency($overallStats['total_bill_amount'] ?? 0); ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card mb-3">
                <div class="card-body">
                    <h6 class="card-title">Total Approved</h6>
                    <h2><?php echo formatCurrency($overallStats['total_approved_amount'] ?? 0); ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card mb-3">
                <div class="card-body">
                    <h6 class="card-title">Avg. Hospital Stay</h6>
                    <h2><?php echo round($overallStats['avg_hospital_stay'] ?? 0); ?> days</h2>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts and Tables -->
    <div class="row">
        <!-- Status Distribution -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Claims by Status</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Status</th>
                                    <th>Count</th>
                                    <th>Percentage</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($statusStats as $stat): ?>
                                <tr>
                                    <td><?php echo getClaimStatusName($stat['status']); ?></td>
                                    <td><?php echo $stat['count']; ?></td>
                                    <td>
                                        <?php echo $overallStats['total_claims'] > 0 ? 
                                            round(($stat['count'] / $overallStats['total_claims']) * 100, 2) : 0; ?>%
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Hospital Distribution -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Claims by Hospital</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Hospital</th>
                                    <th>Count</th>
                                    <th>Percentage</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hospitalStats as $stat): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($stat['name']); ?></td>
                                    <td><?php echo $stat['count']; ?></td>
                                    <td>
                                        <?php echo $overallStats['total_claims'] > 0 ? 
                                            round(($stat['count'] / $overallStats['total_claims']) * 100, 2) : 0; ?>%
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Insurance Company Distribution -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Claims by Insurance Company</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Insurance Company</th>
                                    <th>Count</th>
                                    <th>Total Bill Amount</th>
                                    <th>Total Approved Amount</th>
                                    <th>Approval Rate</th>
                                    <th>Settlement Rate</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                // Fetch detailed stats for insurance companies
                                $stmt = $conn->prepare("
                                    SELECT 
                                        ic.name,
                                        COUNT(c.id) as count,
                                        SUM(c.total_bill_amount) as total_bill,
                                        SUM(c.approved_amount) as total_approved,
                                        SUM(CASE WHEN c.status IN ('SETTLED', 'CLOSED') THEN 1 ELSE 0 END) as settled_count
                                    FROM claims c
                                    JOIN insurance_companies ic ON c.insurance_company_id = ic.id
                                    WHERE c.admission_date BETWEEN ? AND ? 
                                    AND c.deleted_at IS NULL
                                    GROUP BY c.insurance_company_id
                                    ORDER BY count DESC
                                ");
                                $stmt->execute([$startDate, $endDate]);
                                $insuranceDetails = $stmt->fetchAll();

                                foreach ($insuranceDetails as $stat): 
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($stat['name']); ?></td>
                                    <td><?php echo $stat['count']; ?></td>
                                    <td><?php echo formatCurrency($stat['total_bill'] ?? 0); ?></td>
                                    <td><?php echo formatCurrency($stat['total_approved'] ?? 0); ?></td>
                                    <td>
                                        <?php echo $stat['total_bill'] > 0 ? 
                                            round(($stat['total_approved'] / $stat['total_bill']) * 100, 2) : 0; ?>%
                                    </td>
                                    <td>
                                        <?php echo $stat['count'] > 0 ? 
                                            round(($stat['settled_count'] / $stat['count']) * 100, 2) : 0; ?>%
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Export Button -->
    <div class="mt-4">
        <button class="btn btn-success" onclick="window.print()">
            <i class="fas fa-print me-1"></i> Print Report
        </button>
        <a href="export.php?start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>" class="btn btn-primary">
            <i class="fas fa-file-excel me-1"></i> Export to Excel
        </a>
    </div>
</div>

<style>
@media print {
    .navbar, .card-header .btn, .btn {
        display: none !important;
    }
    .card {
        border: 1px solid #000;
    }
}
</style>

<?php include '../../includes/footer.php'; ?>