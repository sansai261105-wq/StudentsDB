
<?php

// ==========================================
// STUDENTMS - COURSES MANAGEMENT
// ==========================================

require_once "../includes/functions.php";

require_role(['Admin', 'Teacher']);

$pageTitle = "Courses";

$error = "";

$role = $_SESSION['role'] ?? '';
$isAdmin = ($role === 'Admin');

// ==========================================
// DEFAULT COURSE FORM
// ==========================================

$formCourse = [
    'id' => '',
    'course_code' => '',
    'course_name' => '',
    'description' => ''
];

// ==========================================
// HANDLE ADD / UPDATE / DELETE
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {

        $error = "Invalid security token. Please refresh the page.";

    } else {

        $action = $_POST['form_action'] ?? '';

        // Only Admin can modify courses
        if (in_array($action, ['add', 'update', 'delete'], true) && !$isAdmin) {

            http_response_code(403);
            exit("Access denied.");

        }

        // ======================================
        // ADD COURSE
        // ======================================

        if ($action === 'add') {

            $code = trim($_POST['course_code'] ?? '');
            $name = trim($_POST['course_name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            $formCourse = [
                'id' => '',
                'course_code' => $code,
                'course_name' => $name,
                'description' => $description
            ];

            if ($code === '' || $name === '') {

                $error = "Please enter course code and course name.";

            } else {

                try {

                    // Check duplicate course code
                    $checkStmt = $pdo->prepare("
                        SELECT id
                        FROM courses
                        WHERE course_code = ?
                        LIMIT 1
                    ");

                    $checkStmt->execute([$code]);

                    if ($checkStmt->fetch()) {

                        $error = "This course code already exists.";

                    } else {

                        // Insert new course
                        $stmt = $pdo->prepare("
                            INSERT INTO courses
                            (
                                course_code,
                                course_name,
                                description
                            )
                            VALUES (?, ?, ?)
                        ");

                        $stmt->execute([
                            $code,
                            $name,
                            $description
                        ]);

                        set_flash("Course added successfully.");

                        redirect("courses.php");
                        exit;
                    }

                } catch (PDOException $e) {

                    error_log("Add Course Error: " . $e->getMessage());

                    $error = "Could not add course. Please check the database configuration.";
                }
            }
        }

        // ======================================
        // UPDATE COURSE
        // ======================================

        elseif ($action === 'update') {

            $id = (int)($_POST['course_id'] ?? 0);

            $code = trim($_POST['course_code'] ?? '');
            $name = trim($_POST['course_name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            $formCourse = [
                'id' => $id,
                'course_code' => $code,
                'course_name' => $name,
                'description' => $description
            ];

            if ($id <= 0 || $code === '' || $name === '') {

                $error = "Please enter valid course information.";

            } else {

                try {

                    // Check whether course exists
                    $courseCheck = $pdo->prepare("
                        SELECT id
                        FROM courses
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $courseCheck->execute([$id]);

                    if (!$courseCheck->fetch()) {

                        $error = "Course not found.";

                    } else {

                        // Check duplicate course code
                        $checkStmt = $pdo->prepare("
                            SELECT id
                            FROM courses
                            WHERE course_code = ?
                            AND id != ?
                            LIMIT 1
                        ");

                        $checkStmt->execute([$code, $id]);

                        if ($checkStmt->fetch()) {

                            $error = "This course code already exists.";

                        } else {

                            // Update course
                            $stmt = $pdo->prepare("
                                UPDATE courses
                                SET
                                    course_code = ?,
                                    course_name = ?,
                                    description = ?
                                WHERE id = ?
                            ");

                            $stmt->execute([
                                $code,
                                $name,
                                $description,
                                $id
                            ]);

                            set_flash("Course updated successfully.");

                            redirect("courses.php");
                            exit;
                        }
                    }

                } catch (PDOException $e) {

                    error_log("Update Course Error: " . $e->getMessage());

                    $error = "Could not update course. Please check the database configuration.";
                }
            }
        }

        // ======================================
        // DELETE COURSE
        // ======================================

        elseif ($action === 'delete') {

            $id = (int)($_POST['course_id'] ?? 0);

            if ($id <= 0) {

                $error = "Invalid course ID.";

            } else {

                try {

                    $stmt = $pdo->prepare("
                        DELETE FROM courses
                        WHERE id = ?
                    ");

                    $stmt->execute([$id]);

                    if ($stmt->rowCount() > 0) {

                        set_flash("Course deleted successfully.");

                    } else {

                        set_flash("Course not found.");
                    }

                    redirect("courses.php");
                    exit;

                } catch (PDOException $e) {

                    error_log("Delete Course Error: " . $e->getMessage());

                    $error = "Cannot delete this course because related records may exist.";
                }
            }
        }
    }
}

// ==========================================
// LOAD COURSE FOR EDIT
// ==========================================

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' &&
    isset($_GET['edit']) &&
    $isAdmin
) {

    $id = (int)$_GET['edit'];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM courses
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {

            $formCourse = $result;

        } else {

            $error = "Course not found.";
        }
    }
}

// ==========================================
// VIEW COURSE
// ==========================================

$viewCourse = null;

if (isset($_GET['view'])) {

    $id = (int)$_GET['view'];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM courses
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $viewCourse = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$viewCourse) {

            $error = "Course not found.";
        }

    } else {

        $error = "Invalid course ID.";
    }
}

// ==========================================
// GET ALL COURSES
// ==========================================

$courses = $pdo->query("
    SELECT *
    FROM courses
    ORDER BY id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// FLASH MESSAGE
// ==========================================

$flash = get_flash();

// ==========================================
// SHARED HEADER
// Header already includes sidebar and layout
// ==========================================

require_once "../includes/header.php";

?>

<div class="courses-page">

    <!-- ================================== -->
    <!-- PAGE HEADER -->
    <!-- ================================== -->

    <div class="section-heading">

        <div>
            <h3>Course Management</h3>

            <p>
                Manage and view academic courses.
            </p>
        </div>

        <span class="count-badge">
            <?= count($courses) ?> Courses
        </span>

    </div>

    <!-- ================================== -->
    <!-- ALERT MESSAGES -->
    <!-- ================================== -->

    <?php if ($error): ?>

        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <?php if ($flash): ?>

        <div class="alert alert-success">
            <?= e($flash) ?>
        </div>

    <?php endif; ?>


    <!-- ================================== -->
    <!-- VIEW COURSE DETAILS -->
    <!-- ================================== -->

    <?php if ($viewCourse): ?>

        <div class="content-card course-details-card">

            <div class="section-heading">

                <div>
                    <h3>Course Details</h3>

                    <p>
                        View complete course information.
                    </p>
                </div>

                <a
                    href="courses.php"
                    class="btn btn-secondary btn-sm"
                >
                    Back to List
                </a>

            </div>

            <div class="form-grid">

                <div class="form-group">

                    <label>Course ID</label>

                    <input
                        type="text"
                        value="<?= e($viewCourse['id']) ?>"
                        readonly
                    >

                </div>

                <div class="form-group">

                    <label>Course Code</label>

                    <input
                        type="text"
                        value="<?= e($viewCourse['course_code']) ?>"
                        readonly
                    >

                </div>

                <div class="form-group">

                    <label>Course Name</label>

                    <input
                        type="text"
                        value="<?= e($viewCourse['course_name']) ?>"
                        readonly
                    >

                </div>

                <div class="form-group full-width">

                    <label>Description</label>

                    <textarea
                        rows="4"
                        readonly
                    ><?= e($viewCourse['description'] ?? '') ?></textarea>

                </div>

            </div>

        </div>

    <?php endif; ?>


    <!-- ================================== -->
    <!-- ADD / EDIT COURSE FORM -->
    <!-- ADMIN ONLY -->
    <!-- ================================== -->

    <?php if ($isAdmin && !isset($_GET['view'])): ?>

        <div class="content-card course-form-card">

            <div class="section-heading">

                <div>

                    <h3>
                        <?= $formCourse['id']
                            ? 'Edit Course'
                            : 'Add New Course' ?>
                    </h3>

                    <p>
                        <?= $formCourse['id']
                            ? 'Update course information.'
                            : 'Enter new course information below.' ?>
                    </p>

                </div>

            </div>

            <form
                method="POST"
                action="courses.php"
                class="form-grid"
            >

                <!-- CSRF TOKEN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <!-- FORM ACTION -->

                <input
                    type="hidden"
                    name="form_action"
                    value="<?= $formCourse['id'] ? 'update' : 'add' ?>"
                >

                <!-- COURSE ID -->

                <?php if ($formCourse['id']): ?>

                    <input
                        type="hidden"
                        name="course_id"
                        value="<?= (int)$formCourse['id'] ?>"
                    >

                <?php endif; ?>


                <!-- COURSE CODE -->

                <div class="form-group">

                    <label for="course_code">
                        Course Code
                    </label>

                    <input
                        type="text"
                        id="course_code"
                        name="course_code"
                        placeholder="WEB201"
                        maxlength="30"
                        required
                        value="<?= e($formCourse['course_code']) ?>"
                    >

                </div>


                <!-- COURSE NAME -->

                <div class="form-group">

                    <label for="course_name">
                        Course Name
                    </label>

                    <input
                        type="text"
                        id="course_name"
                        name="course_name"
                        placeholder="Web Development"
                        maxlength="150"
                        required
                        value="<?= e($formCourse['course_name']) ?>"
                    >

                </div>


                <!-- DESCRIPTION -->

                <div class="form-group full-width">

                    <label for="description">
                        Description
                    </label>

                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        placeholder="Enter course description..."
                    ><?= e($formCourse['description'] ?? '') ?></textarea>

                </div>


                <!-- FORM BUTTONS -->

                <div class="form-action full-width">

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        <?= $formCourse['id']
                            ? 'Update Course'
                            : 'Add Course' ?>
                    </button>

                    <?php if ($formCourse['id']): ?>

                        <a
                            href="courses.php"
                            class="btn btn-secondary"
                        >
                            Cancel
                        </a>

                    <?php endif; ?>

                </div>

            </form>

        </div>

    <?php endif; ?>


    <!-- ================================== -->
    <!-- COURSE TABLE -->
    <!-- ================================== -->

    <div class="content-card course-table-card">

        <div class="section-heading">

            <div>
                <h3>Course Records</h3>

                <p>
                    List of all academic courses.
                </p>
            </div>

            <span class="count-badge">
                <?= count($courses) ?> Records
            </span>

        </div>


        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>ID</th>

                        <th>Course Code</th>

                        <th>Course Name</th>

                        <th>Description</th>

                        <th>Actions</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($courses as $c): ?>

                        <tr>

                            <td>
                                <?= (int)$c['id'] ?>
                            </td>

                            <td>
                                <strong class="course-code">
                                    <?= e($c['course_code']) ?>
                                </strong>
                            </td>

                            <td>
                                <strong class="course-name">
                                    <?= e($c['course_name']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e($c['description'] ?? '') ?: '-' ?>
                            </td>

                            <td>

                                <div class="course-actions">

                                    <!-- VIEW -->

                                    <a
                                        class="btn btn-primary btn-sm"
                                        href="courses.php?view=<?= (int)$c['id'] ?>"
                                    >
                                        View
                                    </a>


                                    <?php if ($isAdmin): ?>

                                        <!-- EDIT -->

                                        <a
                                            class="btn btn-secondary btn-sm"
                                            href="courses.php?edit=<?= (int)$c['id'] ?>"
                                        >
                                            Edit
                                        </a>


                                        <!-- DELETE -->

                                        <form
                                            method="POST"
                                            action="courses.php"
                                            class="delete-course-form"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="form_action"
                                                value="delete"
                                            >

                                            <input
                                                type="hidden"
                                                name="course_id"
                                                value="<?= (int)$c['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-danger btn-sm"
                                            >
                                                Delete
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>


                    <?php if (empty($courses)): ?>

                        <tr>

                            <td
                                colspan="5"
                                class="empty-state"
                            >
                                No courses found.
                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php

// ==========================================
// SHARED FOOTER
// ==========================================

require_once "../includes/footer.php";

?>
