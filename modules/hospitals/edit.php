<?php
// modules/hospitals/edit.php - Edit Hospital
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

// Fetch hospital
$stmt = $conn->prepare("SELECT * FROM hospitals WHERE id = ? AND deleted_at IS NULL");
$stmt->execute([$id]);
$hospital = $stmt->fetch();

if (!$hospital) {
    $_SESSION['error'] = 'Hospital not found';
    header('Location: index.php');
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
        // Check if code already exists (excluding current)
        $stmt = $conn->prepare("SELECT id FROM hospitals WHERE code = ? AND id != ? AND deleted_at IS NULL");
        $stmt->execute([$code, $id]);
        if ($stmt->fetch()) {
            $error = 'Hospital code already exists';
        } else {
            // Update
            $sql = "UPDATE hospitals SET 
                    code = ?, name = ?, type = ?, contact_person = ?, email = ?, phone = ?, 
                    address = ?, city = ?, state = ?, zip_code = ?, is_empaneled = ?, is_active = ? 
                    WHERE id = ?";
            $stmt = $conn->prepare($sql);
            if ($stmt->execute([$code, $name, $type, $contact_person, $email, $phone, $address, $city, $state, $zip_code, $is_empaneled, $is_active, $id])) {
                $success = 'Hospital updated successfully';
                // Refresh hospital data
                $stmt = $conn->prepare("SELECT * FROM hospitals WHERE id = ?");
                $stmt->execute([$id]);
                $hospital = $stmt->fetch();
            } else {
                $error = 'Failed to update hospital';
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
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">Edit Hospital</h4>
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
                                <input type="text" name="code" class="form-control" value="<?php echo htmlspecialchars($hospital['code']); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Hospital Name *</label>
                                <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($hospital['name']); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Type *</label>
                                <select name="type" class="form-select" required>
                                    <option value="">-- Select Type --</option>
                                    <option value="private" <?php echo $hospital['type'] === 'private' ? 'selected' : ''; ?>>Private</option>
                                    <option value="government" <?php echo $hospital['type'] === 'government' ? 'selected' : ''; ?>>Government</option>
                                    <option value="trust" <?php echo $hospital['type'] === 'trust' ? 'selected' : ''; ?>>Trust</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Contact Person</label>
                                <input type="text" name="contact_person" class="form-control" value="<?php echo htmlspecialchars($hospital['contact_person']); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($hospital['email']); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($hospital['phone']); ?>">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control" rows="2"><?php echo htmlspecialchars($hospital['address']); ?></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">City</label>
                                <input type="text" name="city" class="form-control" value="<?php echo htmlspecialchars($hospital['city']); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">State</label>
                                <input type="text" name="state" class="form-control" value="<?php echo htmlspecialchars($hospital['state']); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ZIP Code</label>
                                <input type="text" name="zip_code" class="form-control" value="<?php echo htmlspecialchars($hospital['zip_code']); ?>">
                            </div>
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input type="checkbox" name="is_empaneled" class="form-check-input" id="is_empaneled" <?php echo $hospital['is_empaneled'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="is_empaneled">Empaneled</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?php echo $hospital['is_active'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="d-flex justify-content-between">
                                    <a href="index.php" class="btn btn-secondary">Back</a>
                                    <button type="submit" class="btn btn-primary">Update Hospital</button>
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