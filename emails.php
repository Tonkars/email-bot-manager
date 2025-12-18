<?php
// emails.php - Emails CRUD API

require_once 'config.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$db = new Database();
$conn = $db->getConnection();
$user = getCurrentUser();

// GET - List all emails with filters
if ($method === 'GET' && !isset($_GET['id'])) {
    $where = [];
    $params = [];
    
    // Exclude archived emails (completed = 2)
    $where[] = "e.completed != 2";
    
    // Filter by Source BU (users can only see their BU unless admin)
    if ($user['role'] !== 'admin') {
        $where[] = "e.source_bu = ?";
        $params[] = $user['source_bu'];
    } elseif (isset($_GET['source_bu']) && $_GET['source_bu'] !== 'all') {
        $where[] = "e.source_bu = ?";
        $params[] = $_GET['source_bu'];
    }
    
    // Filter by status
    if (isset($_GET['status'])) {
        switch ($_GET['status']) {
            case 'unseen':
                $where[] = "e.seen_date IS NULL";
                break;
            case 'seen':
                $where[] = "e.seen_date IS NOT NULL AND e.answered_date IS NULL";
                break;
            case 'answered':
                $where[] = "e.answered_date IS NOT NULL";
                break;
            case 'completed':
                $where[] = "e.completed = 1";
                break;
        }
    }
    
    // Search
    if (isset($_GET['search']) && !empty($_GET['search'])) {
        $where[] = "(e.subject LIKE ? OR e.email_content LIKE ? OR e.body LIKE ? OR e.source_bu LIKE ?)";
        $searchTerm = "%{$_GET['search']}%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
    
    $sql = "SELECT 
                e.*,
                u1.full_name as seen_by_name,
                u2.full_name as answered_by_name
            FROM emails e
            LEFT JOIN users u1 ON e.seen_by = u1.id
            LEFT JOIN users u2 ON e.answered_by = u2.id
            $whereClause
            ORDER BY e.created_at DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $emails = $stmt->fetchAll();
    
    sendResponse(['emails' => $emails]);
}

// GET - Single email
if ($method === 'GET' && isset($_GET['id'])) {
    $stmt = $conn->prepare("
        SELECT 
            e.*,
            u1.full_name as seen_by_name,
            u2.full_name as answered_by_name
        FROM emails e
        LEFT JOIN users u1 ON e.seen_by = u1.id
        LEFT JOIN users u2 ON e.answered_by = u2.id
        WHERE e.id = ?
    ");
    $stmt->execute([$_GET['id']]);
    $email = $stmt->fetch();
    
    if ($email) {
        // Check permissions
        if ($user['role'] !== 'admin' && $email['source_bu'] !== $user['source_bu']) {
            sendError('Access denied', 403);
        }
        sendResponse(['email' => $email]);
    } else {
        sendError('Email not found', 404);
    }
}

// POST - Create new email
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (empty($data['source_bu']) || (empty($data['email_content']) && empty($data['subject']))) {
        sendError('Missing required fields');
    }
    
    // Check if user can create for this BU
    if ($user['role'] !== 'admin' && $data['source_bu'] !== $user['source_bu']) {
        sendError('Cannot create email for different BU', 403);
    }
    
    $stmt = $conn->prepare("
        INSERT INTO emails (source_bu, subject, body, email_content, call_result, completed, from_email, received_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $subject = $data['subject'] ?? $data['email_content'] ?? '';
    $body = $data['body'] ?? $data['call_result'] ?? '';

    $stmt->execute([
        $data['source_bu'],
        $subject,
        $body,
        $data['email_content'] ?? $subject,
        $data['call_result'] ?? $body,
        isset($data['completed']) ? (int)$data['completed'] : 0,
        $data['from_email'] ?? null,
        $data['received_at'] ?? null
    ]);
    
    $emailId = $conn->lastInsertId();
    
    // Log activity
    $stmt = $conn->prepare("INSERT INTO activity_log (email_id, user_id, action) VALUES (?, ?, 'created')");
    $stmt->execute([$emailId, $user['id']]);
    
    // Fetch and return created email
    $stmt = $conn->prepare("SELECT * FROM emails WHERE id = ?");
    $stmt->execute([$emailId]);
    $email = $stmt->fetch();
    
    sendResponse(['email' => $email, 'message' => 'Email created successfully'], 201);
}

// PUT - Update email
if ($method === 'PUT' || ($method === 'POST' && isset($_GET['_method']) && $_GET['_method'] === 'PUT')) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (empty($data['id'])) {
        sendError('Email ID required');
    }
    
    // Get existing email
    $stmt = $conn->prepare("SELECT * FROM emails WHERE id = ?");
    $stmt->execute([$data['id']]);
    $existingEmail = $stmt->fetch();
    
    if (!$existingEmail) {
        sendError('Email not found', 404);
    }
    
    // Check permissions
    if ($user['role'] !== 'admin' && $existingEmail['source_bu'] !== $user['source_bu']) {
        sendError('Access denied', 403);
    }
    
    $updates = [];
    $params = [];
    
    if (isset($data['source_bu'])) {
        $updates[] = "source_bu = ?";
        $params[] = $data['source_bu'];
    }
    if (isset($data['email_content'])) {
        $updates[] = "email_content = ?";
        $params[] = $data['email_content'];
    }
    if (isset($data['subject'])) {
        $updates[] = "subject = ?";
        $params[] = $data['subject'];
    }
    if (isset($data['body'])) {
        $updates[] = "body = ?";
        $params[] = $data['body'];
    }
    if (isset($data['call_result'])) {
        $updates[] = "call_result = ?";
        $params[] = $data['call_result'];
    }
    if (isset($data['from_email'])) {
        $updates[] = "from_email = ?";
        $params[] = $data['from_email'];
    }
    if (isset($data['received_at'])) {
        $updates[] = "received_at = ?";
        $params[] = $data['received_at'];
    }
    if (isset($data['completed'])) {
        $updates[] = "completed = ?";
        $params[] = (int)$data['completed'];
    }
    if (isset($data['seen'])) {
        if ($data['seen']) {
            $updates[] = "seen_date = NOW(), seen_by = ?";
            $params[] = $user['id'];
        } else {
            $updates[] = "seen_date = NULL, seen_by = NULL";
        }
    }
    if (isset($data['answered'])) {
        if ($data['answered']) {
            $updates[] = "answered_date = NOW(), answered_by = ?";
            $params[] = $user['id'];
        } else {
            $updates[] = "answered_date = NULL, answered_by = NULL";
        }
    }
    
    if (empty($updates)) {
        sendError('No fields to update');
    }
    
    $params[] = $data['id'];
    $sql = "UPDATE emails SET " . implode(", ", $updates) . " WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    
    // Log activity
    $action = 'updated';
    if (isset($data['seen'])) $action = $data['seen'] ? 'marked_seen' : 'unmarked_seen';
    if (isset($data['answered'])) $action = $data['answered'] ? 'marked_answered' : 'unmarked_answered';
    
    $stmt = $conn->prepare("INSERT INTO activity_log (email_id, user_id, action) VALUES (?, ?, ?)");
    $stmt->execute([$data['id'], $user['id'], $action]);
    
    // Fetch and return updated email
    $stmt = $conn->prepare("
        SELECT 
            e.*,
            u1.full_name as seen_by_name,
            u2.full_name as answered_by_name
        FROM emails e
        LEFT JOIN users u1 ON e.seen_by = u1.id
        LEFT JOIN users u2 ON e.answered_by = u2.id
        WHERE e.id = ?
    ");
    $stmt->execute([$data['id']]);
    $email = $stmt->fetch();
    
    sendResponse(['email' => $email, 'message' => 'Email updated successfully']);
}

// DELETE - Delete email
if ($method === 'DELETE' || ($method === 'POST' && isset($_GET['_method']) && $_GET['_method'] === 'DELETE')) {
    $id = isset($_GET['id']) ? $_GET['id'] : null;
    
    if (!$id) {
        $data = json_decode(file_get_contents('php://input'), true);
        $id = $data['id'] ?? null;
    }
    
    if (!$id) {
        sendError('Email ID required');
    }
    
    // Get email to check permissions
    $stmt = $conn->prepare("SELECT * FROM emails WHERE id = ?");
    $stmt->execute([$id]);
    $email = $stmt->fetch();
    
    if (!$email) {
        sendError('Email not found', 404);
    }
    
    // Check permissions (only admin or same BU can delete)
    if ($user['role'] !== 'admin' && $email['source_bu'] !== $user['source_bu']) {
        sendError('Access denied', 403);
    }
    
    $stmt = $conn->prepare("DELETE FROM emails WHERE id = ?");
    $stmt->execute([$id]);
    
    sendResponse(['message' => 'Email deleted successfully']);
}

sendError('Invalid request', 400);
?>