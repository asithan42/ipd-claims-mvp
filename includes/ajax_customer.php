<?php
// includes/ajax_customer.php - AJAX endpoint for customer operations
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';

// Set JSON header
header('Content-Type: application/json');

// Check if user is logged in
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get_customer_details':
        $customerId = $_GET['id'] ?? 0;
        
        if (!$customerId) {
            echo json_encode(['success' => false, 'message' => 'Customer ID is required']);
            exit();
        }
        
        try {
            // Get customer details with insurance company info
            $stmt = $conn->prepare("
                SELECT 
                    c.*,
                    ic.name as insurance_company_name,
                    ic.ipd_coverage_limit as insurance_ipd_coverage
                FROM customers c
                JOIN insurance_companies ic ON c.insurance_company_id = ic.id
                WHERE c.id = ? AND c.deleted_at IS NULL
            ");
            $stmt->execute([$customerId]);
            $customer = $stmt->fetch();
            
            if (!$customer) {
                echo json_encode(['success' => false, 'message' => 'Customer not found']);
                exit();
            }
            
            // Check eligibility using current date
            $eligibility = checkEligibility($customerId, date('Y-m-d'));
            
            // Format customer data
            $customerData = [
                'id' => $customer['id'],
                'customer_id' => $customer['customer_id'],
                'full_name' => $customer['full_name'],
                'nic' => $customer['nic'] ?? '',
                'gender' => $customer['gender'],
                'age' => $customer['age'],
                'date_of_birth' => date('d/m/Y', strtotime($customer['date_of_birth'])),
                'policy_number' => $customer['policy_number'],
                'insurance_company' => $customer['insurance_company_name'],
                'insurance_company_id' => $customer['insurance_company_id'],
                'policy_start_date' => date('d/m/Y', strtotime($customer['policy_start_date'])),
                'policy_end_date' => date('d/m/Y', strtotime($customer['policy_end_date'])),
                'sum_insured' => $customer['sum_insured'],
                'ipd_coverage_limit' => $customer['ipd_coverage_limit'],
                'remaining_balance' => $customer['remaining_balance'],
                'phone' => $customer['phone'] ?? '',
                'email' => $customer['email'] ?? '',
                'address' => $customer['address'] ?? '',
                'is_active' => $customer['is_active']
            ];
            
            // Return response
            echo json_encode([
                'success' => true,
                'customer' => $customerData,
                'eligible' => $eligibility['eligible'],
                'reasons' => $eligibility['reasons'] ?? []
            ]);
            
        } catch (Exception $e) {
            echo json_encode([
                'success' => false, 
                'message' => 'Error fetching customer details: ' . $e->getMessage()
            ]);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}
?>
