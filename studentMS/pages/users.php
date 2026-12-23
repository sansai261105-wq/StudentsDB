
<?php
// =============================================
// USER MANAGEMENT
// File: pages/users.php
// Only Admin can access this page.
// =============================================

require_once "../includes/functions.php";

require_role(['Admin']);

$pageTitle = "User Management";
$error = "";

$currentUserId = (int)($_SESSION['user_id'] ?? 0);


// =============================================
// HELPER FUNCTION: CREATE ROLE PROFILE
// =============================================

/**
 * Create Student or Teacher profile if it does not exist.
 *
 * users.name is the user's full name.
 * students and teachers connect through user_id.
 */
function ensureRoleProfile(PDO $pdo, int $userId, string $role): void
{
    // Check whether the user exists.
    $stmt = $pdo->prepare("
        SELECT id
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$userId]);

    if (!$stmt->fetch()) {
        throw new Exception("User account not found.");
    }


    // -----------------------------------------
    // CREATE TEACHER PROFILE
    // -----------------------------------------

    if ($role === 'Teacher') {

        $check = $pdo->prepare("
            SELECT id
            FROM teachers
            WHERE user_id = ?
            LIMIT 1
        ");

        $check->execute([$userId]);

        if (!$check->fetch()) {

            // Example: TCH00001
            $teacherCode = "TCH" . str_pad(
                (string)$userId,
                5,
                "0",
                STR_PAD_LEFT
            );

            $insert = $pdo->prepare("
                INSERT INTO teachers
                (
                    user_id,
                    teacher_code
                )
                VALUES (?, ?)
            ");

            $insert->execute([
                $userId,
                $teacherCode
            ]);
        }
    }


    // -----------------------------------------
    // CREATE STUDENT PROFILE
    // -----------------------------------------

    if ($role === 'Student') {

        $check = $pdo->prepare("
            SELECT id
            FROM students
            WHERE user_id = ?
            LIMIT 1
        ");

        $check->execute([$userId]);

        if (!$check->fetch()) {

            // Example: STU00001
            $studentCode = "STU" . str_pad(
                (string)$userId,
                5,
                "0",
                STR_PAD_LEFT
            );

            $insert = $pdo->prepare("
                INSERT INTO students
                (
                    user_id,
                    student_code
                )
                VALUES (?, ?)
            ");

            $insert->execute([
                $userId,
                $studentCode
            ]);
        }
    }
}


// =============================================
// HANDLE POST REQUEST
// =============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify CSRF token.
    verify_csrf();

    $action = $_POST['action'] ?? '';


    // =========================================
    // 1. CREATE USER
    // =========================================

    if ($action === 'create') {

        $fullname = trim($_POST['fullname'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'Student';

        $validRoles = ['Admin', 'Teacher', 'Student'];

        if (
            $fullname === '' ||
            $username === '' ||
            $password === '' ||
            !in_array($role, $validRoles, true)
        ) {

            $error = "Please complete all required fields.";

        } elseif (strlen($password) < 8) {

            $error = "Password must contain at least 8 characters.";

        } elseif (
            $email !== '' &&
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

            $error = "Please enter a valid email address.";

        } else {

            try {

                $pdo->beginTransaction();

                // Admin-created accounts are approved.
                $approvalStatus = 'Approved';

                // Securely hash password.
                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Insert into the actual users columns.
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
                    $fullname,
                    $username,
                    $email !== '' ? $email : null,
                    $passwordHash,
                    $role,
                    $approvalStatus
                ]);

                // Get new user ID.
                $userId = (int)$pdo->lastInsertId();

                // Create Student or Teacher profile.
                ensureRoleProfile($pdo, $userId, $role);

                $pdo->commit();

                set_flash("User account created successfully.");

                redirect("users.php");

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("Create user error: " . $e->getMessage());

                $error = "Could not create user. Username or email may already exist.";
            }
        }
    }


    // =========================================
    // 2. CHANGE USER ROLE
    // =========================================

    elseif ($action === 'change_role') {

        $userId = (int)($_POST['user_id'] ?? 0);
        $newRole = $_POST['role'] ?? '';

        $validRoles = ['Admin', 'Teacher', 'Student'];

        if (
            $userId <= 0 ||
            !in_array($newRole, $validRoles, true)
        ) {

            set_flash("Invalid user or role.", "danger");
            redirect("users.php");
        }

        // Admin cannot change their own role.
        if ($userId === $currentUserId) {

            set_flash("You cannot change your own role.", "danger");
            redirect("users.php");
        }

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id, role
                FROM users
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$userId]);

            $targetUser = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$targetUser) {
                throw new Exception("User account not found.");
            }

            // Protect the last Admin.
            if (
                $targetUser['role'] === 'Admin' &&
                $newRole !== 'Admin'
            ) {

                $adminCount = $pdo->query("
                    SELECT COUNT(*)
                    FROM users
                    WHERE role = 'Admin'
                ")->fetchColumn();

                if ((int)$adminCount <= 1) {
                    throw new Exception(
                        "You cannot remove the last Admin account."
                    );
                }
            }

            // Update role and approval status.
            $stmt = $pdo->prepare("
                UPDATE users
                SET role = ?,
                    status = 'Approved'
                WHERE id = ?
            ");

            $stmt->execute([
                $newRole,
                $userId
            ]);

            // Create a profile if needed.
            ensureRoleProfile($pdo, $userId, $newRole);

            $pdo->commit();

            set_flash("User role updated successfully.");

            redirect("users.php");

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Change role error: " . $e->getMessage());

            $message = $e instanceof Exception
                ? $e->getMessage()
                : "Could not update user role.";

            set_flash($message, "danger");

            redirect("users.php");
        }
    }


    // =========================================
    // 3. APPROVE TEACHER
    // =========================================

    elseif ($action === 'approve_teacher') {

        $userId = (int)($_POST['user_id'] ?? 0);

        if ($userId <= 0) {

            set_flash("Invalid Teacher account.", "danger");
            redirect("users.php");
        }

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id, role, status
                FROM users
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$userId]);

            $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$teacher ||
                $teacher['role'] !== 'Teacher' ||
                $teacher['status'] !== 'Pending'
            ) {
                throw new Exception(
                    "This account is not a pending Teacher."
                );
            }

            // Create Teacher profile.
            ensureRoleProfile($pdo, $userId, 'Teacher');

            // Approve Teacher account.
            $stmt = $pdo->prepare("
                UPDATE users
                SET status = 'Approved'
                WHERE id = ?
                AND role = 'Teacher'
            ");

            $stmt->execute([$userId]);

            $pdo->commit();

            set_flash(
                "Teacher approved successfully. Teacher profile has been created."
            );

            redirect("users.php");

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Approve Teacher error: " . $e->getMessage());

            $message = $e instanceof Exception
                ? $e->getMessage()
                : "Could not approve Teacher.";

            set_flash($message, "danger");

            redirect("users.php");
        }
    }


    // =========================================
    // 4. REJECT TEACHER
    // =========================================

    elseif ($action === 'reject_teacher') {

        $userId = (int)($_POST['user_id'] ?? 0);

        if ($userId <= 0) {

            set_flash("Invalid Teacher account.", "danger");
            redirect("users.php");
        }

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id, role, status
                FROM users
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$userId]);

            $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$teacher ||
                $teacher['role'] !== 'Teacher' ||
                $teacher['status'] !== 'Pending'
            ) {
                throw new Exception(
                    "This account is not a pending Teacher."
                );
            }

            // Reject Teacher registration.
            $stmt = $pdo->prepare("
                UPDATE users
                SET status = 'Rejected'
                WHERE id = ?
                AND role = 'Teacher'
            ");

            $stmt->execute([$userId]);

            $pdo->commit();

            set_flash("Teacher registration rejected.");

            redirect("users.php");

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Reject Teacher error: " . $e->getMessage());

            $message = $e instanceof Exception
                ? $e->getMessage()
                : "Could not reject Teacher.";

            set_flash($message, "danger");

            redirect("users.php");
        }
    }


    // =========================================
    // 5. DELETE USER
    // =========================================

    elseif ($action === 'delete') {

        $userId = (int)($_POST['user_id'] ?? 0);

        // Prevent invalid ID and self-deletion.
        if (
            $userId <= 0 ||
            $userId === $currentUserId
        ) {

            set_flash(
                "Invalid user or you cannot delete your own account.",
                "danger"
            );

            redirect("users.php");
        }

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id, role
                FROM users
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$userId]);

            $targetUser = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$targetUser) {
                throw new Exception("User account not found.");
            }

            // Protect the last Admin.
            if ($targetUser['role'] === 'Admin') {

                $adminCount = $pdo->query("
                    SELECT COUNT(*)
                    FROM users
                    WHERE role = 'Admin'
                ")->fetchColumn();

                if ((int)$adminCount <= 1) {
                    throw new Exception(
                        "You cannot delete the last Admin account."
                    );
                }
            }

            // Check Student profile.
            $checkStudent = $pdo->prepare("
                SELECT id
                FROM students
                WHERE user_id = ?
                LIMIT 1
            ");

            $checkStudent->execute([$userId]);

            // Check Teacher profile.
            $checkTeacher = $pdo->prepare("
                SELECT id
                FROM teachers
                WHERE user_id = ?
                LIMIT 1
            ");

            $checkTeacher->execute([$userId]);

            // Protect academic records.
            if (
                $checkStudent->fetch() ||
                $checkTeacher->fetch()
            ) {

                throw new Exception(
                    "This account has a Student or Teacher profile. "
                    . "It cannot be deleted here because academic records may depend on it."
                );
            }

            // Delete account.
            $stmt = $pdo->prepare("
                DELETE FROM users
                WHERE id = ?
            ");

            $stmt->execute([$userId]);

            $pdo->commit();

            set_flash("User deleted successfully.");

            redirect("users.php");

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Delete user error: " . $e->getMessage());

            $message = $e instanceof Exception
                ? $e->getMessage()
                : "Could not delete user account.";

            set_flash($message, "danger");

            redirect("users.php");
        }
    }
}


// =============================================
// GET ALL USERS
// =============================================

$stmt = $pdo->query("
    SELECT
        id,
        name,
        username,
        email,
        role,
        status,
        created_at
    FROM users
    ORDER BY id DESC
");

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);


// =============================================
// COUNT USERS BY ROLE AND STATUS
// =============================================

$totalUsers = count($users);

$totalAdmins = 0;
$totalTeachers = 0;
$totalStudents = 0;
$pendingTeachers = 0;

foreach ($users as $user) {

    if ($user['role'] === 'Admin') {

        $totalAdmins++;

    } elseif ($user['role'] === 'Teacher') {

        $totalTeachers++;

        if ($user['status'] === 'Pending') {
            $pendingTeachers++;
        }

    } elseif ($user['role'] === 'Student') {

        $totalStudents++;
    }
}


// =============================================
// GET FLASH MESSAGE
// =============================================

$flash = get_flash();


// =============================================
// INCLUDE HEADER AND SIDEBAR
// =============================================

require_once "../includes/header.php";
require_once "../includes/sidebar.php";

?>

<!-- =========================================
     PAGE CONTENT
========================================== -->

<div class="page-content">


    <!-- PAGE TITLE -->

    <div class="section-heading">

        <div>
            <h2>User Management</h2>

            <p>
                Manage system accounts, user permissions
                and Teacher approvals.
            </p>
        </div>

    </div>


    <!-- FLASH MESSAGE -->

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


    <!-- =====================================
         USER STATISTICS
    ====================================== -->

    <div class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-users"></i>
            </div>

            <div>
                <h3><?= (int)$totalUsers ?></h3>
                <p>Total Users</p>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-user-shield"></i>
            </div>

            <div>
                <h3><?= (int)$totalAdmins ?></h3>
                <p>Administrators</p>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-chalkboard-user"></i>
            </div>

            <div>
                <h3><?= (int)$totalTeachers ?></h3>
                <p>Teachers</p>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-user-graduate"></i>
            </div>

            <div>
                <h3><?= (int)$totalStudents ?></h3>
                <p>Students</p>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon">
                <i class="fa-solid fa-clock"></i>
            </div>

            <div>
                <h3><?= (int)$pendingTeachers ?></h3>
                <p>Pending Teachers</p>
            </div>

        </div>

    </div>


    <!-- =====================================
         TEACHER APPROVAL SECTION
    ====================================== -->

    <div class="content-card">

        <div class="section-heading">

            <div>
                <h3>
                    <i class="fa-solid fa-user-check"></i>
                    Teacher Approval Requests
                </h3>

                <p>
                    Review and approve Teacher registration requests.
                </p>
            </div>

            <span class="count-badge">
                <?= (int)$pendingTeachers ?> Pending
            </span>

        </div>


        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Full Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>


                <tbody>

                    <?php
                    $hasPendingTeacher = false;
                    ?>

                    <?php foreach ($users as $u): ?>

                        <?php if (
                            $u['role'] === 'Teacher' &&
                            $u['status'] === 'Pending'
                        ): ?>

                            <?php $hasPendingTeacher = true; ?>

                            <tr>

                                <td>
                                    <?= (int)$u['id'] ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($u['name']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($u['username']) ?>
                                </td>

                                <td>
                                    <?= e($u['email'] ?? '') ?>
                                </td>

                                <td>
                                    <span class="role-badge pending">
                                        Pending
                                    </span>
                                </td>

                                <td>

                                    <!-- APPROVE FORM -->

                                    <form method="POST" class="inline-form">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="approve_teacher"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int)$u['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-primary btn-sm"
                                        >
                                            <i class="fa-solid fa-check"></i>
                                            Approve
                                        </button>

                                    </form>


                                    <!-- REJECT FORM -->

                                    <form method="POST" class="inline-form">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="reject_teacher"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int)$u['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-danger btn-sm"
                                        >
                                            <i class="fa-solid fa-xmark"></i>
                                            Reject
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endif; ?>

                    <?php endforeach; ?>


                    <?php if (!$hasPendingTeacher): ?>

                        <tr>
                            <td colspan="6" class="empty-state">

                                <i class="fa-solid fa-circle-check"></i>

                                No pending Teacher requests.

                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- =====================================
         CREATE USER FORM
    ====================================== -->

    <div class="content-card">

        <div class="section-heading">

            <div>
                <h3>
                    <i class="fa-solid fa-user-plus"></i>
                    Create User Account
                </h3>

                <p>
                    Admin can create Student, Teacher or Admin accounts.
                </p>
            </div>

        </div>


        <form method="POST" class="form-grid">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="create"
            >


            <!-- Full Name -->

            <div>

                <label>Full Name *</label>

                <input
                    type="text"
                    name="fullname"
                    placeholder="Enter full name"
                    maxlength="150"
                    required
                >

            </div>


            <!-- Username -->

            <div>

                <label>Username *</label>

                <input
                    type="text"
                    name="username"
                    placeholder="Enter username"
                    maxlength="100"
                    required
                >

            </div>


            <!-- Email -->

            <div>

                <label>Email</label>

                <input
                    type="email"
                    name="email"
                    placeholder="example@gmail.com"
                    maxlength="150"
                >

            </div>


            <!-- Password -->

            <div>

                <label>Password *</label>

                <input
                    type="password"
                    name="password"
                    minlength="8"
                    placeholder="Minimum 8 characters"
                    required
                >

            </div>


            <!-- Role -->

            <div>

                <label>User Role *</label>

                <select name="role" required>

                    <option value="Student">Student</option>
                    <option value="Teacher">Teacher</option>
                    <option value="Admin">Admin</option>

                </select>

            </div>


            <!-- Submit -->

            <div class="form-action">

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    <i class="fa-solid fa-plus"></i>
                    Create User
                </button>

            </div>

        </form>

    </div>


    <!-- =====================================
         ALL USERS TABLE
    ====================================== -->

    <div class="content-card">

        <div class="section-heading">

            <div>
                <h3>
                    <i class="fa-solid fa-users"></i>
                    All Users
                </h3>

                <p>
                    View accounts, approval status and user permissions.
                </p>
            </div>

            <span class="count-badge">
                <?= (int)$totalUsers ?> Users
            </span>

        </div>


        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Full Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Approval Status</th>
                        <th>Change Role</th>
                        <th>Action</th>
                    </tr>

                </thead>


                <tbody>

                    <?php if (!empty($users)): ?>

                        <?php foreach ($users as $u): ?>

                            <tr>

                                <!-- User ID -->

                                <td>
                                    <?= (int)$u['id'] ?>
                                </td>


                                <!-- Full Name -->

                                <td>
                                    <strong>
                                        <?= e($u['name']) ?>
                                    </strong>
                                </td>


                                <!-- Username -->

                                <td>
                                    <?= e($u['username']) ?>
                                </td>


                                <!-- Email -->

                                <td>
                                    <?= e($u['email'] ?? '') ?>
                                </td>


                                <!-- User Role -->

                                <td>

                                    <?php
                                    $roleClass = strtolower($u['role']);
                                    ?>

                                    <span class="role-badge <?= e($roleClass) ?>">
                                        <?= e($u['role']) ?>
                                    </span>

                                </td>


                                <!-- Approval Status -->

                                <td>

                                    <?php
                                    $statusClass = strtolower($u['status']);
                                    ?>

                                    <span class="role-badge <?= e($statusClass) ?>">
                                        <?= e($u['status']) ?>
                                    </span>

                                </td>


                                <!-- CHANGE USER ROLE -->

                                <td>

                                    <?php if ((int)$u['id'] !== $currentUserId): ?>

                                        <form method="POST" class="inline-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="change_role"
                                            >

                                            <input
                                                type="hidden"
                                                name="user_id"
                                                value="<?= (int)$u['id'] ?>"
                                            >

                                            <select name="role" required>

                                                <option
                                                    value="Admin"
                                                    <?= $u['role'] === 'Admin' ? 'selected' : '' ?>
                                                >
                                                    Admin
                                                </option>

                                                <option
                                                    value="Teacher"
                                                    <?= $u['role'] === 'Teacher' ? 'selected' : '' ?>
                                                >
                                                    Teacher
                                                </option>

                                                <option
                                                    value="Student"
                                                    <?= $u['role'] === 'Student' ? 'selected' : '' ?>
                                                >
                                                    Student
                                                </option>

                                            </select>

                                            <button
                                                type="submit"
                                                class="btn btn-primary btn-sm"
                                            >
                                                Update
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <small>Current Account</small>

                                    <?php endif; ?>

                                </td>


                                <!-- DELETE USER -->

                                <td>

                                    <?php if ((int)$u['id'] !== $currentUserId): ?>

                                        <form method="POST" class="inline-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete"
                                            >

                                            <input
                                                type="hidden"
                                                name="user_id"
                                                value="<?= (int)$u['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-danger btn-sm"
                                            >
                                                <i class="fa-solid fa-trash"></i>
                                                Delete
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <small>Protected</small>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="8" class="empty-state">

                                <i class="fa-solid fa-users"></i>

                                No users found.

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>


<!-- FOOTER -->

<?php require_once "../includes/footer.php"; ?>
