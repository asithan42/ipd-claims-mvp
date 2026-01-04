<?php
// modules/customers/import.php - CSV import for customers
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'data_admin'])) {
    $_SESSION['error'] = 'You do not have permission to import customers';
    header('Location: index.php');
    exit();
}

$error = '';
$success = '';
$importStats = ['total' => 0, 'success' => 0, 'failed' => 0, 'errors' => []];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file'];
    
    if ($file['error'] === UPLOAD_ERR_OK) {
        $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if ($fileExt === 'csv') {
            $handle = fopen($file['tmp_name'], 'r');
            
            if ($handle !== false) {
                // Skip header row
                $header = fgetcsv($handle);
                
                $conn->beginTransaction();
                
                try {
                    $rowNumber = 1;
                    
                    while (($row = fgetcsv($handle)) !== false) {
                        $rowNumber++;
                        $importStats['total']++;
                        
                        // Validate row
                        if (count($row) < 10) {
                            $importStats['failed']++;
                            $importStats['errors'][] = "Row {$rowNumber}: Insufficient columns";
                            continue;
                        }
                        
                        // Map CSV columns
                        $data = [
                            'insurance_company_id' => trim($row[0]),
                            'policy_number' => trim($row[1]),
                            'full_name' => trim($row[2]),
                            'gender' => trim($row[3]),
                            'date_of_birth' => trim($row[4]),
                            'phone' => trim($row[5]),
                            'email' => trim($row[6]),
                            'address' => trim($row[7]),
                            'city' => trim($row[8]),
                            'state' => trim($row[9]),
                            'nomine_name' => trim($row[10] ?? ''),
                            'relationship_with_nominee' => trim($row[11] ?? ''),
                            'policy_start_date' => trim($row[12] ?? date('Y-m-d')),
                            'policy_end_date' => trim($row[13] ?? date('Y-m-d', strtotime('+1 year'))),
                            'sum_insured' => trim($row[14] ?? 500000),
                            'ipd_coverage_limit' => trim($row[15] ?? 500000),
                            'remaining_balance' => trim($row[16] ?? 500000)
                        ];
                        
                        // Validate required fields
                        $required = ['insurance_company_id', 'policy_number', 'full_name', 'gender', 'date_of_birth'];
                        foreach ($required as $field) {
                            if (empty($data[$field])) {
                                throw new Exception("Row {$rowNumber}: {$field} is required");
                            }
                        }
                        
                        // Validate insurance company
                        $stmt = $conn->prepare("SELECT id FROM insurance_companies WHERE id = ? AND deleted_at IS NULL");
                        $stmt->execute([$data['insurance_company_id']]);
                        if (!$stmt->fetch()) {
                            throw new Exception("Row {$rowNumber}: Invalid insurance company ID");
                        }
                        
                        // Check if customer already exists (by policy number and insurance company)
                        $stmt = $conn->prepare("
                            SELECT id FROM customers 
                            WHERE policy_number = ? AND insurance_company_id = ? AND deleted_at IS NULL
                        ");
                        $stmt->execute([$data['policy_number'], $data['insurance_company_id']]);
                        
                        if ($stmt->fetch()) {
                            // Update existing customer
                            $updateSql = "
                                UPDATE customers SET 
                                    full_name = ?, gender = ?, date_of_birth = ?, phone = ?, email = ?,
                                    address = ?, city = ?, state = ?, nomine_name = ?, relationship_with_nominee = ?,
                                    policy_start_date = ?, policy_end_date = ?, sum_insured = ?, 
                                    ipd_coverage_limit = ?, remaining_balance = ?, updated_at = NOW()
                                WHERE policy_number = ? AND insurance_company_id = ?
                            ";
                            
                            $updateStmt = $conn->prepare($updateSql);
                            $updateStmt->execute([
                                $data['full_name'],
                                $data['gender'],
                                $data['date_of_birth'],
                                $data['phone'],
                                $data['email'],
                                $data['address'],
                                $data['city'],
                                $data['state'],
                                $data['nomine_name'],
                                $data['relationship_with_nominee'],
                                $data['policy_start_date'],
                                $data['policy_end_date'],
                                $data['sum_insured'],
                                $data['ipd_coverage_limit'],
                                $data['remaining_balance'],
                                $data['policy_number'],
                                $data['insurance_company_id']
                            ]);
                            
                            $importStats['success']++;
                        } else {
                            // Generate customer ID
                            $customerId = generateCustomerId($data['insurance_company_id']);
                            
                            // Insert new customer
                            $insertSql = "
                                INSERT INTO customers (
                                    customer_id, insurance_company_id, policy_number, full_name, gender,
                                    date_of_birth, age, phone, email, address, city, state, nomine_name,
                                    relationship_with_nominee, policy_start_date, policy_end_date,
                                    sum_insured, ipd_coverage_limit, remaining_balance
                                ) VALUES (?, ?, ?, ?, ?, ?, 
                                    TIMESTAMPDIFF(YEAR, ?, CURDATE()), 
                                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                                )
                            ";
                            
                            $insertStmt = $conn->prepare($insertSql);
                            $insertStmt->execute([
                                $customerId,
                                $data['insurance_company_id'],
                                $data['policy_number'],
                                $data['full_name'],
                                $data['gender'],
                                $data['date_of_birth'],
                                $data['date_of_birth'],
                                $data['phone'],
                                $data['email'],
                                $data['address'],
                                $data['city'],
                                $data['state'],
                                $data['nomine_name'],
                                $data['relationship_with_nominee'],
                                $data['policy_start_date'],
                                $data['policy_end_date'],
                                $data['sum_insured'],
                                $data['ipd_coverage_limit'],
                                $data['remaining_balance']
                            ]);
                            
                            $importStats['success']++;
                        }
                    }
                    
                    $conn->commit();
                    $success = "Import completed: {$importStats['success']} successful, {$importStats['failed']} failed";
                    
                    // Log activity
                    $user = getCurrentUser();
                    logActivity($user['id'], 'IMPORT_CUSTOMERS', null, null, null, json_encode($importStats));
                    
                } catch (Exception $e) {
                    $conn->rollBack();
                    $error = "Import failed: " . $e->getMessage();
                }
                
                fclose($handle);
            } else {
                $error = 'Failed to open CSV file';
            }
        } else {
            $error = 'Only CSV files are allowed';
        }
    } else {
        $error = 'File upload error: ' . $file['error'];
    }
}

