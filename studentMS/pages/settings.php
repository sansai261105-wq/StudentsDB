
<?php

require_once "../includes/functions.php";

// Only Admin can access Settings.
require_role(['Admin']);

$pageTitle = "Settings";
$error = "";
$success = "";

// Current Admin ID
$adminId = (int)($_SESSION['user_id'] ?? 0);


// ========================================
// DEFAULT SETTINGS
// ========================================

$defaultSettings = [
    'system_name' => 'StudentMS',
    'school_name' => 'My School',
    'academic_year' => '2026-2027',
    'semester' => 'Semester 1',
    'date_format' => 'Y-m-d',
    'timezone' => 'Asia/Phnom_Penh',
    'logo_path' => 'assets/images/logo.png'
];


// ========================================
// GET SETTINGS
// ========================================

function get_system_settings($pdo, $defaults)
{
    $settings = $defaults;

    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM system_settings
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (array_key_exists($row['setting_key'], $defaults)) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }

    return $settings;
}


// ========================================
// LOAD CURRENT SETTINGS
// ========================================

$settings = get_system_settings($pdo, $defaultSettings);


// ========================================
// GET ADMIN PROFILE
// ========================================

$stmt = $pdo->prepare("
    SELECT id, name, username, email, password
    FROM users
    WHERE id = ?
    AND role = 'Admin'
    LIMIT 1
");

$stmt->execute([$adminId]);

$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    exit("Admin account not found.");
}


// ========================================
// PROCESS FORM
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['form_action'] ?? '';

    try {

        // ====================================
        // SAVE GENERAL / ACADEMIC / SYSTEM
        // ====================================

        if ($action === 'save_settings') {

            $newSettings = [
                'system_name' => trim($_POST['system_name'] ?? ''),
                'school_name' => trim($_POST['school_name'] ?? ''),
                'academic_year' => trim($_POST['academic_year'] ?? ''),
                'semester' => trim($_POST['semester'] ?? ''),
                'date_format' => $_POST['date_format'] ?? '',
                'timezone' => trim($_POST['timezone'] ?? ''),
                'logo_path' => trim($_POST['logo_path'] ?? '')
            ];

            $allowedDateFormats = [
                'Y-m-d',
                'd/m/Y',
                'm/d/Y',
                'd-m-Y'
            ];

            if (
                $newSettings['system_name'] === '' ||
                $newSettings['school_name'] === '' ||
                $newSettings['academic_year'] === '' ||
                $newSettings['semester'] === ''
            ) {

                throw new Exception("Please fill in all required settings.");

            }

            if (!in_array($newSettings['date_format'], $allowedDateFormats, true)) {
                throw new Exception("Invalid date format.");
            }

            if (!in_array($newSettings['timezone'], DateTimeZone::listIdentifiers(), true)) {
                throw new Exception("Invalid timezone.");
            }

            $stmt = $pdo->prepare("
                INSERT INTO system_settings (
                    setting_key,
                    setting_value
                )
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE
                    setting_value = VALUES(setting_value)
            ");

            foreach ($newSettings as $key => $value) {
                $stmt->execute([$key, $value]);
            }

            set_flash("Settings saved successfully.");

            redirect("settings.php");
        }


        // ====================================
        // UPDATE ADMIN PROFILE
        // ====================================

        elseif ($action === 'update_profile') {

            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');

            if ($name === '') {
                throw new Exception("Admin name is required.");
            }

            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Please enter a valid email address.");
            }

            // Check duplicate email
            if ($email !== '') {

                $check = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE email = ?
                    AND id != ?
                    LIMIT 1
                ");

                $check->execute([$email, $adminId]);

                if ($check->fetch()) {
                    throw new Exception("This email is already being used.");
                }
            }

            $stmt = $pdo->prepare("
                UPDATE users
                SET name = ?, email = ?
                WHERE id = ?
                AND role = 'Admin'
            ");

            $stmt->execute([
                $name,
                $email !== '' ? $email : null,
                $adminId
            ]);

            // Update session name
            $_SESSION['fullname'] = $name;

            set_flash("Admin profile updated successfully.");

            redirect("settings.php");
        }


        // ====================================
        // CHANGE ADMIN PASSWORD
        // ====================================

        elseif ($action === 'change_password') {

            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (
                $currentPassword === '' ||
                $newPassword === '' ||
                $confirmPassword === ''
            ) {
                throw new Exception("Please fill in all password fields.");
            }

            if (!password_verify($currentPassword, $admin['password'])) {
                throw new Exception("Current password is incorrect.");
            }

            if (strlen($newPassword) < 8) {
                throw new Exception("New password must be at least 8 characters.");
            }

            if ($newPassword !== $confirmPassword) {
                throw new Exception("New password and confirmation do not match.");
            }

            if ($currentPassword === $newPassword) {
                throw new Exception("New password must be different from current password.");
            }

            $hashedPassword = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                UPDATE users
                SET password = ?
                WHERE id = ?
                AND role = 'Admin'
            ");

            $stmt->execute([
                $hashedPassword,
                $adminId
            ]);

            set_flash("Password changed successfully.");

            redirect("settings.php");
        }

        else {

            throw new Exception("Invalid form action.");

        }

    } catch (PDOException $e) {

        error_log("Settings database error: " . $e->getMessage());

        $error = "Database error. Could not save your changes.";

    } catch (Exception $e) {

        $error = $e->getMessage();

    }

}


