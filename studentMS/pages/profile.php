
<?php

// ==========================================
// STUDENTMS - USER PROFILE
// File: pages/profile.php
// ==========================================

require_once "../includes/functions.php";

require_login();

$pageTitle = "My Profile";
$error = "";

$userId = (int)($_SESSION['user_id'] ?? 0);


// ==========================================
// GET CURRENT USER
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        id,
        name,
        username,
        email,
        role,
        status,
        created_at
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$userId]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    exit("User account not found.");
}

$fullname = $user['name'] ?? '';
$username = $user['username'] ?? '';
$email = $user['email'] ?? '';
$role = $user['role'] ?? 'Student';
$status = $user['status'] ?? 'Approved';
$createdAt = $user['created_at'] ?? '';


// ==========================================
// UPDATE PROFILE
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $newFullname = trim($_POST['fullname'] ?? '');
    $newEmail = trim($_POST['email'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';

    if ($newFullname === '') {

        $error = "Please enter your full name.";

    } elseif (strlen($newFullname) > 150) {

        $error = "Full name must not exceed 150 characters.";

    } elseif (
        $newEmail !== '' &&
        !filter_var($newEmail, FILTER_VALIDATE_EMAIL)
    ) {

        $error = "Please enter a valid email address.";

    } elseif (strlen($newEmail) > 150) {

        $error = "Email must not exceed 150 characters.";

    } elseif (
        $newPassword !== '' &&
        strlen($newPassword) < 8
    ) {

        $error = "Password must be at least 8 characters.";

    } else {

        try {

            // Check duplicate email.
            if ($newEmail !== '') {

                $checkEmail = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE email = ?
                    AND id != ?
                    LIMIT 1
                ");

                $checkEmail->execute([
                    $newEmail,
                    $userId
                ]);

                if ($checkEmail->fetch()) {
                    throw new Exception(
                        "This email is already registered."
                    );
                }
            }

            // Update with new password.
            if ($newPassword !== '') {

                $passwordHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                $update = $pdo->prepare("
                    UPDATE users
                    SET
                        name = ?,
                        email = ?,
                        password = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $newFullname,
                    $newEmail !== '' ? $newEmail : null,
                    $passwordHash,
                    $userId
                ]);

            } else {

                // Update without changing password.
                $update = $pdo->prepare("
                    UPDATE users
                    SET
                        name = ?,
                        email = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $newFullname,
                    $newEmail !== '' ? $newEmail : null,
                    $userId
                ]);
            }

            // Update session name.
            $_SESSION['name'] = $newFullname;
            $_SESSION['fullname'] = $newFullname;

            set_flash("Profile updated successfully.");

            redirect("profile.php");

        } catch (PDOException $e) {

            error_log(
                "Profile update database error: " . $e->getMessage()
            );

            $error = "Database error. Could not update profile.";

        } catch (Throwable $e) {

            $error = $e->getMessage();
        }
    }

    // Preserve submitted values when an error occurs.
    $fullname = $newFullname;
    $email = $newEmail;
}


// ==========================================
// FLASH MESSAGE
// ==========================================

$flash = get_flash();


// ==========================================
// PROFILE DISPLAY DATA
// ==========================================

$avatarLetter = strtoupper(
    substr(trim($fullname), 0, 1)
);

if ($avatarLetter === '') {
    $avatarLetter = 'U';
}

$roleClass = strtolower($role);
$statusClass = strtolower($status);


// ==========================================
// INCLUDE HEADER
// Sidebar is already included in header.php
// ==========================================

require_once "../includes/header.php";

?>

<!-- ==========================================
     MY PROFILE PAGE
========================================== -->

