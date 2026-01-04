<?php
// modules/customers/edit.php - Edit Customer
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

$id = $_GET['id'] ?? 0;
if (!$id) {
    header('Location: index.php');
    exit();
}

// Fetch customer
$stmt = $conn->prepare("
    SELECT c.*, ic.name as insurance_company_name 
    FROM customers c
    LEFT JOIN insurance_companies ic ON c.insurance_company_id = ic.id
    WHERE c.id = ? AND c.deleted_at IS NULL
");
$stmt->execute([$id]);
$customer = $stmt->fetch();

if (!$customer) {
    $_SESSION['error'] = 'Customer not found';
    header('Location: index.php');
    exit();
}

$error = '';
$success = '';

// Get insurance companies for dropdown
$insuranceCompanies = getInsuranceCompanies();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $policy_number = $_POST['policy_number'];
    $full_name = $_POST['full_name'];
    $gender = $_POST['gender'];
    $date_of_birth = $_POST['date_of_birth'];
    $phone = $_POST['phone'];
    $email = $_POST['email'];
    $address = $_POST['address'];
    $city = $_POST['city'];
    $state = $_POST['state'];
    $nomine_name = $_POST['nomine_name'];
    $relationship_with_nominee = $_POST['relationship_with_nominee'];
    $policy_start_date = $_POST['policy_start_date'];
    $policy_end_date = $_POST['policy_end_date'];
    $sum_insured = $_POST['sum_insured'];
    $ipd_coverage_limit = $_POST['ipd_coverage_limit'];
    $remaining_balance = $_POST['remaining_balance'];
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Validate
    if (empty($policy_number) || empty($full_name)) {
        $error = 'Policy Number and Name are required';
    } else {
        // Check if policy number already exists for this insurance company (excluding current)
        $stmt = $conn->prepare("SELECT id FROM customers WHERE policy_number = ? AND insurance_company_id = ? AND id != ? AND deleted_at IS NULL");
        $stmt->execute([$policy_number, $customer['insurance_company_id'], $id]);
        if ($stmt->fetch()) {
            $error = 'Policy number already exists for this insurance company';
        } else {
            // Calculate age
            $age = date_diff(date_create($date_of_birth), date_create('today'))->y;
            
            // Update
            $sql = "UPDATE customers SET 
                    policy_number = ?, full_name = ?, gender = ?, date_of_birth = ?, age = ?,
                    phone = ?, email = ?, address = ?, city = ?, state = ?, nomine_name = ?,
                    relationship_with_nominee = ?, policy_start_date = ?, policy_end_date = ?,
                    sum_insured = ?, ipd_coverage_limit = ?, remaining_balance = ?, is_active = ?
                    WHERE id = ?";
            
            $stmt = $conn->prepare($sql);
            if ($stmt->execute([
                $policy_number, $full_name, $gender, $date_of_birth, $age,
                $phone, $email, $address, $city, $state, $nomine_name,
                $relationship_with_nominee, $policy_start_date, $policy_end_date,
                $sum_insured, $ipd_coverage_limit, $remaining_balance, $is_active, $id
            ])) {
                $success = 'Customer updated successfully';
                // Refresh customer data
                $stmt = $conn->prepare("SELECT * FROM customers WHERE id = ?");
                $stmt->execute([$id]);
                $customer = $stmt->fetch();
            } else {
                $error = 'Failed to update customer';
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
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">Edit Customer: <?php echo htmlspecialchars($customer['full_name']); ?></h4>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                    <?php endif; ?>
                    
                    <div class="alert alert-info mb-4">
                        <strong>Customer ID:</strong> <?php echo $customer['customer_id']; ?><br>
                        <strong>Insurance Company:</strong> <?php echo htmlspecialchars($customer['insurance_company_name']); ?>
                    </div>

                    <form method="POST">
                        <div class="row g-3">
                            <!-- Read-only fields -->
                            <div class="col-md-6">
                                <label class="form-label">Customer ID</label>
                                <input type="text" class="form-control" value="<?php echo $customer['customer_id']; ?>" readonly>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Insurance Company</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($customer['insurance_company_name']); ?>" readonly>
                            </div>
                            
                            <!-- Editable fields -->
                            <div class="col-md-6">
                                <label class="form-label">Policy Number *</label>
                                <input type="text" name="policy_number" class="form-control" value="<?php echo htmlspecialchars($customer['policy_number']); ?>" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Full Name *</label>
                                <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($customer['full_name']); ?>" required>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Gender *</label>
                                <select name="gender" class="form-select" required>
                                    <option value="male" <?php echo $customer['gender'] === 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo $customer['gender'] === 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other" <?php echo $customer['gender'] === 'other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Date of Birth *</label>
                                <input type="date" name="date_of_birth" class="form-control" value="<?php echo $customer['date_of_birth']; ?>" required>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Age</label>
                                <input type="text" class="form-control" value="<?php echo $customer['age']; ?>" readonly>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
                                <div class="form-check mt-2">
                                    <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?php echo $customer['is_active'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                            
                            <!-- Contact Details -->
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($customer['phone']); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($customer['email']); ?>">
                            </div>
                            
                            <!-- Address -->
                            <div class="col-md-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control" rows="2"><?php echo htmlspecialchars($customer['address']); ?></textarea>
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">City</label>
                                <input type="text" name="city" class="form-control" value="<?php echo htmlspecialchars($customer['city']); ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">State</label>
                                <input type="text" name="state" class="form-control" value="<?php echo htmlspecialchars($customer['state']); ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">ZIP Code</label>
                                <input type="text" name="zip_code" class="form-control" value="<?php echo htmlspecialchars($customer['zip_code']); ?>">
                            </div>
                            
                            <!-- Nominee Details -->
                            <div class="col-md-6">
                                <label class="form-label">Nominee Name</label>
                                <input type="text" name="nomine_name" class="form-control" value="<?php echo htmlspecialchars($customer['nomine_name']); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Relationship with Nominee</label>
                                <input type="text" name="relationship_with_nominee" class="form-control" value="<?php echo htmlspecialchars($customer['relationship_with_nominee']); ?>">
                            </div>
                            
                            <!-- Policy Details -->
                            <div class="col-md-4">
                                <label class="form-label">Policy Start Date</label>
                                <input type="date" name="policy_start_date" class="form-control" value="<?php echo $customer['policy_start_date']; ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">Policy End Date</label>
                                <input type="date" name="policy_end_date" class="form-control" value="<?php echo $customer['policy_end_date']; ?>">
                            </div>
                            
                            <!-- Financial Details -->
                            <div class="col-md-4">
                                <label class="form-label">Sum Insured</label>
                                <input type="number" name="sum_insured" class="form-control" step="0.01" value="<?php echo $customer['sum_insured']; ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">IPD Coverage Limit</label>
                                <input type="number" name="ipd_coverage_limit" class="form-control" step="0.01" value="<?php echo $customer['ipd_coverage_limit']; ?>">
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">Remaining Balance</label>
                                <input type="number" name="remaining_balance" class="form-control" step="0.01" value="<?php echo $customer['remaining_balance']; ?>">
                            </div>
                            
                            <!-- Buttons -->
                            <div class="col-12 mt-4">
                                <div class="d-flex justify-content-between">
                                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save me-1"></i> Update Customer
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