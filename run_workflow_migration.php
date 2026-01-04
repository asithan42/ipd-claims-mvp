<?php
// run_workflow_migration.php - Script to run database migration for workflow transitions

require_once 'includes/db.php';

try {
    // Check if workflow_transitions table exists
    $checkStmt = $conn->query("
        SELECT TABLE_NAME 
        FROM INFORMATION_SCHEMA.TABLES 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND TABLE_NAME = 'workflow_transitions'
    ");
    
    $tableExists = $checkStmt->rowCount() > 0;
    
    if (!$tableExists) {
        echo "Creating workflow_transitions table...\n";
        
        // Read and execute the migration SQL
        $sql = file_get_contents('migrate_workflow_transitions.sql');
        
        // Remove the comments and split by semicolons
        $sql = preg_replace('/--.*$/m', '', $sql); // Remove comments
        $sql = trim($sql);
        
        // Execute the migration
        $conn->exec($sql);
        
        echo "Table workflow_transitions created successfully with default transitions.\n";
    } else {
        echo "Table workflow_transitions already exists.\n";
    }
    
    // Update claims table to ensure foreign key constraint exists
    echo "Ensuring foreign key constraint on claims.status...\n";
    try {
        // First check if the foreign key exists
        $fkCheck = $conn->query("
            SELECT CONSTRAINT_NAME
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'claims'
            AND COLUMN_NAME = 'status'
            AND REFERENCED_TABLE_NAME = 'claim_statuses'
        ");
        
        if ($fkCheck->rowCount() == 0) {
            // Add the foreign key constraint
            $conn->exec("ALTER TABLE claims ADD CONSTRAINT fk_claims_status FOREIGN KEY (status) REFERENCES claim_statuses(code);");
            echo "Foreign key constraint added to claims.status.\n";
        } else {
            echo "Foreign key constraint on claims.status already exists.\n";
        }
    } catch (Exception $e) {
        echo "Could not add foreign key constraint to claims.status: " . $e->getMessage() . "\n";
    }
    
    // Update claim_status_history table to ensure foreign key constraints exist
    echo "Ensuring foreign key constraints on claim_status_history...\n";
    try {
        // Check for from_status foreign key
        $fkCheck = $conn->query("
            SELECT CONSTRAINT_NAME
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'claim_status_history'
            AND COLUMN_NAME = 'from_status'
            AND REFERENCED_TABLE_NAME = 'claim_statuses'
        ");
        
        $fromFkExists = $fkCheck->rowCount() > 0;
        
        // Check for to_status foreign key
        $fkCheck = $conn->query("
            SELECT CONSTRAINT_NAME
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'claim_status_history'
            AND COLUMN_NAME = 'to_status'
            AND REFERENCED_TABLE_NAME = 'claim_statuses'
        ");
        
        $toFkExists = $fkCheck->rowCount() > 0;
        
        if (!$fromFkExists || !$toFkExists) {
            // Drop existing foreign keys if they exist with different names
            try {
                $conn->exec("ALTER TABLE claim_status_history DROP FOREIGN KEY fk_claim_history_from_status");
            } catch (Exception $e) {
                // Ignore if constraint doesn't exist
            }
            
            try {
                $conn->exec("ALTER TABLE claim_status_history DROP FOREIGN KEY fk_claim_history_to_status");
            } catch (Exception $e) {
                // Ignore if constraint doesn't exist
            }
            
            // Add the foreign key constraints
            $conn->exec("ALTER TABLE claim_status_history 
                ADD CONSTRAINT fk_claim_history_from_status FOREIGN KEY (from_status) REFERENCES claim_statuses(code),
                ADD CONSTRAINT fk_claim_history_to_status FOREIGN KEY (to_status) REFERENCES claim_statuses(code);");
            echo "Foreign key constraints added to claim_status_history.\n";
        } else {
            echo "Foreign key constraints on claim_status_history already exist.\n";
        }
    } catch (Exception $e) {
        echo "Could not add foreign key constraints to claim_status_history: " . $e->getMessage() . "\n";
    }
    
    echo "Workflow migration completed successfully!\n";
    echo "The workflow_transitions table has been created with default transitions.\n";
    
} catch (Exception $e) {
    echo "Error during workflow migration: " . $e->getMessage() . "\n";
    exit(1);
}
?>