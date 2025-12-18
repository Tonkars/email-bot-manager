<?php
// test-db.php - Database Connection Test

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
    
    // Check if emails table exists and has data
    $stmt = $conn->query("SELECT COUNT(*) as count FROM emails");
    $result = $stmt->fetch();
    
    echo "✓ Database connection successful!\n";
    echo "✓ Emails table exists\n";
    echo "✓ Total emails in database: " . $result['count'] . "\n";
    
    if ($result['count'] == 0) {
        echo "\n⚠ WARNING: No emails found. Database script not executed yet.\n";
        echo "Execute database.sql in phpMyAdmin first.\n";
    } else {
        echo "\n✓ Database ready with test data!\n";
    }
    
} catch(PDOException $e) {
    echo "✗ Connection failed: " . $e->getMessage() . "\n";
}
?>
