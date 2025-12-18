<?php
// config-api.php - Configuration API for Microsoft Graph

require_once 'config.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$db = new Database();
$conn = $db->getConnection();
$user = getCurrentUser();

// GET - Load configuration
if ($method === 'GET') {
    // Only admins can view configuration
    if ($user['role'] !== 'admin') {
        sendError('Only administrators can view configuration', 403);
    }

    // Read from config file or database
    $configFile = __DIR__ . '/.env.local';
    $config = [];

    if (file_exists($configFile)) {
        $lines = file($configFile);
        foreach ($lines as $line) {
            $line = trim($line);
            if (!empty($line) && $line[0] !== '#') {
                list($key, $value) = explode('=', $line, 2);
                $config[strtolower(trim($key))] = trim($value, '\'"');
            }
        }
    }

    sendResponse([
        'config' => [
            'client_id' => $config['graph_client_id'] ?? '',
            'tenant_id' => $config['graph_tenant_id'] ?? 'common',
            'client_secret' => $config['graph_client_secret'] ? '••••••••' : ''
        ]
    ]);
}

// POST - Save configuration
if ($method === 'POST') {
    // Only admins can modify configuration
    if ($user['role'] !== 'admin') {
        sendError('Only administrators can modify configuration', 403);
    }

    $data = json_decode(file_get_contents('php://input'), true);

    if (empty($data['client_id']) || empty($data['client_secret']) || empty($data['tenant_id'])) {
        sendError('Client ID, Client Secret, and Tenant ID are required', 400);
    }

    // Validate format (basic)
    if (strlen($data['client_id']) < 10) {
        sendError('Invalid Client ID format', 400);
    }

    if (strlen($data['client_secret']) < 10) {
        sendError('Invalid Client Secret format', 400);
    }

    // Save to .env.local file
    $configFile = __DIR__ . '/.env.local';
    $envContent = "# Microsoft Graph Configuration\n";
    $envContent .= "GRAPH_CLIENT_ID=" . $data['client_id'] . "\n";
    $envContent .= "GRAPH_CLIENT_SECRET=" . $data['client_secret'] . "\n";
    $envContent .= "GRAPH_TENANT_ID=" . $data['tenant_id'] . "\n";
    $envContent .= "GRAPH_REDIRECT_URI=http://localhost/email-bot-manager/graph-callback.php\n";

    if (file_put_contents($configFile, $envContent)) {
        // Log configuration change
        $stmt = $conn->prepare("
            INSERT INTO activity_log (email_id, user_id, action, old_value, new_value)
            VALUES (NULL, ?, 'CONFIG_UPDATED', 'Graph API Credentials', 'Updated')
        ");
        $stmt->execute([$user['id']]);

        sendResponse([
            'success' => true,
            'message' => 'Configuration saved successfully'
        ]);
    } else {
        sendError('Failed to save configuration file', 500);
    }
}

sendError('Invalid request', 400);
?>
