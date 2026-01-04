-- TPA Claims Management System - Complete Database Schema
-- Created: 2024-01-01
-- Last Updated: 2025-12-29
-- Includes all migrations and updates including CLAIMS_OFFICER_REVIEW status

CREATE DATABASE IF NOT EXISTS tpa_claims;
USE tpa_claims;

-- Table: Users (All roles)
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'data_admin', 'claims_manager', 'medical_officer', 'claim_officer', 'underwriter', 'hospital_rep') NOT NULL,
    hospital_id INT NULL,
    phone VARCHAR(20),
    is_active BOOLEAN DEFAULT TRUE,
    last_login DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_role (role),
    INDEX idx_hospital (hospital_id)
);

-- Table: Claim Statuses - Dynamic status management
CREATE TABLE claim_statuses (
    id INT PRIMARY KEY AUTO_INCREMENT,
    code VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_code (code),
    INDEX idx_active (is_active)
);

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

-- Table: Insurance Companies
CREATE TABLE insurance_companies (
    id INT PRIMARY KEY AUTO_INCREMENT,
    code VARCHAR(20) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    contact_person VARCHAR(100),
    email VARCHAR(100),
    phone VARCHAR(20),
    address TEXT,
    city VARCHAR(50),
    state VARCHAR(50),
    zip_code VARCHAR(20),
    ipd_coverage_limit DECIMAL(12,2) DEFAULT 500000.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_code (code),
    INDEX idx_name (name)
);

-- Table: Hospitals
CREATE TABLE hospitals (
    id INT PRIMARY KEY AUTO_INCREMENT,
    code VARCHAR(20) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    type ENUM('private', 'government', 'trust') DEFAULT 'private',
    contact_person VARCHAR(100),
    email VARCHAR(100),
    phone VARCHAR(20),
    address TEXT,
    city VARCHAR(50),
    state VARCHAR(50),
    zip_code VARCHAR(20),
    is_empaneled BOOLEAN DEFAULT TRUE,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_code (code),
    INDEX idx_name (name)
);

-- Table: Customers (Policy Holders) - with NIC field
CREATE TABLE customers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id VARCHAR(50) UNIQUE NOT NULL,
    insurance_company_id INT NOT NULL,
    policy_number VARCHAR(50) NOT NULL,
    nic VARCHAR(20) COMMENT 'National Identity Card Number',
    full_name VARCHAR(100) NOT NULL,
    gender ENUM('male', 'female', 'other') NOT NULL,
    date_of_birth DATE NOT NULL,
    age INT,
    phone VARCHAR(20),
    email VARCHAR(100),
    address TEXT,
    city VARCHAR(50),
    state VARCHAR(50),
    zip_code VARCHAR(20),
    nomine_name VARCHAR(100),
    relationship_with_nominee VARCHAR(50),
    policy_start_date DATE,
    policy_end_date DATE,
    sum_insured DECIMAL(12,2) DEFAULT 500000.00,
    ipd_coverage_limit DECIMAL(12,2) DEFAULT 500000.00,
    remaining_balance DECIMAL(12,2) DEFAULT 500000.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    FOREIGN KEY (insurance_company_id) REFERENCES insurance_companies(id),
    UNIQUE INDEX idx_nic (nic),
    INDEX idx_customer_id (customer_id),
    INDEX idx_policy_number (policy_number),
    INDEX idx_insurance_company (insurance_company_id)
);

