<?php
// modules/claim_statuses/manage.php - Manage claim statuses
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'data_admin'])) {
    $_SESSION['error'] = 'You do not have permission to manage claim statuses';
    header('Location: ../../dashboard.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        try {
            $user = getCurrentUser();
            
            if ($_POST['action'] === 'add') {
                $code = trim($_POST['code']);
                $name = trim($_POST['name']);
                $description = trim($_POST['description']);
                
                // Validate input
                if (empty($code) || empty($name)) {
                    throw new Exception("Code and Name are required");
                }
                
                // Check if code already exists
                $stmt = $conn->prepare("SELECT id FROM claim_statuses WHERE code = ?");
                $stmt->execute([$code]);
                if ($stmt->fetch()) {
                    throw new Exception("Status code already exists");
                }
                
                // Insert new status
                $stmt = $conn->prepare("INSERT INTO claim_statuses (code, name, description, created_by) VALUES (?, ?, ?, ?)");
                $stmt->execute([$code, $name, $description, $user['id']]);
                
                $success = "Claim status added successfully";
                
                // Log activity
                logActivity($user['id'], 'ADD_CLAIM_STATUS', 'claim_statuses', $conn->lastInsertId(), null, json_encode($_POST));
                
            } elseif ($_POST['action'] === 'update') {
                $id = (int)$_POST['id'];
                $name = trim($_POST['name']);
                $description = trim($_POST['description']);
                
                // Validate input
                if (empty($name)) {
                    throw new Exception("Name is required");
                }
                
                // Update status
                $stmt = $conn->prepare("UPDATE claim_statuses SET name = ?, description = ? WHERE id = ?");
                $stmt->execute([$name, $description, $id]);
                
                $success = "Claim status updated successfully";
                
                // Log activity
                logActivity($user['id'], 'UPDATE_CLAIM_STATUS', 'claim_statuses', $id, null, json_encode($_POST));
                
            } elseif ($_POST['action'] === 'delete') {
                $id = (int)$_POST['id'];
                
                // Check if status is in use
                $stmt = $conn->prepare("SELECT COUNT(*) FROM claims WHERE status = (SELECT code FROM claim_statuses WHERE id = ?)");
                $stmt->execute([$id]);
                if ($stmt->fetchColumn() > 0) {
                    throw new Exception("Cannot delete status that is currently in use by claims");
                }
                
                // Delete status
                $stmt = $conn->prepare("DELETE FROM claim_statuses WHERE id = ?");
                $stmt->execute([$id]);
                
                $success = "Claim status deleted successfully";
                
                // Log activity
                logActivity($user['id'], 'DELETE_CLAIM_STATUS', 'claim_statuses', $id, null, json_encode($_POST));
                
            } elseif ($_POST['action'] === 'toggle') {
                $id = (int)$_POST['id'];
                
                // Toggle active status
                $stmt = $conn->prepare("UPDATE claim_statuses SET is_active = NOT is_active WHERE id = ?");
                $stmt->execute([$id]);
                
                $success = "Claim status updated successfully";
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

// Get all claim statuses
$stmt = $conn->query("SELECT cs.*, u.full_name as created_by_name FROM claim_statuses cs LEFT JOIN users u ON cs.created_by = u.id ORDER BY cs.name");
$claimStatuses = $stmt->fetchAll();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h4 class="mb-0">Manage Claim Statuses</h4>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>
                    
                    <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                    <?php endif; ?>
                    
                    <div class="mb-4">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStatusModal">
                            <i class="fas fa-plus me-1"></i> Add New Status
                        </button>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Name</th>
                                    <th>Description</th>
                                    <th>Created By</th>
                                    <th>Created At</th>
                                    <th>Active</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($claimStatuses as $status): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($status['code']); ?></td>
                                    <td><?php echo htmlspecialchars($status['name']); ?></td>
                                    <td><?php echo htmlspecialchars($status['description']); ?></td>
                                    <td><?php echo htmlspecialchars($status['created_by_name'] ?? 'System'); ?></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($status['created_at'])); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $status['is_active'] ? 'success' : 'danger'; ?>">
                                            <?php echo $status['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group">
                                            <button type="button" class="btn btn-sm btn-outline-primary" 
                                                    onclick="editStatus(<?php echo $status['id']; ?>, '<?php echo addslashes($status['code']); ?>', '<?php echo addslashes($status['name']); ?>', '<?php echo addslashes($status['description']); ?>')"
                                                    title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-info" 
                                                    onclick="toggleStatus(<?php echo $status['id']; ?>)"
                                                    title="Toggle Active">
                                                <i class="fas fa-<?php echo $status['is_active'] ? 'times' : 'check'; ?>"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger" 
                                                    onclick="deleteStatus(<?php echo $status['id']; ?>, '<?php echo addslashes($status['name']); ?>')"
                                                    title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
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
</div>

<!-- Add Status Modal -->
<div class="modal fade" id="addStatusModal" tabindex="-1" aria-labelledby="addStatusModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="addStatusModalLabel">Add New Claim Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="mb-3">
                        <label class="form-label">Status Code *</label>
                        <input type="text" name="code" class="form-control" required 
                               placeholder="e.g., NEW, CLAIMS_OFFICER_REVIEW"
                               pattern="[A-Z_0-9]+"
                               title="Only uppercase letters, numbers, and underscores allowed">
                        <div class="form-text">Use uppercase letters, numbers, and underscores only (e.g., CLAIMS_OFFICER_REVIEW)</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Display Name *</label>
                        <input type="text" name="name" class="form-control" required 
                               placeholder="e.g., Claims Officer Review">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3" 
                                  placeholder="Brief description of this status"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Status Modal -->
<div class="modal fade" id="editStatusModal" tabindex="-1" aria-labelledby="editStatusModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="editStatusModalLabel">Edit Claim Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="edit_status_id" value="">
                    
                    <div class="mb-3">
                        <label class="form-label">Status Code</label>
                        <input type="text" class="form-control" id="edit_status_code" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Display Name *</label>
                        <input type="text" name="name" class="form-control" id="edit_status_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" id="edit_status_description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editStatus(id, code, name, description) {
    document.getElementById('edit_status_id').value = id;
    document.getElementById('edit_status_code').value = code;
    document.getElementById('edit_status_name').value = name;
    document.getElementById('edit_status_description').value = description;
    new bootstrap.Modal(document.getElementById('editStatusModal')).show();
}

function toggleStatus(id) {
    if (confirm('Are you sure you want to toggle the active status?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="id" value="${id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function deleteStatus(id, name) {
    if (confirm(`Are you sure you want to delete the status "${name}"? This cannot be undone.`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="${id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php include '../../includes/footer.php'; ?>