<div class="profile-page">

    <!-- PAGE TITLE -->

    <div class="profile-page-heading">

        <div>
            <h2>My Profile</h2>

            <p>
                Manage your personal information and account settings.
            </p>
        </div>

    </div>


    <!-- SUCCESS MESSAGE -->

    <?php if ($flash): ?>

        <div class="alert alert-success">
            <i class="fa-solid fa-circle-check"></i>
            <?= e($flash['message']) ?>
        </div>

    <?php endif; ?>


    <!-- ERROR MESSAGE -->

    <?php if ($error !== ''): ?>

        <div class="alert alert-danger">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <div class="profile-layout">

        <!-- ==================================
             LEFT PROFILE OVERVIEW
        =================================== -->

        <div class="profile-overview">

            <div class="profile-cover">
                <div class="cover-decoration"></div>
            </div>

            <div class="profile-overview-body">

                <!-- AVATAR -->

                <div class="profile-avatar">
                    <?= e($avatarLetter) ?>
                </div>

                <!-- USER NAME -->

                <h2 class="profile-user-name">
                    <?= e($fullname) ?>
                </h2>

                <p class="profile-username">
                    @<?= e($username) ?>
                </p>


                <!-- ROLE -->

                <span class="role-badge <?= e($roleClass) ?>">
                    <i class="fa-solid fa-user-shield"></i>
                    <?= e($role) ?>
                </span>


                <!-- ACCOUNT STATUS -->

                <div class="profile-status">

                    <span class="status-dot <?= e($statusClass) ?>"></span>

                    <span>
                        Account:
                        <strong><?= e($status) ?></strong>
                    </span>

                </div>


                <div class="profile-divider"></div>


                <!-- ACCOUNT INFORMATION -->

                <div class="profile-info-list">

                    <div class="profile-info-item">

                        <div class="info-icon">
                            <i class="fa-solid fa-envelope"></i>
                        </div>

                        <div>
                            <small>Email Address</small>
                            <strong>
                                <?= e($email !== '' ? $email : 'Not provided') ?>
                            </strong>
                        </div>

                    </div>


                    <div class="profile-info-item">

                        <div class="info-icon">
                            <i class="fa-solid fa-calendar-days"></i>
                        </div>

                        <div>
                            <small>Member Since</small>
                            <strong>
                                <?= e(
                                    $createdAt
                                    ? date('d M Y', strtotime($createdAt))
                                    : 'Unknown'
                                ) ?>
                            </strong>
                        </div>

                    </div>


                    <div class="profile-info-item">

                        <div class="info-icon">
                            <i class="fa-solid fa-id-card"></i>
                        </div>

                        <div>
                            <small>Account ID</small>
                            <strong>#<?= (int)$userId ?></strong>
                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- ==================================
             RIGHT EDIT PROFILE
        =================================== -->

        <div class="profile-edit-card">

            <div class="profile-edit-heading">

                <div class="edit-heading-icon">
                    <i class="fa-solid fa-user-pen"></i>
                </div>

                <div>
                    <h3>Edit Profile</h3>

                    <p>
                        Update your personal account information.
                    </p>
                </div>

            </div>


            <form method="POST" class="profile-form">

                <!-- CSRF TOKEN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >


                <!-- FULL NAME -->

                <div class="profile-form-group">

                    <label for="fullname">
                        Full Name
                        <span>*</span>
                    </label>

                    <div class="profile-input-wrapper">

                        <i class="fa-solid fa-user"></i>

                        <input
                            type="text"
                            id="fullname"
                            name="fullname"
                            value="<?= e($fullname) ?>"
                            maxlength="150"
                            placeholder="Enter your full name"
                            required
                        >

                    </div>

                </div>


                <!-- USERNAME -->

                <div class="profile-form-group">

                    <label for="username">
                        Username
                    </label>

                    <div class="profile-input-wrapper disabled-input">

                        <i class="fa-solid fa-at"></i>

                        <input
                            type="text"
                            id="username"
                            value="<?= e($username) ?>"
                            disabled
                        >

                    </div>

                    <small class="profile-field-hint">
                        Username cannot be changed.
                    </small>

                </div>


                <!-- EMAIL -->

                <div class="profile-form-group">

                    <label for="email">
                        Email Address
                    </label>

                    <div class="profile-input-wrapper">

                        <i class="fa-solid fa-envelope"></i>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?= e($email) ?>"
                            maxlength="150"
                            placeholder="Enter your email address"
                        >

                    </div>

                </div>


                <!-- ROLE -->

                <div class="profile-form-group">

                    <label for="role">
                        Account Role
                    </label>

                    <div class="profile-input-wrapper disabled-input">

                        <i class="fa-solid fa-shield-halved"></i>

                        <input
                            type="text"
                            id="role"
                            value="<?= e($role) ?>"
                            disabled
                        >

                    </div>

                    <small class="profile-field-hint">
                        Contact an Administrator if your role needs to change.
                    </small>

                </div>


                <!-- PASSWORD SECTION -->

                <div class="profile-password-section">

                    <div class="password-section-heading">

                        <div class="password-icon">
                            <i class="fa-solid fa-lock"></i>
                        </div>

                        <div>
                            <h4>Change Password</h4>

                            <p>
                                Leave blank if you do not want to change it.
                            </p>
                        </div>

                    </div>


                    <div class="profile-form-group">

                        <label for="new_password">
                            New Password
                        </label>

                        <div class="profile-input-wrapper">

                            <i class="fa-solid fa-key"></i>

                            <input
                                type="password"
                                id="new_password"
                                name="new_password"
                                minlength="8"
                                placeholder="Enter new password"
                            >

                        </div>

                        <small class="profile-field-hint">
                            Minimum 8 characters.
                        </small>

                    </div>

                </div>


                <!-- SUBMIT BUTTON -->

                <div class="profile-form-actions">

                    <button
                        type="submit"
                        class="btn btn-primary profile-save-btn"
                    >
                        <i class="fa-solid fa-floppy-disk"></i>
                        Save Changes
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- FOOTER -->

<?php require_once "../includes/footer.php"; ?>