-- Table: Claims - with bill tracking functionality and CLAIMS_OFFICER_REVIEW status
CREATE TABLE claims (
    id INT PRIMARY KEY AUTO_INCREMENT,
    claim_id VARCHAR(50) UNIQUE NOT NULL,
    customer_id INT NOT NULL,
    insurance_company_id INT NOT NULL,
    hospital_id INT NOT NULL,
    admission_date DATE NOT NULL,
    discharge_date DATE,
    diagnosis TEXT,
    doctor_name VARCHAR(100),
    total_bill_amount DECIMAL(12,2) DEFAULT 0.00,
    approved_amount DECIMAL(12,2) DEFAULT 0.00,
    patient_payable DECIMAL(12,2) DEFAULT 0.00,
    status VARCHAR(50) DEFAULT 'NEW',
    current_stage VARCHAR(50) DEFAULT '1. Patient Registration',
    eligibility_status ENUM('eligible', 'not_eligible', 'pending') DEFAULT 'pending',
    eligibility_checked_by INT,
    eligibility_checked_at DATETIME,
    medical_review_by INT,
    medical_review_at DATETIME,
    medical_notes TEXT,
    claim_manager_approved_by INT,
    claim_manager_approved_at DATETIME,
    final_settled_by INT,
    final_settled_at DATETIME,
    rejection_reason TEXT,
    bills_finalized_at TIMESTAMP NULL,
    bills_finalized_by INT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (insurance_company_id) REFERENCES insurance_companies(id),
    FOREIGN KEY (hospital_id) REFERENCES hospitals(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    FOREIGN KEY (bills_finalized_by) REFERENCES users(id),
    FOREIGN KEY (status) REFERENCES claim_statuses(code),
    INDEX idx_claim_id (claim_id),
    INDEX idx_status (status),
    INDEX idx_hospital (hospital_id),
    INDEX idx_customer (customer_id),
    INDEX idx_insurance (insurance_company_id)
);

-- Table: Documents - with bill amount tracking
CREATE TABLE documents (
    id INT PRIMARY KEY AUTO_INCREMENT,
    claim_id INT NOT NULL,
    document_type ENUM('admission_form', 'discharge_summary', 'bill', 'lab_report', 'prescription', 'other') NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size INT,
    file_type VARCHAR(50),
    uploaded_by INT NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    description TEXT,
    is_verified BOOLEAN DEFAULT FALSE,
    verified_by INT,
    verified_at DATETIME,
    bill_amount DECIMAL(12,2) DEFAULT NULL,
    is_bill_document TINYINT(1) DEFAULT 0,
    FOREIGN KEY (claim_id) REFERENCES claims(id),
    FOREIGN KEY (uploaded_by) REFERENCES users(id),
    INDEX idx_claim (claim_id),
    INDEX idx_type (document_type)
);

-- Table: Claim Status History
CREATE TABLE claim_status_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    claim_id INT NOT NULL,
    from_status VARCHAR(50),
    to_status VARCHAR(50),
    stage_changed VARCHAR(100),
    changed_by INT NOT NULL,
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    notes TEXT,
    ip_address VARCHAR(45),
    FOREIGN KEY (claim_id) REFERENCES claims(id),
    FOREIGN KEY (changed_by) REFERENCES users(id),
    INDEX idx_claim (claim_id),
    INDEX idx_changed_at (changed_at)
);

-- Table: Audit Logs
CREATE TABLE audit_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_value TEXT,
    new_value TEXT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id),
    INDEX idx_action (action),
    INDEX idx_created_at (created_at)
);

-- Table: SLA Tracking
CREATE TABLE sla_tracking (
    id INT PRIMARY KEY AUTO_INCREMENT,
    claim_id INT NOT NULL,
    stage VARCHAR(100) NOT NULL,
    entered_at DATETIME NOT NULL,
    exited_at DATETIME,
    duration_hours INT,
    assigned_to INT,
    is_breached BOOLEAN DEFAULT FALSE,
    breach_reason TEXT,
    FOREIGN KEY (claim_id) REFERENCES claims(id),
    INDEX idx_claim_stage (claim_id, stage)
);

-- Create default admin user (password: Admin@123)
INSERT INTO users (username, email, password, full_name, role, phone) VALUES
('admin', 'admin@tpa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin', '9876543210');

-- Create other role users (password: Password@123)
INSERT INTO users (username, email, password, full_name, role, phone) VALUES
('datadmin', 'data@tpa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Data Administrator', 'data_admin', '9876543211'),
('claimsmanager', 'manager@tpa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Claims Manager', 'claims_manager', '9876543212'),
('medical', 'medical@tpa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Dr. Medical Officer', 'medical_officer', '9876543213'),
('claimsofficer', 'officer@tpa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Claim Officer', 'claim_officer', '9876543214'),
('underwriter', 'underwriter@tpa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Underwriter', 'underwriter', '9876543215');

