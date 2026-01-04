<?php
// modules/claims/add.php - Create new claim
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'claim_officer', 'claims_manager'])) {
    $_SESSION['error'] = 'You do not have permission to create claims';
    header('Location: index.php');
    exit();
}

$user = getCurrentUser();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $customerId = $_POST['customer_id'];
        $hospitalId = $_POST['hospital_id'];
        $admissionDate = $_POST['admission_date'];
        $diagnosis = $_POST['diagnosis'];
        $doctorName = $_POST['doctor_name'];
        
        // Get customer details
        $stmt = $conn->prepare("
            SELECT c.*, ic.id as insurance_company_id 
            FROM customers c
            JOIN insurance_companies ic ON c.insurance_company_id = ic.id
            WHERE c.id = ?
        ");
        $stmt->execute([$customerId]);
        $customer = $stmt->fetch();
        
        if (!$customer) {
            throw new Exception("Customer not found");
        }
        
        // Check eligibility
        $eligibility = checkEligibility($customerId, $admissionDate);
        
        // Generate claim ID
        $claimId = generateClaimId($customer['insurance_company_id']);
        

        
        // Insert claim
        $sql = "
            INSERT INTO claims (
                claim_id, customer_id, insurance_company_id, hospital_id,
                admission_date, diagnosis, doctor_name, status, current_stage,
                eligibility_status, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'NEW', '1. Patient Registration', ?, ?)
        ";
        
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            $claimId,
            $customerId,
            $customer['insurance_company_id'],
            $hospitalId,
            $admissionDate,
            $diagnosis,
            $doctorName,
            $eligibility['eligible'] ? 'eligible' : 'not_eligible',
            $user['id']
        ]);
        
        $newClaimId = $conn->lastInsertId();
        
        // Log status
        updateClaimStatus($newClaimId, 'NEW', 'Claim created', '1. Patient Registration');
        
        // Log activity
        logActivity($user['id'], 'CREATE_CLAIM', 'claims', $newClaimId, null, json_encode($_POST));
        
        $_SESSION['success'] = "Claim created successfully! Claim ID: {$claimId}";
        header('Location: view.php?id=' . $newClaimId);
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Get insurance companies, hospitals, customers (with NIC for search)
$insuranceCompanies = getInsuranceCompanies();
$hospitals = getHospitals();

