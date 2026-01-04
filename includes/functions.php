<?php
// includes/functions.php - Utility functions

// Get status badge color
function getStatusBadge($status) {
    $colors = [
        'NEW' => 'secondary',
        'CLAIMS_OFFICER_REVIEW' => 'info',
        'AWAITING_HOSPITAL_DOCUMENTS' => 'warning',
        'MEDICAL_REVIEW' => 'primary',
        'CLAIM_APPROVED' => 'success',
        'PARTIALLY_APPROVED' => 'success',
        'REJECTED' => 'danger',
        'SETTLED' => 'success',
        'CLOSED' => 'dark'
    ];
    // If the status exists in our predefined colors, use it; otherwise default to secondary
    return $colors[$status] ?? 'secondary';
}

// Generate customer ID
function generateCustomerId($insuranceCompanyId) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT MAX(CAST(SUBSTRING(customer_id, LOCATE('-', customer_id) + 1) AS UNSIGNED)) as last_id
        FROM customers 
        WHERE insurance_company_id = ? AND deleted_at IS NULL
    ");
    $stmt->execute([$insuranceCompanyId]);
    $result = $stmt->fetch();
    
    $lastId = $result['last_id'] ?? 10000;
    $newId = $lastId + 1;
    
    return $insuranceCompanyId . '-' . str_pad($newId, 5, '0', STR_PAD_LEFT);
}

// Generate claim ID
function generateClaimId($insuranceCompanyId) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT MAX(CAST(SUBSTRING(claim_id, LOCATE('-', claim_id) + 1) AS UNSIGNED)) as last_id
        FROM claims 
        WHERE insurance_company_id = ? AND deleted_at IS NULL
    ");
    $stmt->execute([$insuranceCompanyId]);
    $result = $stmt->fetch();
    
    $lastId = $result['last_id'] ?? 0;
    $newId = $lastId + 1;
    
    return $insuranceCompanyId . '-' . str_pad($newId, 6, '0', STR_PAD_LEFT);
}

