<?php
// graph-config.php - Microsoft Graph API Configuration

// Load from environment file if exists
$envFile = __DIR__ . '/.env.local';
if (file_exists($envFile)) {
    $lines = file($envFile);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!empty($line) && $line[0] !== '#') {
            list($key, $value) = explode('=', $line, 2);
            putenv(trim($key) . '=' . trim($value, '\'"'));
        }
    }
}

// Microsoft Graph OAuth2 Configuration
define('GRAPH_CLIENT_ID', getenv('GRAPH_CLIENT_ID') ?: 'YOUR_CLIENT_ID');
define('GRAPH_CLIENT_SECRET', getenv('GRAPH_CLIENT_SECRET') ?: 'YOUR_CLIENT_SECRET');
define('GRAPH_TENANT_ID', getenv('GRAPH_TENANT_ID') ?: 'common');
define('GRAPH_REDIRECT_URI', getenv('GRAPH_REDIRECT_URI') ?: 'http://localhost/email-bot-manager/graph-callback.php');

// Microsoft Graph API Base URL
define('GRAPH_API_URL', 'https://graph.microsoft.com/v1.0');

// OAuth2 URLs
define('GRAPH_AUTH_URL', "https://login.microsoftonline.com/{GRAPH_TENANT_ID}/oauth2/v2.0/authorize");
define('GRAPH_TOKEN_URL', "https://login.microsoftonline.com/{GRAPH_TENANT_ID}/oauth2/v2.0/token");

// Scopes required for email access
define('GRAPH_SCOPES', 'Mail.Read Mail.ReadWrite offline_access');

class GraphAPI {
    private $accessToken = null;
    private $refreshToken = null;
    
    public function __construct($accessToken = null) {
        $this->accessToken = $accessToken;
        if (isset($_SESSION['graph_refresh_token'])) {
            $this->refreshToken = $_SESSION['graph_refresh_token'];
        }
    }
    
    /**
     * Get the authorization URL for OAuth2 flow
     */
    public function getAuthorizationUrl() {
        $params = [
            'client_id' => GRAPH_CLIENT_ID,
            'redirect_uri' => GRAPH_REDIRECT_URI,
            'response_type' => 'code',
            'scope' => GRAPH_SCOPES,
            'response_mode' => 'query'
        ];
        return GRAPH_AUTH_URL . '?' . http_build_query($params);
    }
    
    /**
     * Exchange authorization code for access token
     */
    public function exchangeCodeForToken($code) {
        $params = [
            'client_id' => GRAPH_CLIENT_ID,
            'client_secret' => GRAPH_CLIENT_SECRET,
            'code' => $code,
            'redirect_uri' => GRAPH_REDIRECT_URI,
            'grant_type' => 'authorization_code',
            'scope' => GRAPH_SCOPES
        ];
        
        $response = $this->makeRequest('POST', GRAPH_TOKEN_URL, $params, false);
        
        if (isset($response['access_token'])) {
            $this->accessToken = $response['access_token'];
            
            if (isset($response['refresh_token'])) {
                $this->refreshToken = $response['refresh_token'];
                $_SESSION['graph_refresh_token'] = $this->refreshToken;
            }
            
            // Store token expiration
            if (isset($response['expires_in'])) {
                $_SESSION['graph_token_expires'] = time() + $response['expires_in'];
            }
            
            return $response;
        }
        
        return null;
    }
    