// Get customers with additional search fields
$stmt = $conn->query("
    SELECT c.id, c.customer_id, c.full_name, c.nic, c.policy_number, c.insurance_company_id, ic.name as insurance_company_name
    FROM customers c
    JOIN insurance_companies ic ON c.insurance_company_id = ic.id
    WHERE c.is_active = 1 AND c.deleted_at IS NULL
    ORDER BY c.full_name
");
$customers = $stmt->fetchAll();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h4 class="mb-0"><i class="fas fa-file-medical me-2"></i> Create New Claim</h4>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>
                    
                    <form method="POST" id="claimForm">
                        <div class="row g-3">
                            <!-- Advanced Patient Search -->
                            <div class="col-md-12">
                                <label class="form-label">Search & Select Patient *</label>
                                <div class="input-group mb-2">
                                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                                    <input type="text" id="customerSearch" class="form-control" 
                                           placeholder="Search by Name, NIC, Policy No, Customer ID, or Insurance Company..." 
                                           autocomplete="off">
                                </div>
                                <select name="customer_id" class="form-select" required id="customerSelect">
                                    <option value="">-- Start typing to search --</option>
                                    <?php foreach ($customers as $customer): ?>
                                    <option value="<?php echo $customer['id']; ?>" 
                                            data-company="<?php echo $customer['insurance_company_id']; ?>"
                                            data-search="<?php echo strtolower($customer['customer_id'] . ' | ' . $customer['full_name'] . ' | ' . ($customer['nic'] ?? '') . ' | ' . $customer['policy_number'] . ' | ' . $customer['insurance_company_name']); ?>">
                                        <?php echo htmlspecialchars($customer['customer_id'] . ' - ' . $customer['full_name'] . ($customer['nic'] ? ' (NIC: ' . $customer['nic'] . ')' : '') . ' | Policy: ' . $customer['policy_number']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle"></i> Search supports: Customer ID, Name, NIC, Policy Number, Insurance Company
                                </small>
                            </div>
                            
                            <!-- Customer Information Card (Auto-filled) -->
                            <div class="col-12" id="customerInfoCard" style="display: none;">
                                <div class="card border-primary">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-user-circle me-2"></i>Patient Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <p class="mb-2"><strong>Patient Name:</strong> <span id="patientName">-</span></p>
                                                <p class="mb-2"><strong>Gender:</strong> <span id="patientGender">-</span></p>
                                                <p class="mb-0"><strong>Age:</strong> <span id="patientAge">-</span> years</p>
                                            </div>
                                            <div class="col-md-4">
                                                <p class="mb-2"><strong>Policy Number:</strong> <span id="policyNumber">-</span></p>
                                                <p class="mb-2"><strong>Insurance Company:</strong> <span id="insuranceCompany">-</span></p>
                                                <p class="mb-0"><strong>Policy Valid Until:</strong> <span id="policyEnd">-</span></p>
                                            </div>
                                            <div class="col-md-4">
                                                <p class="mb-2"><strong>Sum Insured:</strong> <span id="sumInsured">-</span></p>
                                                <p class="mb-2"><strong>IPD Coverage:</strong> <span id="ipdCoverage">-</span></p>
                                                <p class="mb-0"><strong>Remaining Balance:</strong> <span id="remainingBalance">-</span></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Eligibility Check Section -->
                            <div class="col-12">
                                <div class="card border-info">
                                    <div class="card-header">
                                        <h5 class="mb-0">Eligibility Check</h5>
                                    </div>
                                    <div class="card-body">
                                        <div id="eligibilityResult" class="text-center">
                                            <p class="text-muted">Select a patient to check eligibility</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Hospital Selection -->
                            <div class="col-md-6">
                                <label class="form-label">Hospital *</label>
                                <select name="hospital_id" class="form-select" required>
                                    <option value="">-- Select Hospital --</option>
                                    <?php foreach ($hospitals as $hospital): ?>
                                    <option value="<?php echo $hospital['id']; ?>">
                                        <?php echo htmlspecialchars($hospital['name'] . ' (' . $hospital['code'] . ')'); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <!-- Admission Details -->
                            <div class="col-md-6">
                                <label class="form-label">Admission Date *</label>
                                <input type="date" name="admission_date" class="form-control" required 
                                       value="<?php echo date('Y-m-d'); ?>">
                            </div>
                            
                            <!-- Medical Details -->
                            <div class="col-md-12">
                                <label class="form-label">Diagnosis *</label>
                                <textarea name="diagnosis" class="form-control" rows="3" required 
                                          placeholder="Enter diagnosis details..."></textarea>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Doctor Name</label>
                                <input type="text" name="doctor_name" class="form-control" 
                                       placeholder="Enter treating doctor's name">
                            </div>
                            
                            <!-- Buttons -->
                            <div class="col-12 mt-4">
                                <div class="d-flex justify-content-between">
                                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save me-1"></i> Create Claim
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Advanced search functionality
document.getElementById('customerSearch').addEventListener('input', function() {
    var searchTerm = this.value.toLowerCase();
    var customerSelect = document.getElementById('customerSelect');
    var options = customerSelect.options;
    var visibleCount = 0;
    
    for (var i = 1; i < options.length; i++) { // Start from 1 to skip first option
        var option = options[i];
        var searchData = option.getAttribute('data-search');
        
        if (searchData && searchData.includes(searchTerm)) {
            option.style.display = '';
            visibleCount++;
        } else {
            option.style.display = 'none';
        }
    }
    
    // Update placeholder based on results
    if (searchTerm === '') {
        options[0].text = '-- Start typing to search --';
    } else if (visibleCount === 0) {
        options[0].text = '-- No customers found --';
    } else {
        options[0].text = `-- Found ${visibleCount} customer(s) --`;
    }
});

// Customer selection handler
document.getElementById('customerSelect').addEventListener('change', function() {
    var customerId = this.value;
    
    if (customerId) {
        // Show loading state
        document.getElementById('eligibilityResult').innerHTML = '<p class="text-muted"><i class="fas fa-spinner fa-spin"></i> Loading customer details...</p>';
        
        // Fetch customer details and check eligibility
        fetch('<?php echo BASE_URL; ?>includes/ajax_customer.php?action=get_customer_details&id=' + customerId)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show customer info card
                    document.getElementById('customerInfoCard').style.display = 'block';
                    
                    // Fill customer details
                    document.getElementById('patientName').textContent = data.customer.full_name;
                    document.getElementById('patientGender').textContent = data.customer.gender.charAt(0).toUpperCase() + data.customer.gender.slice(1);
                    document.getElementById('patientAge').textContent = data.customer.age;
                    document.getElementById('policyNumber').textContent = data.customer.policy_number;
                    document.getElementById('insuranceCompany').textContent = data.customer.insurance_company;
                    document.getElementById('policyEnd').textContent = data.customer.policy_end_date;
                    document.getElementById('sumInsured').textContent = 'LKR ' + parseFloat(data.customer.sum_insured).toLocaleString('en-IN');
                    document.getElementById('ipdCoverage').textContent = 'LKR ' + parseFloat(data.customer.ipd_coverage_limit).toLocaleString('en-IN');
                    document.getElementById('remainingBalance').textContent = 'LKR ' + parseFloat(data.customer.remaining_balance).toLocaleString('en-IN');
                    
                    // Display eligibility
                    var eligibilityHtml = '';
                    if (data.eligible) {
                        eligibilityHtml = `
                            <div class="alert alert-success mb-0">
                                <h5><i class="fas fa-check-circle"></i> Patient is Eligible for IPD Claim</h5>
                                <p class="mb-2">The patient meets all eligibility criteria and can proceed with the claim.</p>
                                <ul class="mb-0">
                                    <li><strong>Coverage Available:</strong> LKR ${parseFloat(data.customer.remaining_balance).toLocaleString('en-IN')}</li>
                                    <li><strong>Policy Status:</strong> Active (Valid until ${data.customer.policy_end_date})</li>
                                </ul>
                            </div>
                        `;
                    } else {
                        eligibilityHtml = `
                            <div class="alert alert-danger mb-0">
                                <h5><i class="fas fa-times-circle"></i> Patient is Not Eligible</h5>
                                <p class="mb-2">The patient does not meet eligibility requirements:</p>
                                <ul class="mb-0">
                                    ${data.reasons.map(reason => `<li>${reason}</li>`).join('')}
                                </ul>
                            </div>
                        `;
                    }
                    document.getElementById('eligibilityResult').innerHTML = eligibilityHtml;
                } else {
                    document.getElementById('eligibilityResult').innerHTML = 
                        '<div class="alert alert-danger">Error loading customer details. Please try again.</div>';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('eligibilityResult').innerHTML = 
                    '<div class="alert alert-danger">Network error. Please check your connection and try again.</div>';
            });
    } else {
        // Hide customer info card
        document.getElementById('customerInfoCard').style.display = 'none';
        document.getElementById('eligibilityResult').innerHTML = 
            '<p class="text-muted">Select a patient to check eligibility</p>';
    }
});
</script>

<?php include '../../includes/footer.php'; ?>