// Get admin statistics
function getAdminStats() {
    global $conn;
    
    $stats = [
        'total_claims' => 0,
        'pending_review' => 0,
        'approved' => 0,
        'rejected' => 0,
        'recent_claims' => [],
        'workflow_progress' => 50,
        'current_stage' => 'Active'
    ];
    
    // Total claims
    $stmt = $conn->query("SELECT COUNT(*) as count FROM claims WHERE deleted_at IS NULL");
    $stats['total_claims'] = $stmt->fetch()['count'];
    
    // Pending review
    $stmt = $conn->query("SELECT COUNT(*) as count FROM claims WHERE status IN ('NEW', 'CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', 'MEDICAL_REVIEW') AND deleted_at IS NULL");
    $stats['pending_review'] = $stmt->fetch()['count'];
    
    // Approved
    $stmt = $conn->query("SELECT COUNT(*) as count FROM claims WHERE status IN ('CLAIM_APPROVED', 'PARTIALLY_APPROVED', 'SETTLED', 'CLOSED') AND deleted_at IS NULL");
    $stats['approved'] = $stmt->fetch()['count'];
    
    // Rejected
    $stmt = $conn->query("SELECT COUNT(*) as count FROM claims WHERE status = 'REJECTED' AND deleted_at IS NULL");
    $stats['rejected'] = $stmt->fetch()['count'];
    
    // Recent claims
    $stmt = $conn->query("
        SELECT c.*, p.full_name as patient_name, h.name as hospital_name 
        FROM claims c 
        JOIN customers p ON c.customer_id = p.id 
        JOIN hospitals h ON c.hospital_id = h.id 
        WHERE c.deleted_at IS NULL 
        ORDER BY c.created_at DESC 
        LIMIT 10
    ");
    $stats['recent_claims'] = $stmt->fetchAll();
    
    return $stats;
}

// Get hospital statistics
function getHospitalStats($hospitalId) {
    global $conn;
    
    $stats = [
        'total_claims' => 0,
        'pending_review' => 0,
        'approved' => 0,
        'rejected' => 0,
        'recent_claims' => [],
        'workflow_progress' => 50,
        'current_stage' => 'Active'
    ];
    
    // Total claims for hospital
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM claims WHERE hospital_id = ? AND deleted_at IS NULL");
    $stmt->execute([$hospitalId]);
    $stats['total_claims'] = $stmt->fetch()['count'];
    
    // Pending review for hospital
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM claims WHERE hospital_id = ? AND status IN ('NEW', 'CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', 'MEDICAL_REVIEW') AND deleted_at IS NULL");
    $stmt->execute([$hospitalId]);
    $stats['pending_review'] = $stmt->fetch()['count'];
    
    // Approved for hospital
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM claims WHERE hospital_id = ? AND status IN ('CLAIM_APPROVED', 'PARTIALLY_APPROVED', 'SETTLED', 'CLOSED') AND deleted_at IS NULL");
    $stmt->execute([$hospitalId]);
    $stats['approved'] = $stmt->fetch()['count'];
    
    // Rejected for hospital
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM claims WHERE hospital_id = ? AND status = 'REJECTED' AND deleted_at IS NULL");
    $stmt->execute([$hospitalId]);
    $stats['rejected'] = $stmt->fetch()['count'];
    
    // Recent claims for hospital
    $stmt = $conn->prepare("
        SELECT c.*, p.full_name as patient_name, h.name as hospital_name 
        FROM claims c 
        JOIN customers p ON c.customer_id = p.id 
        JOIN hospitals h ON c.hospital_id = h.id 
        WHERE c.hospital_id = ? AND c.deleted_at IS NULL 
        ORDER BY c.created_at DESC 
        LIMIT 10
    ");
    $stmt->execute([$hospitalId]);
    $stats['recent_claims'] = $stmt->fetchAll();
    
    return $stats;
}

// Update claim status
function updateClaimStatus($claimId, $newStatus, $notes = '', $stage = '') {
    global $conn;
    
    try {
        $conn->beginTransaction();
        
        // Get current claim
        $stmt = $conn->prepare("SELECT * FROM claims WHERE id = ?");
        $stmt->execute([$claimId]);
        $claim = $stmt->fetch();
        
        if (!$claim) {
            throw new Exception("Claim not found");
        }
        
        // Update claim
        $updateStmt = $conn->prepare("
            UPDATE claims 
            SET status = ?, current_stage = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $updateStmt->execute([$newStatus, $stage, $claimId]);
        
        // Log status change
        $user = getCurrentUser();
        $historyStmt = $conn->prepare("
            INSERT INTO claim_status_history 
            (claim_id, from_status, to_status, stage_changed, changed_by, notes, ip_address) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $historyStmt->execute([
            $claimId,
            $claim['status'],
            $newStatus,
            $stage,
            $user['id'],
            $notes,
            $_SERVER['REMOTE_ADDR']
        ]);
        
        // Log activity
        logActivity($user['id'], 'STATUS_CHANGE', 'claims', $claimId, $claim['status'], $newStatus);
        
        $conn->commit();
        return true;
    } catch (Exception $e) {
        $conn->rollBack();
        error_log("Status update error: " . $e->getMessage());
        return false;
    }
}

// Check eligibility
function checkEligibility($customerId, $admissionDate) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT 
            c.*,
            ic.ipd_coverage_limit,
            DATEDIFF(?, c.policy_start_date) as days_since_start,
            DATEDIFF(c.policy_end_date, ?) as days_until_end
        FROM customers c
        JOIN insurance_companies ic ON c.insurance_company_id = ic.id
        WHERE c.id = ? AND c.deleted_at IS NULL
    ");
    $stmt->execute([$admissionDate, $admissionDate, $customerId]);
    $customer = $stmt->fetch();
    
    if (!$customer) {
        return ['eligible' => false, 'reason' => 'Customer not found'];
    }
    
    $reasons = [];
    
    // Check policy validity
    if ($admissionDate < $customer['policy_start_date']) {
        $reasons[] = 'Admission date is before policy start date';
    }
    
    if ($admissionDate > $customer['policy_end_date']) {
        $reasons[] = 'Policy has expired';
    }
    
    // Check coverage limit
    if ($customer['remaining_balance'] <= 0) {
        $reasons[] = 'Coverage limit exhausted';
    }
    
    $eligible = empty($reasons);
    
    return [
        'eligible' => $eligible,
        'reasons' => $reasons,
        'customer' => $customer
    ];
}

// Calculate shortfall
function calculateShortfall($claimId) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT 
            c.total_bill_amount,
            c.approved_amount,
            cu.remaining_balance,
            ic.ipd_coverage_limit
        FROM claims c
        JOIN customers cu ON c.customer_id = cu.id
        JOIN insurance_companies ic ON c.insurance_company_id = ic.id
        WHERE c.id = ?
    ");
    $stmt->execute([$claimId]);
    $data = $stmt->fetch();
    
    if (!$data) {
        return 0;
    }
    
    $totalBill = $data['total_bill_amount'];
    $remainingBalance = $data['remaining_balance'];
    
    // Calculate shortfall (patient responsibility)
    $shortfall = max(0, $totalBill - $remainingBalance);
    
    return $shortfall;
}

// Validate file upload
function validateFileUpload($file) {
    $errors = [];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'File upload error: ' . $file['error'];
        return $errors;
    }
    
    // Check file size
    if ($file['size'] > MAX_FILE_SIZE) {
        $errors[] = 'File size exceeds limit (10MB)';
    }
    
    // Check file type
    $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($fileExt, ALLOWED_FILE_TYPES)) {
        $errors[] = 'File type not allowed. Allowed types: ' . implode(', ', ALLOWED_FILE_TYPES);
    }
    
    return $errors;
}

