
<?php

require_once "../includes/functions.php";

// អនុញ្ញាតឱ្យតែ Admin ចូលប្រើ
require_role(['Admin']);

$pageTitle = "Enrollments";
$currentPage = "enrollments";

$error = "";


/* ==========================================
   HANDLE POST ACTIONS
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify CSRF Token
    verify_csrf();

    $action = $_POST['action'] ?? '';


    /* ======================================
       ADD NEW ENROLLMENT
    ====================================== */

    if ($action === 'add') {

        $studentId = (int)($_POST['student_id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);

        $enrollmentDate = trim($_POST['enrollment_date'] ?? '');
        $status = $_POST['status'] ?? 'Active';

        $validStatuses = [
            'Active',
            'Completed',
            'Dropped'
        ];

        // Validate input
        if (
            $studentId <= 0 ||
            $classId <= 0 ||
            $enrollmentDate === '' ||
            !in_array($status, $validStatuses, true)
        ) {

            $error = "Please complete all required fields.";

        } elseif (
            !DateTime::createFromFormat('Y-m-d', $enrollmentDate) ||
            DateTime::createFromFormat('Y-m-d', $enrollmentDate)->format('Y-m-d') !== $enrollmentDate
        ) {

            $error = "Invalid enrollment date.";

        } else {

            try {

                // Check student exists
                $checkStudent = $pdo->prepare(
                    "SELECT id
                     FROM students
                     WHERE id = ?"
                );

                $checkStudent->execute([$studentId]);

                if (!$checkStudent->fetch()) {

                    $error = "Selected student does not exist.";

                } else {

                    // Check class exists
                    $checkClass = $pdo->prepare(
                        "SELECT id
                         FROM classes
                         WHERE id = ?"
                    );

                    $checkClass->execute([$classId]);

                    if (!$checkClass->fetch()) {

                        $error = "Selected class does not exist.";

                    } else {

                        // Check duplicate enrollment
                        $checkDuplicate = $pdo->prepare(
                            "SELECT id
                             FROM enrollments
                             WHERE student_id = ?
                             AND class_id = ?"
                        );

                        $checkDuplicate->execute([
                            $studentId,
                            $classId
                        ]);

                        if ($checkDuplicate->fetch()) {

                            $error = "This student is already enrolled in this class.";

                        } else {

                            // Insert enrollment
                            $insert = $pdo->prepare(
                                "INSERT INTO enrollments
                                (
                                    student_id,
                                    class_id,
                                    enrollment_date,
                                    status
                                )
                                VALUES (?, ?, ?, ?)"
                            );

                            $insert->execute([
                                $studentId,
                                $classId,
                                $enrollmentDate,
                                $status
                            ]);

                            set_flash(
                                "Student enrolled successfully."
                            );

                            redirect("enrollments.php");
                        }
                    }
                }

            } catch (PDOException $e) {

                $error = "Could not create enrollment. Please check the database structure.";
            }
        }
    }


    /* ======================================
       DELETE ENROLLMENT
    ====================================== */

    elseif ($action === 'delete') {

        $enrollmentId = (int)($_POST['enrollment_id'] ?? 0);

        if ($enrollmentId <= 0) {

            $error = "Invalid enrollment ID.";

        } else {

            try {

                // Get enrollment information
                $findEnrollment = $pdo->prepare(
                    "SELECT student_id, class_id
                     FROM enrollments
                     WHERE id = ?"
                );

                $findEnrollment->execute([$enrollmentId]);

                $enrollment = $findEnrollment->fetch(PDO::FETCH_ASSOC);

                if (!$enrollment) {

                    $error = "Enrollment not found.";

                } else {

                    $studentId = (int)$enrollment['student_id'];
                    $classId = (int)$enrollment['class_id'];

                    // Check attendance records
                    $checkAttendance = $pdo->prepare(
                        "SELECT COUNT(*)
                         FROM attendance
                         WHERE student_id = ?
                         AND class_id = ?"
                    );

                    $checkAttendance->execute([
                        $studentId,
                        $classId
                    ]);

                    $attendanceCount = (int)$checkAttendance->fetchColumn();


                    // Check score records
                    $checkScores = $pdo->prepare(
                        "SELECT COUNT(*)
                         FROM scores
                         WHERE student_id = ?
                         AND class_id = ?"
                    );

                    $checkScores->execute([
                        $studentId,
                        $classId
                    ]);

                    $scoreCount = (int)$checkScores->fetchColumn();


                    // Prevent deleting if attendance or scores exist
                    if ($attendanceCount > 0 || $scoreCount > 0) {

                        $error = "Cannot delete this enrollment because Attendance or Scores records already exist.";

                    } else {

                        // Delete enrollment
                        $delete = $pdo->prepare(
                            "DELETE FROM enrollments
                             WHERE id = ?"
                        );

                        $delete->execute([$enrollmentId]);

                        set_flash(
                            "Enrollment deleted successfully."
                        );

                        redirect("enrollments.php");
                    }
                }

            } catch (PDOException $e) {

                $error = "Could not delete enrollment. Related records may exist.";
            }
        }
    }
}


/* ==========================================
   GET STUDENTS
   Student name comes from users.name
========================================== */

$studentQuery = $pdo->query(
    "SELECT
        s.id,
        s.student_code,
        u.name AS fullname

     FROM students s

     LEFT JOIN users u
        ON s.user_id = u.id

     ORDER BY u.name ASC"
);

$students = $studentQuery->fetchAll(PDO::FETCH_ASSOC);


/* ==========================================
   GET CLASSES
   Teacher name comes from users.name
========================================== */

$classQuery = $pdo->query(
    "SELECT
        c.id,
        c.class_name,
        co.course_name,
        u.name AS teacher_name

     FROM classes c

     LEFT JOIN courses co
        ON c.course_id = co.id

     LEFT JOIN teachers t
        ON c.teacher_id = t.id

     LEFT JOIN users u
        ON t.user_id = u.id

     ORDER BY c.id DESC"
);

$classes = $classQuery->fetchAll(PDO::FETCH_ASSOC);


/* ==========================================
   GET ALL ENROLLMENTS
========================================== */

$enrollmentQuery = $pdo->query(
    "SELECT
        e.id AS enrollment_id,
        e.enrollment_date,
        e.status,

        s.id AS student_id,
        s.student_code,
        COALESCE(u.name, 'Unknown') AS fullname,

        c.id AS class_id,
        c.class_name

     FROM enrollments e

     INNER JOIN students s
        ON e.student_id = s.id

     LEFT JOIN users u
        ON s.user_id = u.id

     INNER JOIN classes c
        ON e.class_id = c.id

     ORDER BY e.id DESC"
);

$enrollments = $enrollmentQuery->fetchAll(PDO::FETCH_ASSOC);


/* ==========================================
   TOTAL ENROLLMENTS
========================================== */

$totalEnrollments = count($enrollments);

$activeEnrollments = 0;

foreach ($enrollments as $item) {

    if ($item['status'] === 'Active') {
        $activeEnrollments++;
    }
}


/* ==========================================
   INCLUDE HEADER AND SIDEBAR
========================================== */

require_once "../includes/header.php";
require_once "../includes/sidebar.php";

?>

<!-- ==========================================
     ENROLLMENT MANAGEMENT
========================================== -->

<div class="content-card">

    <!-- Page Heading -->
    <div class="section-heading">

        <div>
            <h3>Manage Enrollments</h3>

            <p>
                Register students into classes and manage enrollment records.
            </p>
        </div>

        <div class="count-badge">
            <?= $totalEnrollments ?> Enrollments
        </div>

    </div>


    <!-- Error Message -->
    <?php if ($error): ?>

        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <!-- ======================================
         ADD ENROLLMENT FORM
    ======================================= -->

    <h3>Add New Enrollment</h3>

    <form method="POST" class="form-grid">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <input
            type="hidden"
            name="action"
            value="add"
        >


        <!-- Select Student -->
        <div>

            <label>Student</label>

            <select name="student_id" required>

                <option value="">
                    Select Student
                </option>

                <?php foreach ($students as $student): ?>

                    <option value="<?= (int)$student['id'] ?>">

                        <?= e($student['student_code']) ?>
                        -
                        <?= e($student['fullname'] ?? 'Unknown') ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>


        <!-- Select Class -->
        <div>

            <label>Class</label>

            <select name="class_id" required>

                <option value="">
                    Select Class
                </option>

                <?php foreach ($classes as $class): ?>

                    <option value="<?= (int)$class['id'] ?>">

                        <?= e($class['class_name']) ?>

                        -
                        <?= e($class['course_name'] ?? 'No Course') ?>

                        -
                        <?= e($class['teacher_name'] ?? 'No Teacher') ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>


        <!-- Enrollment Date -->
        <div>

            <label>Enrollment Date</label>

            <input
                type="date"
                name="enrollment_date"
                value="<?= e(date('Y-m-d')) ?>"
                required
            >

        </div>


        <!-- Enrollment Status -->
        <div>

            <label>Status</label>

            <select name="status" required>

                <option value="Active">
                    Active
                </option>

                <option value="Completed">
                    Completed
                </option>

                <option value="Dropped">
                    Dropped
                </option>

            </select>

        </div>


        <!-- Submit Button -->
        <div class="form-action">

            <button
                type="submit"
                class="btn btn-primary"
            >
                Add Enrollment
            </button>

        </div>

    </form>

</div>


<!-- ==========================================
     ENROLLMENT LIST
========================================== -->

<div class="content-card">

    <div class="section-heading">

        <div>

            <h3>Enrollment Records</h3>

            <p>
                View all students registered in classes.
            </p>

        </div>

        <div class="count-badge">
            <?= $activeEnrollments ?> Active
        </div>

    </div>


    <div class="table-wrapper">

        <table class="table">

            <thead>

                <tr>

                    <th>No.</th>

                    <th>Student Code</th>

                    <th>Student Name</th>

                    <th>Class</th>

                    <th>Enrollment Date</th>

                    <th>Status</th>

                    <th>Action</th>

                </tr>

            </thead>


            <tbody>

                <?php if (count($enrollments) > 0): ?>

                    <?php $number = 1; ?>

                    <?php foreach ($enrollments as $item): ?>

                        <tr>

                            <!-- Number -->
                            <td>
                                <?= $number++ ?>
                            </td>


                            <!-- Student Code -->
                            <td>
                                <?= e($item['student_code']) ?>
                            </td>


                            <!-- Student Name -->
                            <td>
                                <?= e($item['fullname']) ?>
                            </td>


                            <!-- Class Name -->
                            <td>
                                <?= e($item['class_name']) ?>
                            </td>


                            <!-- Enrollment Date -->
                            <td>
                                <?= e($item['enrollment_date']) ?>
                            </td>


                            <!-- Status -->
                            <td>

                                <?php if ($item['status'] === 'Active'): ?>

                                    <span class="badge badge-success">
                                        Active
                                    </span>

                                <?php elseif ($item['status'] === 'Completed'): ?>

                                    <span class="badge badge-info">
                                        Completed
                                    </span>

                                <?php else: ?>

                                    <span class="badge badge-warning">
                                        Dropped
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- Delete Action -->
                            <td>

                                <form method="POST">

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
                                        name="enrollment_id"
                                        value="<?= (int)$item['enrollment_id'] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="btn btn-danger btn-sm"
                                    >
                                        Delete
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="7" class="empty-state">

                            No enrollment records found.

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php

require_once "../includes/footer.php";

?>
