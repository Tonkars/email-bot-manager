<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ob_start();

header('Content-Type: application/json; charset=utf-8');

try {
    require_once 'config.php';
    
    requireAuth();
    
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? null;
    
    if (!$action) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Action required']);
        exit;
    }
    
    $db = new Database();
    $conn = $db->getConnection();
    $user = getCurrentUser();
    
    if ($action === 'archive_completed') {
        // Count completed emails first
        $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM emails WHERE completed = 1");
        $stmt->execute();
        $count = $stmt->fetch();
        $archivedCount = $count['cnt'] ?? 0;
        
        // Archive them
        $stmt = $conn->prepare("UPDATE emails SET completed = 2, updated_at = NOW() WHERE completed = 1");
        $stmt->execute();
        
        ob_end_clean();
        echo json_encode([
            'success' => true,
            'archived' => $archivedCount,
            'message' => "$archivedCount emails archived successfully"
        ]);
        exit;
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Unknown action']);
        exit;
    }
} catch (Exception $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit;
}
?>
