
<?php

// ==========================================
// STUDENTMS - SECURITY FUNCTIONS
// ==========================================


// ==========================================
// 1. SECURE SESSION CONFIGURATION
// ==========================================

// Configure session before starting it.
// This file must be included before HTML output.

if (session_status() === PHP_SESSION_NONE) {

    // Prevent session ID from being accepted through URLs.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    // Detect HTTPS.
    $isSecure = (
        isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    );

    // Secure session cookie settings.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}


// ==========================================
// 2. DATABASE CONNECTION
// ==========================================

require_once __DIR__ . "/../config/database.php";


// ==========================================
// 3. ESCAPE OUTPUT - XSS PROTECTION
// ==========================================

function e($value) {

    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


// ==========================================
// 4. CHECK LOGIN
// ==========================================

function is_logged_in() {

    return isset($_SESSION['user_id'])
        && filter_var(
            $_SESSION['user_id'],
            FILTER_VALIDATE_INT
        ) !== false
        && (int)$_SESSION['user_id'] > 0;
}


// ==========================================
// 5. GET CURRENT USER
// ==========================================

function current_user() {

    return [
        'id' => $_SESSION['user_id'] ?? null,

        'fullname' => $_SESSION['fullname'] ?? '',

        'username' => $_SESSION['username'] ?? '',

        'role' => $_SESSION['role'] ?? ''
    ];
}


// ==========================================
// 6. REGENERATE SESSION ID
// ==========================================

// Call after successful login.
// Prevent Session Fixation.

function regenerate_session() {

    if (session_status() === PHP_SESSION_ACTIVE) {

        return session_regenerate_id(true);
    }

    return false;
}


// ==========================================
// 7. VALIDATE CURRENT ACCOUNT FROM DATABASE
// ==========================================

// Verify account status and role using database.
// This prevents rejected or deleted accounts
// from continuing to use an old session.

function validate_current_account() {

    global $pdo;

    if (!is_logged_in()) {

        return false;
    }

    try {

        // Get latest account information.
        $stmt = $pdo->prepare("
            SELECT
                id,
                name,
                username,
                role,
                status
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([
            (int)$_SESSION['user_id']
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Account does not exist.
        if (!$user) {

            return false;
        }

        // Allowed roles.
        $allowedRoles = [
            'Admin',
            'Teacher',
            'Student'
        ];

        // Validate role.
        if (!in_array($user['role'], $allowedRoles, true)) {

            return false;
        }

        // Only Approved accounts can access.
        if ($user['status'] !== 'Approved') {

            return false;
        }

        // Refresh session information.
        $_SESSION['user_id'] = (int)$user['id'];

        $_SESSION['fullname'] = $user['name'];

        $_SESSION['username'] = $user['username'];

        $_SESSION['role'] = $user['role'];

        return true;

    } catch (PDOException $e) {

        // Log technical error.
        error_log(
            "StudentMS Account Validation Error: " .
            $e->getMessage()
        );

        // Fail securely if database check fails.
        return false;
    }
}


// ==========================================
// 8. REQUIRE LOGIN
// ==========================================

function require_login() {

    if (!is_logged_in()) {

        redirect('../auth/login.php');
    }

    // Verify account from database.
    if (!validate_current_account()) {

        destroy_user_session();

        redirect('../auth/login.php');
    }
}


// ==========================================
// 9. CHECK USER ROLE
// ==========================================

function require_role($roles) {

    // Verify login and account status.
    require_login();

    $roles = (array)$roles;

    $currentRole = $_SESSION['role'] ?? '';

    // Reject invalid role configuration.
    if (empty($roles)) {

        http_response_code(403);

        exit(
            "403 Forbidden - Invalid permission configuration."
        );
    }

    // Check permission.
    if (!in_array($currentRole, $roles, true)) {

        http_response_code(403);

        exit(
            "403 Forbidden - You do not have permission."
        );
    }
}


// ==========================================
// 10. ROLE HELPER FUNCTIONS
// ==========================================

function is_admin() {

    return is_logged_in()
        && ($_SESSION['role'] ?? '') === 'Admin';
}


function is_teacher() {

    return is_logged_in()
        && ($_SESSION['role'] ?? '') === 'Teacher';
}


function is_student() {

    return is_logged_in()
        && ($_SESSION['role'] ?? '') === 'Student';
}


// ==========================================
// 11. REDIRECT
// ==========================================

function redirect($url) {

    // Prevent HTTP header injection.
    if (
        !is_string($url) ||
        $url === '' ||
        preg_match('/[\r\n]/', $url)
    ) {

        http_response_code(400);

        exit("Invalid redirect URL.");
    }

    if (headers_sent()) {

        exit(
            "Redirect failed. Headers already sent."
        );
    }

    header("Location: " . $url);

    exit;
}


// ==========================================
// 12. FLASH MESSAGE
// ==========================================

function set_flash($message, $type = "success") {

    $allowedTypes = [
        'success',
        'danger',
        'warning',
        'info'
    ];

    if (!in_array($type, $allowedTypes, true)) {

        $type = 'info';
    }

    $_SESSION['flash'] = [
        'message' => (string)$message,
        'type' => $type
    ];
}


function get_flash() {

    if (!isset($_SESSION['flash'])) {

        return null;
    }

    $flash = $_SESSION['flash'];

    unset($_SESSION['flash']);

    // Validate stored flash message.
    if (
        !is_array($flash) ||
        !isset($flash['message'], $flash['type'])
    ) {

        return null;
    }

    return $flash;
}


// ==========================================
// 13. GENERATE CSRF TOKEN
// ==========================================

function csrf_token() {

    if (
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        strlen($_SESSION['csrf_token']) !== 64
    ) {

        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf_token'];
}


// ==========================================
// 14. VERIFY CSRF TOKEN
// ==========================================

function verify_csrf() {

    // Only accept POST requests.
    if (
        ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    ) {

        return false;
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';

    $formToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($sessionToken) ||
        !is_string($formToken) ||
        $sessionToken === '' ||
        $formToken === ''
    ) {

        return false;
    }

    return hash_equals(
        $sessionToken,
        $formToken
    );
}


// ==========================================
// 15. REFRESH CSRF TOKEN
// ==========================================

// Call after successful login or important
// authentication state changes.

function refresh_csrf_token() {

    $_SESSION['csrf_token'] = bin2hex(
        random_bytes(32)
    );

    return $_SESSION['csrf_token'];
}


// ==========================================
// 16. GET CURRENT STUDENT RECORD
// ==========================================

function get_student_record($pdo) {

    if (!is_logged_in()) {

        return false;
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM students
        WHERE user_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        (int)$_SESSION['user_id']
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


// ==========================================
// 17. GET CURRENT TEACHER RECORD
// ==========================================

function get_teacher_record($pdo) {

    if (!is_logged_in()) {

        return false;
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM teachers
        WHERE user_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        (int)$_SESSION['user_id']
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


// ==========================================
// 18. DESTROY USER SESSION
// ==========================================

function destroy_user_session() {

    if (session_status() !== PHP_SESSION_ACTIVE) {

        return false;
    }

    // Remove all session data.
    $_SESSION = [];

    // Delete session cookie.
    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax'
            ]
        );
    }

    // Destroy session.
    session_destroy();

    return true;
}

?>
