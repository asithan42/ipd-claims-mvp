-- Migration: Update status name from 'INITIAL_REVIEW' to 'CLAIMS_OFFICER_REVIEW'
-- Date: 2025-12-29
-- Purpose: Update database to match the status name change in the application code

USE tpa_claims;

-- Step 1: Modify the ENUM to include the new status name temporarily
ALTER TABLE claims 
MODIFY COLUMN status ENUM(
    'NEW', 
    'INITIAL_REVIEW', 
    'CLAIMS_OFFICER_REVIEW',
    'AWAITING_HOSPITAL_DOCUMENTS',
    'MEDICAL_REVIEW', 
    'CLAIM_APPROVED', 
    'PARTIALLY_APPROVED', 
    'REJECTED', 
    'SETTLED', 
    'CLOSED'
) DEFAULT 'NEW';

-- Step 2: Update all existing records from old status to new status
UPDATE claims 
SET status = 'CLAIMS_OFFICER_REVIEW' 
WHERE status = 'INITIAL_REVIEW';

-- Step 3: Update claim_status_history table
UPDATE claim_status_history 
SET from_status = 'CLAIMS_OFFICER_REVIEW' 
WHERE from_status = 'INITIAL_REVIEW';

UPDATE claim_status_history 
SET to_status = 'CLAIMS_OFFICER_REVIEW' 
WHERE to_status = 'INITIAL_REVIEW';

-- Step 4: Remove the old status from ENUM (now that all data is migrated)
ALTER TABLE claims 
MODIFY COLUMN status ENUM(
    'NEW', 
    'CLAIMS_OFFICER_REVIEW',
    'AWAITING_HOSPITAL_DOCUMENTS',
    'MEDICAL_REVIEW', 
    'CLAIM_APPROVED', 
    'PARTIALLY_APPROVED', 
    'REJECTED', 
    'SETTLED', 
    'CLOSED'
) DEFAULT 'NEW';

-- Verification queries (run after migration)
SELECT 'Status migration completed' AS message;
SELECT status, COUNT(*) as count FROM claims GROUP BY status;
SELECT DISTINCT from_status FROM claim_status_history UNION SELECT DISTINCT to_status FROM claim_status_history;