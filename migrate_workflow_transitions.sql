-- Migration: Add workflow_transitions table for dynamic workflow configuration
-- This creates a table to define allowed status transitions in the claims workflow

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

-- Update claims table to ensure status column uses VARCHAR with proper constraint
ALTER TABLE claims MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'NEW';
ALTER TABLE claims ADD CONSTRAINT fk_claims_status FOREIGN KEY (status) REFERENCES claim_statuses(code);

-- Update claim_status_history table to ensure status columns use VARCHAR with proper constraints
ALTER TABLE claim_status_history MODIFY COLUMN from_status VARCHAR(50) NOT NULL;
ALTER TABLE claim_status_history MODIFY COLUMN to_status VARCHAR(50) NOT NULL;
ALTER TABLE claim_status_history 
    ADD CONSTRAINT fk_claim_history_from_status FOREIGN KEY (from_status) REFERENCES claim_statuses(code),
    ADD CONSTRAINT fk_claim_history_to_status FOREIGN KEY (to_status) REFERENCES claim_statuses(code);