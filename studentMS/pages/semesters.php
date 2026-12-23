<?php

require_once "../includes/functions.php";
require_role(['Admin']);

$pageTitle = "Semesters";
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        http_response_code(403);
        exit("Invalid CSRF token.");
    }

    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $yearId = (int)($_POST['academic_year_id'] ?? 0);
    $name = trim($_POST['semester_name'] ?? '');
    $start = $_POST['start_date'] ?? '';
    $end = $_POST['end_date'] ?? '';
    $status = $_POST['status'] ?? 'Inactive';

    if ($action === 'add' || $action === 'update') {

        $stmt = $pdo->prepare("
            SELECT * FROM academic_years WHERE id = ?
        ");
        $stmt->execute([$yearId]);
        $year = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$year || $name === '' || $start === '' || $end === '') {
            $error = "Please complete all required fields.";
        } elseif (!in_array($status, ['Active', 'Inactive'], true)) {
            $error = "Invalid status.";
        } elseif ($action === 'update' && $id <= 0) {
            $error = "Invalid semester ID.";
        } elseif ($start > $end) {
            $error = "Invalid date range.";
        } elseif ($start < $year['start_date'] || $end > $year['end_date']) {
            $error = "Semester dates must be within the academic year.";
        } elseif ($status === 'Active' && $year['status'] !== 'Active') {
            $error = "Please activate the academic year first.";
        } else {

            try {

                $pdo->beginTransaction();

                if ($status === 'Active') {
                    $pdo->exec("
                        UPDATE semesters SET status = 'Inactive'
                    ");
                }

                if ($action === 'add') {

                    $stmt = $pdo->prepare("
                        INSERT INTO semesters
                        (academic_year_id, semester_name,
                         start_date, end_date, status)
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $yearId, $name, $start, $end, $status
                    ]);

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE semesters
                        SET academic_year_id = ?,
                            semester_name = ?,
                            start_date = ?,
                            end_date = ?,
                            status = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $yearId, $name, $start, $end, $status, $id
                    ]);
                }

                $pdo->commit();

                set_flash("Semester saved successfully.");
                redirect("semesters.php");

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = "Could not save semester. Check for duplicate names.";
            }
        }
    }

    elseif ($action === 'delete' && $id > 0) {

        try {

            // Prevent deletion if classes use this semester.
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM classes WHERE semester_id = ?
            ");
            $stmt->execute([$id]);

            if ((int)$stmt->fetchColumn() > 0) {
                $error = "Cannot delete a semester with related classes.";
            } else {

                $stmt = $pdo->prepare("
                    DELETE FROM semesters WHERE id = ?
                ");
                $stmt->execute([$id]);

                set_flash("Semester deleted successfully.");
                redirect("semesters.php");
            }

        } catch (PDOException $e) {
            $error = "Could not delete semester.";
        }
    }
}

// Get academic years
$years = $pdo->query("
    SELECT * FROM academic_years
    ORDER BY start_date DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Get semester for editing
$editSemester = null;

if (isset($_GET['edit'])) {

    $stmt = $pdo->prepare("
        SELECT * FROM semesters WHERE id = ?
    ");
    $stmt->execute([(int)$_GET['edit']]);
    $editSemester = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get all semesters
$semesters = $pdo->query("
    SELECT s.*, a.year_name
    FROM semesters s
    JOIN academic_years a ON s.academic_year_id = a.id
    ORDER BY a.start_date DESC, s.start_date DESC
")->fetchAll(PDO::FETCH_ASSOC);

require_once "../includes/header.php";
require_once "../includes/sidebar.php";

?>

<div class="content-card">

    <div class="section-heading">
        <div>
            <h3>Semester Management</h3>
            <p>Manage semesters and academic years.</p>
        </div>

        <span class="count-badge">
            <?= count($semesters) ?> Semesters
        </span>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php if (!$years): ?>
        <div class="alert alert-danger">
            Please create an academic year first.
        </div>
    <?php endif; ?>

    <form method="POST" class="form-grid">

        <input type="hidden" name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <input type="hidden" name="action"
               value="<?= $editSemester ? 'update' : 'add' ?>">

        <?php if ($editSemester): ?>
            <input type="hidden" name="id"
                   value="<?= (int)$editSemester['id'] ?>">
        <?php endif; ?>

        <div>
            <label>Academic Year</label>

            <select name="academic_year_id" required>

                <option value="">Select Academic Year</option>

                <?php foreach ($years as $year): ?>

                    <option value="<?= (int)$year['id'] ?>"
                        <?= (int)($editSemester['academic_year_id'] ?? 0) === (int)$year['id'] ? 'selected' : '' ?>>

                        <?= e($year['year_name']) ?>

                    </option>

                <?php endforeach; ?>

            </select>
        </div>

        <div>
            <label>Semester Name</label>

            <input name="semester_name"
                   placeholder="Semester 1"
                   value="<?= e($editSemester['semester_name'] ?? '') ?>"
                   required>
        </div>

        <div>
            <label>Start Date</label>

            <input type="date"
                   name="start_date"
                   value="<?= e($editSemester['start_date'] ?? '') ?>"
                   required>
        </div>

        <div>
            <label>End Date</label>

            <input type="date"
                   name="end_date"
                   value="<?= e($editSemester['end_date'] ?? '') ?>"
                   required>
        </div>

        <div>
            <label>Status</label>

            <select name="status">

                <option value="Active"
                    <?= ($editSemester['status'] ?? '') === 'Active' ? 'selected' : '' ?>>
                    Active
                </option>

                <option value="Inactive"
                    <?= ($editSemester['status'] ?? 'Inactive') === 'Inactive' ? 'selected' : '' ?>>
                    Inactive
                </option>

            </select>
        </div>

        <div class="form-action">

            <button type="submit" class="btn btn-primary">
                <?= $editSemester ? 'Update Semester' : '+ Add Semester' ?>
            </button>

            <?php if ($editSemester): ?>

                <a href="semesters.php" class="btn btn-secondary">
                    Cancel
                </a>

            <?php endif; ?>

        </div>

    </form>

    <div class="table-wrapper">

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Academic Year</th>
                    <th>Semester</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($semesters as $semester): ?>

                    <tr>
                        <td><?= (int)$semester['id'] ?></td>
                        <td><?= e($semester['year_name']) ?></td>
                        <td><?= e($semester['semester_name']) ?></td>
                        <td><?= e($semester['start_date']) ?></td>
                        <td><?= e($semester['end_date']) ?></td>
                        <td><?= e($semester['status']) ?></td>

                        <td>

                            <a href="?edit=<?= (int)$semester['id'] ?>"
                               class="btn btn-primary btn-sm">
                                Edit
                            </a>

                            <form method="POST" style="display:inline;">

                                <input type="hidden" name="csrf_token"
                                       value="<?= e(csrf_token()) ?>">

                                <input type="hidden" name="action"
                                       value="delete">

                                <input type="hidden" name="id"
                                       value="<?= (int)$semester['id'] ?>">

                                <button type="submit"
                                        class="btn btn-danger btn-sm">
                                    Delete
                                </button>

                            </form>

                        </td>
                    </tr>

                <?php endforeach; ?>

                <?php if (!$semesters): ?>
                    <tr>
                        <td colspan="7" class="empty-state">
                            No semesters found.
                        </td>
                    </tr>
                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require_once "../includes/footer.php"; ?>