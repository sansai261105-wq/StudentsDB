<?php

require_once "../includes/functions.php";
require_role(['Admin', 'Teacher']);

$pageTitle = "Classes";
$error = "";
$isAdmin = ($_SESSION['role'] === 'Admin');

$viewClass = null;
$editClass = null;

// Class information query
$baseSql = "
    SELECT c.*,
           co.course_name,
           u.name AS teacher_name,
           s.semester_name,
           a.year_name
    FROM classes c
    LEFT JOIN courses co ON c.course_id = co.id
    LEFT JOIN teachers t ON c.teacher_id = t.id
    LEFT JOIN users u ON t.user_id = u.id
    LEFT JOIN semesters s ON c.semester_id = s.id
    LEFT JOIN academic_years a ON s.academic_year_id = a.id
";

// View or edit class
if (isset($_GET['view']) || isset($_GET['edit'])) {

    $classId = (int)($_GET['view'] ?? $_GET['edit']);

    if (!$isAdmin && isset($_GET['edit'])) {
        http_response_code(403);
        exit("Access denied.");
    }

    $sql = $baseSql . " WHERE c.id = ?";
    $params = [$classId];

    // Teachers can only view their own classes.
    if (!$isAdmin) {
        $sql .= " AND t.user_id = ?";
        $params[] = $_SESSION['user_id'];
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $class = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$class) {
        set_flash("Class not found or access denied.");
        redirect("classes.php");
    }

    if (isset($_GET['view'])) {
        $viewClass = $class;
    } else {
        $editClass = $class;
    }
}