    /**
     * Refresh the access token using refresh token
     */
    public function refreshAccessToken() {
        if (!$this->refreshToken) {
            return false;
        }
        
        $params = [
            'client_id' => GRAPH_CLIENT_ID,
            'client_secret' => GRAPH_CLIENT_SECRET,
            'refresh_token' => $this->refreshToken,
            'grant_type' => 'refresh_token',
            'scope' => GRAPH_SCOPES
        ];
        
        $response = $this->makeRequest('POST', GRAPH_TOKEN_URL, $params, false);
        
        if (isset($response['access_token'])) {
            $this->accessToken = $response['access_token'];
            
            if (isset($response['refresh_token'])) {
                $this->refreshToken = $response['refresh_token'];
                $_SESSION['graph_refresh_token'] = $this->refreshToken;
            }
            
            if (isset($response['expires_in'])) {
                $_SESSION['graph_token_expires'] = time() + $response['expires_in'];
            }
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Get user's emails from Outlook
     */
    public function getEmails($filter = null, $top = 50) {
        if (!$this->accessToken) {
            return ['error' => 'No access token'];
        }
        
        $url = GRAPH_API_URL . '/me/messages?$top=' . $top . '&$orderby=receivedDateTime desc';
        
        if ($filter) {
            $url .= '&$filter=' . urlencode($filter);
        }
        
        // Select specific fields to optimize performance
        $url .= '&$select=id,subject,from,receivedDateTime,bodyPreview,body,isRead,hasAttachments';
        
        $response = $this->makeRequest('GET', $url);
        
        if (isset($response['error'])) {
            return $response;
        }
        
        return $response;
    }
    
    /**
     * Get a specific email by ID
     */
    public function getEmailById($messageId) {
        if (!$this->accessToken) {
            return ['error' => 'No access token'];
        }
        
        $url = GRAPH_API_URL . '/me/messages/' . $messageId;
        $url .= '?$select=id,subject,from,receivedDateTime,bodyPreview,body,isRead,hasAttachments,toRecipients,ccRecipients';
        
        return $this->makeRequest('GET', $url);
    }
    
    /**
     * Mark email as read
     */
    public function markAsRead($messageId) {
        if (!$this->accessToken) {
            return ['error' => 'No access token'];
        }
        
        $url = GRAPH_API_URL . '/me/messages/' . $messageId;
        $data = ['isRead' => true];
        
        return $this->makeRequest('PATCH', $url, $data);
    }
    
    /**
     * Send a reply to an email
     */
    public function sendReply($messageId, $replyText) {
        if (!$this->accessToken) {
            return ['error' => 'No access token'];
        }
        
        $url = GRAPH_API_URL . '/me/messages/' . $messageId . '/reply';
        
        $data = [
            'comment' => $replyText,
            'message' => [
                'subject' => 'RE: ',
                'body' => [
                    'contentType' => 'text',
                    'content' => $replyText
                ]
            ]
        ];
        
        return $this->makeRequest('POST', $url, $data);
    }
    
    /**
     * Get email attachments
     */
    public function getAttachments($messageId) {
        if (!$this->accessToken) {
            return ['error' => 'No access token'];
        }
        
        $url = GRAPH_API_URL . '/me/messages/' . $messageId . '/attachments';
        
        return $this->makeRequest('GET', $url);
    }
    
    /**
     * Make HTTP request to Microsoft Graph API
     */
    private function makeRequest($method, $url, $data = null, $useAuthHeader = true) {
        $ch = curl_init();
        
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => 30
        ]);
        
        // Add headers
        $headers = ['Content-Type: application/json'];
        
        if ($useAuthHeader && $this->accessToken) {
            $headers[] = 'Authorization: Bearer ' . $this->accessToken;
        }
        
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        
        // Add body for POST/PATCH requests
        if ($data && in_array($method, ['POST', 'PATCH', 'PUT'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        curl_close($ch);
        
        if ($error) {
            return ['error' => $error];
        }
        
        $decoded = json_decode($response, true);
        
        // Handle token expiration
        if ($httpCode === 401 && $decoded && isset($decoded['error']) && $decoded['error']['code'] === 'AuthenticationError') {
            if ($this->refreshAccessToken()) {
                // Retry the request with new token
                return $this->makeRequest($method, $url, $data, $useAuthHeader);
            }
        }
        
        return $decoded ?: ['error' => 'Invalid response'];
    }
    
    /**
     * Check if access token is still valid
     */
    public function isTokenValid() {
        if (!isset($_SESSION['graph_token_expires'])) {
            return false;
        }
        
        return time() < $_SESSION['graph_token_expires'];
    }
}
?>
