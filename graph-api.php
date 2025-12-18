<?php
// graph-api.php - Microsoft Graph API Endpoints

require_once 'config.php';
require_once 'graph-config.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$db = new Database();
$conn = $db->getConnection();
$user = getCurrentUser();

// Get access token from database
$stmt = $conn->prepare("SELECT graph_access_token, graph_refresh_token, graph_token_expires FROM users WHERE id = ?");
$stmt->execute([$user['id']]);
$tokenData = $stmt->fetch();

if (!$tokenData || !$tokenData['graph_access_token']) {
    sendError('Microsoft Graph not connected', 401);
}

$graph = new GraphAPI($tokenData['graph_access_token']);

// GET /graph-api.php - Fetch emails from Outlook
if ($method === 'GET') {
    $action = $_GET['action'] ?? null;
    
    if ($action === 'emails') {
        $top = $_GET['top'] ?? 50;
        $filter = $_GET['filter'] ?? null;
        
        $result = $graph->getEmails($filter, $top);
        
        if (isset($result['error'])) {
            sendError('Failed to fetch emails: ' . $result['error']['message'], 400);
        }
        
        // Transform Microsoft Graph response to our format
        $emails = [];
        if (isset($result['value'])) {
            foreach ($result['value'] as $email) {
                $emails[] = [
                    'id' => $email['id'],
                    'source_bu' => $email['from']['emailAddress']['address'] ?? 'Unknown',
                    'subject' => $email['subject'] ?? '',
                    'body' => $email['body']['content'] ?? '',
                    'from_email' => $email['from']['emailAddress']['address'] ?? null,
                    'received_at' => $email['receivedDateTime'] ?? null,
                    'email_content' => $email['subject'], // legacy compatibility
                    'call_result' => $email['bodyPreview'] ?? '',
                    'is_read' => $email['isRead'],
                    'has_attachments' => $email['hasAttachments'],
                    'from' => $email['from']['emailAddress'],
                    'to' => $email['toRecipients'] ?? [],
                    'cc' => $email['ccRecipients'] ?? []
                ];
            }
        }
        
        sendResponse(['emails' => $emails]);
    }
    
    if ($action === 'email') {
        $messageId = $_GET['id'] ?? null;
        
        if (!$messageId) {
            sendError('Message ID required', 400);
        }
        
        $result = $graph->getEmailById($messageId);
        
        if (isset($result['error'])) {
            sendError('Failed to fetch email: ' . $result['error']['message'], 400);
        }
        
        sendResponse([
            'email' => [
                'id' => $result['id'],
                'subject' => $result['subject'],
                'from' => $result['from']['emailAddress'],
                'to' => $result['toRecipients'] ?? [],
                'cc' => $result['ccRecipients'] ?? [],
                'body' => $result['body']['content'],
                'is_read' => $result['isRead'],
                'has_attachments' => $result['hasAttachments'],
                'received_at' => $result['receivedDateTime'],
                'body_preview' => $result['bodyPreview']
            ]
        ]);
    }
    
    if ($action === 'status') {
        sendResponse([
            'connected' => true,
            'user_email' => $user['username']
        ]);
    }
}

// POST /graph-api.php - Mark email as read
if ($method === 'POST') {
    $action = $_GET['action'] ?? null;
    $data = json_decode(file_get_contents('php://input'), true);
    
    if ($action === 'mark-read') {
        $messageId = $data['messageId'] ?? null;
        
        if (!$messageId) {
            sendError('Message ID required', 400);
        }
        
        $result = $graph->markAsRead($messageId);
        
        if (isset($result['error'])) {
            sendError('Failed to mark email as read: ' . $result['error']['message'], 400);
        }
        
        sendResponse(['success' => true]);
    }
    
    if ($action === 'reply') {
        $messageId = $data['messageId'] ?? null;
        $replyText = $data['reply'] ?? null;
        
        if (!$messageId || !$replyText) {
            sendError('Message ID and reply text required', 400);
        }
        
        $result = $graph->sendReply($messageId, $replyText);
        
        if (isset($result['error'])) {
            sendError('Failed to send reply: ' . $result['error']['message'], 400);
        }
        
        sendResponse(['success' => true]);
    }
}

sendError('Invalid request', 400);
?>
