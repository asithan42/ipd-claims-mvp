<?php
// modules/customers/add.php - Add Customer
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'data_admin'])) {
    $_SESSION['error'] = 'You do not have permission to access this page';
    header('Location: ../../dashboard.php');
    exit();
}

$error = '';
$success = '';

// Get insurance companies for dropdown
$insuranceCompanies = getInsuranceCompanies();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $insurance_company_id = $_POST['insurance_company_id'];
    $policy_number = $_POST['policy_number'];
    $full_name = $_POST['full_name'];
    $nic = $_POST['nic'] ?? '';
    $gender = $_POST['gender'];
    $date_of_birth = $_POST['date_of_birth'];
    $phone = $_POST['phone'];
    $email = $_POST['email'];
    $address = $_POST['address'];
    $city = $_POST['city'];
    $state = $_POST['state'];
    $nomine_name = $_POST['nomine_name'];
    $relationship_with_nominee = $_POST['relationship_with_nominee'];
    $policy_start_date = $_POST['policy_start_date'] ?: date('Y-m-d');
    $policy_end_date = $_POST['policy_end_date'] ?: date('Y-m-d', strtotime('+1 year'));
    $sum_insured = $_POST['sum_insured'] ?: 500000;
    $ipd_coverage_limit = $_POST['ipd_coverage_limit'] ?: 500000;
    $remaining_balance = $_POST['remaining_balance'] ?: 500000;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Validate
    if (empty($insurance_company_id) || empty($policy_number) || empty($full_name)) {
        $error = 'Insurance Company, Policy Number and Name are required';
    } else {
        // Check if policy number already exists for this insurance company
        $stmt = $conn->prepare("SELECT id FROM customers WHERE policy_number = ? AND insurance_company_id = ? AND deleted_at IS NULL");
        $stmt->execute([$policy_number, $insurance_company_id]);
        if ($stmt->fetch()) {
            $error = 'Policy number already exists for this insurance company';
        } 
        // Check if NIC already exists (if provided)
        elseif (!empty($nic)) {
            $stmt = $conn->prepare("SELECT id FROM customers WHERE nic = ? AND deleted_at IS NULL");
            $stmt->execute([$nic]);
            if ($stmt->fetch()) {
                $error = 'NIC number already exists in the system';
            }
        }
        
        if (!$error) {
            // Generate customer ID
            $customerId = generateCustomerId($insurance_company_id);
            
            // Calculate age
            $age = date_diff(date_create($date_of_birth), date_create('today'))->y;
            
            // Insert
            $sql = "INSERT INTO customers (
                customer_id, insurance_company_id, policy_number, full_name, nic, gender,
                date_of_birth, age, phone, email, address, city, state, zip_code, nomine_name,
                relationship_with_nominee, policy_start_date, policy_end_date,
                sum_insured, ipd_coverage_limit, remaining_balance, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $conn->prepare($sql);
            if ($stmt->execute([
                $customerId, $insurance_company_id, $policy_number, $full_name, $nic, $gender,
                $date_of_birth, $age, $phone, $email, $address, $city, $state,
                $_POST['zip_code'] ?? '', $nomine_name, $relationship_with_nominee, $policy_start_date,
                $policy_end_date, $sum_insured, $ipd_coverage_limit,
                $remaining_balance, $is_active
            ])) {
                $success = "Customer added successfully! Customer ID: {$customerId}";
                // Clear form
                $_POST = array();
            } else {
                $error = 'Failed to add customer';
            }
        }
    }
}
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card">
                <div class="card-header">
                    <h4 class="mb-0">Add New Customer</h4>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="row g-3">
                            <!-- Insurance Company -->
                            <div class="col-md-6">
                                <label class="form-label">Insurance Company *</label>
                                <select name="insurance_company_id" class="form-select" required>
                                    <option value="">-- Select Insurance Company --</option>
                                    <?php foreach ($insuranceCompanies as $company): ?>
                                    <option value="<?php echo $company['id']; ?>" <?php echo ($_POST['insurance_company_id'] ?? '') == $company['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($company['name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Policy Number *</label>
                                <input type="text" name="policy_number" class="form-control" value="<?php echo htmlspecialchars($_POST['policy_number'] ?? ''); ?>" required>
                            </div>
                            
                            <!-- Personal Details -->
                            <div class="col-md-8">
                                <label class="form-label">Full Name *</label>
                                <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>" required>
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">NIC (National ID)</label>
                                <input type="text" name="nic" class="form-control" 
                                       value="<?php echo htmlspecialchars($_POST['nic'] ?? ''); ?>" 
                                       placeholder="e.g., 123456789V">
                                <small class="text-muted">Optional, but recommended</small>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Gender *</label>
                                <select name="gender" class="form-select" required>
                                    <option value="">-- Select Gender --</option>
                                    <option value="male" <?php echo ($_POST['gender'] ?? '') === 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo ($_POST['gender'] ?? '') === 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other" <?php echo ($_POST['gender'] ?? '') === 'other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Date of Birth *</label>
                                <input type="date" name="date_of_birth" class="form-control" value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? ''); ?>" required>
                            </div>
                            
                            <!-- Contact Details -->
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                            </div>
                            
                            <!-- Address -->
                            <div class="col-md-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control" rows="2"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">City</label>
                                <input type="text" name="city" class="form-control" value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">State</label>
                                <input type="text" name="state" class="form-control" value="<?php echo htmlspecialchars($_POST['state'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">ZIP Code</label>
                                <input type="text" name="zip_code" class="form-control" value="<?php echo htmlspecialchars($_POST['zip_code'] ?? ''); ?>">
                            </div>
                            
                            <!-- Nominee Details -->
                            <div class="col-md-6">
                                <label class="form-label">Nominee Name</label>
                                <input type="text" name="nomine_name" class="form-control" value="<?php echo htmlspecialchars($_POST['nomine_name'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Relationship with Nominee</label>
                                <input type="text" name="relationship_with_nominee" class="form-control" value="<?php echo htmlspecialchars($_POST['relationship_with_nominee'] ?? ''); ?>">
                            </div>
                            
                            <!-- Policy Details -->
                            <div class="col-md-4">
                                <label class="form-label">Policy Start Date</label>
                                <input type="date" name="policy_start_date" class="form-control" value="<?php echo htmlspecialchars($_POST['policy_start_date'] ?? date('Y-m-d')); ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">Policy End Date</label>
                                <input type="date" name="policy_end_date" class="form-control" value="<?php echo htmlspecialchars($_POST['policy_end_date'] ?? date('Y-m-d', strtotime('+1 year'))); ?>">
                            </div>
                            
                            <!-- Financial Details -->
                            <div class="col-md-4">
                                <label class="form-label">Sum Insured</label>
                                <input type="number" name="sum_insured" class="form-control" step="0.01" value="<?php echo htmlspecialchars($_POST['sum_insured'] ?? '500000'); ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">IPD Coverage Limit</label>
                                <input type="number" name="ipd_coverage_limit" class="form-control" step="0.01" value="<?php echo htmlspecialchars($_POST['ipd_coverage_limit'] ?? '500000'); ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">Remaining Balance</label>
                                <input type="number" name="remaining_balance" class="form-control" step="0.01" value="<?php echo htmlspecialchars($_POST['remaining_balance'] ?? '500000'); ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <div class="form-check mt-4">
                                    <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?php echo isset($_POST['is_active']) && $_POST['is_active'] ? 'checked' : 'checked'; ?>>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                            
                            <!-- Buttons -->
                            <div class="col-12 mt-4">
                                <div class="d-flex justify-content-between">
                                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save me-1"></i> Save Customer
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

<?php include '../../includes/footer.php'; ?>