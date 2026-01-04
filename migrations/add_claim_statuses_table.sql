-- Migration: Update claim_statuses for dynamic status management
-- This updates the existing claim_statuses table to use a foreign key constraint

-- Table: Workflow Transitions - Define allowed status transitions
CREATE TABLE workflow_transitions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    from_status VARCHAR(50) NOT NULL,
    to_status VARCHAR(50) NOT NULL,
    allowed_role VARCHAR(50) NOT NULL,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (from_status) REFERENCES claim_statuses(code),
    FOREIGN KEY (to_status) REFERENCES claim_statuses(code),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_from_status (from_status),
    INDEX idx_to_status (to_status),
    INDEX idx_role (allowed_role),
    UNIQUE KEY unique_transition (from_status, to_status, allowed_role)
);

-- Insert default workflow transitions
INSERT INTO workflow_transitions (from_status, to_status, allowed_role, description, created_by) VALUES
('NEW', 'CLAIMS_OFFICER_REVIEW', 'claim_officer', 'Check eligibility and move to initial review', 1),
('NEW', 'REJECTED', 'claim_officer', 'Reject claim if eligibility fails', 1),
('CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', 'claim_officer', 'Send to hospital for document upload', 1),
('CLAIMS_OFFICER_REVIEW', 'MEDICAL_REVIEW', 'claim_officer', 'Send to medical officer for review', 1),
('CLAIMS_OFFICER_REVIEW', 'CLAIM_APPROVED', 'claim_officer', 'Approve claim directly', 1),
('AWAITING_HOSPITAL_DOCUMENTS', 'CLAIMS_OFFICER_REVIEW', 'hospital_rep', 'Hospital completed document upload', 1),
('AWAITING_HOSPITAL_DOCUMENTS', 'MEDICAL_REVIEW', 'claim_officer', 'Send to medical officer after documents received', 1),
('MEDICAL_REVIEW', 'CLAIM_APPROVED', 'medical_officer', 'Medical approval', 1),
('MEDICAL_REVIEW', 'REJECTED', 'medical_officer', 'Medical rejection', 1),
('CLAIM_APPROVED', 'SETTLED', 'claims_manager', 'Settle approved claim', 1),
('SETTLED', 'CLOSED', 'claims_manager', 'Close settled claim', 1),
('CLAIM_APPROVED', 'PARTIALLY_APPROVED', 'claims_manager', 'Partially approve claim', 1);

-- Modify the claims table to remove the ENUM constraint and make status a VARCHAR
ALTER TABLE claims MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'NEW';

-- Add foreign key constraint
ALTER TABLE claims ADD CONSTRAINT fk_claims_status FOREIGN KEY (status) REFERENCES claim_statuses(code);

-- Create a view that joins claims with claim_statuses for easier querying
CREATE VIEW claims_with_status AS
SELECT 
    c.*,
    cs.name as status_name,
    cs.description as status_description,
    cs.is_active as status_is_active
FROM claims c
LEFT JOIN claim_statuses cs ON c.status = cs.code;