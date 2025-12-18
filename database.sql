-- Create Database
CREATE DATABASE IF NOT EXISTS email_bot_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE email_bot_manager;

-- Create Users Table (Simple)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    source_bu VARCHAR(50) NOT NULL,
    role ENUM('admin', 'user') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    active BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create Emails Table
CREATE TABLE IF NOT EXISTS emails (
    id INT AUTO_INCREMENT PRIMARY KEY,
    source_bu VARCHAR(50) NOT NULL,
    subject TEXT NULL,
    body MEDIUMTEXT NULL,
    from_email VARCHAR(255) NULL,
    received_at DATETIME NULL,
    email_content TEXT NOT NULL,
    call_result VARCHAR(100) NOT NULL,
    completed BOOLEAN DEFAULT FALSE,
    seen_date TIMESTAMP NULL,
    seen_by INT NULL,
    answered_date TIMESTAMP NULL,
    answered_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (seen_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (answered_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_source_bu (source_bu),
    INDEX idx_subject (subject(100)),
    INDEX idx_from_email (from_email(100)),
    INDEX idx_completed (completed),
    INDEX idx_seen_date (seen_date),
    INDEX idx_answered_date (answered_date),
    INDEX idx_received_at (received_at),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create Activity Log Table
CREATE TABLE IF NOT EXISTS activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email_id INT NOT NULL,
    user_id INT NULL,
    action VARCHAR(50) NOT NULL,
    old_value TEXT NULL,
    new_value TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (email_id) REFERENCES emails(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_email_id (email_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert Default Admin User (password: admin123)
INSERT INTO users (username, password, full_name, source_bu, role) 
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator', 'Κεντρικό', 'admin');

-- Insert test emails
INSERT INTO emails (source_bu, subject, body, email_content, call_result, completed, seen_date, seen_by, answered_date, answered_by, from_email, received_at, created_at) VALUES
('Ergotrak', 'New Support Ticket - Delivery Issue', 'Customer reported package not delivered. Needs immediate attention and tracking update.', 'New Support Ticket - Delivery Issue', 'Package tracking issue reported', 0, NULL, NULL, NULL, NULL, 'support@ergotrak.gr', NOW(), NOW()),
('Voice Portal', 'Call Recording - Extension 101', 'Call recording from ext 101 needs review for quality assurance. Duration 15min.', 'Call Recording - Extension 101', 'Call quality review needed', 0, NULL, NULL, NULL, NULL, 'voice@sfakianakis.gr', NOW(), NOW()),
('Sfakianakis', 'Invoice #INV-2025-001 Ready', 'Invoice generated for order #ORD-5847. Amount: €2,500. Please review and approve.', 'Invoice #INV-2025-001 Ready', 'Invoice approval pending', 1, NOW(), 1, NOW(), 1, 'billing@sfakianakis.gr', NOW(), NOW()),
('DAF Trucks', 'Service Reminder - Vehicle ID TRK-042', 'Scheduled maintenance reminder for vehicle TRK-042. Next service due: 2025-01-15.', 'Service Reminder - Vehicle ID TRK-042', 'Maintenance scheduled', 0, NOW(), 1, NULL, NULL, 'service@daf.gr', NOW(), NOW()),
('Linde Equipment', 'Forklift Inspection Report', 'Safety inspection completed for forklift EQ-2847. Certificate valid until March 2025.', 'Forklift Inspection Report', 'Inspection complete - cert issued', 1, NOW(), 1, NOW(), 1, 'equipment@linde.gr', NOW(), NOW()),
('Ergotrak', 'System Downtime Alert', 'Database backup completed successfully. No action required. Next backup scheduled 2025-01-19.', 'System Downtime Alert', 'Backup successful - no issues', 0, NULL, NULL, NULL, NULL, 'system@ergotrak.gr', NOW(), NOW()),
('Voice Portal', 'Performance Report - December', 'Monthly performance metrics attached. Call volume +12% vs last month. Quality score 96%.', 'Performance Report - December', 'Monthly metrics ready for review', 1, NOW(), 1, NOW(), 1, 'reports@sfakianakis.gr', NOW(), NOW()),
('Sfakianakis', 'Customer Complaint - Order #5829', 'Customer dissatisfied with delivery time. Refund request submitted. Needs manager approval.', 'Customer Complaint - Order #5829', 'Refund request pending approval', 0, NOW(), 1, NULL, NULL, 'customer@sfakianakis.gr', NOW(), NOW()),
('Speedex', 'Route Optimization - Zone A', 'New delivery routes uploaded for Zone A. Expected savings: 15% fuel cost. Implementation date: 2025-01-20.', 'Route Optimization - Zone A', 'Routes ready for deployment', 1, NOW(), 1, NOW(), 1, 'logistics@speedex.gr', NOW(), NOW()),
('Ergotrak', 'Training Session Scheduled', 'New staff training on CRM system scheduled for 2025-01-22 at 10:00 AM. Attendance required.', 'Training Session Scheduled', 'Team members notified', 0, NULL, NULL, NULL, NULL, 'hr@ergotrak.gr', NOW(), NOW());