<?php
// modules/hospitals/add.php - Add Hospital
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = $_POST['code'];
    $name = $_POST['name'];
    $type = $_POST['type'];
    $contact_person = $_POST['contact_person'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $address = $_POST['address'];
    $city = $_POST['city'];
    $state = $_POST['state'];
    $zip_code = $_POST['zip_code'];
    $is_empaneled = isset($_POST['is_empaneled']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Validate
    if (empty($code) || empty($name)) {
        $error = 'Code and Name are required';
    } else {
        // Check if code already exists
        $stmt = $conn->prepare("SELECT id FROM hospitals WHERE code = ? AND deleted_at IS NULL");
        $stmt->execute([$code]);
        if ($stmt->fetch()) {
            $error = 'Hospital code already exists';
        } else {
            // Insert
            $sql = "INSERT INTO hospitals (code, name, type, contact_person, email, phone, address, city, state, zip_code, is_empaneled, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            if ($stmt->execute([$code, $name, $type, $contact_person, $email, $phone, $address, $city, $state, $zip_code, $is_empaneled, $is_active])) {
                $success = 'Hospital added successfully';
                // Clear form
                $_POST = array();
            } else {
                $error = 'Failed to add hospital';
            }
        }
    }
}
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h4 class="mb-0">Add Hospital</h4>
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
                            <div class="col-md-6">
                                <label class="form-label">Hospital Code *</label>
                                <input type="text" name="code" class="form-control" value="<?php echo htmlspecialchars($_POST['code'] ?? ''); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Hospital Name *</label>
                                <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Type *</label>
                                <select name="type" class="form-select" required>
                                    <option value="">-- Select Type --</option>
                                    <option value="private" <?php echo ($_POST['type'] ?? '') === 'private' ? 'selected' : ''; ?>>Private</option>
                                    <option value="government" <?php echo ($_POST['type'] ?? '') === 'government' ? 'selected' : ''; ?>>Government</option>
                                    <option value="trust" <?php echo ($_POST['type'] ?? '') === 'trust' ? 'selected' : ''; ?>>Trust</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Contact Person</label>
                                <input type="text" name="contact_person" class="form-control" value="<?php echo htmlspecialchars($_POST['contact_person'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                            </div>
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
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input type="checkbox" name="is_empaneled" class="form-check-input" id="is_empaneled" <?php echo isset($_POST['is_empaneled']) && $_POST['is_empaneled'] ? 'checked' : 'checked'; ?>>
                                    <label class="form-check-label" for="is_empaneled">Empaneled</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?php echo isset($_POST['is_active']) && $_POST['is_active'] ? 'checked' : 'checked'; ?>>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="d-flex justify-content-between">
                                    <a href="index.php" class="btn btn-secondary">Back</a>
                                    <button type="submit" class="btn btn-primary">Save Hospital</button>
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