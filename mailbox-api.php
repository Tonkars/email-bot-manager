<?php
// mailbox-api.php - Sync emails from mailbox with bodies

require_once 'config.php';
require_once 'graph-config.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$db = new Database();
$conn = $db->getConnection();
$user = getCurrentUser();

// POST - Sync emails from mailbox
if ($method === 'POST') {
    $action = $_GET['action'] ?? null;

    if ($action === 'sync-mailbox') {
        $data = json_decode(file_get_contents('php://input'), true);

        $mailbox = $data['mailbox'] ?? null;
        $password = $data['password'] ?? null;
        $folder = $data['folder'] ?? 'inbox';
        $maxEmails = min($data['max_emails'] ?? 100, 1000);
        $businessUnit = $data['business_unit'] ?? null;

        if (!$mailbox || !$password) {
            sendError('Mailbox email and password are required', 400);
        }

        // Try IMAP first (works with most Outlook/Office365)
        $emails = syncViaIMAP($mailbox, $password, $folder, $maxEmails);

        if (!$emails || empty($emails)) {
            sendError('No emails found or sync failed', 400);
        }

        // Process and store emails
        $syncedCount = 0;
        $businessUnitsFound = [];

        foreach ($emails as $email) {
            $subject = trim($email['subject'] ?? 'No Subject');
            $bodyContent = '';

            if (isset($email['body']['content'])) {
                $bodyContent = $email['body']['content'];
            } elseif (isset($email['body']) && is_string($email['body'])) {
                $bodyContent = $email['body'];
            } elseif (isset($email['bodyPreview'])) {
                $bodyContent = $email['bodyPreview'];
            }

            $bodyPreview = $email['bodyPreview'] ?? substr(strip_tags($bodyContent), 0, 200);
            $from = $email['from']['emailAddress']['address'] ?? $mailbox;
            $receivedAt = $email['receivedDateTime'] ?? date('Y-m-d H:i:s');

            // Extract business unit from subject and body
            $extractedBU = extractBusinessUnit($subject, $body, $businessUnit);

            // Check if email already exists
            $stmt = $conn->prepare("SELECT id FROM emails WHERE source_bu = ? AND subject = ? AND from_email = ? AND received_at = ? LIMIT 1");
            $stmt->execute([$extractedBU, $subject, $from, $receivedAt]);

            if (!$stmt->fetch()) {
                // Insert new email
                $stmt = $conn->prepare("
                    INSERT INTO emails (source_bu, subject, body, email_content, call_result, created_at, from_email, received_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $extractedBU,
                    $subject,
                    $bodyContent,
                    $subject, // legacy compatibility
                    $bodyPreview,
                    $receivedAt,
                    $from,
                    $receivedAt
                ]);

                $syncedCount++;

                if (!in_array($extractedBU, $businessUnitsFound)) {
                    $businessUnitsFound[] = $extractedBU;
                }
            }
        }

        // Log sync activity
        $stmt = $conn->prepare("
            INSERT INTO activity_log (user_id, action, old_value, new_value)
            VALUES (?, 'MAILBOX_SYNC', ?, ?)
        ");
        $stmt->execute([$user['id'], $mailbox, $syncedCount . ' emails synced']);

        sendResponse([
            'success' => true,
            'synced_count' => $syncedCount,
            'business_units_found' => count($businessUnitsFound),
            'message' => 'Sync completed successfully'
        ]);
    }
}

// GET - Fetch synced emails
if ($method === 'GET') {
    $action = $_GET['action'] ?? null;

    if ($action === 'get-emails') {
        $businessUnit = $_GET['bu'] ?? null;
        $limit = min($_GET['limit'] ?? 50, 100);

        $query = "SELECT id, source_bu, subject, body, email_content, call_result, from_email, received_at, created_at FROM emails WHERE 1=1";
        $params = [];

        if ($businessUnit) {
            $query .= " AND source_bu = ?";
            $params[] = $businessUnit;
        }

        $query .= " ORDER BY created_at DESC LIMIT ?";
        $params[] = $limit;

        $stmt = $conn->prepare($query);
        $stmt->execute($params);
        $emails = $stmt->fetchAll();

        sendResponse(['emails' => $emails]);
    }
}

/**
 * Sync emails via Microsoft Graph API
 */
function syncViaGraphAPI($accessToken, $folder, $maxEmails) {
    $folderMap = [
        'inbox' => 'Inbox',
        'sent' => 'Sent Items',
        'drafts' => 'Drafts',
        'archive' => 'All Mail'
    ];

    $folderName = $folderMap[$folder] ?? 'Inbox';

    $url = GRAPH_API_URL . '/me/mailFolders?$filter=displayName eq \'' . urlencode($folderName) . '\'';

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $folderData = json_decode($response, true);

    if (!isset($folderData['value'][0]['id'])) {
        return null;
    }

    $folderId = $folderData['value'][0]['id'];

    // Fetch messages
    $url = GRAPH_API_URL . '/me/mailFolders/' . $folderId . '/messages';
    $url .= '?$top=' . $maxEmails;
    $url .= '&$select=id,subject,from,receivedDateTime,bodyPreview,body,isRead';
    $url .= '&$orderby=receivedDateTime desc';

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);

    return $data['value'] ?? [];
}