// Add, update and delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        http_response_code(403);
        exit("Invalid CSRF token.");
    }

    if (!$isAdmin) {
        http_response_code(403);
        exit("Only Admin can manage classes.");
    }

    $action = $_POST['action'] ?? '';
    $classId = (int)($_POST['class_id'] ?? 0);
    $className = trim($_POST['class_name'] ?? '');
    $courseId = (int)($_POST['course_id'] ?? 0);
    $teacherId = (int)($_POST['teacher_id'] ?? 0);
    $semesterId = (int)($_POST['semester_id'] ?? 0);
    $room = trim($_POST['room'] ?? '');
    $schedule = trim($_POST['schedule'] ?? '');

    if ($action === 'add' || $action === 'update') {

        if ($className === '' || $courseId <= 0 || $semesterId <= 0) {

            $error = "Class name, course and semester are required.";

        } elseif ($action === 'update' && $classId <= 0) {

            $error = "Invalid class ID.";

        } else {

            try {

                if ($action === 'add') {

                    $stmt = $pdo->prepare("
                        INSERT INTO classes
                        (class_name, course_id, teacher_id,
                         semester_id, room, schedule)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $className,
                        $courseId,
                        $teacherId ?: null,
                        $semesterId,
                        $room,
                        $schedule
                    ]);

                    set_flash("Class added successfully.");

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE classes
                        SET class_name = ?,
                            course_id = ?,
                            teacher_id = ?,
                            semester_id = ?,
                            room = ?,
                            schedule = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $className,
                        $courseId,
                        $teacherId ?: null,
                        $semesterId,
                        $room,
                        $schedule,
                        $classId
                    ]);

                    set_flash("Class updated successfully.");
                }

                redirect("classes.php");

            } catch (PDOException $e) {
                $error = "Could not save class. Check the selected information.";
            }
        }

        // Keep form information when validation fails.
        if ($action === 'update') {

            $editClass = [
                'id' => $classId,
                'class_name' => $className,
                'course_id' => $courseId,
                'teacher_id' => $teacherId,
                'semester_id' => $semesterId,
                'room' => $room,
                'schedule' => $schedule
            ];
        }
    }

    elseif ($action === 'delete') {

        if ($classId > 0) {

            try {

                // Do not delete classes with academic records.
                $stmt = $pdo->prepare("
                    SELECT
                    (SELECT COUNT(*) FROM enrollments WHERE class_id = ?)
                    + (SELECT COUNT(*) FROM attendance WHERE class_id = ?)
                    + (SELECT COUNT(*) FROM scores WHERE class_id = ?)
                ");

                $stmt->execute([$classId, $classId, $classId]);

                if ((int)$stmt->fetchColumn() > 0) {

                    $error = "Cannot delete class with related records.";

                } else {

                    $stmt = $pdo->prepare("
                        DELETE FROM classes WHERE id = ?
                    ");
                    $stmt->execute([$classId]);

                    set_flash("Class deleted successfully.");
                    redirect("classes.php");
                }

            } catch (PDOException $e) {
                $error = "Could not delete class.";
            }

        } else {
            $error = "Invalid class ID.";
        }
    }
}

// Get courses
$courses = $pdo->query("
    SELECT id, course_name
    FROM courses
    ORDER BY course_name
")->fetchAll(PDO::FETCH_ASSOC);

// Get teachers
$teachers = $pdo->query("
    SELECT t.id, t.teacher_code, u.name AS fullname
    FROM teachers t
    LEFT JOIN users u ON t.user_id = u.id
    ORDER BY u.name
")->fetchAll(PDO::FETCH_ASSOC);

// Get semesters and academic years
$semesters = $pdo->query("
    SELECT s.id, s.semester_name, s.status,
           a.year_name
    FROM semesters s
    JOIN academic_years a ON s.academic_year_id = a.id
    ORDER BY a.start_date DESC, s.start_date DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Get classes according to role
if ($isAdmin) {

    $stmt = $pdo->query($baseSql . " ORDER BY c.id DESC");

} else {

    $stmt = $pdo->prepare(
        $baseSql . " WHERE t.user_id = ? ORDER BY c.id DESC"
    );

    $stmt->execute([$_SESSION['user_id']]);
}

$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once "../includes/header.php";
require_once "../includes/sidebar.php";

?>

<div class="content-card">

    <div class="section-heading">

        <div>
            <h3>Class Management</h3>
            <p>Manage classes, academic years and semesters.</p>
        </div>

        <span class="count-badge">
            <?= count($classes) ?> Classes
        </span>

    </div>

    <?php if ($error): ?>

        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!-- VIEW CLASS -->

    <?php if ($viewClass): ?>

        <div class="section-heading">

            <div>
                <h3>Class Details</h3>
                <p>View class information.</p>
            </div>

            <a href="classes.php" class="btn btn-secondary">
                Back
            </a>

        </div>

        <div class="form-grid">

            <div>
                <label>Class ID</label>
                <input value="<?= e($viewClass['id']) ?>" readonly>
            </div>

            <div>
                <label>Class Name</label>
                <input value="<?= e($viewClass['class_name']) ?>" readonly>
            </div>

            <div>
                <label>Course</label>
                <input value="<?= e($viewClass['course_name'] ?? '') ?>" readonly>
            </div>

            <div>
                <label>Teacher</label>
                <input value="<?= e($viewClass['teacher_name'] ?? 'Not assigned') ?>" readonly>
            </div>

            <div>
                <label>Academic Year</label>
                <input value="<?= e($viewClass['year_name'] ?? 'Not assigned') ?>" readonly>
            </div>

            <div>
                <label>Semester</label>
                <input value="<?= e($viewClass['semester_name'] ?? 'Not assigned') ?>" readonly>
            </div>

            <div>
                <label>Room</label>
                <input value="<?= e($viewClass['room'] ?? '') ?>" readonly>
            </div>

            <div>
                <label>Schedule</label>
                <input value="<?= e($viewClass['schedule'] ?? '') ?>" readonly>
            </div>

        </div>

    <!-- ADD OR EDIT CLASS -->

    <?php elseif ($isAdmin): ?>

        <div class="section-heading">

            <div>
                <h3><?= $editClass ? 'Edit Class' : 'Add Class' ?></h3>
                <p>Select a course, teacher and semester.</p>
            </div>

            <?php if ($editClass): ?>
                <a href="classes.php" class="btn btn-secondary">
                    Cancel
                </a>
            <?php endif; ?>

        </div>

        <?php if (!$semesters): ?>

            <div class="alert alert-danger">
                Please create a semester before adding a class.
            </div>

        <?php endif; ?>

        <form method="POST" class="form-grid">

            <input type="hidden" name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <input type="hidden" name="action"
                   value="<?= $editClass ? 'update' : 'add' ?>">

            <?php if ($editClass): ?>

                <input type="hidden" name="class_id"
                       value="<?= (int)$editClass['id'] ?>">

            <?php endif; ?>

            <div>
                <label>Class Name</label>

                <input name="class_name"
                       placeholder="Enter class name"
                       value="<?= e($editClass['class_name'] ?? '') ?>"
                       required>
            </div>

            <div>
                <label>Course</label>

                <select name="course_id" required>

                    <option value="">Select Course</option>

                    <?php foreach ($courses as $course): ?>

                        <option value="<?= (int)$course['id'] ?>"
                            <?= (int)($editClass['course_id'] ?? 0) === (int)$course['id'] ? 'selected' : '' ?>>

                            <?= e($course['course_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

            <div>
                <label>Teacher</label>

                <select name="teacher_id">

                    <option value="">Select Teacher</option>

                    <?php foreach ($teachers as $teacher): ?>

                        <option value="<?= (int)$teacher['id'] ?>"
                            <?= (int)($editClass['teacher_id'] ?? 0) === (int)$teacher['id'] ? 'selected' : '' ?>>

                            <?= e($teacher['fullname'] ?? $teacher['teacher_code']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

            <!-- NEW SEMESTER SELECTION -->

            <div>
                <label>Academic Year / Semester</label>

                <select name="semester_id" required>

                    <option value="">Select Semester</option>

                    <?php foreach ($semesters as $semester): ?>

                        <option value="<?= (int)$semester['id'] ?>"
                            <?= (int)($editClass['semester_id'] ?? 0) === (int)$semester['id'] ? 'selected' : '' ?>>

                            <?= e($semester['year_name']) ?>
                            - <?= e($semester['semester_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

            <div>
                <label>Room</label>

                <input name="room"
                       placeholder="Enter room"
                       value="<?= e($editClass['room'] ?? '') ?>">
            </div>

            <div>
                <label>Schedule</label>

                <input name="schedule"
                       placeholder="Monday - Friday"
                       value="<?= e($editClass['schedule'] ?? '') ?>">
            </div>

            <div class="form-action">

                <button type="submit" class="btn btn-primary">
                    <?= $editClass ? 'Update Class' : '+ Add Class' ?>
                </button>

            </div>

        </form>

    <?php endif; ?>

    <!-- CLASS TABLE -->

    <div class="table-wrapper">

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Class Name</th>
                    <th>Course</th>
                    <th>Teacher</th>
                    <th>Academic Year</th>
                    <th>Semester</th>
                    <th>Room</th>
                    <th>Schedule</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($classes as $class): ?>

                    <tr>

                        <td><?= (int)$class['id'] ?></td>

                        <td><?= e($class['class_name']) ?></td>

                        <td><?= e($class['course_name'] ?? '') ?></td>

                        <td><?= e($class['teacher_name'] ?? 'Not assigned') ?></td>

                        <td><?= e($class['year_name'] ?? 'Not assigned') ?></td>

                        <td><?= e($class['semester_name'] ?? 'Not assigned') ?></td>

                        <td><?= e($class['room'] ?? '') ?></td>

                        <td><?= e($class['schedule'] ?? '') ?></td>

                        <td>

                            <a href="?view=<?= (int)$class['id'] ?>"
                               class="btn btn-secondary btn-sm">
                                View
                            </a>

                            <?php if ($isAdmin): ?>

                                <a href="?edit=<?= (int)$class['id'] ?>"
                                   class="btn btn-primary btn-sm">
                                    Edit
                                </a>

                                <form method="POST" style="display:inline;">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= e(csrf_token()) ?>">

                                    <input type="hidden" name="action"
                                           value="delete">

                                    <input type="hidden" name="class_id"
                                           value="<?= (int)$class['id'] ?>">

                                    <button type="submit"
                                            class="btn btn-danger btn-sm">
                                        Delete
                                    </button>

                                </form>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$classes): ?>

                    <tr>
                        <td colspan="9" class="empty-state">
                            No classes found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require_once "../includes/footer.php"; ?>