// Get insurance companies for dropdown
function getInsuranceCompanies() {
    global $conn;
    $stmt = $conn->query("SELECT id, name, code FROM insurance_companies WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name");
    return $stmt->fetchAll();
}

// Get hospitals for dropdown
function getHospitals() {
    global $conn;
    $stmt = $conn->query("SELECT id, name, code FROM hospitals WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name");
    return $stmt->fetchAll();
}

// Get customers for dropdown
function getCustomers($insuranceCompanyId = null) {
    global $conn;
    
    $sql = "SELECT id, customer_id, full_name, policy_number FROM customers WHERE is_active = 1 AND deleted_at IS NULL";
    $params = [];
    
    if ($insuranceCompanyId) {
        $sql .= " AND insurance_company_id = ?";
        $params[] = $insuranceCompanyId;
    }
    
    $sql .= " ORDER BY full_name";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    
    return $stmt->fetchAll();
}

// Format currency
function formatCurrency($amount) {
    return 'LKR ' . number_format($amount, 2);
}

// Format date
function formatDate($date) {
    return date('d/m/Y', strtotime($date));
}

function formatFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } elseif ($bytes > 1) {
        return $bytes . ' bytes';
    } elseif ($bytes == 1) {
        return $bytes . ' byte';
    } else {
        return '0 bytes';
    }
}

