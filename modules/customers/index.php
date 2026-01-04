<?php
// modules/customers/index.php - Customers Management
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

// Fetch customers with insurance company name
$stmt = $conn->query("
    SELECT c.*, ic.name as insurance_company_name 
    FROM customers c
    LEFT JOIN insurance_companies ic ON c.insurance_company_id = ic.id
    WHERE c.deleted_at IS NULL 
    ORDER BY c.created_at DESC
");
$customers = $stmt->fetchAll();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Customers</h1>
        <div>
            <a href="import.php" class="btn btn-info me-2">
                <i class="fas fa-file-import me-1"></i> Import
            </a>
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-plus me-1"></i> Add New
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Customer ID</th>
                            <th>Name</th>
                            <th>Insurance Company</th>
                            <th>Policy Number</th>
                            <th>Gender</th>
                            <th>Date of Birth</th>
                            <th>Phone</th>
                            <th>Sum Insured</th>
                            <th>Balance</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($customers)): ?>
                        <tr>
                            <td colspan="11" class="text-center py-4">No customers found</td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($customers as $customer): ?>
                        <tr>
                            <td><?php echo $customer['customer_id']; ?></td>
                            <td><?php echo htmlspecialchars($customer['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($customer['insurance_company_name']); ?></td>
                            <td><?php echo htmlspecialchars($customer['policy_number']); ?></td>
                            <td><?php echo ucfirst($customer['gender']); ?></td>
                            <td><?php echo formatDate($customer['date_of_birth']); ?></td>
                            <td><?php echo htmlspecialchars($customer['phone']); ?></td>
                            <td><?php echo formatCurrency($customer['sum_insured']); ?></td>
                            <td><?php echo formatCurrency($customer['remaining_balance']); ?></td>
                            <td>
                                <span class="badge bg-<?php echo $customer['is_active'] ? 'success' : 'danger'; ?>">
                                    <?php echo $customer['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a href="edit.php?id=<?php echo $customer['id']; ?>" class="btn btn-outline-primary">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="delete.php?id=<?php echo $customer['id']; ?>" 
                                       class="btn btn-outline-danger" 
                                       onclick="return confirm('Are you sure you want to delete this customer?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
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