<?php
// graph-callback.php - OAuth2 Callback Handler

require_once 'config.php';
require_once 'graph-config.php';

$db = new Database();
$conn = $db->getConnection();

// Must be logged in
if (!isLoggedIn()) {
    header('Location: login.html');
    exit();
}

$user = getCurrentUser();

// Handle authorization code
if (isset($_GET['code'])) {
    $graph = new GraphAPI();
    $tokenResponse = $graph->exchangeCodeForToken($_GET['code']);
    
    if ($tokenResponse && isset($tokenResponse['access_token'])) {
        // Store tokens in database
        $stmt = $conn->prepare("
            UPDATE users 
            SET graph_access_token = ?, graph_refresh_token = ?, graph_token_expires = ?
            WHERE id = ?
        ");
        
        $expiresAt = date('Y-m-d H:i:s', time() + ($tokenResponse['expires_in'] ?? 3600));
        $stmt->execute([
            $tokenResponse['access_token'],
            $tokenResponse['refresh_token'] ?? null,
            $expiresAt,
            $user['id']
        ]);
        
        $_SESSION['graph_connected'] = true;
        $_SESSION['graph_access_token'] = $tokenResponse['access_token'];
        
        // Redirect back to dashboard with success
        header('Location: index.html?graph=connected');
        exit();
    } else {
        header('Location: index.html?graph=error');
        exit();
    }
}

// Handle error from Microsoft
if (isset($_GET['error'])) {
    header('Location: index.html?graph=error&error_desc=' . urlencode($_GET['error_description'] ?? $_GET['error']));
    exit();
}

header('Location: index.html');
?>
