<?php
header('Content-Type: application/json; charset=utf-8');

try {
    require_once 'config.php';
    
    requireAuth();
    
    $method = $_SERVER['REQUEST_METHOD'];
    $user = getCurrentUser();
    
    // Only admins can manage users
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    
    $db = new Database();
    $conn = $db->getConnection();
    
    if ($method === 'GET') {
        // Get all users
        $stmt = $conn->prepare("SELECT id, username, full_name, source_bu, role, created_at, active FROM users ORDER BY created_at DESC");
        $stmt->execute();
        $users = $stmt->fetchAll();
        
        echo json_encode([
            'success' => true,
            'users' => $users
        ]);
        exit;
    }
    
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        
        $username = $input['username'] ?? null;
        $password = $input['password'] ?? null;
        $fullName = $input['full_name'] ?? null;
        $sourceBu = $input['source_bu'] ?? null;
        $role = $input['role'] ?? 'user';
        
        if (!$username || !$password || !$fullName) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Missing required fields']);
            exit;
        }
        
        // Check if username exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Username already exists']);
            exit;
        }
        
        // Hash password
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert user
        $stmt = $conn->prepare("INSERT INTO users (username, password, full_name, source_bu, role, created_at, active) 
                               VALUES (?, ?, ?, ?, ?, NOW(), 1)");
        $stmt->execute([$username, $hashedPassword, $fullName, $sourceBu, $role]);
        
        echo json_encode([
            'success' => true,
            'message' => 'User created successfully',
            'id' => $conn->lastInsertId()
        ]);
        exit;
    }
    
    if ($method === 'DELETE') {
        $input = json_decode(file_get_contents('php://input'), true);
        $userId = $input['id'] ?? null;
        
        if (!$userId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'User ID required']);
            exit;
        }
        
        // Don't allow deleting your own account
        if ($userId == $user['id']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Cannot delete your own account']);
            exit;
        }
        
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        
        echo json_encode(['success' => true, 'message' => 'User deleted']);
        exit;
    }
    
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
} catch (Exception $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit;
}
?>
