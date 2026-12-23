
<?php

// ==========================================
// STUDENTMS - USER REGISTRATION
// ==========================================

// Start Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Connect Database
require_once "../config/database.php";

// ==========================================
// DEFAULT VALUES
// ==========================================

$error = "";

$name = "";
$username = "";
$email = "";
$role = "Student";
$gender = "";

// ==========================================
// CSRF TOKEN
// ==========================================

if (empty($_SESSION['register_csrf'])) {
    $_SESSION['register_csrf'] = bin2hex(random_bytes(32));
}

// ==========================================
// GENERATE UNIQUE STUDENT CODE
// ==========================================

function generateStudentCode($pdo)
{
    do {
        $code = "STU" . date("Ymd") . random_int(1000, 9999);

        $stmt = $pdo->prepare(
            "SELECT id FROM students WHERE student_code = ? LIMIT 1"
        );

        $stmt->execute([$code]);

        $exists = $stmt->fetch(PDO::FETCH_ASSOC);

    } while ($exists);

    return $code;
}

// ==========================================
// HANDLE REGISTER FORM
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get Form Data
    $name = trim($_POST['name'] ?? "");
    $username = trim($_POST['username'] ?? "");
    $email = trim($_POST['email'] ?? "");
    $password = $_POST['password'] ?? "";
    $confirmPassword = $_POST['confirm_password'] ?? "";
    $role = $_POST['role'] ?? "Student";
    $gender = $_POST['gender'] ?? "";

    // ======================================
    // 1. CHECK CSRF TOKEN
    // ======================================

    $csrfToken = $_POST['csrf_token'] ?? "";

    if (
        empty($_SESSION['register_csrf']) ||
        empty($csrfToken) ||
        !hash_equals($_SESSION['register_csrf'], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page and try again.";
    }

    // ======================================
    // 2. VALIDATE REQUIRED FIELDS
    // ======================================

    elseif (
        $name === "" ||
        $username === "" ||
        $email === "" ||
        $password === "" ||
        $confirmPassword === ""
    ) {
        $error = "Please fill in all required fields.";
    }

    // ======================================
    // 3. VALIDATE NAME
    // ======================================

    elseif (strlen($name) < 3) {
        $error = "Full name must contain at least 3 characters.";
    }

    // ======================================
    // 4. VALIDATE USERNAME
    // ======================================

    elseif (!preg_match('/^[a-zA-Z0-9_]{4,30}$/', $username)) {
        $error = "Username must be 4-30 characters and contain only letters, numbers, and underscores.";
    }

    // ======================================
    // 5. VALIDATE EMAIL
    // ======================================

    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    }

    // ======================================
    // 6. VALIDATE PASSWORD
    // ======================================

    elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    }

    elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";
    }

    // ======================================
    // 7. VALIDATE ROLE
    // ======================================

    elseif (!in_array($role, ['Student', 'Teacher'], true)) {
        $error = "Invalid account role.";
    }

    // ======================================
    // 8. VALIDATE GENDER FOR STUDENT
    // ======================================

    elseif (
        $role === "Student" &&
        !in_array($gender, ['Male', 'Female'], true)
    ) {
        $error = "Please select Male or Female.";
    }

    else {

        try {

            // ==================================
            // CHECK DUPLICATE USERNAME
            // ==================================

            $stmt = $pdo->prepare(
                "SELECT id FROM users WHERE username = ? LIMIT 1"
            );

            $stmt->execute([$username]);

            if ($stmt->fetch()) {
                throw new Exception("Username already exists.");
            }

            // ==================================
            // CHECK DUPLICATE EMAIL
            // ==================================

            $stmt = $pdo->prepare(
                "SELECT id FROM users WHERE email = ? LIMIT 1"
            );

            $stmt->execute([$email]);

            if ($stmt->fetch()) {
                throw new Exception("Email already exists.");
            }

            // ==================================
            // START TRANSACTION
            // ==================================

            $pdo->beginTransaction();

            // Hash Password
            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Student = Approved
            // Teacher = Pending

            $status = ($role === "Student")
                ? "Approved"
                : "Pending";

            // ==================================
            // INSERT USER
            // ==================================

            $stmt = $pdo->prepare("
                INSERT INTO users
                (
                    name,
                    username,
                    email,
                    password,
                    role,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $name,
                $username,
                $email,
                $hashedPassword,
                $role,
                $status
            ]);

            // Get New User ID
            $userId = (int) $pdo->lastInsertId();

            // ==================================
            // CREATE STUDENT PROFILE
            // ==================================

            if ($role === "Student") {

                $studentCode = generateStudentCode($pdo);

                $stmt = $pdo->prepare("
                    INSERT INTO students
                    (
                        user_id,
                        student_code,
                        gender
                    )
                    VALUES (?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $studentCode,
                    $gender
                ]);
            }

            // ==================================
            // COMMIT TRANSACTION
            // ==================================

            $pdo->commit();

            // Remove Old CSRF Token
            unset($_SESSION['register_csrf']);

            // Redirect to Login
            header("Location: login.php?registered=1");
            exit;

        } catch (PDOException $e) {

            // Rollback Transaction
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Check Duplicate Entry
            if ($e->getCode() == 23000) {
                $error = "Username, email, or student code already exists.";
            } else {
                $error = "Registration failed. Please check your database information.";
            }

        } catch (Exception $e) {

            // Rollback Transaction
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register | StudentMS</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f2ff;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 25px;
        }

        .register-container {
            width: 100%;
            max-width: 480px;
            background: #ffffff;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.08);
        }

        /* Register Header */

        .register-header {
            text-align: center;
            margin-bottom: 25px;
        }

        /* Logo */

        .register-logo {
            width: 85px;
            height: 85px;
            object-fit: contain;
            margin-bottom: 12px;
        }

        .register-header h1 {
            color: #6d4aff;
            font-size: 28px;
            margin-bottom: 8px;
        }

        .register-header p {
            color: #777;
            font-size: 14px;
        }

        /* Form */

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            margin-bottom: 7px;
            color: #333;
            font-size: 14px;
            font-weight: bold;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-size: 14px;
            outline: none;
            background: #fff;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #6d4aff;
        }

        .form-note {
            color: #777;
            font-size: 12px;
            margin-top: 5px;
        }

        /* Register Button */

        .btn-register {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 7px;
            background: #6d4aff;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        .btn-register:hover {
            background: #5534df;
        }

        /* Error Message */

        .error-message {
            background: #ffe5e5;
            color: #c62828;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        /* Login Link */

        .login-link {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
            color: #666;
        }

        .login-link a {
            color: #6d4aff;
            text-decoration: none;
            font-weight: bold;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        /* Notice */

        .notice {
            background: #f1efff;
            color: #5540aa;
            padding: 12px;
            border-radius: 7px;
            font-size: 13px;
            margin-bottom: 18px;
            line-height: 1.5;
        }

    </style>

</head>

<body>

    <div class="register-container">

        <!-- Register Header -->

        <div class="register-header">

            <!-- Logo Image -->
            <!-- Put your logo inside assets/images/logo.png -->

            <img
                src="../assets/images/logo.jpg"
                alt="StudentMS Logo"
                class="register-logo"
            >

            <h1>StudentMS</h1>

            <p>Create Your Account</p>

        </div>

        <!-- Error Message -->

        <?php if ($error !== ""): ?>

            <div class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>

        <!-- Notice -->

        <div class="notice">

            Student accounts are activated automatically.

            Teacher accounts require Admin approval.

        </div>

        <!-- Registration Form -->

        <form method="POST" action="">

            <!-- CSRF Token -->

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['register_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <!-- Full Name -->

            <div class="form-group">

                <label>Full Name *</label>

                <input
                    type="text"
                    name="name"
                    placeholder="Enter your full name"
                    value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >

            </div>

            <!-- Username -->

            <div class="form-group">

                <label>Username *</label>

                <input
                    type="text"
                    name="username"
                    placeholder="Enter username"
                    value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >

            </div>

            <!-- Email -->

            <div class="form-group">

                <label>Email *</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter email address"
                    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >

            </div>

            <!-- Role -->

            <div class="form-group">

                <label>Register As *</label>

                <select name="role" required>

                    <option
                        value="Student"
                        <?= $role === "Student" ? "selected" : "" ?>
                    >
                        Student
                    </option>

                    <option
                        value="Teacher"
                        <?= $role === "Teacher" ? "selected" : "" ?>
                    >
                        Teacher
                    </option>

                </select>

            </div>

            <!-- Gender -->

            <div class="form-group">

                <label>Gender (Student only)</label>

                <select name="gender">

                    <option value="">-- Select Gender --</option>

                    <option
                        value="Male"
                        <?= $gender === "Male" ? "selected" : "" ?>
                    >
                        Male
                    </option>

                    <option
                        value="Female"
                        <?= $gender === "Female" ? "selected" : "" ?>
                    >
                        Female
                    </option>

                </select>

                <p class="form-note">
                    Students must select their gender.
                    Teachers can leave this field empty.
                </p>

            </div>

            <!-- Password -->

            <div class="form-group">

                <label>Password *</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Enter password (minimum 8 characters)"
                    required
                >

            </div>

            <!-- Confirm Password -->

            <div class="form-group">

                <label>Confirm Password *</label>

                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Confirm your password"
                    required
                >

            </div>

            <!-- Submit Button -->

            <button type="submit" class="btn-register">
                Create Account
            </button>

        </form>

        <!-- Login Link -->

        <div class="login-link">

            Already have an account?

            <a href="login.php">Login Here</a>

        </div>

    </div>

</body>

</html>