-- Create hospital representatives
INSERT INTO users (username, email, password, full_name, role, hospital_id, phone) VALUES
('hospital1', 'hosp1@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Apollo Hospital Admin', 'hospital_rep', 1, '9876543220'),
('hospital2', 'hosp2@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Fortis Hospital Admin', 'hospital_rep', 2, '9876543221');

-- Insert claim statuses
INSERT INTO claim_statuses (code, name, description, is_active, created_by) VALUES
('NEW', 'New Claim', 'Initial status for new claims', TRUE, 1),
('CLAIMS_OFFICER_REVIEW', 'Claims Officer Review', 'Claim is under review by Claims Officer', TRUE, 1),
('AWAITING_HOSPITAL_DOCUMENTS', 'Awaiting Hospital Documents', 'Waiting for hospital to upload required documents', TRUE, 1),
('MEDICAL_REVIEW', 'Medical Officer Review', 'Claim is under review by Medical Officer', TRUE, 1),
('CLAIM_APPROVED', 'Claim Approved', 'Claim has been approved', TRUE, 1),
('PARTIALLY_APPROVED', 'Partially Approved', 'Claim has been partially approved', TRUE, 1),
('REJECTED', 'Rejected', 'Claim has been rejected', TRUE, 1),
('SETTLED', 'Settled', 'Claim has been settled', TRUE, 1),
('CLOSED', 'Closed', 'Claim has been closed', TRUE, 1);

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

-- Sample Insurance Companies
INSERT INTO insurance_companies (code, name, contact_person, email, phone, address, city, state, ipd_coverage_limit) VALUES
('IC01', 'Life Insurance Corporation', 'Mr. Sharma', 'lic@example.com', '011-23456789', 'Yogakshema Building, Mumbai', 'Mumbai', 'Maharashtra', 1000000.00),
('IC02', 'Max Bupa Health Insurance', 'Ms. Patel', 'maxbupa@example.com', '022-34567890', 'Bandra Kurla Complex, Mumbai', 'Mumbai', 'Maharashtra', 750000.00),
('IC03', 'Star Health Insurance', 'Mr. Reddy', 'star@example.com', '044-45678901', 'Mount Road, Chennai', 'Chennai', 'Tamil Nadu', 500000.00);

-- Sample Hospitals
INSERT INTO hospitals (code, name, type, contact_person, email, phone, address, city, state) VALUES
('H01', 'Apollo Hospitals', 'private', 'Dr. Gupta', 'apollo@example.com', '040-1234567', 'Jubilee Hills', 'Hyderabad', 'Telangana'),
('H02', 'Fortis Hospital', 'private', 'Dr. Singh', 'fortis@example.com', '0124-2345678', 'Sector 62', 'Gurgaon', 'Haryana'),
('H03', 'AIIMS Delhi', 'government', 'Dr. Kumar', 'aiims@example.com', '011-26588500', 'Ansari Nagar', 'Delhi', 'Delhi'),
('H04', 'Kolkata Medical College', 'government', 'Dr. Chatterjee', 'kmc@example.com', '033-22551111', 'College Street', 'Kolkata', 'West Bengal'),
('H05', 'Jupiter Hospital', 'trust', 'Dr. Mehta', 'jupiter@example.com', '020-1234567', 'Baner Road', 'Pune', 'Maharashtra');

-- Insert sample customers - with NIC field
INSERT INTO customers (
    customer_id, insurance_company_id, policy_number, nic, full_name, gender, 
    date_of_birth, age, phone, email, address, city, state, 
    nomine_name, relationship_with_nominee, policy_start_date, 
    policy_end_date, sum_insured, ipd_coverage_limit, remaining_balance, is_active
) VALUES 
('1-10001', 1, 'LIC001', 'NIC001', 'Ravi Verma', 'male', '1980-01-15', 44, '9876543220', 'ravi@example.com', 
 'G-12 Green Park', 'Delhi', 'Delhi', 'Anita Verma', 'wife', '2024-01-01', '2024-12-31', 
 1000000.00, 1000000.00, 1000000.00, 1),

('1-10002', 1, 'LIC002', 'NIC002', 'Sunita Reddy', 'female', '1975-08-22', 48, '9876543221', 'sunita@example.com',
 'H-45 Sector 15', 'Noida', 'Uttar Pradesh', 'Rahul Reddy', 'son', '2024-01-01', '2024-12-31',
 750000.00, 750000.00, 750000.00, 1),

