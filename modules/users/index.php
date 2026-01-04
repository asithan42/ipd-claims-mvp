<?php
// modules/users/index.php - Users Management
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

// Only admin can manage users
if (!hasRole('admin')) {
    $_SESSION['error'] = 'You do not have permission to access this page';
    header('Location: ../../dashboard.php');
    exit();
}

// Handle activate/deactivate toggle
if (isset($_GET['toggle']) && ctype_digit($_GET['toggle'])) {
    $userId = (int) $_GET['toggle'];

    // Do not allow toggling your own active status
    if ($userId === (int) $_SESSION['user_id']) {
        $_SESSION['error'] = 'You cannot change your own active status';
        header('Location: index.php');
        exit();
    }

    $stmt = $conn->prepare('SELECT is_active FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $userRow = $stmt->fetch();

    if ($userRow) {
        $newStatus = $userRow['is_active'] ? 0 : 1;
        $update = $conn->prepare('UPDATE users SET is_active = ? WHERE id = ?');
        if ($update->execute([$newStatus, $userId])) {
            $_SESSION['success'] = 'User status updated successfully';
        } else {
            $_SESSION['error'] = 'Failed to update user status';
        }
    } else {
        $_SESSION['error'] = 'User not found';
    }

    header('Location: index.php');
    exit();
}

// Fetch users
$stmt = $conn->query('
    SELECT u.*, h.name AS hospital_name
    FROM users u
    LEFT JOIN hospitals h ON u.hospital_id = h.id
    ORDER BY u.role, u.full_name
');
$users = $stmt->fetchAll();
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Users</h1>
            <p class="text-muted mb-0">Manage application users, roles, and access.</p>
        </div>
        <a href="add.php" class="btn btn-primary">
            <i class="fas fa-user-plus me-1"></i> Add User
        </a>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Full Name</th>
                            <th>Role</th>
                            <th>Hospital</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Last Login</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">No users found.</td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($users as $userRow): ?>
                        <tr>
                            <td class="text-nowrap">
                                <strong><?php echo htmlspecialchars($userRow['username']); ?></strong>
                            </td>
                            <td><?php echo htmlspecialchars($userRow['full_name']); ?></td>
                            <td class="text-nowrap">
                                <?php echo ROLES[$userRow['role']] ?? ucfirst(str_replace('_', ' ', $userRow['role'])); ?>
                            </td>
                            <td><?php echo htmlspecialchars($userRow['hospital_name'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($userRow['email']); ?></td>
                            <td><?php echo htmlspecialchars($userRow['phone'] ?? ''); ?></td>
                            <td class="text-nowrap">
                                <?php echo $userRow['last_login'] ? date('d/m/Y H:i', strtotime($userRow['last_login'])) : 'Never'; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo $userRow['is_active'] ? 'success' : 'secondary'; ?>">
                                    <?php echo $userRow['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm" role="group">
                                    <!-- Future: Edit user details page -->
                                    <!-- <a href="edit.php?id=<?php echo $userRow['id']; ?>" class="btn btn-outline-primary">
                                        <i class="fas fa-edit"></i>
                                    </a> -->
                                    <?php if ($userRow['id'] !== $_SESSION['user_id']): ?>
                                    <a href="index.php?toggle=<?php echo $userRow['id']; ?>" 
                                       class="btn btn-outline-<?php echo $userRow['is_active'] ? 'secondary' : 'success'; ?>"
                                       onclick="return confirm('Are you sure you want to <?php echo $userRow['is_active'] ? 'deactivate' : 'activate'; ?> this user?');">
                                        <i class="fas fa-power-off"></i>
                                    </a>
                                    <?php endif; ?>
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
