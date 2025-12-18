<?php
// reset.php - Force clear and reload emails

define('DB_HOST', 'localhost');
define('DB_NAME', 'email_bot_manager');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $conn = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    
    // Disable foreign key checks, clear tables, then re-enable
    $conn->exec("SET FOREIGN_KEY_CHECKS=0");
    $conn->exec("TRUNCATE TABLE activity_log");
    $conn->exec("TRUNCATE TABLE emails");
    $conn->exec("SET FOREIGN_KEY_CHECKS=1");
    
    // Insert fresh test emails
    $conn->exec("INSERT INTO emails (source_bu, subject, body, email_content, call_result, completed, seen_date, seen_by, answered_date, answered_by, from_email, received_at, created_at) VALUES
('Ergotrak', 'New Support Ticket - Delivery Issue', 'Customer reported package not delivered. Needs immediate attention and tracking update.', 'New Support Ticket - Delivery Issue', 'Package tracking issue reported', 0, NULL, NULL, NULL, NULL, 'support@ergotrak.gr', NOW(), NOW()),
('Voice Portal', 'Call Recording - Extension 101', 'Call recording from ext 101 needs review for quality assurance. Duration 15min.', 'Call Recording - Extension 101', 'Call quality review needed', 0, NULL, NULL, NULL, NULL, 'voice@sfakianakis.gr', NOW(), NOW()),
('Sfakianakis', 'Invoice #INV-2025-001 Ready', 'Invoice generated for order #ORD-5847. Amount: €2,500. Please review and approve.', 'Invoice #INV-2025-001 Ready', 'Invoice approval pending', 1, NOW(), 1, NOW(), 1, 'billing@sfakianakis.gr', NOW(), NOW()),
('DAF Trucks', 'Service Reminder - Vehicle ID TRK-042', 'Scheduled maintenance reminder for vehicle TRK-042. Next service due: 2025-01-15.', 'Service Reminder - Vehicle ID TRK-042', 'Maintenance scheduled', 0, NOW(), 1, NULL, NULL, 'service@daf.gr', NOW(), NOW()),
('Linde Equipment', 'Forklift Inspection Report', 'Safety inspection completed for forklift EQ-2847. Certificate valid until March 2025.', 'Forklift Inspection Report', 'Inspection complete - cert issued', 1, NOW(), 1, NOW(), 1, 'equipment@linde.gr', NOW(), NOW()),
('Ergotrak', 'System Downtime Alert', 'Database backup completed successfully. No action required. Next backup scheduled 2025-01-19.', 'System Downtime Alert', 'Backup successful - no issues', 0, NULL, NULL, NULL, NULL, 'system@ergotrak.gr', NOW(), NOW()),
('Voice Portal', 'Performance Report - December', 'Monthly performance metrics attached. Call volume +12% vs last month. Quality score 96%.', 'Performance Report - December', 'Monthly metrics ready for review', 1, NOW(), 1, NOW(), 1, 'reports@sfakianakis.gr', NOW(), NOW()),
('Sfakianakis', 'Customer Complaint - Order #5829', 'Customer dissatisfied with delivery time. Refund request submitted. Needs manager approval.', 'Customer Complaint - Order #5829', 'Refund request pending approval', 0, NOW(), 1, NULL, NULL, 'customer@sfakianakis.gr', NOW(), NOW()),
('Speedex', 'Route Optimization - Zone A', 'New delivery routes uploaded for Zone A. Expected savings: 15% fuel cost. Implementation date: 2025-01-20.', 'Route Optimization - Zone A', 'Routes ready for deployment', 1, NOW(), 1, NOW(), 1, 'logistics@speedex.gr', NOW(), NOW()),
('Ergotrak', 'Training Session Scheduled', 'New staff training on CRM system scheduled for 2025-01-22 at 10:00 AM. Attendance required.', 'Training Session Scheduled', 'Team members notified', 0, NULL, NULL, NULL, NULL, 'hr@ergotrak.gr', NOW(), NOW())");
    
    // Verify
    $stmt = $conn->query("SELECT COUNT(*) as count FROM emails");
    $result = $stmt->fetch();
    
    echo "<h1>✓ Emails Reloaded!</h1>";
    echo "<p>Total emails in database: <strong>" . $result['count'] . "</strong></p>";
    echo "<p style='margin-top: 20px;'>";
    echo "<a href='index.html' style='padding: 10px 15px; background: #13aa52; color: white; text-decoration: none; border-radius: 4px;'>Go to App and Refresh →</a>";
    echo "</p>";
    echo "<p>Login with: <strong>admin</strong> / <strong>admin123</strong></p>";
    
} catch(PDOException $e) {
    die("<h1>✗ Failed</h1><p>" . htmlspecialchars($e->getMessage()) . "</p>");
}
?>
