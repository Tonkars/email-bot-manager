<?php
// graph-auth.php - Get authorization URL

require_once 'config.php';
require_once 'graph-config.php';

requireAuth();

$graph = new GraphAPI();
$authUrl = $graph->getAuthorizationUrl();

sendResponse(['authorization_url' => $authUrl]);
?>