/**
 * Sync emails via IMAP (works with Outlook/Office365)
 */
function syncViaIMAP($mailbox, $password, $folder, $maxEmails) {
    // IMAP server settings for Outlook/Office365
    $imapServer = 'outlook.office365.com';
    $imapPort = 993;

    // Map folder names to IMAP folder names
    $folderMap = [
        'inbox' => 'INBOX',
        'sent' => '[Gmail]/Sent Mail', // Try common variations
        'drafts' => '[Gmail]/Drafts',
        'archive' => '[Gmail]/All Mail'
    ];

    $imapFolder = $folderMap[$folder] ?? 'INBOX';

    // Try to connect via IMAP
    $imapStream = @imap_open("{" . $imapServer . ":" . $imapPort . "/imap/ssl}INBOX", $mailbox, $password, OP_HALFOPEN);

    if (!$imapStream) {
        return null;
    }

    // Get mailboxes and find the folder
    $mailboxes = @imap_getmailboxes($imapStream, "{" . $imapServer . ":" . $imapPort . "/imap/ssl}", "*");

    if (!$mailboxes) {
        @imap_close($imapStream);
        return null;
    }

    // Find matching folder
    $targetFolder = null;
    foreach ($mailboxes as $mailbox_info) {
        $mailbox_name = $mailbox_info->name;
        
        // Extract folder name
        $folderName = substr($mailbox_name, strrpos($mailbox_name, '}') + 1);
        
        if (stripos($folderName, 'sent') !== false || $folderName === 'Sent Items') {
            $targetFolder = $mailbox_name;
            break;
        } elseif ($folderName === 'INBOX') {
            $targetFolder = $mailbox_name;
        }
    }

    if (!$targetFolder) {
        $targetFolder = "{" . $imapServer . ":" . $imapPort . "/imap/ssl}INBOX";
    }

    // Re-open the correct folder
    @imap_close($imapStream);
    $imapStream = @imap_open($targetFolder, $mailbox, $password);

    if (!$imapStream) {
        return null;
    }

    // Get email count
    $check = @imap_check($imapStream);
    $emailCount = min($maxEmails, $check->Nmsgs);

    $emails = [];

    // Fetch emails from newest to oldest
    for ($i = $emailCount; $i >= max(1, $emailCount - $maxEmails + 1); $i--) {
        $headers = @imap_header($imapStream, $i);
        
        if (!$headers) continue;

        $structure = @imap_fetchstructure($imapStream, $i);
        $body = getEmailBody($imapStream, $i, $structure);

        $email = [
            'id' => $i,
            'subject' => isset($headers->subject) ? imap_utf8($headers->subject) : 'No Subject',
            'from' => [
                'emailAddress' => [
                    'address' => isset($headers->from[0]->mailbox) ? 
                        $headers->from[0]->mailbox . '@' . $headers->from[0]->host : 'unknown'
                ]
            ],
            'receivedDateTime' => date('Y-m-d H:i:s', strtotime($headers->date ?? 'now')),
            'bodyPreview' => substr(strip_tags($body), 0, 100),
            'body' => [
                'content' => $body
            ]
        ];

        $emails[] = $email;
    }

    @imap_close($imapStream);

    return $emails;
}

/**
 * Extract email body from IMAP message
 */
