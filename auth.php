<?php
// auth.php - Authentication API

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = new Database();
$conn = $db->getConnection();

// Login
if ($method === 'POST' && !isset($_GET['action'])) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (empty($data['username']) || empty($data['password'])) {
        sendError('Username and password required');
    }
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND active = 1");
    $stmt->execute([$data['username']]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($data['password'], $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        
        // Update last login
        $stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);
        
        sendResponse([
            'success' => true,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'full_name' => $user['full_name'],
                'source_bu' => $user['source_bu'],
                'role' => $user['role']
            ]
        ]);
    } else {
        sendError('Invalid credentials', 401);
    }
}

// Logout
if ($method === 'POST' && isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    sendResponse(['success' => true, 'message' => 'Logged out']);
}

// Get Current User
if ($method === 'GET') {
    $user = getCurrentUser();
    if ($user) {
        sendResponse(['user' => $user]);
    } else {
        sendError('Not authenticated', 401);
    }
}

sendError('Invalid request', 400);
?>