// ========================================
// RELOAD DATA AFTER POST
// ========================================

$settings = get_system_settings($pdo, $defaultSettings);

$stmt = $pdo->prepare("
    SELECT id, name, username, email, password
    FROM users
    WHERE id = ?
    AND role = 'Admin'
    LIMIT 1
");

$stmt->execute([$adminId]);

$admin = $stmt->fetch(PDO::FETCH_ASSOC);


// ========================================
// HEADER AND SIDEBAR
// ========================================

require_once "../includes/header.php";
require_once "../includes/sidebar.php";

?>

<div class="content-card">

    <!-- PAGE HEADER -->

    <div class="section-heading">

        <div>
            <h3>System Settings</h3>
            <p>Manage your StudentMS system configuration.</p>
        </div>

    </div>


    <!-- ERROR MESSAGE -->

    <?php if ($error): ?>

        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <!-- FLASH MESSAGE -->

    <?php $flash = get_flash(); ?>

    <?php if ($flash): ?>

        <div class="alert alert-success">
            <?= e($flash) ?>
        </div>

    <?php endif; ?>


    <!-- GENERAL SETTINGS -->

    <div class="content-card">

        <div class="section-heading">
            <div>
                <h3>General Settings</h3>
                <p>System and school information.</p>
            </div>
        </div>

        <form method="POST" class="form-grid">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>">

            <input
                type="hidden"
                name="form_action"
                value="save_settings">

            <div>
                <label>System Name *</label>

                <input
                    type="text"
                    name="system_name"
                    value="<?= e($settings['system_name']) ?>"
                    required>
            </div>

            <div>
                <label>School Name *</label>

                <input
                    type="text"
                    name="school_name"
                    value="<?= e($settings['school_name']) ?>"
                    required>
            </div>

            <div>
                <label>Logo Path</label>

                <input
                    type="text"
                    name="logo_path"
                    value="<?= e($settings['logo_path']) ?>"
                    placeholder="assets/images/logo.png">
            </div>

            <div>
                <label>Academic Year *</label>

                <input
                    type="text"
                    name="academic_year"
                    value="<?= e($settings['academic_year']) ?>"
                    placeholder="2026-2027"
                    required>
            </div>

            <div>
                <label>Semester *</label>

                <select name="semester" required>

                    <option
                        value="Semester 1"
                        <?= $settings['semester'] === 'Semester 1' ? 'selected' : '' ?>>
                        Semester 1
                    </option>

                    <option
                        value="Semester 2"
                        <?= $settings['semester'] === 'Semester 2' ? 'selected' : '' ?>>
                        Semester 2
                    </option>

                    <option
                        value="Summer"
                        <?= $settings['semester'] === 'Summer' ? 'selected' : '' ?>>
                        Summer
                    </option>

                </select>
            </div>

            <div>
                <label>Date Format</label>

                <select name="date_format">

                    <option
                        value="Y-m-d"
                        <?= $settings['date_format'] === 'Y-m-d' ? 'selected' : '' ?>>
                        YYYY-MM-DD
                    </option>

                    <option
                        value="d/m/Y"
                        <?= $settings['date_format'] === 'd/m/Y' ? 'selected' : '' ?>>
                        DD/MM/YYYY
                    </option>

                    <option
                        value="m/d/Y"
                        <?= $settings['date_format'] === 'm/d/Y' ? 'selected' : '' ?>>
                        MM/DD/YYYY
                    </option>

                    <option
                        value="d-m-Y"
                        <?= $settings['date_format'] === 'd-m-Y' ? 'selected' : '' ?>>
                        DD-MM-YYYY
                    </option>

                </select>
            </div>

            <div>
                <label>Timezone</label>

                <select name="timezone">

                    <option
                        value="Asia/Phnom_Penh"
                        <?= $settings['timezone'] === 'Asia/Phnom_Penh' ? 'selected' : '' ?>>
                        Cambodia (Asia/Phnom_Penh)
                    </option>

                    <option
                        value="Asia/Bangkok"
                        <?= $settings['timezone'] === 'Asia/Bangkok' ? 'selected' : '' ?>>
                        Thailand (Asia/Bangkok)
                    </option>

                    <option
                        value="Asia/Singapore"
                        <?= $settings['timezone'] === 'Asia/Singapore' ? 'selected' : '' ?>>
                        Singapore (Asia/Singapore)
                    </option>

                    <option
                        value="UTC"
                        <?= $settings['timezone'] === 'UTC' ? 'selected' : '' ?>>
                        UTC
                    </option>

                </select>
            </div>

            <div class="form-action full-width">

                <button type="submit" class="btn btn-primary">
                    Save Settings
                </button>

            </div>

        </form>

    </div>


    <!-- ADMIN PROFILE -->

    <div class="content-card">

        <div class="section-heading">
            <div>
                <h3>Admin Profile</h3>
                <p>Update your administrator information.</p>
            </div>
        </div>

        <form method="POST" class="form-grid">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>">

            <input
                type="hidden"
                name="form_action"
                value="update_profile">

            <div>
                <label>Admin Name *</label>

                <input
                    type="text"
                    name="name"
                    value="<?= e($admin['name']) ?>"
                    required>
            </div>

            <div>
                <label>Username</label>

                <input
                    type="text"
                    value="<?= e($admin['username']) ?>"
                    readonly>
            </div>

            <div>
                <label>Email</label>

                <input
                    type="email"
                    name="email"
                    value="<?= e($admin['email'] ?? '') ?>">
            </div>

            <div class="form-action full-width">

                <button type="submit" class="btn btn-primary">
                    Update Profile
                </button>

            </div>

        </form>

    </div>


    <!-- SECURITY SETTINGS -->

    <div class="content-card">

        <div class="section-heading">
            <div>
                <h3>Security Settings</h3>
                <p>Change your administrator password.</p>
            </div>
        </div>

        <form method="POST" class="form-grid">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>">

            <input
                type="hidden"
                name="form_action"
                value="change_password">

            <div>
                <label>Current Password *</label>

                <input
                    type="password"
                    name="current_password"
                    autocomplete="current-password"
                    required>
            </div>

            <div>
                <label>New Password *</label>

                <input
                    type="password"
                    name="new_password"
                    minlength="8"
                    autocomplete="new-password"
                    required>
            </div>

            <div>
                <label>Confirm New Password *</label>

                <input
                    type="password"
                    name="confirm_password"
                    minlength="8"
                    autocomplete="new-password"
                    required>
            </div>

            <div class="form-action full-width">

                <button type="submit" class="btn btn-primary">
                    Change Password
                </button>

            </div>

        </form>

    </div>

</div>

<?php require_once "../includes/footer.php"; ?>
