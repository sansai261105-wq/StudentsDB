
<?php

// ==========================================
// STUDENTMS - SCORES MANAGEMENT
// ADMIN & TEACHER
// ==========================================

require_once "../includes/functions.php";

require_role(['Admin', 'Teacher']);

$pageTitle = "Scores Management";

$error = "";
$success = "";

// ==========================================
// 1. USER ROLE
// ==========================================

$role = $_SESSION['role'] ?? '';
$isAdmin = ($role === 'Admin');

$teacher = null;

if (!$isAdmin) {

    $teacher = get_teacher_record($pdo);

    if (!$teacher) {
        redirect("../pages/dashboard.php");
    }
}

// ==========================================
// 2. CSRF TOKEN
// ==========================================

$csrfToken = csrf_token();

// ==========================================
// 3. GRADE CALCULATION
// ==========================================

function calculate_grade($score)
{
    if ($score >= 90) {
        return 'A';
    } elseif ($score >= 80) {
        return 'B';
    } elseif ($score >= 70) {
        return 'C';
    } elseif ($score >= 60) {
        return 'D';
    }

    return 'F';
}

// ==========================================
// 4. GET ALLOWED CLASSES
// ADMIN: ALL CLASSES
// TEACHER: OWN CLASSES
// ==========================================

$classSql = "
    SELECT
        c.id,
        c.class_name,
        co.course_name,
        t.teacher_code,
        u.name AS teacher_name

    FROM classes c

    LEFT JOIN courses co
        ON c.course_id = co.id

    LEFT JOIN teachers t
        ON c.teacher_id = t.id

    LEFT JOIN users u
        ON t.user_id = u.id
";

$classParams = [];

if (!$isAdmin) {

    $classSql .= " WHERE c.teacher_id = ? ";

    $classParams[] = $teacher['id'];
}

$classSql .= " ORDER BY c.class_name ASC";

$classStmt = $pdo->prepare($classSql);

$classStmt->execute($classParams);

$classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);

$allowedClassIds = array_map(
    'intval',
    array_column($classes, 'id')
);

// ==========================================
// 5. CHECK CLASS PERMISSION
// ==========================================

function is_allowed_class($classId, $allowedClassIds)
{
    return in_array(
        (int)$classId,
        $allowedClassIds,
        true
    );
}

// ==========================================
// 6. CHECK STUDENT ENROLLMENT
// ==========================================

function is_student_enrolled($pdo, $studentId, $classId)
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM enrollments
        WHERE student_id = ?
          AND class_id = ?
          AND status = 'Active'
    ");

    $stmt->execute([
        $studentId,
        $classId
    ]);

    return (int)$stmt->fetchColumn() > 0;
}

// ==========================================
// 7. GET ENROLLED STUDENTS
// ==========================================

$students = [];

if (!empty($allowedClassIds)) {

    $placeholders = implode(
        ',',
        array_fill(0, count($allowedClassIds), '?')
    );

    $studentSql = "
        SELECT DISTINCT
            s.id,
            s.student_code,
            u.name AS student_name

        FROM students s

        LEFT JOIN users u
            ON s.user_id = u.id

        INNER JOIN enrollments e
            ON e.student_id = s.id

        WHERE e.class_id IN ($placeholders)
          AND e.status = 'Active'

        ORDER BY u.name ASC, s.student_code ASC
    ";

    $studentStmt = $pdo->prepare($studentSql);

    $studentStmt->execute($allowedClassIds);

    $students = $studentStmt->fetchAll(PDO::FETCH_ASSOC);
}

// ==========================================
// 8. GET SCORE FOR VIEW / EDIT
// ==========================================

$viewScore = null;
$editScore = null;

