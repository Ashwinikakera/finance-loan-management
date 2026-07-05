CREATE DATABASE IF NOT EXISTS finance_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE finance_app;

CREATE TABLE admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE customers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(160) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    email VARCHAR(160) NULL,
    address TEXT NULL,
    dob DATE NULL,
    aadhaar_no VARCHAR(20) NULL,
    pan_no VARCHAR(20) NULL,
    photo_path VARCHAR(255) NULL,
    kyc_status ENUM('Pending','Verified','Rejected') NOT NULL DEFAULT 'Pending',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_customer_name (full_name),
    INDEX idx_customer_phone (phone),
    INDEX idx_customer_kyc (kyc_status)
);

CREATE TABLE loan_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    interest_rate DECIMAL(8,2) NOT NULL DEFAULT 12.00,
    min_tenure INT UNSIGNED NOT NULL DEFAULT 6,
    max_tenure INT UNSIGNED NOT NULL DEFAULT 60,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE loans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    loan_type_id INT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    tenure INT UNSIGNED NOT NULL,
    interest_rate DECIMAL(8,2) NOT NULL,
    interest_period VARCHAR(20) NOT NULL DEFAULT 'Yearly',
    interest_type ENUM('Flat','Reducing Balance') NOT NULL DEFAULT 'Reducing Balance',
    processing_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    other_charges DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    co_applicant_name VARCHAR(160) NULL,
    co_applicant_phone VARCHAR(30) NULL,
    security_type VARCHAR(80) NULL,
    guarantor_name VARCHAR(160) NULL,
    guarantor_phone VARCHAR(30) NULL,
    security_details TEXT NULL,
    status ENUM('Applied','Verified','Approved','Disbursed','Active','Rejected','Closed') NOT NULL DEFAULT 'Applied',
    disbursed_at DATE NULL,
    closed_at DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_loans_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_loans_type FOREIGN KEY (loan_type_id) REFERENCES loan_types(id),
    INDEX idx_loan_status (status),
    INDEX idx_loan_customer (customer_id)
);

CREATE TABLE emi_schedules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    loan_id INT UNSIGNED NOT NULL,
    installment_no INT UNSIGNED NOT NULL,
    due_date DATE NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    principal_part DECIMAL(12,2) NOT NULL,
    interest_part DECIMAL(12,2) NOT NULL,
    balance_after DECIMAL(12,2) NOT NULL,
    paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    late_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('Pending','Partially Paid','Paid','Overdue') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_emi_loan FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_loan_installment (loan_id, installment_no),
    INDEX idx_emi_due (due_date),
    INDEX idx_emi_status (status)
);

CREATE TABLE payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    emi_schedule_id INT UNSIGNED NOT NULL,
    amount_paid DECIMAL(12,2) NOT NULL,
    payment_date DATE NOT NULL,
    payment_mode ENUM('Cash','UPI','Bank Transfer','Cheque','Other') NOT NULL DEFAULT 'Cash',
    reference_no VARCHAR(120) NULL,
    receipt_no VARCHAR(80) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payment_emi FOREIGN KEY (emi_schedule_id) REFERENCES emi_schedules(id) ON DELETE CASCADE,
    INDEX idx_payment_date (payment_date)
);

CREATE TABLE documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    loan_id INT UNSIGNED NULL,
    doc_type VARCHAR(100) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    verified ENUM('Pending','Verified','Rejected') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_doc_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_loan FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE SET NULL,
    INDEX idx_doc_status (verified)
);

CREATE TABLE expenses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expense_date DATE NOT NULL,
    category VARCHAR(120) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_expense_date (expense_date)
);

CREATE TABLE email_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_key VARCHAR(80) NOT NULL UNIQUE,
    subject VARCHAR(180) NOT NULL,
    body TEXT NOT NULL
);

CREATE TABLE email_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    smtp_host VARCHAR(160) NOT NULL DEFAULT 'smtp.gmail.com',
    smtp_port INT UNSIGNED NOT NULL DEFAULT 587,
    smtp_encryption VARCHAR(20) NOT NULL DEFAULT 'tls',
    smtp_username VARCHAR(180) NULL,
    smtp_password VARCHAR(255) NULL,
    from_email VARCHAR(180) NULL,
    from_name VARCHAR(160) NOT NULL DEFAULT 'Samruddi Finance',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE email_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NULL,
    loan_id INT UNSIGNED NULL,
    emi_schedule_id INT UNSIGNED NULL,
    to_email VARCHAR(180) NOT NULL,
    subject VARCHAR(180) NOT NULL,
    status ENUM('Sent','Failed') NOT NULL,
    error_message TEXT NULL,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email_logs_customer (customer_id),
    INDEX idx_email_logs_emi (emi_schedule_id)
);

INSERT INTO admins (username, password_hash)
VALUES ('admin', 'admin123');

INSERT INTO loan_types (name, interest_rate, min_tenure, max_tenure) VALUES
('Personal', 18.00, 6, 60),
('Home', 9.50, 60, 360),
('Vehicle', 11.00, 12, 84),
('Business', 16.00, 6, 120),
('Gold', 14.00, 3, 36),
('Education', 10.50, 12, 120);

INSERT INTO email_templates (template_key, subject, body) VALUES
('loan_approved', 'Your loan has been approved', 'Dear {customer_name}, your loan application #{loan_id} has been approved.'),
('loan_rejected', 'Your loan application update', 'Dear {customer_name}, your loan application #{loan_id} has been rejected.'),
('payment_received', 'Payment received', 'Dear {customer_name}, we received your payment of {amount}. Receipt: {receipt_no}.'),
('emi_due', 'EMI reminder', 'Dear {customer_name}, your EMI of {amount} is due on {due_date}.');

INSERT INTO email_settings (from_name) VALUES ('Samruddi Finance');
