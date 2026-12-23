
<?php

// ==========================================
// STUDENTMS - SECURE USER LOGIN
// ==========================================


// ==========================================
// 1. LOAD FUNCTIONS AND DATABASE
// ==========================================

require_once "../includes/functions.php";


// ==========================================
// 2. SECURITY HEADERS
// ==========================================

header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Cache-Control: no-store, no-cache, must-revalidate");


// ==========================================
// 3. CHECK EXISTING LOGIN
// ==========================================

if (is_logged_in()) {

    redirect("../pages/dashboard.php");
}


// ==========================================
// 4. INITIALIZE VARIABLES
// ==========================================

$error = "";

$usernameValue = "";

$flash = get_flash();


// ==========================================
// 5. PROCESS LOGIN FORM
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // --------------------------------------
    // VERIFY CSRF TOKEN
    // --------------------------------------

    if (!verify_csrf()) {

        http_response_code(403);

        $error = "Invalid security token. Please refresh the page and try again.";

    } else {

        // ----------------------------------
        // GET FORM DATA
        // ----------------------------------

        $username = trim($_POST["username"] ?? "");

        $password = $_POST["password"] ?? "";

        $usernameValue = $username;


        // ----------------------------------
        // VALIDATE INPUT
        // ----------------------------------

        if (!is_string($password)) {

            $password = "";

        }

        if ($username === "" || $password === "") {

            $error = "Please enter username and password.";

        } elseif (
            strlen($username) > 100 ||
            strlen($password) > 4096
        ) {

            $error = "Invalid username or password.";

        } else {

            try {

                // ------------------------------
                // FIND USER ACCOUNT
                // ------------------------------

                $stmt = $pdo->prepare("
                    SELECT
                        id,
                        name,
                        username,
                        password,
                        role,
                        status
                    FROM users
                    WHERE username = ?
                    LIMIT 1
                ");

                $stmt->execute([$username]);

                $user = $stmt->fetch(PDO::FETCH_ASSOC);


                // ------------------------------
                // VERIFY PASSWORD
                // ------------------------------

                if (
                    $user &&
                    password_verify($password, $user["password"])
                ) {

                    // --------------------------
                    // VALIDATE USER ROLE
                    // --------------------------

                    $allowedRoles = [
                        'Admin',
                        'Teacher',
                        'Student'
                    ];

                    if (
                        !in_array(
                            $user["role"],
                            $allowedRoles,
                            true
                        )
                    ) {

                        $error = "Your account has an invalid role. Please contact Admin.";

                    }

                    // --------------------------
                    // CHECK ACCOUNT STATUS
                    // --------------------------

                    elseif ($user["status"] !== "Approved") {

                        if (
                            $user["role"] === "Teacher" &&
                            $user["status"] === "Pending"
                        ) {

                            $error = "Your Teacher account is waiting for Admin approval.";

                        } elseif ($user["status"] === "Rejected") {

                            $error = "Your account has been rejected. Please contact Admin.";

                        } else {

                            $error = "Your account is not approved. Please contact Admin.";
                        }

                    }

                    // --------------------------
                    // LOGIN SUCCESS
                    // --------------------------

                    else {

                        // Regenerate session ID.
                        // Prevent Session Fixation.

                        if (!regenerate_session()) {

                            throw new RuntimeException(
                                "Could not regenerate session."
                            );
                        }


                        // Store authenticated user data.

                        $_SESSION["user_id"] = (int)$user["id"];

                        $_SESSION["fullname"] = $user["name"];

                        $_SESSION["username"] = $user["username"];

                        $_SESSION["role"] = $user["role"];


                        // Generate a new CSRF token
                        // after authentication.

                        refresh_csrf_token();


                        // Redirect to dashboard.

                        redirect("../pages/dashboard.php");
                    }

                } else {

                    // Use a general message to avoid
                    // revealing whether username exists.

                    $error = "Incorrect username or password.";
                }

            } catch (PDOException $e) {

                // Save technical details in server log.

                error_log(
                    "StudentMS Login Database Error: " .
                    $e->getMessage()
                );

                $error = "Login failed. Please try again later.";

            } catch (RuntimeException $e) {

                error_log(
                    "StudentMS Session Error: " .
                    $e->getMessage()
                );

                $error = "Login failed. Please try again.";
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Login | StudentMS</title>


    <!-- Main Project Stylesheet -->

    <link
        rel="stylesheet"
        href="../assets/css/style.css"
    >


    <!-- Font Awesome -->

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
    >


    <!-- Login Logo Style -->

    <style>

        .auth-logo .login-logo {

            width: 85px;
            height: 85px;

            object-fit: contain;

            display: block;

            margin: 0 auto 12px;
        }

    </style>

</head>


<body class="auth-body">


<div class="auth-card">


    <!-- ================================== -->
    <!-- LOGIN LOGO AND HEADING -->
    <!-- ================================== -->

    <div class="auth-logo">

        <img
            src="../assets/images/logo.jpg"
            alt="StudentMS Logo"
            class="login-logo"
        >

        <h2>StudentMS</h2>

        <p>Sign in to your account</p>

    </div>


    <!-- ================================== -->
    <!-- FLASH MESSAGE -->
    <!-- ================================== -->

    <?php if ($flash): ?>

        <div class="alert alert-<?= e($flash['type']) ?>">

            <?= e($flash['message']) ?>

        </div>

    <?php endif; ?>


    <!-- ================================== -->
    <!-- ERROR MESSAGE -->
    <!-- ================================== -->

    <?php if ($error !== ""): ?>

        <div class="alert alert-danger">

            <?= e($error) ?>

        </div>

    <?php endif; ?>


    <!-- ================================== -->
    <!-- LOGIN FORM -->
    <!-- ================================== -->

    <form method="POST" action="login.php">


        <!-- CSRF TOKEN -->

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>"
        >


        <!-- USERNAME -->

        <label for="username">
            Username
        </label>

        <input
            type="text"
            id="username"
            name="username"
            maxlength="100"
            required
            autocomplete="username"
            value="<?= e($usernameValue) ?>"
            placeholder="Enter your username"
        >


        <!-- PASSWORD -->

        <label for="password">
            Password
        </label>

        <input
            type="password"
            id="password"
            name="password"
            maxlength="4096"
            required
            autocomplete="current-password"
            placeholder="Enter your password"
        >


        <!-- LOGIN BUTTON -->

        <button
            type="submit"
            class="btn btn-primary btn-full"
        >

            <i class="fa-solid fa-right-to-bracket"></i>

            Login

        </button>


    </form>


    <!-- ================================== -->
    <!-- REGISTER LINK -->
    <!-- ================================== -->

    <p class="auth-footer">

        Don't have an account?

        <a href="register.php">
            Register
        </a>

    </p>


</div>


</body>

</html>