if (isset($_GET['view']) || isset($_GET['edit'])) {

    $scoreId = (int)(
        $_GET['view'] ?? $_GET['edit']
    );

    if ($scoreId > 0) {

        $scoreSql = "
            SELECT
                sc.id,
                sc.student_id,
                sc.class_id,
                sc.score,
                sc.grade,
                sc.remarks,
                sc.created_at,

                s.student_code,
                u.name AS student_name,

                c.class_name,
                co.course_name,

                t.teacher_code,
                tu.name AS teacher_name

            FROM scores sc

            INNER JOIN students s
                ON sc.student_id = s.id

            LEFT JOIN users u
                ON s.user_id = u.id

            INNER JOIN classes c
                ON sc.class_id = c.id

            LEFT JOIN courses co
                ON c.course_id = co.id

            LEFT JOIN teachers t
                ON c.teacher_id = t.id

            LEFT JOIN users tu
                ON t.user_id = tu.id

            WHERE sc.id = ?

            LIMIT 1
        ";

        $scoreStmt = $pdo->prepare($scoreSql);

        $scoreStmt->execute([$scoreId]);

        $scoreRecord = $scoreStmt->fetch(PDO::FETCH_ASSOC);

        if (
            $scoreRecord &&
            is_allowed_class(
                $scoreRecord['class_id'],
                $allowedClassIds
            )
        ) {

            if (isset($_GET['view'])) {

                $viewScore = $scoreRecord;

            } else {

                $editScore = $scoreRecord;
            }

        } else {

            $error = "Score record not found or access denied.";
        }
    }
}

