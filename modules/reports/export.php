<?php
// modules/reports/export.php - Export report to Excel
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'claims_manager'])) {
    header('Location: ../../dashboard.php');
    exit();
}

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');

// Fetch data for export
$stmt = $conn->prepare("
    SELECT 
        c.claim_id,
        p.full_name as patient_name,
        ic.name as insurance_company,
        h.name as hospital,
        c.admission_date,
        c.discharge_date,
        c.total_bill_amount,
        c.approved_amount,
        c.patient_payable,
        c.status,
        c.current_stage,
        c.eligibility_status,
        c.created_at
    FROM claims c
    JOIN customers p ON c.customer_id = p.id
    JOIN insurance_companies ic ON c.insurance_company_id = ic.id
    JOIN hospitals h ON c.hospital_id = h.id
    WHERE c.admission_date BETWEEN ? AND ? 
    AND c.deleted_at IS NULL
    ORDER BY c.created_at DESC
");
$stmt->execute([$startDate, $endDate]);
$claims = $stmt->fetchAll();

// Set headers for Excel download
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="claims_report_' . date('Ymd_His') . '.xls"');
header('Pragma: no-cache');
header('Expires: 0');

// Start Excel content
echo "<table border='1'>";
echo "<tr>";
echo "<th colspan='11' style='background-color: #0d6efd; color: white; font-size: 16px;'>TPA Claims Report</th>";
echo "</tr>";
echo "<tr>";
echo "<th colspan='11'>Period: " . date('d/m/Y', strtotime($startDate)) . " to " . date('d/m/Y', strtotime($endDate)) . "</th>";
echo "</tr>";
echo "<tr>";
echo "<th colspan='11'>Generated: " . date('d/m/Y H:i:s') . "</th>";
echo "</tr>";
echo "<tr></tr>";

// Column headers
echo "<tr style='background-color: #f2f2f2; font-weight: bold;'>";
echo "<th>Claim ID</th>";
echo "<th>Patient Name</th>";
echo "<th>Insurance Company</th>";
echo "<th>Hospital</th>";
echo "<th>Admission Date</th>";
echo "<th>Discharge Date</th>";
echo "<th>Bill Amount</th>";
echo "<th>Approved Amount</th>";
echo "<th>Patient Payable</th>";
echo "<th>Status</th>";
echo "<th>Stage</th>";
echo "</tr>";

// Data rows
foreach ($claims as $claim) {
    echo "<tr>";
    echo "<td>" . $claim['claim_id'] . "</td>";
    echo "<td>" . htmlspecialchars($claim['patient_name']) . "</td>";
    echo "<td>" . htmlspecialchars($claim['insurance_company']) . "</td>";
    echo "<td>" . htmlspecialchars($claim['hospital']) . "</td>";
    echo "<td>" . date('d/m/Y', strtotime($claim['admission_date'])) . "</td>";
    echo "<td>" . ($claim['discharge_date'] ? date('d/m/Y', strtotime($claim['discharge_date'])) : 'N/A') . "</td>";
    echo "<td>" . number_format($claim['total_bill_amount'], 2) . "</td>";
    echo "<td>" . number_format($claim['approved_amount'], 2) . "</td>";
    echo "<td>" . number_format($claim['patient_payable'], 2) . "</td>";
    echo "<td>" . $claim['status'] . "</td>";
    echo "<td>" . $claim['current_stage'] . "</td>";
    echo "</tr>";
}

// Summary row
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_claims,
        SUM(total_bill_amount) as total_bill,
        SUM(approved_amount) as total_approved,
        SUM(patient_payable) as total_patient_payable
    FROM claims 
    WHERE admission_date BETWEEN ? AND ? 
    AND deleted_at IS NULL
");
$stmt->execute([$startDate, $endDate]);
$summary = $stmt->fetch();

echo "<tr style='background-color: #e9ecef; font-weight: bold;'>";
echo "<td colspan='6'>TOTAL</td>";
echo "<td>" . number_format($summary['total_bill'] ?? 0, 2) . "</td>";
echo "<td>" . number_format($summary['total_approved'] ?? 0, 2) . "</td>";
echo "<td>" . number_format($summary['total_patient_payable'] ?? 0, 2) . "</td>";
echo "<td colspan='2'></td>";
echo "</tr>";

echo "</table>";
exit();
?>