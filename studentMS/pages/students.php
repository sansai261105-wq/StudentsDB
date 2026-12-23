
<?php

require_once "../includes/functions.php";

// ========================================
// 1. CHECK PERMISSION
// ========================================

require_role(['Admin', 'Teacher']);

$pageTitle = "Students";
$error = "";

$isAdmin = (($_SESSION['role'] ?? '') === 'Admin');

// ========================================
// 2. DEFAULT FORM DATA
// ========================================

$formStudent = [
    'id' => '',
    'user_id' => '',
    'student_code' => '',
    'fullname' => '',
    'username' => '',
    'email' => '',
    'gender' => 'Male',
    'phone' => '',
    'address' => ''
];

// ========================================
// 3. HANDLE POST REQUESTS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['form_action'] ?? '';

    // Only Admin can Add, Update and Delete
    if (in_array($action, ['add', 'update', 'delete'], true)) {
        require_role(['Admin']);
    }

    // ====================================
    // ADD STUDENT
    // ====================================

    if ($action === 'add') {

        $code = trim($_POST['student_code'] ?? '');
        $name = trim($_POST['fullname'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $gender = $_POST['gender'] ?? 'Male';
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if (
            $code === '' ||
            $name === '' ||
            $username === '' ||
            $password === ''
        ) {

            $error = "Please fill in all required fields.";

        } elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {

            $error = "Invalid gender.";

        } elseif (strlen($password) < 8) {

            $error = "Password must contain at least 8 characters.";

        } elseif (!preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {

            $error = "Invalid username.";

        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $error = "Please enter a valid email address.";

        } else {

            try {

                $pdo->beginTransaction();

                // Check duplicate username
                $check = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE username = ?
                    LIMIT 1
                ");

                $check->execute([$username]);

                if ($check->fetch()) {
                    throw new Exception("Username already exists.");
                }

                // Check duplicate student code
                $check = $pdo->prepare("
                    SELECT id
                    FROM students
                    WHERE student_code = ?
                    LIMIT 1
                ");

                $check->execute([$code]);

                if ($check->fetch()) {
                    throw new Exception("Student code already exists.");
                }

                // Create Student User Account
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
                    VALUES (?, ?, ?, ?, 'Student', 'Approved')
                ");

                $stmt->execute([
                    $name,
                    $username,
                    $email !== '' ? $email : null,
                    password_hash($password, PASSWORD_DEFAULT)
                ]);

                $userId = (int)$pdo->lastInsertId();

                // Create Student Profile
                $stmt = $pdo->prepare("
                    INSERT INTO students
                    (
                        user_id,
                        student_code,
                        gender,
                        phone,
                        address
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $code,
                    $gender,
                    $phone !== '' ? $phone : null,
                    $address !== '' ? $address : null
                ]);

                $pdo->commit();

                set_flash("Student added successfully.");
                redirect("students.php");

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());

                $error = $e instanceof PDOException
                    ? "Could not add student. Check username, email or student code."
                    : $e->getMessage();
            }
        }
    }

    // ====================================
    // UPDATE STUDENT
    // ====================================

    if ($action === 'update') {

        $id = (int)($_POST['student_id'] ?? 0);
        $code = trim($_POST['student_code'] ?? '');
        $name = trim($_POST['fullname'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $gender = $_POST['gender'] ?? 'Male';
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if (
            $id <= 0 ||
            $code === '' ||
            $name === '' ||
            $username === ''
        ) {

            $error = "Please enter valid student information.";

        } elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {

            $error = "Invalid gender.";

        } elseif ($password !== '' && strlen($password) < 8) {

            $error = "New password must contain at least 8 characters.";

        } elseif (!preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {

            $error = "Invalid username.";

        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $error = "Please enter a valid email address.";

        } else {

            try {

                $pdo->beginTransaction();

                // Find Student
                $stmt = $pdo->prepare("
                    SELECT
                        s.id,
                        s.user_id,
                        u.role
                    FROM students s
                    LEFT JOIN users u ON s.user_id = u.id
                    WHERE s.id = ?
                    LIMIT 1
                ");

                $stmt->execute([$id]);

                $student = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$student) {
                    throw new Exception("Student not found.");
                }

                // Validate linked account
                if (
                    $student['user_id'] !== null &&
                    $student['role'] !== 'Student'
                ) {
                    throw new Exception(
                        "This profile is not a Student account."
                    );
                }

                // Check duplicate student code
                $check = $pdo->prepare("
                    SELECT id
                    FROM students
                    WHERE student_code = ?
                    AND id != ?
                    LIMIT 1
                ");

                $check->execute([$code, $id]);

                if ($check->fetch()) {
                    throw new Exception("Student code already exists.");
                }

                // Update linked User Account
                if ($student['user_id'] !== null) {

                    $userId = (int)$student['user_id'];

                    // Check duplicate username
                    $check = $pdo->prepare("
                        SELECT id
                        FROM users
                        WHERE username = ?
                        AND id != ?
                        LIMIT 1
                    ");

                    $check->execute([$username, $userId]);

                    if ($check->fetch()) {
                        throw new Exception("Username already exists.");
                    }

                    // Update with new password
                    if ($password !== '') {

                        $stmt = $pdo->prepare("
                            UPDATE users
                            SET
                                name = ?,
                                username = ?,
                                email = ?,
                                password = ?
                            WHERE id = ?
                            AND role = 'Student'
                        ");

                        $stmt->execute([
                            $name,
                            $username,
                            $email !== '' ? $email : null,
                            password_hash($password, PASSWORD_DEFAULT),
                            $userId
                        ]);

                    } else {

                        // Keep existing password
                        $stmt = $pdo->prepare("
                            UPDATE users
                            SET
                                name = ?,
                                username = ?,
                                email = ?
                            WHERE id = ?
                            AND role = 'Student'
                        ");

                        $stmt->execute([
                            $name,
                            $username,
                            $email !== '' ? $email : null,
                            $userId
                        ]);
                    }

                } else {

                    // Create missing Student User Account
                    if ($password === '') {
                        throw new Exception(
                            "Enter a password to create the Student login account."
                        );
                    }

                    // Check duplicate username
                    $check = $pdo->prepare("
                        SELECT id
                        FROM users
                        WHERE username = ?
                        LIMIT 1
                    ");

                    $check->execute([$username]);

                    if ($check->fetch()) {
                        throw new Exception("Username already exists.");
                    }

                    // Create User Account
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
                        VALUES (?, ?, ?, ?, 'Student', 'Approved')
                    ");

                    $stmt->execute([
                        $name,
                        $username,
                        $email !== '' ? $email : null,
                        password_hash($password, PASSWORD_DEFAULT)
                    ]);

                    $userId = (int)$pdo->lastInsertId();

                    // Link User to Student
                    $stmt = $pdo->prepare("
                        UPDATE students
                        SET user_id = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([$userId, $id]);
                }

                // Update Student Profile
                $stmt = $pdo->prepare("
                    UPDATE students
                    SET
                        student_code = ?,
                        gender = ?,
                        phone = ?,
                        address = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $code,
                    $gender,
                    $phone !== '' ? $phone : null,
                    $address !== '' ? $address : null,
                    $id
                ]);

                $pdo->commit();

                set_flash("Student updated successfully.");
                redirect("students.php");

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());

                $error = $e instanceof PDOException
                    ? "Could not update student. Check username, email or student code."
                    : $e->getMessage();
            }
        }
    }

    // ====================================
    // DELETE STUDENT
    // ====================================

    if ($action === 'delete') {

        $id = (int)($_POST['student_id'] ?? 0);

        if ($id <= 0) {

            $error = "Invalid student ID.";

        } else {

            try {

                $pdo->beginTransaction();

                // Find Student
                $stmt = $pdo->prepare("
                    SELECT
                        s.user_id,
                        u.role
                    FROM students s
                    LEFT JOIN users u ON s.user_id = u.id
                    WHERE s.id = ?
                    LIMIT 1
                ");

                $stmt->execute([$id]);

                $student = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$student) {
                    throw new Exception("Student not found.");
                }

                // Validate linked account
                if (
                    $student['user_id'] !== null &&
                    $student['role'] !== 'Student'
                ) {
                    throw new Exception("Invalid Student account.");
                }

                // Delete Student Profile
                $stmt = $pdo->prepare("
                    DELETE FROM students
                    WHERE id = ?
                ");

                $stmt->execute([$id]);

                // Delete linked User Account
                if ($student['user_id'] !== null) {

                    $stmt = $pdo->prepare("
                        DELETE FROM users
                        WHERE id = ?
                        AND role = 'Student'
                    ");

                    $stmt->execute([
                        (int)$student['user_id']
                    ]);
                }

                $pdo->commit();

                set_flash("Student deleted successfully.");
                redirect("students.php");

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());

                $error = $e instanceof PDOException
                    ? "Cannot delete this student. Related records may exist."
                    : $e->getMessage();
            }
        }
    }
}

// ========================================
// 4. LOAD STUDENT FOR EDIT
// ========================================

if (isset($_GET['edit']) && $isAdmin) {

    $id = (int)$_GET['edit'];

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.user_id,
            s.student_code,
            s.gender,
            s.phone,
            s.address,
            u.name AS fullname,
            u.username,
            u.email
        FROM students s
        LEFT JOIN users u ON s.user_id = u.id
        WHERE s.id = ?
        AND (
            s.user_id IS NULL
            OR u.role = 'Student'
        )
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($result) {

        $formStudent = array_merge(
            $formStudent,
            $result
        );

    } else {

        $error = "Student not found.";
    }
}

// ========================================
// 5. VIEW STUDENT DETAILS
// ========================================

$viewStudent = null;

if (isset($_GET['view'])) {

    $id = (int)$_GET['view'];

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.student_code,
            s.gender,
            s.phone,
            s.address,
            u.name AS fullname,
            u.email
        FROM students s
        LEFT JOIN users u ON s.user_id = u.id
        WHERE s.id = ?
        AND (
            s.user_id IS NULL
            OR u.role = 'Student'
        )
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $viewStudent = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$viewStudent) {
        $error = "Student not found.";
    }
}

// ========================================
// 6. GET STUDENTS
// ========================================

$stmt = $pdo->query("
    SELECT
        s.id,
        s.student_code,
        s.gender,
        s.phone,
        s.address,
        u.name AS fullname,
        u.email
    FROM students s
    LEFT JOIN users u ON s.user_id = u.id
    WHERE s.user_id IS NULL
    OR u.role = 'Student'
    ORDER BY s.id DESC
");

$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ========================================
// 7. HEADER AND SIDEBAR
// ========================================

require_once "../includes/header.php";
require_once "../includes/sidebar.php";

?>

<!-- ======================================
     STUDENT PAGE CONTENT
====================================== -->

<div class="content-card">

    <!-- PAGE HEADER -->

    <div class="section-heading">

        <div>
            <h3>Student List</h3>
            <p>Manage and view student information.</p>
        </div>

        <span class="count-badge">
            <?= count($students) ?> Students
        </span>

    </div>

    <!-- FLASH MESSAGE -->

    <?php $flash = get_flash(); ?>

    <?php if ($flash): ?>

        <div class="alert alert-<?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
        </div>

    <?php endif; ?>

    <!-- ERROR MESSAGE -->

    <?php if ($error !== ''): ?>

        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!-- ==================================
         VIEW STUDENT DETAILS
    =================================== -->

    <?php if ($viewStudent): ?>

        <div class="content-card">

            <div class="section-heading">

                <div>
                    <h3>Student Details</h3>
                    <p>View complete student information.</p>
                </div>

                <a href="students.php"
                   class="btn btn-primary btn-sm">

                    <i class="fas fa-arrow-left"></i>
                    Back to List

                </a>

            </div>

            <div class="form-grid">

                <div>
                    <label>Student ID</label>
                    <input
                        value="<?= e($viewStudent['id']) ?>"
                        readonly>
                </div>

                <div>
                    <label>Student Code</label>
                    <input
                        value="<?= e($viewStudent['student_code']) ?>"
                        readonly>
                </div>

                <div>
                    <label>Full Name</label>
                    <input
                        value="<?= e($viewStudent['fullname'] ?? 'N/A') ?>"
                        readonly>
                </div>

                <div>
                    <label>Gender</label>
                    <input
                        value="<?= e($viewStudent['gender'] ?? 'N/A') ?>"
                        readonly>
                </div>

                <div>
                    <label>Email</label>
                    <input
                        value="<?= e($viewStudent['email'] ?? '') ?>"
                        readonly>
                </div>

                <div>
                    <label>Phone</label>
                    <input
                        value="<?= e($viewStudent['phone'] ?? '') ?>"
                        readonly>
                </div>

                <div>
                    <label>Address</label>
                    <input
                        value="<?= e($viewStudent['address'] ?? '') ?>"
                        readonly>
                </div>

            </div>

        </div>

    <?php endif; ?>

    <!-- ==================================
         ADD / EDIT STUDENT FORM
         ADMIN ONLY
    =================================== -->

    <?php if ($isAdmin && !isset($_GET['view'])): ?>

        <div class="content-card">

            <div class="section-heading">

                <div>

                    <h3>
                        <?= $formStudent['id']
                            ? 'Edit Student'
                            : 'Add New Student' ?>
                    </h3>

                    <p>
                        <?= $formStudent['id']
                            ? 'Update student information.'
                            : 'Create a new Student account and profile.' ?>
                    </p>

                </div>

            </div>

            <form method="POST" class="form-grid">

                <!-- CSRF TOKEN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>">

                <!-- FORM ACTION -->

                <input
                    type="hidden"
                    name="form_action"
                    value="<?= $formStudent['id'] ? 'update' : 'add' ?>">

                <!-- STUDENT ID -->

                <?php if ($formStudent['id']): ?>

                    <input
                        type="hidden"
                        name="student_id"
                        value="<?= e($formStudent['id']) ?>">

                <?php endif; ?>

                <!-- STUDENT CODE -->

                <div>

                    <label>Student Code</label>

                    <input
                        type="text"
                        name="student_code"
                        required
                        placeholder="STU00001"
                        value="<?= e($formStudent['student_code']) ?>">

                </div>

                <!-- FULL NAME -->

                <div>

                    <label>Full Name</label>

                    <input
                        type="text"
                        name="fullname"
                        required
                        placeholder="Student name"
                        value="<?= e($formStudent['fullname']) ?>">

                </div>

                <!-- USERNAME -->

                <div>

                    <label>Username</label>

                    <input
                        type="text"
                        name="username"
                        required
                        placeholder="student01"
                        value="<?= e($formStudent['username']) ?>">

                </div>

                <!-- EMAIL -->

                <div>

                    <label>Email</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="student@gmail.com"
                        value="<?= e($formStudent['email']) ?>">

                </div>

                <!-- PASSWORD -->

                <div>

                    <label>
                        Password

                        <?php if ($formStudent['id']): ?>
                            <small>
                                (Leave blank to keep current password)
                            </small>
                        <?php endif; ?>

                    </label>

                    <input
                        type="password"
                        name="password"
                        <?= $formStudent['id'] ? '' : 'required' ?>
                        minlength="8"
                        placeholder="<?= $formStudent['id']
                            ? 'Enter new password'
                            : 'At least 8 characters' ?>">

                </div>

                <!-- GENDER -->

                <div>

                    <label>Gender</label>

                    <select name="gender">

                        <option
                            value="Male"
                            <?= $formStudent['gender'] === 'Male' ? 'selected' : '' ?>>
                            Male
                        </option>

                        <option
                            value="Female"
                            <?= $formStudent['gender'] === 'Female' ? 'selected' : '' ?>>
                            Female
                        </option>

                        <option
                            value="Other"
                            <?= $formStudent['gender'] === 'Other' ? 'selected' : '' ?>>
                            Other
                        </option>

                    </select>

                </div>

                <!-- PHONE -->

                <div>

                    <label>Phone</label>

                    <input
                        type="text"
                        name="phone"
                        placeholder="Phone number"
                        value="<?= e($formStudent['phone'] ?? '') ?>">

                </div>

                <!-- ADDRESS -->

                <div>

                    <label>Address</label>

                    <input
                        type="text"
                        name="address"
                        placeholder="Student address"
                        value="<?= e($formStudent['address'] ?? '') ?>">

                </div>

                <!-- FORM BUTTONS -->

                <div class="form-action">

                    <button
                        type="submit"
                        class="btn btn-primary">

                        <i class="fas fa-save"></i>

                        <?= $formStudent['id']
                            ? 'Update Student'
                            : 'Add Student' ?>

                    </button>

                    <?php if ($formStudent['id']): ?>

                        <a
                            href="students.php"
                            class="btn btn-danger">

                            <i class="fas fa-times"></i>
                            Cancel

                        </a>

                    <?php endif; ?>

                </div>

            </form>

        </div>

    <?php endif; ?>

    <!-- ==================================
         STUDENT TABLE
    =================================== -->

    <div class="table-wrapper">

        <table>

            <thead>

                <tr>

                    <th>ID</th>
                    <th>Student Code</th>
                    <th>Full Name</th>
                    <th>Gender</th>
                    <th>Email</th>
                    <th>Action</th>

                </tr>

            </thead>

            <tbody>

                <?php foreach ($students as $s): ?>

                    <tr>

                        <!-- ID -->

                        <td>
                            <?= e($s['id']) ?>
                        </td>

                        <!-- STUDENT CODE -->

                        <td>
                            <?= e($s['student_code']) ?>
                        </td>

                        <!-- FULL NAME -->

                        <td>
                            <?= e($s['fullname'] ?? 'N/A') ?>
                        </td>

                        <!-- GENDER -->

                        <td>
                            <?= e($s['gender'] ?? 'N/A') ?>
                        </td>

                        <!-- EMAIL -->

                        <td>
                            <?= e($s['email'] ?? '') ?>
                        </td>

                        <!-- ACTION ICONS -->

                        <td>

                            <div class="action-buttons">

                                <!-- VIEW -->

                                <a
                                    href="?view=<?= (int)$s['id'] ?>"
                                    class="action-btn action-view"
                                    title="View Student"
                                    aria-label="View Student">

                                    <i class="fas fa-eye"></i>

                                </a>

                                <?php if ($isAdmin): ?>

                                    <!-- EDIT -->

                                    <a
                                        href="?edit=<?= (int)$s['id'] ?>"
                                        class="action-btn action-edit"
                                        title="Edit Student"
                                        aria-label="Edit Student">

                                        <i class="fas fa-pen-to-square"></i>

                                    </a>

                                    <!-- DELETE -->

                                    <form
                                        method="POST"
                                        class="action-form"
                                        onsubmit="return confirm('Are you sure you want to delete this student?');">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(csrf_token()) ?>">

                                        <input
                                            type="hidden"
                                            name="form_action"
                                            value="delete">

                                        <input
                                            type="hidden"
                                            name="student_id"
                                            value="<?= (int)$s['id'] ?>">

                                        <button
                                            type="submit"
                                            class="action-btn action-delete"
                                            title="Delete Student"
                                            aria-label="Delete Student">

                                            <i class="fas fa-trash"></i>

                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <!-- EMPTY STATE -->

                <?php if (empty($students)): ?>

                    <tr>

                        <td colspan="6" class="empty-state">
                            No students found.
                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php

// ========================================
// 8. FOOTER
// ========================================

require_once "../includes/footer.php";

?>
