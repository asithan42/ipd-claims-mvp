<?php
// run_migration.php - Script to run database migration for bills_finalized_at columns

require_once 'includes/db.php';

try {
    // Check if bills_finalized_at column exists
    $checkStmt = $conn->query("
        SELECT COLUMN_NAME 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND TABLE_NAME = 'claims' 
        AND COLUMN_NAME = 'bills_finalized_at'
    ");
    
    $billsFinalizedAtExists = $checkStmt->rowCount() > 0;
    
    if (!$billsFinalizedAtExists) {
        echo "Adding bills_finalized_at column to claims table...\n";
        $alterStmt = $conn->prepare("ALTER TABLE claims ADD COLUMN bills_finalized_at TIMESTAMP NULL AFTER urn");
        $alterStmt->execute();
        echo "Column bills_finalized_at added successfully.\n";
    } else {
        echo "Column bills_finalized_at already exists.\n";
    }
    
    // Check if bills_finalized_by column exists
    $checkStmt = $conn->query("
        SELECT COLUMN_NAME 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND TABLE_NAME = 'claims' 
        AND COLUMN_NAME = 'bills_finalized_by'
    ");
    
    $billsFinalizedByExists = $checkStmt->rowCount() > 0;
    
    if (!$billsFinalizedByExists) {
        echo "Adding bills_finalized_by column to claims table...\n";
        $alterStmt = $conn->prepare("ALTER TABLE claims ADD COLUMN bills_finalized_by INT NULL AFTER bills_finalized_at, ADD FOREIGN KEY (bills_finalized_by) REFERENCES users(id)");
        $alterStmt->execute();
        echo "Column bills_finalized_by added successfully.\n";
    } else {
        echo "Column bills_finalized_by already exists.\n";
    }
    
    echo "Migration completed successfully!\n";
    echo "The bills_finalized_at and bills_finalized_by columns have been added to the claims table.\n";
    
} catch (Exception $e) {
    echo "Error during migration: " . $e->getMessage() . "\n";
    exit(1);
}
?>