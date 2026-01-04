<?php
// modules/hospitals/index.php - Hospitals Management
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

// Fetch hospitals
$stmt = $conn->query("SELECT * FROM hospitals WHERE deleted_at IS NULL ORDER BY name");
$hospitals = $stmt->fetchAll();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Hospitals</h1>
        <a href="add.php" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> Add New
        </a>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Contact Person</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th>City</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($hospitals)): ?>
                        <tr>
                            <td colspan="10" class="text-center py-4">No hospitals found</td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($hospitals as $hospital): ?>
                        <tr>
                            <td><?php echo $hospital['id']; ?></td>
                            <td><?php echo htmlspecialchars($hospital['code']); ?></td>
                            <td><?php echo htmlspecialchars($hospital['name']); ?></td>
                            <td><?php echo ucfirst($hospital['type']); ?></td>
                            <td><?php echo htmlspecialchars($hospital['contact_person']); ?></td>
                            <td><?php echo htmlspecialchars($hospital['phone']); ?></td>
                            <td><?php echo htmlspecialchars($hospital['email']); ?></td>
                            <td><?php echo htmlspecialchars($hospital['city']); ?></td>
                            <td>
                                <span class="badge bg-<?php echo $hospital['is_active'] ? 'success' : 'danger'; ?>">
                                    <?php echo $hospital['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                                <?php if ($hospital['is_empaneled']): ?>
                                <span class="badge bg-info">Empaneled</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a href="edit.php?id=<?php echo $hospital['id']; ?>" class="btn btn-outline-primary">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="delete.php?id=<?php echo $hospital['id']; ?>" 
                                       class="btn btn-outline-danger" 
                                       onclick="return confirm('Are you sure you want to delete this hospital?')">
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