<?php
// includes/ajax.php - General AJAX endpoints

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

header('Content-Type: application/json');

// Ensure user is logged in for all AJAX actions
requireLogin();

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'dashboard_stats':
            $user = getCurrentUser();
            if (!$user) {
                http_response_code(401);
                echo json_encode([
                    'success' => false,
                    'message' => 'Not authenticated',
                ]);
                break;
            }

            // Use the same logic as dashboard.php
            if ($user['role'] === 'admin') {
                $stats = getAdminStats();
            } elseif ($user['role'] === 'hospital_rep') {
                $stats = getHospitalStats($user['hospital_id']);
            } else {
                $stats = getUserStats($user['id'], $user['role']);
            }

            echo json_encode(array_merge([
                'success' => true,
            ], $stats));
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid action',
            ]);
            break;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error',
    ]);
}
