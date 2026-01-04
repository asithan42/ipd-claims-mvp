<?php
// modules/users/add.php - Add User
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

$error = '';
$success = '';

// Fetch hospitals for hospital_rep assignment
$hospitalsStmt = $conn->query("SELECT id, name FROM hospitals WHERE deleted_at IS NULL ORDER BY name");
$hospitals = $hospitalsStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username   = trim($_POST['username'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $full_name  = trim($_POST['full_name'] ?? '');
    $role       = $_POST['role'] ?? '';
    $hospital_id = $_POST['hospital_id'] !== '' ? (int) $_POST['hospital_id'] : null;
    $phone      = trim($_POST['phone'] ?? '');
    $password   = $_POST['password'] ?? '';
    $confirm    = $_POST['confirm_password'] ?? '';
    $is_active  = isset($_POST['is_active']) ? 1 : 0;

    // Basic validation
    if ($username === '' || $email === '' || $full_name === '' || $role === '') {
        $error = 'Username, Email, Full Name and Role are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'Password and confirmation do not match.';
    } elseif ($role === 'hospital_rep' && $hospital_id === null) {
        $error = 'Please select a hospital for Hospital Representative role.';
    } else {
        // Check username and email uniqueness
        $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $error = 'Username or email already exists.';
        } else {
            $passwordHash = password_hash($password, PASSWORD_BCRYPT);

            $sql = 'INSERT INTO users (username, email, password, full_name, role, hospital_id, phone, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
            $insert = $conn->prepare($sql);
            $params = [
                $username,
                $email,
                $passwordHash,
                $full_name,
                $role,
                $hospital_id,
                $phone,
                $is_active,
            ];

            if ($insert->execute($params)) {
                $newUserId = $conn->lastInsertId();
                // Log creation in audit logs
                logActivity($_SESSION['user_id'], 'CREATE_USER', 'users', $newUserId, null, json_encode(['username' => $username, 'role' => $role]));

                $success = 'User created successfully.';
                // Clear form
                $_POST = [];
            } else {
                $error = 'Failed to create user.';
            }
        }
    }
}
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-8 col-xl-6">
            <div class="card">
                <div class="card-header">
                    <h4 class="mb-0">Add User</h4>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                    <?php endif; ?>

                    <form method="POST" autocomplete="off">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Username *</label>
                                <input type="text" name="username" class="form-control" required
                                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Full Name *</label>
                                <input type="text" name="full_name" class="form-control" required
                                       value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email *</label>
                                <input type="email" name="email" class="form-control" required
                                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control"
                                       value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Role *</label>
                                <select name="role" id="role" class="form-select" required>
                                    <option value="">-- Select Role --</option>
                                    <?php foreach (ROLES as $roleKey => $roleLabel): ?>
                                        <option value="<?php echo $roleKey; ?>" <?php echo (($_POST['role'] ?? '') === $roleKey) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($roleLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Hospital (for Hospital Rep)</label>
                                <select name="hospital_id" id="hospital_id" class="form-select">
                                    <option value="">-- Not Applicable --</option>
                                    <?php foreach ($hospitals as $hospital): ?>
                                        <option value="<?php echo $hospital['id']; ?>" <?php echo (isset($_POST['hospital_id']) && $_POST['hospital_id'] == $hospital['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($hospital['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Password *</label>
                                <input type="password" name="password" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Confirm Password *</label>
                                <input type="password" name="confirm_password" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check mt-4">
                                    <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?php echo (isset($_POST['is_active']) ? 'checked' : 'checked'); ?>>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="d-flex justify-content-between mt-3">
                                    <a href="index.php" class="btn btn-secondary">Back to Users</a>
                                    <button type="submit" class="btn btn-primary">Create User</button>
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