('2-10001', 2, 'MAX001', 'NIC003', 'Arun Singh', 'male', '1990-03-30', 34, '9876543222', 'arun@example.com',
 'Flat 201, Skyline Apartments', 'Gurgaon', 'Haryana', 'Kavita Singh', 'wife', '2024-01-01', '2024-12-31',
 500000.00, 500000.00, 500000.00, 1),

('2-10002', 2, 'MAX002', 'NIC004', 'Meena Kapoor', 'female', '1988-12-10', 35, '9876543223', 'meena@example.com',
 'B-23 Shastri Nagar', 'Jaipur', 'Rajasthan', 'Raj Kapoor', 'husband', '2024-01-01', '2024-12-31',
 300000.00, 300000.00, 300000.00, 1),

('3-10001', 3, 'STAR001', 'NIC005', 'Vikram Malhotra', 'male', '1972-06-18', 52, '9876543224', 'vikram@example.com',
 '15 Lake View Road', 'Hyderabad', 'Telangana', 'Neha Malhotra', 'wife', '2024-01-01', '2024-12-31',
 2000000.00, 2000000.00, 2000000.00, 1);

-- Insert sample claims - with bill tracking fields and CLAIMS_OFFICER_REVIEW status
INSERT INTO claims (
    claim_id, customer_id, insurance_company_id, hospital_id, admission_date, 
    discharge_date, diagnosis, doctor_name, total_bill_amount, approved_amount, 
    patient_payable, status, current_stage, eligibility_status, bills_finalized_at, bills_finalized_by, created_by
) VALUES 
('1-000001', 1, 1, 1, '2024-01-15', '2024-01-25', 
 'Acute Appendicitis requiring Appendectomy', 'Dr. Ramesh Kumar', 125000.00, 125000.00, 0.00,
 'SETTLED', '15. Finalization & Closure', 'eligible', NULL, NULL, 1),

('1-000002', 2, 1, 2, '2024-02-10', '2024-02-20',
 'Fracture Femur - ORIF Surgery', 'Dr. Sunil Gupta', 185000.00, 150000.00, 35000.00,
 'PARTIALLY_APPROVED', '13. Shortfall/Query Management', 'eligible', NULL, NULL, 1),

('2-000001', 3, 2, 1, '2024-03-05', '2024-03-15',
 'Coronary Angioplasty', 'Dr. Anil Sharma', 325000.00, 300000.00, 25000.00,
 'CLAIM_APPROVED', '12. Claim Manager Approval', 'eligible', NULL, NULL, 1),

('2-000002', 4, 2, 3, '2024-03-20', NULL,
 'Pneumonia with Respiratory Distress', 'Dr. Meena Patel', 85000.00, 0.00, 0.00,
 'MEDICAL_REVIEW', '9. Medical Officer Review', 'eligible', NULL, NULL, 1),

('3-000001', 5, 3, 4, '2024-04-01', '2024-04-10',
 'Laparoscopic Cholecystectomy', 'Dr. Rajesh Nair', 95000.00, 0.00, 0.00,
 'AWAITING_HOSPITAL_DOCUMENTS', '4. Create Claim Request', 'eligible', NULL, NULL, 1);

-- Insert sample documents - with bill amount fields
INSERT INTO documents (
    claim_id, document_type, file_name, file_path, file_size, file_type, 
    uploaded_by, description, is_verified, bill_amount, is_bill_document
) VALUES 
(1, 'admission_form', 'Admission_Form_John_Doe.pdf', '2024/01/admission_001.pdf', 2048000, 'pdf', 1, 'Admission form for John Doe', 1, NULL, 0),
(1, 'discharge_summary', 'Discharge_Summary_John_Doe.pdf', '2024/01/discharge_001.pdf', 3072000, 'pdf', 1, 'Discharge summary', 1, NULL, 0),
(1, 'bill', 'Hospital_Bill_John_Doe.pdf', '2024/01/bill_001.pdf', 1024000, 'pdf', 1, 'Final hospital bill', 1, 125000.00, 1),
(2, 'admission_form', 'Admission_Form_Jane_Smith.pdf', '2024/02/admission_002.pdf', 2048000, 'pdf', 1, 'Admission form', 0, NULL, 0),
(3, 'lab_report', 'Lab_Report_Arun_Singh.pdf', '2024/03/lab_001.pdf', 512000, 'pdf', 1, 'Blood test reports', 1, NULL, 0);