function getEmailBody($imapStream, $messageNum, $structure) {
    $body = '';

    if (!isset($structure->parts)) {
        // Single part message
        $body = @imap_fetchbody($imapStream, $messageNum, 1);
    } else {
        // Multi-part message - try to get text part first
        foreach ($structure->parts as $partNum => $part) {
            if ($part->type == 0) { // 0 = text
                $body = @imap_fetchbody($imapStream, $messageNum, $partNum + 1);
                break;
            }
        }

        // If no text found, try HTML
        if (empty($body)) {
            foreach ($structure->parts as $partNum => $part) {
                if ($part->type == 1) { // 1 = multipart
                    $body = @imap_fetchbody($imapStream, $messageNum, $partNum + 1);
                    break;
                }
            }
        }
    }

    // Handle encoding
    if (isset($structure->encoding)) {
        if ($structure->encoding == 3) { // BASE64
            $body = base64_decode($body);
        } elseif ($structure->encoding == 4) { // QUOTED-PRINTABLE
            $body = quoted_printable_decode($body);
        }
    }

    return trim($body);
}

/**
 * Extract business unit from email subject and content
 * Extracts specific brand/project names like "Ergotrak", "DAF", "Linde", etc.
 */
function extractBusinessUnit($subject, $content = '', $preferredBU = null) {
    if ($preferredBU) {
        return strtoupper($preferredBU);
    }

    // Define brand/project patterns with their keywords
    $brandPatterns = [
        // Ergotrak related
        'ERGOTRAK' => ['ergotrak', 'ζήτημα για', 'issue for'],
        
        // Vehicles/Brands
        'DAF' => ['daf', 'daf trucks', 'daf vehicle'],
        'LINDE' => ['linde', 'linde equipment', 'linde forklift'],
        'HINO' => ['hino', 'hino truck'],
        'VOLVO' => ['volvo', 'volvo truck'],
        
        // Sfakianakis locations/branches
        'SFAKIANAKIS_67' => ['μαραθώνος 67', 'marathonos 67', 'marathon 67'],
        'SFAKIANAKIS_NORTH' => ['βορείου ελλάδος', 'northern greece', 'υποκατάστημα βορείου'],
        'SFAKIANAKIS_SOUTH' => ['νότιου ελλάδος', 'southern greece', 'υποκατάστημα νότιου'],
        
        // Spare parts/Services
        'ΑΝΤΑΛΛΑΚΤΙΚΑ' => ['ανταλλακτικά', 'spare parts', 'parts'],
        'ΤΕΧΝΙΚΗ_ΥΠΟΣΤΗΡΙΞΗ' => ['τεχνική υποστήριξη', 'technical support', 'technical'],
        
        // Communication types
        'ΤΗΛΕΦΩΝΙΚΗ_ΕΠΙΚΟΙΝΩΝΙΑ' => ['τηλεφωνική επικοινωνία', 'telephone communication'],
    ];

    $subjectLower = strtolower($subject);
    $contentLower = strtolower($content);
    $fullText = $subjectLower . ' ' . $contentLower;

    // First, try to find exact brand matches in subject (higher priority)
    foreach ($brandPatterns as $brandName => $keywords) {
        foreach ($keywords as $keyword) {
            if (strpos($subjectLower, $keyword) !== false) {
                return $brandName;
            }
        }
    }

    // Then search in full text
    foreach ($brandPatterns as $brandName => $keywords) {
        foreach ($keywords as $keyword) {
            if (strpos($fullText, $keyword) !== false) {
                return $brandName;
            }
        }
    }

    // Extract brand name from common Ergotrak pattern: "Ergotrak: Ζήτημα για [BRAND]"
    if (preg_match('/ergotrak:\s*ζήτημα για\s*([^,]+)/i', $subject, $matches)) {
        $brand = trim($matches[1]);
        return strtoupper('ERGOTRAK_' . $brand);
    }

    // Extract from Sfakianakis pattern: "Αίτημα για ... ([LOCATION])"
    if (preg_match('/αίτημα για\s*[^-]*[-–]\s*\(([^)]+)\)/i', $subject, $matches)) {
        $location = trim($matches[1]);
        return strtoupper('SFAKIANAKIS_' . str_replace(' ', '_', $location));
    }

    // If no pattern matched, return first word or GENERAL
    $words = explode(':', $subject);
    if (count($words) > 0) {
        $firstPart = trim($words[0]);
        if (!empty($firstPart) && strlen($firstPart) > 2) {
            return strtoupper(substr($firstPart, 0, 30)); // First 30 chars
        }
    }

    return 'GENERAL';
}

sendError('Invalid request', 400);
?>