// Get user statistics (for non-admin/non-hospital users)
function getUserStats($userId, $role) {
    global $conn;
    
    $stats = [
        'total_claims' => 0,
        'pending_review' => 0,
        'approved' => 0,
        'rejected' => 0,
        'recent_claims' => [],
        'workflow_progress' => 50,
        'current_stage' => 'Active'
    ];
    
    // Build query based on role
    $whereClause = "";
    $params = [];
    
    switch ($role) {
        case 'claim_officer':
            $whereClause = "WHERE c.status IN ('NEW', 'CLAIMS_OFFICER_REVIEW') AND c.deleted_at IS NULL";
            break;
        case 'medical_officer':
            $whereClause = "WHERE c.status = 'MEDICAL_REVIEW' AND c.deleted_at IS NULL";
            break;
        case 'underwriter':
            $whereClause = "WHERE c.status = 'AWAITING_HOSPITAL_DOCUMENTS' AND c.deleted_at IS NULL";
            break;
        case 'claims_manager':
            $whereClause = "WHERE c.deleted_at IS NULL";
            break;
        default:
            $whereClause = "WHERE c.deleted_at IS NULL";
            break;
    }
    
    // Total claims
    $stmt = $conn->query("SELECT COUNT(*) as count FROM claims c {$whereClause}");
    $stats['total_claims'] = $stmt->fetch()['count'];
    
    // Pending review
    $pendingWhere = str_replace('WHERE', 'WHERE c.status IN (\'NEW\', \'CLAIMS_OFFICER_REVIEW\', \'AWAITING_HOSPITAL_DOCUMENTS\', \'MEDICAL_REVIEW\') AND', $whereClause);
    if (strpos($whereClause, 'status') !== false) {
        // Already has status filter
        $stmt = $conn->query("SELECT COUNT(*) as count FROM claims c {$whereClause}");
    } else {
        $stmt = $conn->query("SELECT COUNT(*) as count FROM claims c {$pendingWhere}");
    }
    $stats['pending_review'] = $stmt->fetch()['count'];
    
    // Approved
    $approvedWhere = str_replace('deleted_at IS NULL', "status IN ('CLAIM_APPROVED', 'PARTIALLY_APPROVED', 'SETTLED', 'CLOSED') AND c.deleted_at IS NULL", $whereClause);
    $stmt = $conn->query("SELECT COUNT(*) as count FROM claims c {$approvedWhere}");
    $stats['approved'] = $stmt->fetch()['count'];
    
    // Rejected
    $rejectedWhere = str_replace('deleted_at IS NULL', "status = 'REJECTED' AND c.deleted_at IS NULL", $whereClause);
    $stmt = $conn->query("SELECT COUNT(*) as count FROM claims c {$rejectedWhere}");
    $stats['rejected'] = $stmt->fetch()['count'];
    
    // Recent claims
    $stmt = $conn->query("
        SELECT c.*, p.full_name as patient_name, h.name as hospital_name 
        FROM claims c 
        JOIN customers p ON c.customer_id = p.id 
        JOIN hospitals h ON c.hospital_id = h.id 
        {$whereClause}
        ORDER BY c.created_at DESC 
        LIMIT 10
    ");
    $stats['recent_claims'] = $stmt->fetchAll();
    
    return $stats;
}

// Get user full name by ID
function getUserFullName($userId) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    return $user['full_name'] ?? 'Unknown User';
}

// Get customer IPD coverage limit
function getCustomerIpdLimit($customerId) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT ipd_coverage_limit FROM customers WHERE id = ?");
    $stmt->execute([$customerId]);
    $customer = $stmt->fetch();
    
    return $customer['ipd_coverage_limit'] ?? 0;
}

// Get claim status display name
function getClaimStatusName($status) {
    $statuses = getClaimStatuses();
    return $statuses[$status] ?? $status;
}

// Check if a status transition is allowed
function isStatusTransitionAllowed($fromStatus, $toStatus, $userRole) {
    global $conn;
    
    try {
        // First check if workflow_transitions table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'workflow_transitions'");
        if ($tableCheck->rowCount() == 0) {
            // If table doesn't exist, use default hardcoded workflow for backward compatibility
            return isStatusTransitionAllowedFallback($fromStatus, $toStatus, $userRole);
        }
        
        $stmt = $conn->prepare(
            "SELECT COUNT(*) as count FROM workflow_transitions 
            WHERE from_status = ? AND to_status = ? AND allowed_role = ? AND is_active = 1"
        );
        $stmt->execute([$fromStatus, $toStatus, $userRole]);
        $result = $stmt->fetch();
        
        return $result['count'] > 0;
    } catch (Exception $e) {
        error_log("Status transition check error: " . $e->getMessage());
        // On error, fall back to default hardcoded workflow
        return isStatusTransitionAllowedFallback($fromStatus, $toStatus, $userRole);
    }
}

// Fallback function for when workflow_transitions table doesn't exist
function isStatusTransitionAllowedFallback($fromStatus, $toStatus, $userRole) {
    // Define default transitions for backward compatibility
    $defaultTransitions = [
        'NEW' => [
            'CLAIMS_OFFICER_REVIEW' => ['claim_officer'],
            'REJECTED' => ['claim_officer']
        ],
        'CLAIMS_OFFICER_REVIEW' => [
            'AWAITING_HOSPITAL_DOCUMENTS' => ['claim_officer'],
            'MEDICAL_REVIEW' => ['claim_officer'],
            'CLAIM_APPROVED' => ['claim_officer']
        ],
        'AWAITING_HOSPITAL_DOCUMENTS' => [
            'CLAIMS_OFFICER_REVIEW' => ['hospital_rep'],
            'MEDICAL_REVIEW' => ['claim_officer']
        ],
        'MEDICAL_REVIEW' => [
            'CLAIM_APPROVED' => ['medical_officer'],
            'REJECTED' => ['medical_officer']
        ],
        'CLAIM_APPROVED' => [
            'SETTLED' => ['claims_manager'],
            'PARTIALLY_APPROVED' => ['claims_manager']
        ],
        'SETTLED' => [
            'CLOSED' => ['claims_manager']
        ],
        'PARTIALLY_APPROVED' => [
            'SETTLED' => ['claim_officer']
        ]
    ];
    
    if (isset($defaultTransitions[$fromStatus][$toStatus])) {
        return in_array($userRole, $defaultTransitions[$fromStatus][$toStatus]);
    }
    
    return false;
}

