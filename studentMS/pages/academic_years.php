<?php

require_once "../includes/functions.php";
require_role(['Admin']);

$pageTitle = "Academic Years";
$error = "";

// Process form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        http_response_code(403);
        exit("Invalid CSRF token.");
    }

    $action = $_POST['action'] ?? '';

    $id = (int)($_POST['id'] ?? 0);
    $yearName = trim($_POST['year_name'] ?? '');
    $startDate = $_POST['start_date'] ?? '';
    $endDate = $_POST['end_date'] ?? '';
    $status = $_POST['status'] ?? 'Inactive';

    if ($action === 'add' || $action === 'update') {

        if ($yearName === '' || $startDate === '' || $endDate === '') {
            $error = "Please complete all required fields.";
        } elseif ($startDate > $endDate) {
            $error = "End date must be after or equal to start date.";
        } elseif (!in_array($status, ['Active', 'Inactive'], true)) {
            $error = "Invalid status.";
        } elseif ($action === 'update' && $id <= 0) {
            $error = "Invalid academic year.";
        } else {

            try {

                $pdo->beginTransaction();

                // Only one academic year can be active.
                if ($status === 'Active') {
                    $pdo->exec("
                        UPDATE academic_years
                        SET status = 'Inactive'
                    ");

                    // Deactivate semesters from other years.
                    $stmt = $pdo->prepare("
                        UPDATE semesters
                        SET status = 'Inactive'
                        WHERE academic_year_id <> ?
                    ");
                    $stmt->execute([$action === 'update' ? $id : 0]);
                }

                if ($action === 'add') {

                    $stmt = $pdo->prepare("
                        INSERT INTO academic_years
                        (year_name, start_date, end_date, status)
                        VALUES (?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $yearName,
                        $startDate,
                        $endDate,
                        $status
                    ]);

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE academic_years
                        SET year_name = ?,
                            start_date = ?,
                            end_date = ?,
                            status = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $yearName,
                        $startDate,
                        $endDate,
                        $status,
                        $id
                    ]);
                }

                $pdo->commit();

                set_flash("Academic year saved successfully.");
                redirect("academic_years.php");

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = "Could not save academic year. Check for duplicate names.";
            }
        }
    }

    elseif ($action === 'delete' && $id > 0) {

        try {

            // Prevent accidental deletion of semesters and class links.
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM semesters
                WHERE academic_year_id = ?
            ");
            $stmt->execute([$id]);

            if ((int)$stmt->fetchColumn() > 0) {
                $error = "Cannot delete a year that contains semesters.";
            } else {

                $stmt = $pdo->prepare("
                    DELETE FROM academic_years WHERE id = ?
                ");
                $stmt->execute([$id]);

                set_flash("Academic year deleted.");
                redirect("academic_years.php");
            }

        } catch (PDOException $e) {
            $error = "Could not delete academic year.";
        }
    }
}

// Get record for editing
$editYear = null;

if (isset($_GET['edit'])) {

    $stmt = $pdo->prepare("
        SELECT * FROM academic_years WHERE id = ?
    ");
    $stmt->execute([(int)$_GET['edit']]);
    $editYear = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get all academic years
$years = $pdo->query("
    SELECT *
    FROM academic_years
    ORDER BY start_date DESC
")->fetchAll(PDO::FETCH_ASSOC);

require_once "../includes/header.php";
require_once "../includes/sidebar.php";

?>

<div class="content-card">

    <div class="section-heading">
        <div>
            <h3>Academic Year Management</h3>
            <p>Manage school academic years.</p>
        </div>

        <span class="count-badge">
            <?= count($years) ?> Years
        </span>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="form-grid">

        <input type="hidden" name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <input type="hidden" name="action"
               value="<?= $editYear ? 'update' : 'add' ?>">

        <?php if ($editYear): ?>
            <input type="hidden" name="id"
                   value="<?= (int)$editYear['id'] ?>">
        <?php endif; ?>

        <div>
            <label>Academic Year</label>
            <input type="text"
                   name="year_name"
                   placeholder="2026-2027"
                   value="<?= e($editYear['year_name'] ?? '') ?>"
                   required>
        </div>

        <div>
            <label>Start Date</label>
            <input type="date"
                   name="start_date"
                   value="<?= e($editYear['start_date'] ?? '') ?>"
                   required>
        </div>

        <div>
            <label>End Date</label>
            <input type="date"
                   name="end_date"
                   value="<?= e($editYear['end_date'] ?? '') ?>"
                   required>
        </div>

        <div>
            <label>Status</label>

            <select name="status">
                <option value="Active"
                    <?= ($editYear['status'] ?? '') === 'Active' ? 'selected' : '' ?>>
                    Active
                </option>

                <option value="Inactive"
                    <?= ($editYear['status'] ?? 'Inactive') === 'Inactive' ? 'selected' : '' ?>>
                    Inactive
                </option>
            </select>
        </div>

        <div class="form-action">

            <button type="submit" class="btn btn-primary">
                <?= $editYear ? 'Update Year' : '+ Add Academic Year' ?>
            </button>

            <?php if ($editYear): ?>
                <a href="academic_years.php" class="btn btn-secondary">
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
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($years as $year): ?>

                    <tr>
                        <td><?= (int)$year['id'] ?></td>
                        <td><?= e($year['year_name']) ?></td>
                        <td><?= e($year['start_date']) ?></td>
                        <td><?= e($year['end_date']) ?></td>
                        <td><?= e($year['status']) ?></td>

                        <td>

                            <a href="?edit=<?= (int)$year['id'] ?>"
                               class="btn btn-primary btn-sm">
                                Edit
                            </a>

                            <form method="POST" style="display:inline;">

                                <input type="hidden" name="csrf_token"
                                       value="<?= e(csrf_token()) ?>">

                                <input type="hidden" name="action"
                                       value="delete">

                                <input type="hidden" name="id"
                                       value="<?= (int)$year['id'] ?>">

                                <button type="submit"
                                        class="btn btn-danger btn-sm">
                                    Delete
                                </button>

                            </form>

                        </td>
                    </tr>

                <?php endforeach; ?>

                <?php if (!$years): ?>
                    <tr>
                        <td colspan="6" class="empty-state">
                            No academic years found.
                        </td>
                    </tr>
                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require_once "../includes/footer.php"; ?>