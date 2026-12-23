
<?php

require_once __DIR__ . "/../includes/functions.php";

require_role(['Admin']);

$pageTitle = "Teachers";
$error = "";

// Current page URL
$baseUrl = "teachers.php";

// =============================================
// GET DEPARTMENTS
// =============================================

$departments = $pdo->query("
    SELECT id, department_name
    FROM departments
    ORDER BY department_name ASC
")->fetchAll(PDO::FETCH_ASSOC);


// =============================================
// GET TEACHER FOR VIEW OR EDIT
// =============================================

$viewTeacher = null;
$editTeacher = null;

$teacherId = (int)($_GET['view'] ?? $_GET['edit'] ?? 0);

if ($teacherId > 0) {

    $stmt = $pdo->prepare("
        SELECT
            t.id,
            t.user_id,
            t.teacher_code,
            t.department_id,
            t.phone,
            t.address,
            t.created_at,
            u.name,
            u.username,
            u.email,
            d.department_name
        FROM teachers t
        INNER JOIN users u ON t.user_id = u.id
        LEFT JOIN departments d ON t.department_id = d.id
        WHERE t.id = ?
        LIMIT 1
    ");

    $stmt->execute([$teacherId]);

    $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$teacher) {

        set_flash("Teacher not found.");
        redirect($baseUrl);
    }

    if (isset($_GET['view'])) {
        $viewTeacher = $teacher;
    } else {
        $editTeacher = $teacher;
    }
}


// =============================================
// HANDLE ADD / UPDATE / DELETE
// =============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';

    $userId = (int)($_POST['user_id'] ?? 0);
    $teacherCode = trim($_POST['teacher_code'] ?? '');
    $departmentId = (int)($_POST['department_id'] ?? 0);
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');


    // =========================================
    // ADD TEACHER
    // =========================================

    if ($action === 'add') {

        if ($userId <= 0 || $teacherCode === '') {

            $error = "Please select a Teacher account and enter Teacher Code.";

        } else {

            try {

                // Check approved Teacher account
                $checkUser = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE id = ?
                    AND role = 'Teacher'
                    AND status = 'Approved'
                    LIMIT 1
                ");

                $checkUser->execute([$userId]);

                if (!$checkUser->fetch()) {

                    throw new Exception(
                        "Please select an approved Teacher account."
                    );
                }

                // Check duplicate teacher profile
                $checkProfile = $pdo->prepare("
                    SELECT id
                    FROM teachers
                    WHERE user_id = ?
                    LIMIT 1
                ");

                $checkProfile->execute([$userId]);

                if ($checkProfile->fetch()) {

                    throw new Exception(
                        "This Teacher already has a profile."
                    );
                }

                // Check duplicate Teacher Code
                $checkCode = $pdo->prepare("
                    SELECT id
                    FROM teachers
                    WHERE teacher_code = ?
                    LIMIT 1
                ");

                $checkCode->execute([$teacherCode]);

                if ($checkCode->fetch()) {

                    throw new Exception(
                        "Teacher Code already exists."
                    );
                }

                // Validate Department
                if ($departmentId > 0) {

                    $checkDepartment = $pdo->prepare("
                        SELECT id
                        FROM departments
                        WHERE id = ?
                    ");

                    $checkDepartment->execute([$departmentId]);

                    if (!$checkDepartment->fetch()) {
                        throw new Exception("Invalid Department.");
                    }
                }

                // Insert Teacher Profile
                $stmt = $pdo->prepare("
                    INSERT INTO teachers
                    (
                        user_id,
                        teacher_code,
                        department_id,
                        phone,
                        address
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $teacherCode,
                    $departmentId ?: null,
                    $phone ?: null,
                    $address ?: null
                ]);

                set_flash("Teacher added successfully.");
                redirect($baseUrl);

            } catch (PDOException $e) {

                $error = "Could not add Teacher. Please check the information.";

            } catch (Exception $e) {

                $error = $e->getMessage();
            }
        }

        // Keep submitted data if error occurs
        $editTeacher = [
            'id' => 0,
            'user_id' => $userId,
            'teacher_code' => $teacherCode,
            'department_id' => $departmentId,
            'phone' => $phone,
            'address' => $address,
            'name' => '',
            'username' => '',
            'email' => ''
        ];
    }


    // =========================================
    // UPDATE TEACHER
    // =========================================

    elseif ($action === 'update') {

        $teacherId = (int)($_POST['teacher_id'] ?? 0);

        if ($teacherId <= 0 || $teacherCode === '') {

            $error = "Teacher Code is required.";

        } else {

            try {

                // Check Teacher exists
                $checkTeacher = $pdo->prepare("
                    SELECT id
                    FROM teachers
                    WHERE id = ?
                ");

                $checkTeacher->execute([$teacherId]);

                if (!$checkTeacher->fetch()) {
                    throw new Exception("Teacher not found.");
                }

                // Check duplicate Teacher Code
                $checkCode = $pdo->prepare("
                    SELECT id
                    FROM teachers
                    WHERE teacher_code = ?
                    AND id != ?
                ");

                $checkCode->execute([$teacherCode, $teacherId]);

                if ($checkCode->fetch()) {
                    throw new Exception("Teacher Code already exists.");
                }

                // Validate Department
                if ($departmentId > 0) {

                    $checkDepartment = $pdo->prepare("
                        SELECT id
                        FROM departments
                        WHERE id = ?
                    ");

                    $checkDepartment->execute([$departmentId]);

                    if (!$checkDepartment->fetch()) {
                        throw new Exception("Invalid Department.");
                    }
                }

                // Update Teacher Profile
                $stmt = $pdo->prepare("
                    UPDATE teachers
                    SET
                        teacher_code = ?,
                        department_id = ?,
                        phone = ?,
                        address = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $teacherCode,
                    $departmentId ?: null,
                    $phone ?: null,
                    $address ?: null,
                    $teacherId
                ]);

                set_flash("Teacher updated successfully.");
                redirect($baseUrl);

            } catch (PDOException $e) {

                $error = "Could not update Teacher. Please try again.";

            } catch (Exception $e) {

                $error = $e->getMessage();
            }
        }

        // Get account information for edit form
        $stmt = $pdo->prepare("
            SELECT
                t.id,
                t.user_id,
                t.teacher_code,
                t.department_id,
                t.phone,
                t.address,
                u.name,
                u.username,
                u.email
            FROM teachers t
            INNER JOIN users u ON t.user_id = u.id
            WHERE t.id = ?
            LIMIT 1
        ");

        $stmt->execute([$teacherId]);

        $editTeacher = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($editTeacher) {
            $editTeacher['teacher_code'] = $teacherCode;
            $editTeacher['department_id'] = $departmentId;
            $editTeacher['phone'] = $phone;
            $editTeacher['address'] = $address;
        }
    }


    // =========================================
    // DELETE TEACHER
    // =========================================

    elseif ($action === 'delete') {

        $teacherId = (int)($_POST['teacher_id'] ?? 0);

        if ($teacherId <= 0) {

            set_flash("Invalid Teacher ID.");

        } else {

            try {

                // Check related classes before deletion
                $checkClasses = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM classes
                    WHERE teacher_id = ?
                ");

                $checkClasses->execute([$teacherId]);

                $classCount = (int)$checkClasses->fetchColumn();

                if ($classCount > 0) {

                    throw new Exception(
                        "Cannot delete this Teacher because related classes exist."
                    );
                }

                // Delete Teacher Profile only
                // The User Account remains in users table.
                $stmt = $pdo->prepare("
                    DELETE FROM teachers
                    WHERE id = ?
                ");

                $stmt->execute([$teacherId]);

                set_flash("Teacher profile deleted successfully.");

            } catch (PDOException $e) {

                set_flash(
                    "Cannot delete Teacher because related records exist.",
                    "error"
                );

            } catch (Exception $e) {

                set_flash($e->getMessage(), "error");
            }
        }

        redirect($baseUrl);
    }
}


// =============================================
// GET AVAILABLE TEACHER ACCOUNTS
// =============================================

$availableUsersQuery = $pdo->query("
    SELECT
        u.id,
        u.name,
        u.username,
        u.email
    FROM users u
    LEFT JOIN teachers t ON t.user_id = u.id
    WHERE u.role = 'Teacher'
    AND u.status = 'Approved'
    AND t.id IS NULL
    ORDER BY u.name ASC
");

$availableUsers = $availableUsersQuery->fetchAll(PDO::FETCH_ASSOC);


// =============================================
// GET ALL TEACHERS
// =============================================

$teachers = $pdo->query("
    SELECT
        t.id,
        t.user_id,
        t.teacher_code,
        t.department_id,
        t.phone,
        t.address,
        t.created_at,
        u.name,
        u.username,
        u.email,
        d.department_name
    FROM teachers t
    INNER JOIN users u ON t.user_id = u.id
    LEFT JOIN departments d ON t.department_id = d.id
    ORDER BY t.id DESC
")->fetchAll(PDO::FETCH_ASSOC);


// =============================================
// HEADER
// =============================================

require_once __DIR__ . "/../includes/header.php";

?>

<div class="teachers-page">

    <!-- PAGE HEADING -->

    <div class="teachers-page-header">

        <div>
            <h1>Teacher Management</h1>
            <p>Add, view, edit and manage teacher profiles.</p>
        </div>

        <span class="teachers-count">
            <i class="fa-solid fa-chalkboard-user"></i>
            <?= count($teachers) ?> Teachers
        </span>

    </div>


    <!-- ERROR MESSAGE -->

    <?php if ($error): ?>

        <div class="teachers-alert">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <!-- =====================================
         VIEW TEACHER
    ====================================== -->

    <?php if ($viewTeacher): ?>

        <section class="teachers-panel">

            <div class="teachers-panel-header">

                <div>
                    <h2>Teacher Details</h2>
                    <p>View teacher profile information.</p>
                </div>

                <a href="teachers.php" class="teachers-secondary-btn">
                    <i class="fa-solid fa-arrow-left"></i>
                    Back
                </a>

            </div>

            <div class="teachers-detail-grid">

                <div class="teachers-detail-item">
                    <label>Teacher ID</label>
                    <div><?= e($viewTeacher['id']) ?></div>
                </div>

                <div class="teachers-detail-item">
                    <label>Teacher Code</label>
                    <div><?= e($viewTeacher['teacher_code']) ?></div>
                </div>

                <div class="teachers-detail-item">
                    <label>Full Name</label>
                    <div><?= e($viewTeacher['name']) ?></div>
                </div>

                <div class="teachers-detail-item">
                    <label>Username</label>
                    <div><?= e($viewTeacher['username']) ?></div>
                </div>

                <div class="teachers-detail-item">
                    <label>Email</label>
                    <div><?= e($viewTeacher['email'] ?? '-') ?></div>
                </div>

                <div class="teachers-detail-item">
                    <label>Department</label>
                    <div><?= e($viewTeacher['department_name'] ?? 'Not Assigned') ?></div>
                </div>

                <div class="teachers-detail-item">
                    <label>Phone</label>
                    <div><?= e($viewTeacher['phone'] ?? '-') ?></div>
                </div>

                <div class="teachers-detail-item">
                    <label>Address</label>
                    <div><?= e($viewTeacher['address'] ?? '-') ?></div>
                </div>

                <div class="teachers-detail-item">
                    <label>Created At</label>
                    <div>
                        <?= !empty($viewTeacher['created_at'])
                            ? e(date('d M Y', strtotime($viewTeacher['created_at'])))
                            : '-' ?>
                    </div>
                </div>

            </div>

        </section>


    <!-- =====================================
         EDIT TEACHER
    ====================================== -->

    <?php elseif ($editTeacher): ?>

        <section class="teachers-panel">

            <div class="teachers-panel-header">

                <div>
                    <h2>Edit Teacher</h2>
                    <p>Update teacher profile information.</p>
                </div>

                <a href="teachers.php" class="teachers-secondary-btn">
                    Cancel
                </a>

            </div>

            <div class="teachers-account-info">

                <div class="teachers-avatar">
                    <?= strtoupper(substr($editTeacher['name'] ?? 'T', 0, 1)) ?>
                </div>

                <div>
                    <strong><?= e($editTeacher['name'] ?? '') ?></strong>
                    <p><?= e($editTeacher['email'] ?? '') ?></p>
                </div>

            </div>

            <form method="POST" class="teachers-form">

                <input type="hidden" name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <input type="hidden" name="action" value="update">

                <input type="hidden" name="teacher_id"
                       value="<?= (int)$editTeacher['id'] ?>">

                <div class="teachers-form-grid">

                    <div class="teachers-form-group">
                        <label>Teacher Code <span>*</span></label>

                        <input
                            type="text"
                            name="teacher_code"
                            value="<?= e($editTeacher['teacher_code']) ?>"
                            required
                        >
                    </div>

                    <div class="teachers-form-group">
                        <label>Department</label>

                        <select name="department_id">

                            <option value="0">Select Department</option>

                            <?php foreach ($departments as $department): ?>

                                <option
                                    value="<?= (int)$department['id'] ?>"
                                    <?= (int)$editTeacher['department_id'] === (int)$department['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($department['department_name']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="teachers-form-group">
                        <label>Phone</label>

                        <input
                            type="text"
                            name="phone"
                            value="<?= e($editTeacher['phone'] ?? '') ?>"
                            placeholder="Enter phone number"
                        >
                    </div>

                    <div class="teachers-form-group">
                        <label>Address</label>

                        <input
                            type="text"
                            name="address"
                            value="<?= e($editTeacher['address'] ?? '') ?>"
                            placeholder="Enter address"
                        >
                    </div>

                </div>

                <div class="teachers-form-footer">

                    <button type="submit" class="teachers-primary-btn">
                        <i class="fa-solid fa-floppy-disk"></i>
                        Update Teacher
                    </button>

                </div>

            </form>

        </section>


    <!-- =====================================
         ADD TEACHER
    ====================================== -->

    <?php else: ?>

        <section class="teachers-panel">

            <div class="teachers-panel-header">

                <div>
                    <h2>
                        <i class="fa-solid fa-user-plus"></i>
                        Add Teacher Profile
                    </h2>

                    <p>Select an existing approved Teacher account.</p>
                </div>

            </div>

            <form method="POST" class="teachers-form">

                <input type="hidden" name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <input type="hidden" name="action" value="add">

                <div class="teachers-form-grid">

                    <div class="teachers-form-group">
                        <label>Teacher Account <span>*</span></label>

                        <select name="user_id" required>

                            <option value="">Select Teacher Account</option>

                            <?php foreach ($availableUsers as $availableUser): ?>

                                <option
                                    value="<?= (int)$availableUser['id'] ?>"
                                    <?= isset($editTeacher['user_id']) && (int)$editTeacher['user_id'] === (int)$availableUser['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($availableUser['name']) ?>
                                    (<?= e($availableUser['username']) ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <?php if (empty($availableUsers)): ?>
                            <small class="teachers-help">
                                No available approved Teacher accounts.
                                Create or approve a Teacher account in User Management first.
                            </small>
                        <?php endif; ?>

                    </div>

                    <div class="teachers-form-group">
                        <label>Teacher Code <span>*</span></label>

                        <input
                            type="text"
                            name="teacher_code"
                            placeholder="TCH00001"
                            value="<?= e($editTeacher['teacher_code'] ?? '') ?>"
                            required
                        >
                    </div>

                    <div class="teachers-form-group">
                        <label>Department</label>

                        <select name="department_id">

                            <option value="0">Select Department</option>

                            <?php foreach ($departments as $department): ?>

                                <option
                                    value="<?= (int)$department['id'] ?>"
                                    <?= isset($editTeacher['department_id']) && (int)$editTeacher['department_id'] === (int)$department['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($department['department_name']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="teachers-form-group">
                        <label>Phone</label>

                        <input
                            type="text"
                            name="phone"
                            placeholder="Enter phone number"
                            value="<?= e($editTeacher['phone'] ?? '') ?>"
                        >
                    </div>

                    <div class="teachers-form-group teachers-full-width">
                        <label>Address</label>

                        <textarea
                            name="address"
                            rows="3"
                            placeholder="Enter teacher address"
                        ><?= e($editTeacher['address'] ?? '') ?></textarea>
                    </div>

                </div>

                <div class="teachers-form-footer">

                    <button
                        type="submit"
                        class="teachers-primary-btn"
                        <?= empty($availableUsers) ? 'disabled' : '' ?>
                    >
                        <i class="fa-solid fa-plus"></i>
                        Add Teacher
                    </button>

                </div>

            </form>

        </section>

    <?php endif; ?>


    <!-- =====================================
         ALL TEACHERS TABLE
    ====================================== -->

    <section class="teachers-panel">

        <div class="teachers-panel-header">

            <div>
                <h2>
                    <i class="fa-solid fa-users"></i>
                    All Teachers
                </h2>

                <p>List of all teacher profiles in StudentMS.</p>
            </div>

            <span class="teachers-count">
                <?= count($teachers) ?> Records
            </span>

        </div>

        <div class="teachers-table-wrapper">

            <table class="teachers-table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Teacher</th>
                        <th>Teacher Code</th>
                        <th>Email</th>
                        <th>Department</th>
                        <th>Phone</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($teachers)): ?>

                        <tr>
                            <td colspan="7" class="teachers-empty">
                                <i class="fa-solid fa-users"></i>
                                <p>No teachers found.</p>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($teachers as $t): ?>

                            <tr>

                                <td><?= (int)$t['id'] ?></td>

                                <td>
                                    <div class="teachers-person">

                                        <div class="teachers-avatar">
                                            <?= strtoupper(substr($t['name'], 0, 1)) ?>
                                        </div>

                                        <div>
                                            <strong><?= e($t['name']) ?></strong>
                                            <small><?= e($t['username']) ?></small>
                                        </div>

                                    </div>
                                </td>

                                <td>
                                    <span class="teachers-code">
                                        <?= e($t['teacher_code']) ?>
                                    </span>
                                </td>

                                <td><?= e($t['email'] ?? '-') ?></td>

                                <td>
                                    <?= e($t['department_name'] ?? 'Not Assigned') ?>
                                </td>

                                <td><?= e($t['phone'] ?? '-') ?></td>

                                <td>

                                    <div class="teachers-actions">

                                        <a
                                            href="?view=<?= (int)$t['id'] ?>"
                                            class="teachers-action-btn view"
                                            title="View"
                                        >
                                            <i class="fa-solid fa-eye"></i>
                                        </a>

                                        <a
                                            href="?edit=<?= (int)$t['id'] ?>"
                                            class="teachers-action-btn edit"
                                            title="Edit"
                                        >
                                            <i class="fa-solid fa-pen"></i>
                                        </a>

                                        <form method="POST">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= e(csrf_token()) ?>">

                                            <input type="hidden" name="action"
                                                   value="delete">

                                            <input type="hidden" name="teacher_id"
                                                   value="<?= (int)$t['id'] ?>">

                                            <button
                                                type="submit"
                                                class="teachers-action-btn delete"
                                                title="Delete"
                                            >
                                                <i class="fa-solid fa-trash"></i>
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