// Get allowed transitions for a status
function getAllowedTransitions($fromStatus, $userRole = null) {
    global $conn;
    
    try {
        // First check if workflow_transitions table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'workflow_transitions'");
        if ($tableCheck->rowCount() == 0) {
            // If table doesn't exist, use default hardcoded workflow for backward compatibility
            return getAllowedTransitionsFallback($fromStatus, $userRole);
        }
        
        if ($userRole) {
            $stmt = $conn->prepare(
                "SELECT wt.to_status, cs.name as to_status_name 
                FROM workflow_transitions wt
                LEFT JOIN claim_statuses cs ON wt.to_status = cs.code
                WHERE wt.from_status = ? AND wt.allowed_role = ? AND wt.is_active = 1
                ORDER BY cs.name"
            );
            $stmt->execute([$fromStatus, $userRole]);
        } else {
            $stmt = $conn->prepare(
                "SELECT wt.to_status, cs.name as to_status_name 
                FROM workflow_transitions wt
                LEFT JOIN claim_statuses cs ON wt.to_status = cs.code
                WHERE wt.from_status = ? AND wt.is_active = 1
                ORDER BY cs.name"
            );
            $stmt->execute([$fromStatus]);
        }
        
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Get allowed transitions error: " . $e->getMessage());
        // On error, fall back to default hardcoded workflow
        return getAllowedTransitionsFallback($fromStatus, $userRole);
    }
}

// Fallback function for getting allowed transitions when workflow_transitions table doesn't exist
function getAllowedTransitionsFallback($fromStatus, $userRole = null) {
    // Define default transitions for backward compatibility
    $defaultTransitions = [
        'NEW' => [
            'CLAIMS_OFFICER_REVIEW' => 'Claims Officer Review',
            'REJECTED' => 'Rejected'
        ],
        'CLAIMS_OFFICER_REVIEW' => [
            'AWAITING_HOSPITAL_DOCUMENTS' => 'Awaiting Hospital Documents',
            'MEDICAL_REVIEW' => 'Medical Officer Review',
            'CLAIM_APPROVED' => 'Claim Approved'
        ],
        'AWAITING_HOSPITAL_DOCUMENTS' => [
            'CLAIMS_OFFICER_REVIEW' => 'Claims Officer Review',
            'MEDICAL_REVIEW' => 'Medical Officer Review'
        ],
        'MEDICAL_REVIEW' => [
            'CLAIM_APPROVED' => 'Claim Approved',
            'REJECTED' => 'Rejected'
        ],
        'CLAIM_APPROVED' => [
            'SETTLED' => 'Settled',
            'PARTIALLY_APPROVED' => 'Partially Approved'
        ],
        'SETTLED' => [
            'CLOSED' => 'Closed'
        ],
        'PARTIALLY_APPROVED' => [
            'SETTLED' => 'Settled'
        ]
    ];
    
    if (!isset($defaultTransitions[$fromStatus])) {
        return [];
    }
    
    $result = [];
    $allowedTransitions = $defaultTransitions[$fromStatus];
    
    foreach ($allowedTransitions as $status => $name) {
        // If user role is specified, check if this transition is allowed for that role
        if ($userRole) {
            $isAllowed = isStatusTransitionAllowedFallback($fromStatus, $status, $userRole);
            if ($isAllowed) {
                $result[] = ['to_status' => $status, 'to_status_name' => $name];
            }
        } else {
            $result[] = ['to_status' => $status, 'to_status_name' => $name];
        }
    }
    
    return $result;
}


?>