-- Insert sample claim status history with CLAIMS_OFFICER_REVIEW status
INSERT INTO claim_status_history (
    claim_id, from_status, to_status, stage_changed, changed_by, notes
) VALUES 
(1, 'NEW', 'CLAIMS_OFFICER_REVIEW', '3. Eligibility Check', 1, 'Eligibility verified - Policy active'),
(1, 'CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', '4. Create Claim Request', 1, 'Claim request created'),
(1, 'AWAITING_HOSPITAL_DOCUMENTS', 'MEDICAL_REVIEW', '9. Medical Officer Review', 1, 'Documents uploaded by hospital'),
(1, 'MEDICAL_REVIEW', 'CLAIM_APPROVED', 'Medical Approval', 3, 'Medically approved - Appendectomy justified'),
(1, 'CLAIM_APPROVED', 'SETTLED', '12. Claim Manager Approval', 2, 'Full settlement approved'),
(1, 'SETTLED', 'CLOSED', '15. Finalization & Closure', 2, 'Claim closed successfully'),

(2, 'NEW', 'CLAIMS_OFFICER_REVIEW', '3. Eligibility Check', 1, 'Eligibility confirmed'),
(2, 'CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', '4. Create Claim Request', 1, 'Claim request created'),
(2, 'AWAITING_HOSPITAL_DOCUMENTS', 'MEDICAL_REVIEW', '9. Medical Officer Review', 1, 'Hospital uploaded documents'),
(2, 'MEDICAL_REVIEW', 'PARTIALLY_APPROVED', 'Medical Review Complete', 3, 'Partial approval due to policy limits'),

(3, 'NEW', 'CLAIMS_OFFICER_REVIEW', '3. Eligibility Check', 1, 'Patient eligible'),
(3, 'CLAIMS_OFFICER_REVIEW', 'AWAITING_HOSPITAL_DOCUMENTS', '4. Create Claim Request', 1, 'Waiting for hospital response');

-- Function to generate customer ID
DELIMITER $$
CREATE FUNCTION generate_customer_id(insurance_company_id INT)
RETURNS VARCHAR(50)
BEGIN
    DECLARE last_id INT;
    DECLARE new_customer_id VARCHAR(50);
    
    SELECT MAX(CAST(SUBSTRING(customer_id, LOCATE('-', customer_id) + 1) AS UNSIGNED)) 
    INTO last_id 
    FROM customers 
    WHERE insurance_company_id = insurance_company_id;
    
    IF last_id IS NULL THEN
        SET last_id = 10000;
    ELSE
        SET last_id = last_id + 1;
    END IF;
    
    SET new_customer_id = CONCAT(insurance_company_id, '-', LPAD(last_id, 5, '0'));
    RETURN new_customer_id;
END$$
DELIMITER ;

-- Create a view that joins claims with claim_statuses for easier querying
CREATE VIEW claims_with_status AS
SELECT 
    c.*,
    cs.name as status_name,
    cs.description as status_description,
    cs.is_active as status_is_active
FROM claims c
LEFT JOIN claim_statuses cs ON c.status = cs.code;

-- Function to generate claim ID
DELIMITER $$
CREATE FUNCTION generate_claim_id(insurance_company_id INT)
RETURNS VARCHAR(50)
BEGIN
    DECLARE last_id INT;
    DECLARE new_claim_id VARCHAR(50);
    
    SELECT MAX(CAST(SUBSTRING(claim_id, LOCATE('-', claim_id) + 1) AS UNSIGNED)) 
    INTO last_id 
    FROM claims 
    WHERE insurance_company_id = insurance_company_id;
    
    IF last_id IS NULL THEN
        SET last_id = 1;
    ELSE
        SET last_id = last_id + 1;
    END IF;
    
    SET new_claim_id = CONCAT(insurance_company_id, '-', LPAD(last_id, 6, '0'));
    RETURN new_claim_id;
END$$
DELIMITER ;