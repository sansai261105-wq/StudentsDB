
<?php

require_once "../includes/functions.php";

// ==========================================
// STUDENTMS - SECURE LOGOUT
// ==========================================

// 1. Allow POST request only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    http_response_code(405);
    exit("Method Not Allowed");
}

// 2. Verify CSRF Token
if (!verify_csrf()) {
    http_response_code(403);
    exit("Invalid security token. Please try again.");
}

// 3. Destroy session and session cookie
destroy_user_session();

// 4. Redirect to login page
header("Location: login.php");
exit;