// Get insurance companies for template
$insuranceCompanies = getInsuranceCompanies();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fas fa-file-import me-2"></i> Import Customers from CSV</h4>
                </div>
                <div class="card-body">
                    <?php if ($success): ?>
                    <div class="alert alert-success">
                        <h5><i class="fas fa-check-circle"></i> Import Summary</h5>
                        <p>Total Records: <?php echo $importStats['total']; ?></p>
                        <p>Successful: <?php echo $importStats['success']; ?></p>
                        <p>Failed: <?php echo $importStats['failed']; ?></p>
                        
                        <?php if (!empty($importStats['errors'])): ?>
                        <div class="mt-3">
                            <h6>Errors:</h6>
                            <ul class="text-danger">
                                <?php foreach ($importStats['errors'] as $errorMsg): ?>
                                <li><?php echo $errorMsg; ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <!-- Upload Form -->
                            <div class="card border-primary">
                                <div class="card-header bg-light">
                                    <h5 class="mb-0">Upload CSV File</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" enctype="multipart/form-data">
                                        <div class="mb-3">
                                            <label class="form-label">CSV File *</label>
                                            <input type="file" name="csv_file" class="form-control" accept=".csv" required>
                                            <small class="text-muted">Maximum file size: 10MB</small>
                                        </div>
                                        
                                        <div class="alert alert-info">
                                            <h6><i class="fas fa-info-circle me-2"></i>Import Guidelines:</h6>
                                            <ul class="mb-0">
                                                <li>File must be in CSV format</li>
                                                <li>First row should contain headers</li>
                                                <li>Follow the template format exactly</li>
                                                <li>Existing customers will be updated</li>
                                                <li>New customers will be created</li>
                                            </ul>
                                        </div>
                                        
                                        <div class="mt-3">
                                            <button type="submit" class="btn btn-primary w-100">
                                                <i class="fas fa-upload me-1"></i> Import Customers
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <!-- Template Information -->
                            <div class="card border-success">
                                <div class="card-header bg-light">
                                    <h5 class="mb-0">CSV Template Format</h5>
                                </div>
                                <div class="card-body">
                                    <p class="text-muted">Download the template and fill in customer data:</p>
                                    
                                    <a href="javascript:void(0)" onclick="downloadTemplate()" class="btn btn-success mb-3">
                                        <i class="fas fa-download me-1"></i> Download Template
                                    </a>
                                    
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-sm">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Column</th>
                                                    <th>Description</th>
                                                    <th>Example</th>
                                                    <th>Required</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>insurance_company_id</td>
                                                    <td>Insurance Company ID</td>
                                                    <td>1</td>
                                                    <td>Yes</td>
                                                </tr>
                                                <tr>
                                                    <td>policy_number</td>
                                                    <td>Policy Number</td>
                                                    <td>POL123456</td>
                                                    <td>Yes</td>
                                                </tr>
                                                <tr>
                                                    <td>full_name</td>
                                                    <td>Customer Full Name</td>
                                                    <td>John Doe</td>
                                                    <td>Yes</td>
                                                </tr>
                                                <tr>
                                                    <td>gender</td>
                                                    <td>Gender (male/female/other)</td>
                                                    <td>male</td>
                                                    <td>Yes</td>
                                                </tr>
                                                <tr>
                                                    <td>date_of_birth</td>
                                                    <td>Date of Birth (YYYY-MM-DD)</td>
                                                    <td>1990-05-15</td>
                                                    <td>Yes</td>
                                                </tr>
                                                <tr>
                                                    <td>phone</td>
                                                    <td>Phone Number</td>
                                                    <td>9876543210</td>
                                                    <td>No</td>
                                                </tr>
                                                <tr>
                                                    <td>email</td>
                                                    <td>Email Address</td>
                                                    <td>john@example.com</td>
                                                    <td>No</td>
                                                </tr>
                                                <tr>
                                                    <td>address</td>
                                                    <td>Address</td>
                                                    <td>123 Street, City</td>
                                                    <td>No</td>
                                                </tr>
                                                <tr>
                                                    <td>city</td>
                                                    <td>City</td>
                                                    <td>Mumbai</td>
                                                    <td>No</td>
                                                </tr>
                                                <tr>
                                                    <td>state</td>
                                                    <td>State</td>
                                                    <td>Maharashtra</td>
                                                    <td>No</td>
                                                </tr>
                                                <tr>
                                                    <td>sum_insured</td>
                                                    <td>Sum Insured Amount</td>
                                                    <td>500000</td>
                                                    <td>No</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    
                                    <!-- Insurance Companies List -->
                                    <div class="mt-3">
                                        <h6>Available Insurance Companies:</h6>
                                        <ul class="list-group">
                                            <?php foreach ($insuranceCompanies as $company): ?>
                                            <li class="list-group-item d-flex justify-content-between">
                                                <span><?php echo htmlspecialchars($company['name']); ?></span>
                                                <span class="badge bg-primary">ID: <?php echo $company['id']; ?></span>
                                            </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function downloadTemplate() {
    // Create CSV content
    var csvContent = "insurance_company_id,policy_number,full_name,gender,date_of_birth,phone,email,address,city,state,nomine_name,relationship_with_nominee,policy_start_date,policy_end_date,sum_insured,ipd_coverage_limit,remaining_balance\n";
    csvContent += "1,POL123456,John Doe,male,1990-05-15,9876543210,john@example.com,123 Street,Mumbai,Maharashtra,Jane Doe,spouse,2024-01-01,2024-12-31,500000,500000,500000\n";
    
    // Create download link
    var blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    var url = URL.createObjectURL(blob);
    
    link.setAttribute('href', url);
    link.setAttribute('download', 'customer_import_template.csv');
    link.style.visibility = 'hidden';
    
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>

<?php include '../../includes/footer.php'; ?>