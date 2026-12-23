
<?php
/*
|--------------------------------------------------------------------------
| STUDENTMS - DATABASE CONNECTION
|--------------------------------------------------------------------------
| Project  : Student Management System
| Database : studentMS
| Host     : localhost
| Port     : 3306
| Username : admin
| Password : admin
| Connection: PDO
|--------------------------------------------------------------------------
*/

// ============================================
// DATABASE CONFIGURATION
// ============================================

$host = "localhost";
$port = 3306;

$dbname = "studentMS";

$username = "admin";
$password = "admin";


// ============================================
// PDO DATABASE CONNECTION
// ============================================

try {

    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",

        $username,
        $password,

        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    // Save error in Apache/PHP error log
    error_log(
        "StudentMS Database Error: " . $e->getMessage()
    );

    // Display safe error message
    die(
        "Database connection failed. Please check your configuration."
    );

}
