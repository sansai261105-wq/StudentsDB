
<?php

// ==========================================
// STUDENTMS - MY SCORES
// File: pages/my_scores.php
// ==========================================

require_once "../includes/functions.php";

require_role(['Student']);

$pageTitle = "My Scores";


// ==========================================
// GET STUDENT PROFILE
// ==========================================

$student = get_student_record($pdo);

$scores = [];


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

        ORDER BY sc.created_at DESC
    ");

    $stmt->execute([
        $student['id']
    ]);

    $scores = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// ==========================================
// CALCULATE STATISTICS
// ==========================================

$totalScores = count($scores);

$averageScore = 0;
$highestScore = 0;

if ($totalScores > 0) {

    $scoreValues = array_map(
        'floatval',
        array_column($scores, 'score')
    );

    $averageScore = array_sum($scoreValues) / $totalScores;

    $highestScore = max($scoreValues);
}


// ==========================================
// INCLUDE HEADER
// Sidebar is already included in header.php
// ==========================================

require_once "../includes/header.php";

?>

<!-- ==========================================
     MY SCORES PAGE
========================================== -->

<div class="my-scores-page">

    <!-- PAGE HEADING -->

    <div class="scores-page-heading">

        <div>
            <h2>My Scores</h2>

            <p>
                Track your academic performance, scores and grades.
            </p>
        </div>

        <?php if ($student): ?>

            <span class="scores-total-badge">
                <i class="fa-solid fa-file-lines"></i>
                <?= (int)$totalScores ?> Records
            </span>

        <?php endif; ?>

    </div>


    <!-- STUDENT PROFILE CHECK -->

    <?php if (!$student): ?>

        <div class="scores-empty-profile">

            <div class="scores-empty-icon">
                <i class="fa-solid fa-user-graduate"></i>
            </div>

            <h3>Student Profile Not Found</h3>

            <p>
                Your Student profile is not connected to your account.
                Please contact the Administrator for assistance.
            </p>

        </div>

    <?php else: ?>


        <!-- ==================================
             SCORE STATISTICS
        =================================== -->

        <div class="scores-stats-grid">

            <!-- TOTAL SCORES -->

            <div class="score-stat-card">

                <div class="score-stat-icon purple">
                    <i class="fa-solid fa-file-lines"></i>
                </div>

                <div class="score-stat-info">

                    <p>Total Scores</p>

                    <h3>
                        <?= (int)$totalScores ?>
                    </h3>

                    <small>Recorded results</small>

                </div>

            </div>


            <!-- AVERAGE SCORE -->

            <div class="score-stat-card">

                <div class="score-stat-icon blue">
                    <i class="fa-solid fa-chart-line"></i>
                </div>

                <div class="score-stat-info">

                    <p>Average Score</p>

                    <h3>
                        <?= number_format($averageScore, 2) ?>
                    </h3>

                    <small>Overall average</small>

                </div>

            </div>


            <!-- HIGHEST SCORE -->

            <div class="score-stat-card">

                <div class="score-stat-icon orange">
                    <i class="fa-solid fa-trophy"></i>
                </div>

                <div class="score-stat-info">

                    <p>Highest Score</p>

                    <h3>
                        <?= number_format($highestScore, 2) ?>
                    </h3>

                    <small>Best recorded result</small>

                </div>

            </div>

        </div>


        <!-- ==================================
             SCORE TABLE
        =================================== -->

        <div class="scores-table-card">

            <div class="scores-table-heading">

                <div class="scores-table-title">

                    <div class="scores-title-icon">
                        <i class="fa-solid fa-graduation-cap"></i>
                    </div>

                    <div>
                        <h3>Academic Results</h3>

                        <p>
                            Your recorded course scores and grades.
                        </p>
                    </div>

                </div>

                <span class="scores-table-count">
                    <?= (int)$totalScores ?> Results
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

                        <?php if (!empty($scores)): ?>

                            <?php foreach ($scores as $index => $s): ?>

                                <?php
                                $grade = trim((string)($s['grade'] ?? ''));
                                $gradeClass = strtolower($grade);
                                ?>

                                <tr>

                                    <!-- NUMBER -->

                                    <td>
                                        <span class="score-row-number">
                                            <?= $index + 1 ?>
                                        </span>
                                    </td>


                                    <!-- COURSE -->

                                    <td>
                                        <strong class="score-course-name">
                                            <?= e($s['course_name']) ?>
                                        </strong>
                                    </td>


                                    <!-- COURSE CODE -->

                                    <td>
                                        <span class="course-code-badge">
                                            <?= e($s['course_code']) ?>
                                        </span>
                                    </td>


                                    <!-- CLASS -->

                                    <td>
                                        <?= e($s['class_name']) ?>
                                    </td>


                                    <!-- SCORE -->

                                    <td>
                                        <strong class="score-value">
                                            <?= number_format((float)$s['score'], 2) ?>
                                        </strong>
                                    </td>


                                    <!-- GRADE -->

                                    <td>

                                        <span class="grade-badge <?= e($gradeClass) ?>">
                                            <?= e($grade !== '' ? $grade : '-') ?>
                                        </span>

                                    </td>


                                    <!-- REMARKS -->

                                    <td>
                                        <span class="score-remarks">
                                            <?= e(
                                                !empty($s['remarks'])
                                                ? $s['remarks']
                                                : '-'
                                            ) ?>
                                        </span>
                                    </td>


                                    <!-- DATE -->

                                    <td>
                                        <span class="score-date">
                                            <?= e(
                                                !empty($s['created_at'])
                                                ? date(
                                                    'd M Y',
                                                    strtotime($s['created_at'])
                                                )
                                                : '-'
                                            ) ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="8">

                                    <div class="scores-empty-table">

                                        <div class="scores-empty-icon">
                                            <i class="fa-solid fa-folder-open"></i>
                                        </div>

                                        <h4>No Scores Available</h4>

                                        <p>
                                            Your academic scores will appear here
                                            when your Teacher records them.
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


<!-- FOOTER -->

<?php require_once "../includes/footer.php"; ?>
