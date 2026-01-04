<?php
// modules/documents/view.php - View single document
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();

$documentId = $_GET['id'] ?? 0;
if (!$documentId) {
    header('Location: ../claims/index.php');
    exit();
}

// Fetch document
$stmt = $conn->prepare("
    SELECT d.*, c.claim_id, p.full_name as patient_name, u.full_name as uploaded_by_name 
    FROM documents d
    JOIN claims c ON d.claim_id = c.id
    JOIN customers p ON c.customer_id = p.id
    JOIN users u ON d.uploaded_by = u.id
    WHERE d.id = ?
");
$stmt->execute([$documentId]);
$document = $stmt->fetch();

if (!$document) {
    $_SESSION['error'] = 'Document not found';
    header('Location: ../claims/index.php');
    exit();
}

// Check access: hospital reps can only view documents of their hospital
$user = getCurrentUser();
if ($user['role'] === 'hospital_rep') {
    $stmt = $conn->prepare("SELECT hospital_id FROM claims WHERE id = ?");
    $stmt->execute([$document['claim_id']]);
    $claim = $stmt->fetch();
    if ($claim['hospital_id'] != $user['hospital_id']) {
        $_SESSION['error'] = 'Access denied';
        header('Location: ../claims/index.php');
        exit();
    }
}
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Document View</h1>
            <p class="text-muted mb-0">Claim: <?php echo $document['claim_id']; ?> - <?php echo htmlspecialchars($document['patient_name']); ?></p>
        </div>
        <div>
            <a href="../../assets/uploads/<?php echo $document['file_path']; ?>" download class="btn btn-success">
                <i class="fas fa-download me-1"></i> Download
            </a>
            <a href="../claims/view.php?id=<?php echo $document['claim_id']; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i> Back to Claim
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Document Preview</h5>
                </div>
                <div class="card-body">
                    <?php
                    $fileExt = pathinfo($document['file_path'], PATHINFO_EXTENSION);
                    if (in_array($fileExt, ['jpg', 'jpeg', 'png', 'gif'])): ?>
                        <img src="../../assets/uploads/<?php echo $document['file_path']; ?>" class="img-fluid" alt="Document">
                    <?php elseif ($fileExt === 'pdf'): ?>
                        <iframe src="../../assets/uploads/<?php echo $document['file_path']; ?>" width="100%" height="600px" style="border: none;"></iframe>
                    <?php else: ?>
                        <div class="alert alert-info">
                            <p><i class="fas fa-file me-2"></i>This document cannot be previewed in browser.</p>
                            <p>Please download the file to view it.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Document Details</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr>
                            <th>Document Type:</th>
                            <td><?php echo ucfirst(str_replace('_', ' ', $document['document_type'])); ?></td>
                        </tr>
                        <tr>
                            <th>File Name:</th>
                            <td><?php echo htmlspecialchars($document['file_name']); ?></td>
                        </tr>
                        <tr>
                            <th>File Size:</th>
                            <td><?php echo formatFileSize($document['file_size']); ?></td>
                        </tr>
                        <tr>
                            <th>File Type:</th>
                            <td><?php echo strtoupper($fileExt); ?></td>
                        </tr>
                        <tr>
                            <th>Uploaded By:</th>
                            <td><?php echo $document['uploaded_by_name']; ?></td>
                        </tr>
                        <tr>
                            <th>Uploaded At:</th>
                            <td><?php echo date('d/m/Y H:i', strtotime($document['uploaded_at'])); ?></td>
                        </tr>
                        <?php if ($document['description']): ?>
                        <tr>
                            <th>Description:</th>
                            <td><?php echo nl2br(htmlspecialchars($document['description'])); ?></td>
                        </tr>
                        <?php endif; ?>
                        
                        <?php if ($document['is_bill_document'] && $document['bill_amount']): ?>
                        <tr>
                            <th>Bill Amount:</th>
                            <td><strong><?php echo formatCurrency($document['bill_amount']); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        
                        <?php if ($document['verified_by']): ?>
                        <tr>
                            <th>Verified By:</th>
                            <td><?php echo $document['verified_by_name']; ?></td>
                        </tr>
                        <tr>
                            <th>Verified At:</th>
                            <td><?php echo date('d/m/Y H:i', strtotime($document['verified_at'])); ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
            
            <!-- Document Actions -->
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0">Actions</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="../../assets/uploads/<?php echo $document['file_path']; ?>" download class="btn btn-success">
                            <i class="fas fa-download me-1"></i> Download Document
                        </a>
                        <a href="upload.php?claim_id=<?php echo $document['claim_id']; ?>" class="btn btn-primary">
                            <i class="fas fa-upload me-1"></i> Upload Another Document
                        </a>
                        <a href="../claims/view.php?id=<?php echo $document['claim_id']; ?>" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-1"></i> Back to Claim
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>