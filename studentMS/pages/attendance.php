
<?php

require_once "../includes/functions.php";

require_role(['Admin', 'Teacher']);

$pageTitle = "Attendance";
$error = "";

// ========================================
// USER ROLE
// ========================================

$role = $_SESSION['role'] ?? '';

$isAdmin = ($role === 'Admin');

$teacher = $isAdmin ? null : get_teacher_record($pdo);


// ========================================
// GET ALLOWED CLASSES
// ADMIN: ALL CLASSES
// TEACHER: OWN CLASSES
// ========================================

if ($isAdmin) {

    $stmt = $pdo->query("
        SELECT id, class_name
        FROM classes
        ORDER BY class_name ASC
    ");

    $allowedClasses = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($teacher) {

    $stmt = $pdo->prepare("
        SELECT id, class_name
        FROM classes
        WHERE teacher_id = ?
        ORDER BY class_name ASC
    ");

    $stmt->execute([$teacher['id']]);

    $allowedClasses = $stmt->fetchAll(PDO::FETCH_ASSOC);

} else {

    $allowedClasses = [];

}


// Get allowed class IDs

$allowedClassIds = array_map(
    fn($class) => (int)$class['id'],
    $allowedClasses
);


// ========================================
// DEFAULT FORM DATA
// ========================================

$formAttendance = [
    'id' => '',
    'student_id' => '',
    'class_id' => '',
    'attendance_date' => date('Y-m-d'),
    'status' => 'Present',
    'note' => ''
];


// ========================================
// FUNCTION: GET ATTENDANCE RECORD
// ========================================

function get_attendance_record($pdo, $id, $isAdmin, $teacher)
{
    if ($isAdmin) {

        $stmt = $pdo->prepare("
            SELECT
                a.*,
                COALESCE(u.name, 'Unknown Student') AS student_name,
                s.student_code,
                c.class_name
            FROM attendance a
            INNER JOIN students s
                ON a.student_id = s.id
            LEFT JOIN users u
                ON s.user_id = u.id
            INNER JOIN classes c
                ON a.class_id = c.id
            WHERE a.id = ?
        ");

        $stmt->execute([$id]);

    } elseif ($teacher) {

        $stmt = $pdo->prepare("
            SELECT
                a.*,
                COALESCE(u.name, 'Unknown Student') AS student_name,
                s.student_code,
                c.class_name
            FROM attendance a
            INNER JOIN students s
                ON a.student_id = s.id
            LEFT JOIN users u
                ON s.user_id = u.id
            INNER JOIN classes c
                ON a.class_id = c.id
            WHERE a.id = ?
            AND c.teacher_id = ?
        ");

        $stmt->execute([
            $id,
            $teacher['id']
        ]);

    } else {

        return false;

    }

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


// ========================================
// FUNCTION: CHECK STUDENT ENROLLMENT
// ========================================

function student_enrolled_in_class($pdo, $studentId, $classId)
{
    $stmt = $pdo->prepare("
        SELECT id
        FROM enrollments
        WHERE student_id = ?
        AND class_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $studentId,
        $classId
    ]);

    return (bool)$stmt->fetch();
}


// ========================================
// ADD / UPDATE / DELETE ATTENDANCE
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['form_action'] ?? '';


    // ------------------------------------
    // DELETE: ADMIN ONLY
    // ------------------------------------

    if ($action === 'delete') {

        require_role(['Admin']);

        $id = (int)($_POST['attendance_id'] ?? 0);

        if ($id > 0) {

            try {

                $stmt = $pdo->prepare("
                    DELETE FROM attendance
                    WHERE id = ?
                ");

                $stmt->execute([$id]);

                set_flash("Attendance deleted successfully.");

                redirect("attendance.php");

            } catch (PDOException $e) {

                $error = "Could not delete attendance.";

            }

        } else {

            $error = "Invalid attendance ID.";

        }

    }


    // ------------------------------------
    // ADD / UPDATE
    // ------------------------------------

    if ($action === 'add' || $action === 'update') {

        $attendanceId = (int)($_POST['attendance_id'] ?? 0);

        $studentId = (int)($_POST['student_id'] ?? 0);

        $classId = (int)($_POST['class_id'] ?? 0);

        $date = trim($_POST['attendance_date'] ?? '');

        $status = $_POST['status'] ?? '';

        $note = trim($_POST['note'] ?? '');


        // Preserve form data if validation fails

        $formAttendance = [
            'id' => $action === 'update' ? $attendanceId : '',
            'student_id' => $studentId,
            'class_id' => $classId,
            'attendance_date' => $date,
            'status' => $status,
            'note' => $note
        ];


        // Valid attendance statuses

        $validStatuses = [
            'Present',
            'Absent',
            'Late',
            'Permission'
        ];


        // Validate date

        $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

        $validDate = $dateObject &&
                     $dateObject->format('Y-m-d') === $date;


        // Validate class permission

        if (!in_array($classId, $allowedClassIds, true)) {

            $error = "You are not allowed to use this class.";

        } elseif ($studentId < 1) {

            $error = "Please select a student.";

        } elseif (!in_array($status, $validStatuses, true)) {

            $error = "Please select a valid attendance status.";

        } elseif (!$validDate) {

            $error = "Please select a valid date.";

        } else {

            // Check student enrollment

            $isEnrolled = student_enrolled_in_class(
                $pdo,
                $studentId,
                $classId
            );


            if (!$isEnrolled) {

                $error = "This student is not enrolled in this class.";

            } else {


                // --------------------------------
                // UPDATE ATTENDANCE
                // --------------------------------

                if ($action === 'update') {

                    $existing = get_attendance_record(
                        $pdo,
                        $attendanceId,
                        $isAdmin,
                        $teacher
                    );

                    if (!$existing) {

                        $error = "Attendance not found or access denied.";

                    } else {

                        try {

                            // Check duplicate attendance

                            $check = $pdo->prepare("
                                SELECT id
                                FROM attendance
                                WHERE student_id = ?
                                AND class_id = ?
                                AND attendance_date = ?
                                AND id != ?
                                LIMIT 1
                            ");

                            $check->execute([
                                $studentId,
                                $classId,
                                $date,
                                $attendanceId
                            ]);


                            if ($check->fetch()) {

                                $error = "Attendance already exists for this student, class and date.";

                            } else {

                                $stmt = $pdo->prepare("
                                    UPDATE attendance
                                    SET
                                        student_id = ?,
                                        class_id = ?,
                                        attendance_date = ?,
                                        status = ?,
                                        note = ?
                                    WHERE id = ?
                                ");

                                $stmt->execute([
                                    $studentId,
                                    $classId,
                                    $date,
                                    $status,
                                    $note,
                                    $attendanceId
                                ]);

                                set_flash("Attendance updated successfully.");

                                redirect("attendance.php");

                            }

                        } catch (PDOException $e) {

                            $error = "Could not update attendance.";

                        }

                    }

                }


                // --------------------------------
                // ADD ATTENDANCE
                // --------------------------------

                if ($action === 'add') {

                    try {

                        // Check duplicate attendance

                        $check = $pdo->prepare("
                            SELECT id
                            FROM attendance
                            WHERE student_id = ?
                            AND class_id = ?
                            AND attendance_date = ?
                            LIMIT 1
                        ");

                        $check->execute([
                            $studentId,
                            $classId,
                            $date
                        ]);


                        if ($check->fetch()) {

                            $error = "Attendance already exists for this student, class and date.";

                        } else {

                            $stmt = $pdo->prepare("
                                INSERT INTO attendance (
                                    student_id,
                                    class_id,
                                    attendance_date,
                                    status,
                                    note
                                )
                                VALUES (?, ?, ?, ?, ?)
                            ");

                            $stmt->execute([
                                $studentId,
                                $classId,
                                $date,
                                $status,
                                $note
                            ]);

                            set_flash("Attendance saved successfully.");

                            redirect("attendance.php");

                        }

                    } catch (PDOException $e) {

                        $error = "Could not save attendance.";

                    }

                }

            }

        }

    }

}


// ========================================
// GET STUDENTS ENROLLED IN ALLOWED CLASSES
// ========================================

$students = [];

if (!empty($allowedClassIds)) {

    $placeholders = implode(
        ',',
        array_fill(0, count($allowedClassIds), '?')
    );

    $stmt = $pdo->prepare("
        SELECT DISTINCT
            s.id,
            s.student_code,
            COALESCE(u.name, 'Unknown Student') AS fullname
        FROM students s
        INNER JOIN enrollments e
            ON s.id = e.student_id
        LEFT JOIN users u
            ON s.user_id = u.id
        WHERE e.class_id IN ($placeholders)
        ORDER BY u.name ASC
    ");

    $stmt->execute($allowedClassIds);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

}


// ========================================
// LOAD ATTENDANCE FOR EDIT
// ========================================

if (isset($_GET['edit'])) {

    $id = (int)$_GET['edit'];

    $result = get_attendance_record(
        $pdo,
        $id,
        $isAdmin,
        $teacher
    );

    if ($result) {

        $formAttendance = $result;

    } else {

        $error = "Attendance record not found or access denied.";

    }

}


// ========================================
// VIEW ATTENDANCE DETAILS
// ========================================

$viewAttendance = null;

if (isset($_GET['view'])) {

    $id = (int)$_GET['view'];

    $viewAttendance = get_attendance_record(
        $pdo,
        $id,
        $isAdmin,
        $teacher
    );

    if (!$viewAttendance) {

        $error = "Attendance record not found or access denied.";

    }

}


// ========================================
// GET ATTENDANCE RECORDS
// ========================================

if ($isAdmin) {

    $stmt = $pdo->query("
        SELECT
            a.*,
            COALESCE(u.name, 'Unknown Student') AS student_name,
            s.student_code,
            c.class_name
        FROM attendance a
        INNER JOIN students s
            ON a.student_id = s.id
        LEFT JOIN users u
            ON s.user_id = u.id
        INNER JOIN classes c
            ON a.class_id = c.id
        ORDER BY a.attendance_date DESC, a.id DESC
    ");

    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($teacher) {

    $stmt = $pdo->prepare("
        SELECT
            a.*,
            COALESCE(u.name, 'Unknown Student') AS student_name,
            s.student_code,
            c.class_name
        FROM attendance a
        INNER JOIN students s
            ON a.student_id = s.id
        LEFT JOIN users u
            ON s.user_id = u.id
        INNER JOIN classes c
            ON a.class_id = c.id
        WHERE c.teacher_id = ?
        ORDER BY a.attendance_date DESC, a.id DESC
    ");

    $stmt->execute([$teacher['id']]);

    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

} else {

    $records = [];

}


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
            <h3>Attendance Management</h3>
            <p>Record and manage student attendance.</p>
        </div>

        <span class="count-badge">
            <?= count($records) ?> Records
        </span>

    </div>


    <!-- ERROR MESSAGE -->

    <?php if ($error): ?>

        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <!-- VIEW ATTENDANCE DETAILS -->

    <?php if ($viewAttendance): ?>

        <div class="content-card">

            <div class="section-heading">

                <div>
                    <h3>Attendance Details</h3>
                    <p>Complete attendance information.</p>
                </div>

                <a href="attendance.php" class="btn btn-primary btn-sm">
                    Back to List
                </a>

            </div>


            <div class="form-grid">

                <div>
                    <label>Student Code</label>

                    <input
                        value="<?= e($viewAttendance['student_code']) ?>"
                        readonly>
                </div>


                <div>
                    <label>Student Name</label>

                    <input
                        value="<?= e($viewAttendance['student_name']) ?>"
                        readonly>
                </div>


                <div>
                    <label>Class</label>

                    <input
                        value="<?= e($viewAttendance['class_name']) ?>"
                        readonly>
                </div>


                <div>
                    <label>Date</label>

                    <input
                        value="<?= e($viewAttendance['attendance_date']) ?>"
                        readonly>
                </div>


                <div>
                    <label>Status</label>

                    <input
                        value="<?= e($viewAttendance['status']) ?>"
                        readonly>
                </div>


                <div>
                    <label>Note</label>

                    <input
                        value="<?= e($viewAttendance['note'] ?? '') ?>"
                        readonly>
                </div>

            </div>

        </div>

    <?php endif; ?>


    <!-- ADD / EDIT FORM -->

    <?php if (!$viewAttendance): ?>

        <div class="content-card">

            <div class="section-heading">

                <div>

                    <h3>
                        <?= $formAttendance['id']
                            ? 'Edit Attendance'
                            : 'Record Attendance' ?>
                    </h3>

                    <p>
                        Select student, class, date and status.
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
                    value="<?= $formAttendance['id'] ? 'update' : 'add' ?>">


                <?php if ($formAttendance['id']): ?>

                    <input
                        type="hidden"
                        name="attendance_id"
                        value="<?= (int)$formAttendance['id'] ?>">

                <?php endif; ?>


                <!-- STUDENT -->

                <div>

                    <label>Student</label>

                    <select name="student_id" required>

                        <option value="">
                            Select Student
                        </option>

                        <?php foreach ($students as $s): ?>

                            <option
                                value="<?= (int)$s['id'] ?>"
                                <?= (string)$formAttendance['student_id'] === (string)$s['id']
                                    ? 'selected'
                                    : '' ?>>

                                <?= e($s['student_code'] . ' - ' . $s['fullname']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>


                    <?php if (empty($students)): ?>

                        <small class="text-muted">
                            No students enrolled in your allowed classes.
                        </small>

                    <?php endif; ?>

                </div>


                <!-- CLASS -->

                <div>

                    <label>Class</label>

                    <select name="class_id" required>

                        <option value="">
                            Select Class
                        </option>

                        <?php foreach ($allowedClasses as $c): ?>

                            <option
                                value="<?= (int)$c['id'] ?>"
                                <?= (string)$formAttendance['class_id'] === (string)$c['id']
                                    ? 'selected'
                                    : '' ?>>

                                <?= e($c['class_name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>


                    <?php if (empty($allowedClasses)): ?>

                        <small class="text-muted">
                            No classes available.
                        </small>

                    <?php endif; ?>

                </div>


                <!-- DATE -->

                <div>

                    <label>Date</label>

                    <input
                        type="date"
                        name="attendance_date"
                        value="<?= e($formAttendance['attendance_date']) ?>"
                        required>

                </div>


                <!-- STATUS -->

                <div>

                    <label>Status</label>

                    <select name="status" required>

                        <?php

                        $statuses = [
                            'Present',
                            'Absent',
                            'Late',
                            'Permission'
                        ];

                        ?>

                        <?php foreach ($statuses as $status): ?>

                            <option
                                value="<?= e($status) ?>"
                                <?= $formAttendance['status'] === $status
                                    ? 'selected'
                                    : '' ?>>

                                <?= e($status) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- NOTE -->

                <div class="full-width">

                    <label>Note</label>

                    <textarea
                        name="note"
                        rows="3"
                        placeholder="Optional note..."><?= e($formAttendance['note'] ?? '') ?></textarea>

                </div>


                <!-- FORM BUTTONS -->

                <div class="form-action">

                    <button
                        type="submit"
                        class="btn btn-primary"
                        <?= empty($allowedClasses) || empty($students) ? 'disabled' : '' ?>>

                        <?= $formAttendance['id']
                            ? 'Update Attendance'
                            : 'Save Attendance' ?>

                    </button>


                    <?php if ($formAttendance['id']): ?>

                        <a
                            href="attendance.php"
                            class="btn btn-danger">

                            Cancel

                        </a>

                    <?php endif; ?>

                </div>

            </form>

        </div>

    <?php endif; ?>


    <!-- ATTENDANCE RECORDS -->

    <div class="section-heading table-heading">

        <h3>Attendance Records</h3>

    </div>


    <div class="table-wrapper">

        <table>

            <thead>

                <tr>
                    <th>Date</th>
                    <th>Student Code</th>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Status</th>
                    <th>Note</th>
                    <th>Action</th>
                </tr>

            </thead>


            <tbody>

                <?php foreach ($records as $r): ?>

                    <tr>

                        <td>
                            <?= e($r['attendance_date']) ?>
                        </td>


                        <td>
                            <?= e($r['student_code']) ?>
                        </td>


                        <td>
                            <?= e($r['student_name']) ?>
                        </td>


                        <td>
                            <?= e($r['class_name']) ?>
                        </td>


                        <td>

                            <span class="status-badge <?= strtolower(e($r['status'])) ?>">
                                <?= e($r['status']) ?>
                            </span>

                        </td>


                        <td>
                            <?= e($r['note'] ?? '') ?>
                        </td>


                        <td>

                            <!-- VIEW -->

                            <a
                                class="btn btn-primary btn-sm"
                                href="?view=<?= (int)$r['id'] ?>">

                                View

                            </a>


                            <!-- EDIT -->

                            <a
                                class="btn btn-primary btn-sm"
                                href="?edit=<?= (int)$r['id'] ?>">

                                Edit

                            </a>


                            <!-- DELETE: ADMIN ONLY -->

                            <?php if ($isAdmin): ?>

                                <form
                                    method="POST"
                                    style="display:inline;">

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
                                        name="attendance_id"
                                        value="<?= (int)$r['id'] ?>">


                                    <button
                                        type="submit"
                                        class="btn btn-danger btn-sm">

                                        Delete

                                    </button>

                                </form>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>


                <?php if (empty($records)): ?>

                    <tr>

                        <td colspan="7" class="empty-state">
                            No attendance records found.
                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php require_once "../includes/footer.php"; ?>
