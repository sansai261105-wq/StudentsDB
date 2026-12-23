
<?php

// ==========================================
// STUDENTMS - MY SCORES
// ==========================================

require_once "../includes/functions.php";

require_role(['Student']);

$pageTitle = "My Scores";

// ==========================================
// GET STUDENT PROFILE
// ==========================================

$student = get_student_record($pdo);

$scores = [];

$totalScores = 0;
$averageScore = 0;
$highestScore = 0;

// ==========================================
// GET STUDENT SCORES
// ==========================================

if ($student) {

    $stmt = $pdo->prepare("
        SELECT
            sc.id,
            sc.score,
            sc.grade,
            sc.remarks,
            sc.created_at,
            c.class_name,
            co.course_name,
            co.course_code

        FROM scores sc

        JOIN classes c
            ON sc.class_id = c.id

        JOIN courses co
            ON c.course_id = co.id

        WHERE sc.student_id = ?

        ORDER BY sc.id DESC
    ");

    $stmt->execute([$student['id']]);

    $scores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate score summary
    $totalScores = count($scores);

    if ($totalScores > 0) {

        $scoreValues = array_map(
            fn($item) => (float)$item['score'],
            $scores
        );

        $averageScore = array_sum($scoreValues) / $totalScores;

        $highestScore = max($scoreValues);
    }
}

// ==========================================
// INCLUDE HEADER
// Header already includes sidebar
// ==========================================

require_once "../includes/header.php";

?>

<div class="my-scores-page">

    <!-- PAGE HEADING -->

    <div class="scores-page-heading">

        <div>
            <h2>My Scores</h2>

            <p>
                View your examination results and academic performance.
            </p>
        </div>

        <span class="count-badge">
            <?= $totalScores ?> Results
        </span>

    </div>


    <?php if (!$student): ?>

        <!-- PROFILE NOT FOUND -->

        <div class="scores-empty-card">

            <div class="scores-empty-icon">
                <i class="fas fa-user-graduate"></i>
            </div>

            <h3>Student Profile Not Found</h3>

            <p>
                Your student profile is not connected to your account.
                Please contact the administrator.
            </p>

        </div>

    <?php else: ?>


        <!-- SCORE STATISTICS -->

        <div class="scores-stats-grid">

            <div class="score-stat-card">

                <div class="score-stat-icon purple">
                    <i class="fas fa-file-alt"></i>
                </div>

                <div>
                    <p>Total Results</p>

                    <h3>
                        <?= $totalScores ?>
                    </h3>

                    <small>Recorded scores</small>
                </div>

            </div>


            <div class="score-stat-card">

                <div class="score-stat-icon blue">
                    <i class="fas fa-chart-line"></i>
                </div>

                <div>
                    <p>Average Score</p>

                    <h3>
                        <?= number_format($averageScore, 2) ?>
                    </h3>

                    <small>Average of recorded scores</small>
                </div>

            </div>


            <div class="score-stat-card">

                <div class="score-stat-icon green">
                    <i class="fas fa-trophy"></i>
                </div>

                <div>
                    <p>Highest Score</p>

                    <h3>
                        <?= number_format($highestScore, 2) ?>
                    </h3>

                    <small>Best recorded result</small>
                </div>

            </div>

        </div>


        <!-- SCORE RECORDS -->

        <div class="scores-table-card">

            <div class="scores-table-heading">

                <div>
                    <h3>Academic Results</h3>

                    <p>
                        Your examination and assessment records.
                    </p>
                </div>

                <span class="scores-record-count">
                    <?= $totalScores ?> Records
                </span>

            </div>


            <div class="table-wrapper">

                <table class="my-scores-table">

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Course</th>
                            <th>Course Code</th>
                            <th>Class</th>
                            <th>Score</th>
                            <th>Grade</th>
                            <th>Remarks</th>
                            <th>Date</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($scores): ?>

                            <?php foreach ($scores as $index => $s): ?>

                                <tr>

                                    <td>
                                        <span class="score-row-number">
                                            <?= $index + 1 ?>
                                        </span>
                                    </td>

                                    <td>
                                        <strong class="score-course-name">
                                            <?= e($s['course_name']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <span class="course-code-badge">
                                            <?= e($s['course_code']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($s['class_name']) ?>
                                    </td>

                                    <td>
                                        <strong class="score-value">
                                            <?= number_format((float)$s['score'], 2) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <span class="grade-badge">
                                            <?= e($s['grade'] ?? '-') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($s['remarks'] ?: '-') ?>
                                    </td>

                                    <td>
                                        <?= !empty($s['created_at'])
                                            ? e(date('d M Y', strtotime($s['created_at'])))
                                            : '-' ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="8">

                                    <div class="scores-empty-table">
                                        <i class="fas fa-clipboard-list"></i>

                                        <strong>No Scores Available</strong>

                                        <p>
                                            Your examination results will appear here
                                            after your teacher records them.
                                        </p>
                                    </div>

                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    <?php endif; ?>

</div>

<?php require_once "../includes/footer.php"; ?>
