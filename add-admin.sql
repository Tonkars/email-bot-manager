-- Add admin user to existing database
INSERT INTO email_bot_manager.users (username, password, full_name, source_bu, role, active) 
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator', 'Κεντρικό', 'admin', 1)
ON DUPLICATE KEY UPDATE password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

-- Verify
SELECT * FROM email_bot_manager.users WHERE username = 'admin';
