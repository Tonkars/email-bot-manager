<?php
// session-info.php - Debug Session Information

require_once 'config.php';

$info = [
    'session_id' => session_id(),
    'session_data' => $_SESSION,
    'cookies' => $_COOKIE,
    'is_logged_in' => isLoggedIn(),
    'current_user' => getCurrentUser(),
    'php_version' => phpversion(),
    'session_save_path' => session_save_path(),
    'session_name' => session_name()
];

sendResponse($info);
?>