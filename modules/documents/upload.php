<?php
// modules/documents/upload.php - Document upload
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

requireLogin();
$user = getCurrentUser();

$claimId = $_GET['claim_id'] ?? 0;
$error = '';
$success = '';

if ($claimId) {
    // Get claim details to verify access
    $stmt = $conn->prepare("SELECT * FROM claims WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$claimId]);
    $claim = $stmt->fetch();
    
    if (!$claim) {
        $_SESSION['error'] = 'Claim not found';
        header('Location: ../claims/index.php');
        exit();
    }
    
    // Check hospital access
    if ($user['role'] === 'hospital_rep' && $claim['hospital_id'] != $user['hospital_id']) {
        $_SESSION['error'] = 'Access denied';
        header('Location: ../claims/index.php');
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $claimId = $_POST['claim_id'];
    $documentType = $_POST['document_type'];
    $description = $_POST['description'];
    $billAmount = null;
    $isBillDocument = 0;
    
    // Check if document type is 'bill' and get bill amount
    if ($documentType === 'bill') {
        $billAmount = $_POST['bill_amount'] ?? null;
        if ($billAmount !== null && $billAmount !== '') {
            $billAmount = floatval($billAmount);
            $isBillDocument = 1;
        } else {
            $error = 'Bill amount is required for bill documents';
        }
    }
    
    // Validate file upload
    if (isset($_FILES['document_file']) && $_FILES['document_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['document_file'];
        $validationErrors = validateFileUpload($file);
        
        if (empty($validationErrors)) {
            // Create upload directory if not exists
            $uploadDir = UPLOAD_PATH . date('Y/m/');
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            // Generate unique filename
            $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $fileName = uniqid() . '_' . preg_replace('/[^a-z0-9\.]/i', '_', $file['name']);
            $filePath = date('Y/m/') . $fileName;
            $fullPath = $uploadDir . $fileName;
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $fullPath)) {
                try {
                    $conn->beginTransaction();
                    
                    // Insert document record
                    $sql = "
                        INSERT INTO documents 
                        (claim_id, document_type, file_name, file_path, file_size, file_type, uploaded_by, description, bill_amount, is_bill_document) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ";
                    
                    $stmt = $conn->prepare($sql);
                    $stmt->execute([
                        $claimId,
                        $documentType,
                        $file['name'],
                        $filePath,
                        $file['size'],
                        $fileExt,
                        $user['id'],
                        $description,
                        $billAmount,
                        $isBillDocument
                    ]);
                    
                    $documentId = $conn->lastInsertId();
                    
                    // If this is hospital upload and first document, update claim status
                    if ($user['role'] === 'hospital_rep') {
                        // Log document upload in history without changing status
                        $historyStmt = $conn->prepare("
                            INSERT INTO claim_status_history 
                            (claim_id, from_status, to_status, stage_changed, changed_by, notes, ip_address) 
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        $historyStmt->execute([
                            $claimId,
                            'AWAITING_HOSPITAL_DOCUMENTS',
                            'AWAITING_HOSPITAL_DOCUMENTS',
                            '5. Hospital Upload Bills, DC, Lab Reports & Support Document',
                            $user['id'],
                            'Hospital uploaded documents',
                            $_SERVER['REMOTE_ADDR']
                        ]);
                    }
                    
                    // Log activity
                    logActivity($user['id'], 'UPLOAD_DOCUMENT', 'documents', $documentId, null, json_encode([
                        'claim_id' => $claimId,
                        'document_type' => $documentType,
                        'file_name' => $file['name']
                    ]));
                    
                    $conn->commit();
                    
                    $success = 'Document uploaded successfully!';
                    if ($user['role'] === 'hospital_rep') {
                        $success .= ' Document has been uploaded. Status remains as Awaiting Hospital Documents.';
                    }
                    
                } catch (Exception $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    // Delete uploaded file if database error
                    if (file_exists($fullPath)) {
                        unlink($fullPath);
                    }
                    $error = 'Database error: ' . $e->getMessage();
                }
            } else {
                $error = 'Failed to move uploaded file';
            }
        } else {
            $error = implode('<br>', $validationErrors);
        }
    } else {
        $error = 'Please select a file to upload';
    }
}

// Get claims for dropdown (hospital reps only see their hospital claims)
if ($user['role'] === 'hospital_rep') {
    $stmt = $conn->prepare("
        SELECT c.id, c.claim_id, p.full_name as patient_name 
        FROM claims c
        JOIN customers p ON c.customer_id = p.id
        WHERE c.hospital_id = ? AND c.deleted_at IS NULL
        ORDER BY c.created_at DESC
    ");
    $stmt->execute([$user['hospital_id']]);
    $claims = $stmt->fetchAll();
} else {
    $stmt = $conn->query("
        SELECT c.id, c.claim_id, p.full_name as patient_name 
        FROM claims c
        JOIN customers p ON c.customer_id = p.id
        WHERE c.deleted_at IS NULL
        ORDER BY c.created_at DESC
    ");
    $claims = $stmt->fetchAll();
}
?>
<?php include '../../includes/header.php'; ?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fas fa-upload me-2"></i> Upload Document</h4>
                </div>
                <div class="card-body">
                    <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                    <?php endif; ?>
                    
                    <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    
                    <form method="POST" enctype="multipart/form-data">
                        <div class="row g-3">
                            <!-- Claim Selection -->
                            <div class="col-md-12">
                                <label class="form-label">Select Claim *</label>
                                <select name="claim_id" class="form-select" required <?php echo $claimId ? 'readonly' : ''; ?>>
                                    <option value="">-- Select Claim --</option>
                                    <?php foreach ($claims as $claimItem): ?>
                                    <option value="<?php echo $claimItem['id']; ?>" <?php echo ($claimId == $claimItem['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($claimItem['claim_id'] . ' - ' . $claimItem['patient_name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ($claimId): ?>
                                <input type="hidden" name="claim_id" value="<?php echo $claimId; ?>">
                                <?php endif; ?>
                            </div>
                            
                            <!-- Document Type -->
                            <div class="col-md-6">
                                <label class="form-label">Document Type *</label>
                                <select name="document_type" class="form-select" required id="document_type">
                                    <option value="">-- Select Type --</option>
                                    <option value="admission_form">Admission Form</option>
                                    <option value="discharge_summary">Discharge Summary</option>
                                    <option value="bill">Hospital Bill</option>
                                    <option value="lab_report">Lab Report</option>
                                    <option value="prescription">Prescription</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            
                            <!-- Bill Amount (only shown when bill is selected) -->
                            <div class="col-md-6" id="bill_amount_div" style="display: none;">
                                <label class="form-label">Bill Amount (LKR)</label>
                                <input type="number" name="bill_amount" class="form-control" step="0.01" min="0" placeholder="Enter bill amount">
                            </div>
                            
                            <!-- File Upload -->
                            <div class="col-md-6">
                                <label class="form-label">Document File *</label>
                                <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required>
                                <small class="text-muted">Max 10MB. Allowed: PDF, JPG, PNG, DOC</small>
                            </div>
                            
                            <!-- Description -->
                            <div class="col-12">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="3" placeholder="Enter document description..."></textarea>
                            </div>
                            
                            <!-- Upload Guidelines -->
                            <div class="col-12">
                                <div class="alert alert-info">
                                    <h6><i class="fas fa-info-circle me-2"></i>Upload Guidelines:</h6>
                                    <ul class="mb-0">
                                        <li>Maximum file size: 10MB per file</li>
                                        <li>Allowed formats: PDF, JPG, PNG, DOC, DOCX</li>
                                        <li>Ensure documents are clear and legible</li>
                                        <li>For multiple documents, upload separately</li>
                                        <?php if ($user['role'] === 'hospital_rep'): ?>
                                        <li>Uploading documents will notify Claim Officer for review</li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </div>
                            
                            <!-- Buttons -->
                            <div class="col-12 mt-3">
                                <div class="d-flex justify-content-between">
                                    <a href="<?php echo $claimId ? '../claims/view.php?id=' . $claimId : '../claims/index.php'; ?>" class="btn btn-secondary">
                                        Cancel
                                    </a>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-upload me-1"></i> Upload Document
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                    <script>
                        document.addEventListener('DOMContentLoaded', function() {
                            const docTypeSelect = document.getElementById('document_type');
                            const billAmountDiv = document.getElementById('bill_amount_div');
                            
                            docTypeSelect.addEventListener('change', function() {
                                if (this.value === 'bill') {
                                    billAmountDiv.style.display = 'block';
                                } else {
                                    billAmountDiv.style.display = 'none';
                                }
                            });
                        });
                    </script>
                </div>
            </div>
            
            <!-- Recent Uploads -->
            <?php if ($claimId): ?>
            <div class="card mt-4">
                <div class="card-header">
                    <h5 class="mb-0">Documents for this Claim</h5>
                </div>
                <div class="card-body">
                    <?php
                    $docStmt = $conn->prepare("
                        SELECT d.*, u.full_name as uploaded_by_name 
                        FROM documents d
                        JOIN users u ON d.uploaded_by = u.id
                        WHERE d.claim_id = ?
                        ORDER BY d.uploaded_at DESC
                    ");
                    $docStmt->execute([$claimId]);
                    $documents = $docStmt->fetchAll();
                    
                    if (empty($documents)): ?>
                    <p class="text-muted text-center">No documents uploaded yet</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>File Name</th>
                                    <th>Uploaded By</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($documents as $doc): ?>
                                <tr>
                                    <td><?php echo ucfirst(str_replace('_', ' ', $doc['document_type'])); ?></td>
                                    <td><?php echo htmlspecialchars($doc['file_name']); ?></td>
                                    <td><?php echo $doc['uploaded_by_name']; ?></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($doc['uploaded_at'])); ?></td>
                                    <td>
                                        <a href="../../assets/uploads/<?php echo $doc['file_path']; ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        <a href="../../assets/uploads/<?php echo $doc['file_path']; ?>" download class="btn btn-sm btn-outline-success">
                                            <i class="fas fa-download"></i> Download
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