// ==========================================
// 9. HANDLE POST REQUEST
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {

        $error = "Invalid security token. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';

        // ==========================================
        // ADD SCORE
        // ==========================================

        if ($action === 'add') {

            $studentId = (int)($_POST['student_id'] ?? 0);

            $classId = (int)($_POST['class_id'] ?? 0);

            $scoreInput = trim($_POST['score'] ?? '');

            $remarks = trim($_POST['remarks'] ?? '');

            if (
                $studentId <= 0 ||
                $classId <= 0 ||
                $scoreInput === '' ||
                !is_numeric($scoreInput)
            ) {

                $error = "Please complete all required fields.";

            } elseif (!is_allowed_class($classId, $allowedClassIds)) {

                $error = "You do not have permission to use this class.";

            } elseif (
                (float)$scoreInput < 0 ||
                (float)$scoreInput > 100
            ) {

                $error = "Score must be between 0 and 100.";

            } elseif (!is_student_enrolled($pdo, $studentId, $classId)) {

                $error = "This student is not actively enrolled in the selected class.";

            } else {

                $scoreValue = round((float)$scoreInput, 2);

                $grade = calculate_grade($scoreValue);

                try {

                    $checkStmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM scores
                        WHERE student_id = ?
                          AND class_id = ?
                    ");

                    $checkStmt->execute([
                        $studentId,
                        $classId
                    ]);

                    if ((int)$checkStmt->fetchColumn() > 0) {

                        $error = "A score for this student and class already exists.";

                    } else {

                        $insertStmt = $pdo->prepare("
                            INSERT INTO scores
                            (
                                student_id,
                                class_id,
                                score,
                                grade,
                                remarks
                            )
                            VALUES (?, ?, ?, ?, ?)
                        ");

                        $insertStmt->execute([
                            $studentId,
                            $classId,
                            $scoreValue,
                            $grade,
                            $remarks
                        ]);

                        redirect("scores.php?success=added");
                    }

                } catch (PDOException $e) {

                    $error = "Unable to add score. Please check the database.";
                }
            }
        }

        // ==========================================
        // UPDATE SCORE
        // ==========================================

        elseif ($action === 'update') {

            $scoreId = (int)($_POST['score_id'] ?? 0);

            $studentId = (int)($_POST['student_id'] ?? 0);

            $classId = (int)($_POST['class_id'] ?? 0);

            $scoreInput = trim($_POST['score'] ?? '');

            $remarks = trim($_POST['remarks'] ?? '');

            if (
                $scoreId <= 0 ||
                $studentId <= 0 ||
                $classId <= 0 ||
                $scoreInput === '' ||
                !is_numeric($scoreInput)
            ) {

                $error = "Please complete all required fields.";

            } elseif (!is_allowed_class($classId, $allowedClassIds)) {

                $error = "You do not have permission to use this class.";

            } elseif (
                (float)$scoreInput < 0 ||
                (float)$scoreInput > 100
            ) {

                $error = "Score must be between 0 and 100.";

            } elseif (!is_student_enrolled($pdo, $studentId, $classId)) {

                $error = "This student is not actively enrolled in the selected class.";

            } else {

                $existingStmt = $pdo->prepare("
                    SELECT id, class_id
                    FROM scores
                    WHERE id = ?
                    LIMIT 1
                ");

                $existingStmt->execute([$scoreId]);

                $existingScore = $existingStmt->fetch(PDO::FETCH_ASSOC);

                if (
                    !$existingScore ||
                    !is_allowed_class(
                        $existingScore['class_id'],
                        $allowedClassIds
                    )
                ) {

                    $error = "Score record not found or access denied.";

                } else {

                    $scoreValue = round((float)$scoreInput, 2);

                    $grade = calculate_grade($scoreValue);

                    try {

                        $duplicateStmt = $pdo->prepare("
                            SELECT COUNT(*)
                            FROM scores
                            WHERE student_id = ?
                              AND class_id = ?
                              AND id != ?
                        ");

                        $duplicateStmt->execute([
                            $studentId,
                            $classId,
                            $scoreId
                        ]);

                        if ((int)$duplicateStmt->fetchColumn() > 0) {

                            $error = "This student already has a score for this class.";

                        } else {

                            $updateStmt = $pdo->prepare("
                                UPDATE scores
                                SET
                                    student_id = ?,
                                    class_id = ?,
                                    score = ?,
                                    grade = ?,
                                    remarks = ?
                                WHERE id = ?
                            ");

                            $updateStmt->execute([
                                $studentId,
                                $classId,
                                $scoreValue,
                                $grade,
                                $remarks,
                                $scoreId
                            ]);

                            redirect("scores.php?success=updated");
                        }

                    } catch (PDOException $e) {

                        $error = "Unable to update score. Please check the database.";
                    }
                }
            }
        }

        // ==========================================
        // DELETE SCORE - ADMIN ONLY
        // ==========================================

        elseif ($action === 'delete') {

            if (!$isAdmin) {

                $error = "Only Admin can delete scores.";

            } else {

                $scoreId = (int)($_POST['score_id'] ?? 0);

                if ($scoreId <= 0) {

                    $error = "Invalid score ID.";

                } else {

                    try {

                        $deleteStmt = $pdo->prepare("
                            DELETE FROM scores
                            WHERE id = ?
                        ");

                        $deleteStmt->execute([$scoreId]);

                        if ($deleteStmt->rowCount() > 0) {

                            redirect("scores.php?success=deleted");

                        } else {

                            $error = "Score record not found.";
                        }

                    } catch (PDOException $e) {

                        $error = "Unable to delete score.";
                    }
                }
            }
        }
    }
}

// ==========================================
// 10. SUCCESS MESSAGES
// ==========================================

if (isset($_GET['success'])) {

    $successMessages = [
        'added' => 'Score added successfully.',
        'updated' => 'Score updated successfully.',
        'deleted' => 'Score deleted successfully.'
    ];

    $success = $successMessages[$_GET['success']] ?? '';
}

// ==========================================
// 11. GET SCORE RECORDS
// ==========================================

$scores = [];

if (!empty($allowedClassIds)) {

    $placeholders = implode(
        ',',
        array_fill(0, count($allowedClassIds), '?')
    );

    $recordsSql = "
        SELECT
            sc.id,
            sc.student_id,
            sc.class_id,
            sc.score,
            sc.grade,
            sc.remarks,
            sc.created_at,

            s.student_code,
            u.name AS student_name,

            c.class_name,
            co.course_name,

            t.teacher_code,
            tu.name AS teacher_name

        FROM scores sc

        INNER JOIN students s
            ON sc.student_id = s.id

        LEFT JOIN users u
            ON s.user_id = u.id

        INNER JOIN classes c
            ON sc.class_id = c.id

        LEFT JOIN courses co
            ON c.course_id = co.id

        LEFT JOIN teachers t
            ON c.teacher_id = t.id

        LEFT JOIN users tu
            ON t.user_id = tu.id

        WHERE sc.class_id IN ($placeholders)

        ORDER BY sc.created_at DESC, sc.id DESC
    ";

    $recordsStmt = $pdo->prepare($recordsSql);

    $recordsStmt->execute($allowedClassIds);

    $scores = $recordsStmt->fetchAll(PDO::FETCH_ASSOC);
}

// ==========================================
// 12. STATISTICS
// ==========================================

$totalRecords = count($scores);

$averageScore = 0;

$highestScore = 0;

$lowestScore = 0;

if ($totalRecords > 0) {

    $scoreValues = array_map(
        fn($item) => (float)$item['score'],
        $scores
    );

    $averageScore = array_sum($scoreValues) / $totalRecords;

    $highestScore = max($scoreValues);

    $lowestScore = min($scoreValues);
}

// ==========================================
// 13. INCLUDE HEADER
// Header already includes sidebar
// ==========================================

require_once "../includes/header.php";

?>

<!-- ==========================================
     SCORES MANAGEMENT PAGE
========================================== -->

<div class="scores-page">

    <!-- PAGE HEADING -->

    <div class="scores-page-heading">

        <div>

            <h1>
                <i class="fas fa-chart-column"></i>
                Scores Management
            </h1>

            <p>
                Manage student scores, academic performance and grades.
            </p>

        </div>

        <div class="scores-page-role">

            <i class="fas fa-user-shield"></i>

            <?= e($role) ?>

        </div>

    </div>


    <!-- ALERT MESSAGES -->

    <?php if ($success): ?>

        <div class="scores-alert success">

            <i class="fas fa-circle-check"></i>

            <?= e($success) ?>

        </div>

    <?php endif; ?>


    <?php if ($error): ?>

        <div class="scores-alert error">

            <i class="fas fa-circle-exclamation"></i>

            <?= e($error) ?>

        </div>

    <?php endif; ?>


    <!-- STATISTICS -->

    <div class="scores-stat-grid">

        <div class="scores-stat-card">

            <div class="scores-stat-icon purple">
                <i class="fas fa-file-lines"></i>
            </div>

            <div>
                <p>Total Records</p>

                <h3>
                    <?= $totalRecords ?>
                </h3>

                <small>Recorded student scores</small>
            </div>

        </div>


        <div class="scores-stat-card">

            <div class="scores-stat-icon blue">
                <i class="fas fa-chart-line"></i>
            </div>

            <div>
                <p>Average Score</p>

                <h3>
                    <?= number_format($averageScore, 2) ?>
                </h3>

                <small>Average out of 100</small>
            </div>

        </div>


        <div class="scores-stat-card">

            <div class="scores-stat-icon green">
                <i class="fas fa-trophy"></i>
            </div>

            <div>
                <p>Highest Score</p>

                <h3>
                    <?= number_format($highestScore, 2) ?>
                </h3>

                <small>Best recorded score</small>
            </div>

        </div>


        <div class="scores-stat-card">

            <div class="scores-stat-icon orange">
                <i class="fas fa-chart-simple"></i>
            </div>

            <div>
                <p>Lowest Score</p>

                <h3>
                    <?= number_format($lowestScore, 2) ?>
                </h3>

                <small>Lowest recorded score</small>
            </div>

        </div>

    </div>


    <!-- VIEW SCORE DETAILS -->

    <?php if ($viewScore): ?>

        <section class="scores-panel">

            <div class="scores-panel-heading">

                <div>
                    <h2>
                        <i class="fas fa-circle-info"></i>
                        Score Details
                    </h2>

                    <p>Complete information about this score.</p>
                </div>

                <a href="scores.php" class="scores-secondary-btn">
                    <i class="fas fa-arrow-left"></i>
                    Back to Scores
                </a>

            </div>


            <div class="scores-details-grid">

                <div class="scores-detail-item">
                    <label>Student Name</label>

                    <strong>
                        <?= e($viewScore['student_name'] ?? 'Unknown Student') ?>
                    </strong>
                </div>


                <div class="scores-detail-item">
                    <label>Student Code</label>

                    <strong>
                        <?= e($viewScore['student_code']) ?>
                    </strong>
                </div>


                <div class="scores-detail-item">
                    <label>Class</label>

                    <strong>
                        <?= e($viewScore['class_name']) ?>
                    </strong>
                </div>


                <div class="scores-detail-item">
                    <label>Course</label>

                    <strong>
                        <?= e($viewScore['course_name'] ?? 'N/A') ?>
                    </strong>
                </div>


                <div class="scores-detail-item">
                    <label>Score</label>

                    <strong class="detail-score">
                        <?= number_format((float)$viewScore['score'], 2) ?> / 100
                    </strong>
                </div>


                <div class="scores-detail-item">
                    <label>Grade</label>

                    <strong>
                        <span class="scores-grade grade-<?= e($viewScore['grade']) ?>">
                            <?= e($viewScore['grade']) ?>
                        </span>
                    </strong>
                </div>


                <div class="scores-detail-item">
                    <label>Teacher</label>

                    <strong>
                        <?= e($viewScore['teacher_name'] ?? 'N/A') ?>
                    </strong>
                </div>


                <div class="scores-detail-item">
                    <label>Created At</label>

                    <strong>
                        <?= e($viewScore['created_at']) ?>
                    </strong>
                </div>


                <div class="scores-detail-item">
                    <label>Remarks</label>

                    <strong>
                        <?= e($viewScore['remarks'] ?: 'No remarks') ?>
                    </strong>
                </div>

            </div>

        </section>

    <?php endif; ?>


    <!-- ADD / EDIT SCORE -->

    <?php if (!$viewScore): ?>

        <section class="scores-panel">

            <div class="scores-panel-heading">

                <div>

                    <h2>

                        <?php if ($editScore): ?>

                            <i class="fas fa-pen-to-square"></i>
                            Edit Score

                        <?php else: ?>

                            <i class="fas fa-square-plus"></i>
                            Add New Score

                        <?php endif; ?>

                    </h2>

                    <p>
                        Enter student examination and assessment results.
                    </p>

                </div>


                <?php if ($editScore): ?>

                    <a href="scores.php" class="scores-secondary-btn">
                        <i class="fas fa-xmark"></i>
                        Cancel Edit
                    </a>

                <?php endif; ?>

            </div>


            <?php if (empty($classes)): ?>

                <div class="scores-empty-state">

                    <i class="fas fa-chalkboard"></i>

                    <h3>No Classes Available</h3>

                    <p>
                        There are currently no classes available for your account.
                    </p>

                </div>


            <?php elseif (empty($students)): ?>

                <div class="scores-empty-state">

                    <i class="fas fa-user-graduate"></i>

                    <h3>No Students Available</h3>

                    <p>
                        No students are actively enrolled in your allowed classes.
                    </p>

                </div>


            <?php else: ?>

                <form method="POST" action="scores.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >


                    <?php if ($editScore): ?>

                        <input
                            type="hidden"
                            name="action"
                            value="update"
                        >

                        <input
                            type="hidden"
                            name="score_id"
                            value="<?= (int)$editScore['id'] ?>"
                        >

                    <?php else: ?>

                        <input
                            type="hidden"
                            name="action"
                            value="add"
                        >

                    <?php endif; ?>


                    <div class="scores-form-grid">

                        <!-- STUDENT -->

                        <div class="scores-form-field">

                            <label for="student_id">
                                Student <span>*</span>
                            </label>

                            <select
                                name="student_id"
                                id="student_id"
                                required
                            >

                                <option value="">
                                    Select Student
                                </option>


                                <?php foreach ($students as $student): ?>

                                    <option
                                        value="<?= (int)$student['id'] ?>"

                                        <?= (
                                            $editScore &&
                                            (int)$editScore['student_id'] === (int)$student['id']
                                        ) ? 'selected' : '' ?>
                                    >

                                        <?= e($student['student_code']) ?>

                                        -

                                        <?= e($student['student_name'] ?? 'Unknown Student') ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- CLASS -->

                        <div class="scores-form-field">

                            <label for="class_id">
                                Class <span>*</span>
                            </label>

                            <select
                                name="class_id"
                                id="class_id"
                                required
                            >

                                <option value="">
                                    Select Class
                                </option>


                                <?php foreach ($classes as $class): ?>

                                    <option
                                        value="<?= (int)$class['id'] ?>"

                                        <?= (
                                            $editScore &&
                                            (int)$editScore['class_id'] === (int)$class['id']
                                        ) ? 'selected' : '' ?>
                                    >

                                        <?= e($class['class_name']) ?>

                                        -

                                        <?= e($class['course_name'] ?? 'No Course') ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- SCORE -->

                        <div class="scores-form-field">

                            <label for="score">
                                Score (0 - 100) <span>*</span>
                            </label>

                            <input
                                type="number"
                                name="score"
                                id="score"
                                min="0"
                                max="100"
                                step="0.01"
                                placeholder="Enter score"
                                value="<?= $editScore ? e($editScore['score']) : '' ?>"
                                required
                            >

                        </div>


                        <!-- REMARKS -->

                        <div class="scores-form-field scores-full-width">

                            <label for="remarks">
                                Remarks
                            </label>

                            <textarea
                                name="remarks"
                                id="remarks"
                                rows="3"
                                placeholder="Enter remarks (optional)"
                            ><?= $editScore ? e($editScore['remarks'] ?? '') : '' ?></textarea>

                        </div>

                    </div>


                    <!-- FORM BUTTONS -->

                    <div class="scores-form-actions">

                        <button
                            type="submit"
                            class="scores-primary-btn"
                        >

                            <i class="fas fa-save"></i>

                            <?= $editScore ? 'Update Score' : 'Add Score' ?>

                        </button>


                        <?php if ($editScore): ?>

                            <a
                                href="scores.php"
                                class="scores-secondary-btn"
                            >
                                Cancel
                            </a>

                        <?php endif; ?>

                    </div>

                </form>

            <?php endif; ?>

        </section>

    <?php endif; ?>


    <!-- STUDENT SCORE RECORDS -->

    <section class="scores-panel">

        <div class="scores-panel-heading">

            <div>

                <h2>
                    <i class="fas fa-list-check"></i>
                    Student Score Records

                    <span class="scores-count">
                        <?= $totalRecords ?>
                    </span>
                </h2>

                <p>
                    View and manage recorded student examination scores.
                </p>

            </div>

        </div>


        <?php if (empty($scores)): ?>

            <div class="scores-empty-state">

                <i class="fas fa-folder-open"></i>

                <h3>No Score Records Found</h3>

                <p>
                    Student score records will appear here after adding scores.
                </p>

            </div>


        <?php else: ?>

            <div class="scores-table-wrapper">

                <table class="scores-table">

                    <thead>

                        <tr>

                            <th>#</th>

                            <th>Student</th>

                            <th>Student Code</th>

                            <th>Class</th>

                            <th>Course</th>

                            <th>Score</th>

                            <th>Grade</th>

                            <th>Remarks</th>

                            <?php if ($isAdmin): ?>
                                <th>Teacher</th>
                            <?php endif; ?>

                            <th>Actions</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach ($scores as $index => $row): ?>

                            <tr>

                                <td>
                                    <span class="scores-row-number">
                                        <?= $index + 1 ?>
                                    </span>
                                </td>


                                <td>

                                    <strong class="scores-student-name">
                                        <?= e($row['student_name'] ?? 'Unknown Student') ?>
                                    </strong>

                                </td>


                                <td>

                                    <span class="scores-student-code">
                                        <?= e($row['student_code']) ?>
                                    </span>

                                </td>


                                <td>
                                    <?= e($row['class_name']) ?>
                                </td>


                                <td>
                                    <?= e($row['course_name'] ?? 'N/A') ?>
                                </td>


                                <td>

                                    <strong class="scores-score-value">
                                        <?= number_format((float)$row['score'], 2) ?>
                                    </strong>

                                    <span class="scores-out-of">
                                        / 100
                                    </span>

                                </td>


                                <td>

                                    <span class="scores-grade grade-<?= e($row['grade']) ?>">
                                        <?= e($row['grade']) ?>
                                    </span>

                                </td>


                                <td>
                                    <?= e($row['remarks'] ?: '-') ?>
                                </td>


                                <?php if ($isAdmin): ?>

                                    <td>
                                        <?= e($row['teacher_name'] ?? 'N/A') ?>
                                    </td>

                                <?php endif; ?>


                                <td>

                                    <div class="scores-actions">

                                        <!-- VIEW -->

                                        <a
                                            href="scores.php?view=<?= (int)$row['id'] ?>"
                                            class="scores-action-btn view"
                                            title="View Score"
                                        >

                                            <i class="fas fa-eye"></i>

                                        </a>


                                        <!-- EDIT -->

                                        <a
                                            href="scores.php?edit=<?= (int)$row['id'] ?>"
                                            class="scores-action-btn edit"
                                            title="Edit Score"
                                        >

                                            <i class="fas fa-pen"></i>

                                        </a>


                                        <!-- DELETE ADMIN ONLY -->

                                        <?php if ($isAdmin): ?>

                                            <form
                                                method="POST"
                                                action="scores.php"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($csrfToken) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="score_id"
                                                    value="<?= (int)$row['id'] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="scores-action-btn delete"
                                                    title="Delete Score"
                                                >

                                                    <i class="fas fa-trash"></i>

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require_once "../includes/footer.php"; ?>
