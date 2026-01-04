<?php
// modules/claim_statuses/workflow_config.php - Workflow configuration management
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permissions
if (!hasAnyRole(['admin', 'data_admin'])) {
    $_SESSION['error'] = 'You do not have permission to manage workflow configuration';
    header('Location: ../../dashboard.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        try {
            $user = getCurrentUser();
            
            if ($_POST['action'] === 'add_transition') {
                $from_status = trim($_POST['from_status']);
                $to_status = trim($_POST['to_status']);
                $role = trim($_POST['role']);
                
                // Validate input
                if (empty($from_status) || empty($to_status) || empty($role)) {
                    throw new Exception("All fields are required");
                }
                
                // Check if transition already exists
                $stmt = $conn->prepare("SELECT id FROM workflow_transitions WHERE from_status = ? AND to_status = ?");
                $stmt->execute([$from_status, $to_status]);
                if ($stmt->fetch()) {
                    throw new Exception("Transition from {$from_status} to {$to_status} already exists");
                }
                
                // Insert new transition
                $stmt = $conn->prepare("INSERT INTO workflow_transitions (from_status, to_status, allowed_role, created_by) VALUES (?, ?, ?, ?)");
                $stmt->execute([$from_status, $to_status, $role, $user['id']]);
                
                $success = "Workflow transition added successfully";
                
                // Log activity
                logActivity($user['id'], 'ADD_WORKFLOW_TRANSITION', 'workflow_transitions', $conn->lastInsertId(), null, json_encode($_POST));
                
            } elseif ($_POST['action'] === 'delete_transition') {
                $id = (int)$_POST['id'];
                
                // Delete transition
                $stmt = $conn->prepare("DELETE FROM workflow_transitions WHERE id = ?");
                $stmt->execute([$id]);
                
                $success = "Workflow transition deleted successfully";
                
                // Log activity
                logActivity($user['id'], 'DELETE_WORKFLOW_TRANSITION', 'workflow_transitions', $id, null, json_encode($_POST));
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

// Get all statuses
$stmt = $conn->query("SELECT code, name FROM claim_statuses ORDER BY name");
$allStatuses = $stmt->fetchAll();

// Get all workflow transitions
$stmt = $conn->query("
    SELECT wt.*, 
           fs.name as from_status_name, 
           ts.name as to_status_name,
           u.full_name as created_by_name
    FROM workflow_transitions wt
    LEFT JOIN claim_statuses fs ON wt.from_status = fs.code
    LEFT JOIN claim_statuses ts ON wt.to_status = ts.code
    LEFT JOIN users u ON wt.created_by = u.id
    ORDER BY fs.name, ts.name
");
$workflowTransitions = $stmt->fetchAll();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h4 class="mb-0">Workflow Configuration</h4>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>
                    
                    <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                    <?php endif; ?>
                    
                    <div class="mb-4">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTransitionModal">
                            <i class="fas fa-plus me-1"></i> Add New Transition
                        </button>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>From Status</th>
                                    <th>To Status</th>
                                    <th>Allowed Role</th>
                                    <th>Created By</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($workflowTransitions as $transition): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($transition['from_status_name'] ?? $transition['from_status']); ?></td>
                                    <td><?php echo htmlspecialchars($transition['to_status_name'] ?? $transition['to_status']); ?></td>
                                    <td><?php echo htmlspecialchars($transition['allowed_role']); ?></td>
                                    <td><?php echo htmlspecialchars($transition['created_by_name'] ?? 'System'); ?></td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-danger" 
                                                onclick="deleteTransition(<?php echo $transition['id']; ?>, '<?php echo addslashes($transition['from_status_name'] ?? $transition['from_status']); ?>', '<?php echo addslashes($transition['to_status_name'] ?? $transition['to_status']); ?>')"
                                                title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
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

<!-- Add Transition Modal -->
<div class="modal fade" id="addTransitionModal" tabindex="-1" aria-labelledby="addTransitionModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="addTransitionModalLabel">Add New Workflow Transition</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_transition">
                    
                    <div class="mb-3">
                        <label class="form-label">From Status *</label>
                        <select name="from_status" class="form-select" required>
                            <option value="">-- Select Status --</option>
                            <?php foreach ($allStatuses as $status): ?>
                            <option value="<?php echo htmlspecialchars($status['code']); ?>"><?php echo htmlspecialchars($status['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">To Status *</label>
                        <select name="to_status" class="form-select" required>
                            <option value="">-- Select Status --</option>
                            <?php foreach ($allStatuses as $status): ?>
                            <option value="<?php echo htmlspecialchars($status['code']); ?>"><?php echo htmlspecialchars($status['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Allowed Role *</label>
                        <select name="role" class="form-select" required>
                            <option value="">-- Select Role --</option>
                            <option value="admin">System Administrator</option>
                            <option value="claim_officer">Claim Officer</option>
                            <option value="medical_officer">Medical Officer</option>
                            <option value="claims_manager">Claims Manager</option>
                            <option value="hospital_rep">Hospital Representative</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Transition</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteTransition(id, fromStatus, toStatus) {
    if (confirm(`Are you sure you want to delete the transition from "${fromStatus}" to "${toStatus}"? This cannot be undone.`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_transition">
            <input type="hidden" name="id" value="${id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php include '../../includes/footer.php'; ?>