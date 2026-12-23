
<?php
require_once "../includes/functions.php";
require_login();

$pageTitle = "Dashboard";
$role = $_SESSION['role'] ?? '';
$fullname = $_SESSION['fullname'] ?? 'User';

// ==========================================
// DEFAULT DATA
// ==========================================

$totalStudents = 0;
$totalTeachers = 0;
$totalCourses = 0;
$totalClasses = 0;
$pendingTeachers = 0;

$activeEnrollments = 0;
$completedEnrollments = 0;
$droppedEnrollments = 0;

$attendanceSummary = [
    'Present' => 0,
    'Absent' => 0,
    'Late' => 0,
    'Permission' => 0
];

$monthlyLabels = [];
$monthlyValues = [];

$monthlyAttendance = [];
$majorData = [];
$majorTotal = 0;
$majorGradient = [];
$gradientPosition = 0;

$chartColors = [
    '#6C4BEF',
    '#2196F3',
    '#20B26B',
    '#F5A623',
    '#E85D75'
];

$recentStudents = [];
$recentActivities = [];

$teacher = null;
$teacherClasses = 0;
$teacherStudents = 0;

$student = null;
$enrollmentCount = 0;
$studentActive = 0;
$studentCompleted = 0;
$studentDropped = 0;

// ==========================================
// ADMIN DASHBOARD
// ==========================================

if ($role === 'Admin') {

    // 1. General statistics

    $totalStudents = (int) $pdo->query(
        "SELECT COUNT(*) FROM students"
    )->fetchColumn();

    $totalTeachers = (int) $pdo->query(
        "SELECT COUNT(*) FROM teachers"
    )->fetchColumn();

    $totalCourses = (int) $pdo->query(
        "SELECT COUNT(*) FROM courses"
    )->fetchColumn();

    $totalClasses = (int) $pdo->query(
        "SELECT COUNT(*) FROM classes"
    )->fetchColumn();


    // 2. Teachers waiting for approval

    $pendingTeachers = (int) $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'Teacher'
        AND status = 'Pending'
    ")->fetchColumn();


    // 3. Enrollment statistics

    $enrollmentQuery = $pdo->query("
        SELECT
            status,
            COUNT(*) AS total
        FROM enrollments
        GROUP BY status
    ");

    foreach ($enrollmentQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {

        if ($row['status'] === 'Active') {
            $activeEnrollments = (int) $row['total'];
        }

        if ($row['status'] === 'Completed') {
            $completedEnrollments = (int) $row['total'];
        }

        if ($row['status'] === 'Dropped') {
            $droppedEnrollments = (int) $row['total'];
        }
    }


    // 4. Attendance summary

    $attendanceQuery = $pdo->query("
        SELECT
            status,
            COUNT(*) AS total
        FROM attendance
        GROUP BY status
    ");

    foreach ($attendanceQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {

        if (isset($attendanceSummary[$row['status']])) {
            $attendanceSummary[$row['status']] = (int) $row['total'];
        }
    }


    // 5. Student registration chart - last 6 months

    $monthQuery = $pdo->query("
        SELECT
            DATE_FORMAT(created_at, '%Y-%m') AS month_key,
            COUNT(*) AS total
        FROM students
        WHERE created_at >= DATE_SUB(
            DATE_FORMAT(CURDATE(), '%Y-%m-01'),
            INTERVAL 5 MONTH
        )
        GROUP BY month_key
        ORDER BY month_key ASC
    ");

    $monthlyMap = [];

    foreach ($monthQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $monthlyMap[$row['month_key']] = (int) $row['total'];
    }

    for ($i = 5; $i >= 0; $i--) {

        $monthDate = new DateTime("first day of this month");
        $monthDate->modify("-{$i} months");

        $monthKey = $monthDate->format('Y-m');

        $monthlyLabels[] = $monthDate->format('M');
        $monthlyValues[] = $monthlyMap[$monthKey] ?? 0;
    }


    // 6. Students by department

    $majorQuery = $pdo->query("
        SELECT
            COALESCE(
                NULLIF(TRIM(d.department_name), ''),
                'Not specified'
            ) AS major_name,
            COUNT(*) AS total
        FROM students s
        LEFT JOIN departments d
            ON s.department_id = d.id
        GROUP BY major_name
        ORDER BY total DESC
        LIMIT 5
    ");

    $majorData = $majorQuery->fetchAll(PDO::FETCH_ASSOC);

    foreach ($majorData as $item) {
        $majorTotal += (int) $item['total'];
    }

    foreach ($majorData as $index => $item) {

        $percentage = $majorTotal > 0
            ? ((int) $item['total'] / $majorTotal) * 100
            : 0;

        $nextPosition = $gradientPosition + $percentage;

        $color = $chartColors[$index % count($chartColors)];

        $majorGradient[] =
            $color . ' ' .
            $gradientPosition . '% ' .
            $nextPosition . '%';

        $gradientPosition = $nextPosition;
    }


    // 7. Recent students

    $recentQuery = $pdo->query("
        SELECT
            s.id,
            s.student_code,
            COALESCE(u.name, 'Unknown') AS fullname,
            COALESCE(d.department_name, 'Not specified') AS major,
            s.created_at
        FROM students s
        LEFT JOIN users u
            ON s.user_id = u.id
        LEFT JOIN departments d
            ON s.department_id = d.id
        ORDER BY s.id DESC
        LIMIT 5
    ");

    $recentStudents = $recentQuery->fetchAll(PDO::FETCH_ASSOC);


    // 8. Monthly attendance - last 6 months

    $attendanceMonthQuery = $pdo->query("
        SELECT
            DATE_FORMAT(attendance_date, '%Y-%m') AS month_key,
            COUNT(*) AS total,
            SUM(status = 'Present') AS present_total,
            SUM(status = 'Absent') AS absent_total,
            SUM(status = 'Late') AS late_total,
            SUM(status = 'Permission') AS permission_total
        FROM attendance
        WHERE attendance_date >= DATE_SUB(
            DATE_FORMAT(CURDATE(), '%Y-%m-01'),
            INTERVAL 5 MONTH
        )
        GROUP BY month_key
        ORDER BY month_key ASC
    ");

    $attendanceMonthMap = [];

    foreach ($attendanceMonthQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $attendanceMonthMap[$row['month_key']] = $row;
    }

    for ($i = 5; $i >= 0; $i--) {

        $monthDate = new DateTime("first day of this month");
        $monthDate->modify("-{$i} months");

        $monthKey = $monthDate->format('Y-m');

        $row = $attendanceMonthMap[$monthKey] ?? [];

        $monthlyAttendance[] = [
            'month' => $monthDate->format('M Y'),
            'total' => (int) ($row['total'] ?? 0),
            'present' => (int) ($row['present_total'] ?? 0),
            'absent' => (int) ($row['absent_total'] ?? 0),
            'late' => (int) ($row['late_total'] ?? 0),
            'permission' => (int) ($row['permission_total'] ?? 0)
        ];
    }


    // 9. Recent activities
    // These are recent records, not a complete audit log.

    $activityQuery = $pdo->query("
        SELECT *
        FROM (
            SELECT
                'Student Registration' AS activity_type,
                CONCAT(
                    'New student registered: ',
                    COALESCE(u.name, 'Unknown')
                ) AS description,
                s.created_at AS activity_date
            FROM students s
            LEFT JOIN users u ON s.user_id = u.id

            UNION ALL

            SELECT
                'Teacher Registration' AS activity_type,
                CONCAT(
                    'New teacher profile: ',
                    COALESCE(u.name, 'Unknown')
                ) AS description,
                t.created_at AS activity_date
            FROM teachers t
            LEFT JOIN users u ON t.user_id = u.id

            UNION ALL

            SELECT
                'Enrollment' AS activity_type,
                CONCAT(
                    'New enrollment for ',
                    COALESCE(u.name, 'Unknown')
                ) AS description,
                e.created_at AS activity_date
            FROM enrollments e
            LEFT JOIN students s ON e.student_id = s.id
            LEFT JOIN users u ON s.user_id = u.id

            UNION ALL

            SELECT
                'Attendance' AS activity_type,
                CONCAT(
                    'Attendance recorded: ',
                    a.status
                ) AS description,
                a.created_at AS activity_date
            FROM attendance a

            UNION ALL

            SELECT
                'Score' AS activity_type,
                CONCAT(
                    'New score recorded: ',
                    sc.score
                ) AS description,
                sc.created_at AS activity_date
            FROM scores sc

        ) AS activities
        ORDER BY activity_date DESC
        LIMIT 8
    ");

    $recentActivities = $activityQuery->fetchAll(PDO::FETCH_ASSOC);
}


// ==========================================
// TEACHER DASHBOARD
// ==========================================

if ($role === 'Teacher') {

    $teacher = get_teacher_record($pdo);

    if ($teacher) {

        // My classes

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM classes
            WHERE teacher_id = ?
        ");

        $stmt->execute([$teacher['id']]);
        $teacherClasses = (int) $stmt->fetchColumn();


        // Students in my classes

        $stmt = $pdo->prepare("
            SELECT COUNT(DISTINCT e.student_id)
            FROM enrollments e
            INNER JOIN classes c
                ON e.class_id = c.id
            WHERE c.teacher_id = ?
            AND e.status = 'Active'
        ");

        $stmt->execute([$teacher['id']]);
        $teacherStudents = (int) $stmt->fetchColumn();


        // My classes attendance summary

        $stmt = $pdo->prepare("
            SELECT
                a.status,
                COUNT(*) AS total
            FROM attendance a
            INNER JOIN classes c
                ON a.class_id = c.id
            WHERE c.teacher_id = ?
            GROUP BY a.status
        ");

        $stmt->execute([$teacher['id']]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

            if (isset($attendanceSummary[$row['status']])) {
                $attendanceSummary[$row['status']] = (int) $row['total'];
            }
        }
    }
}


// ==========================================
// STUDENT DASHBOARD
// ==========================================

if ($role === 'Student') {

    $student = get_student_record($pdo);

    if ($student) {

        // Enrollment statistics

        $stmt = $pdo->prepare("
            SELECT
                status,
                COUNT(*) AS total
            FROM enrollments
            WHERE student_id = ?
            GROUP BY status
        ");

        $stmt->execute([$student['id']]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

            if ($row['status'] === 'Active') {
                $studentActive = (int) $row['total'];
            }

            if ($row['status'] === 'Completed') {
                $studentCompleted = (int) $row['total'];
            }

            if ($row['status'] === 'Dropped') {
                $studentDropped = (int) $row['total'];
            }
        }

        $enrollmentCount =
            $studentActive +
            $studentCompleted +
            $studentDropped;


        // Student attendance summary

        $stmt = $pdo->prepare("
            SELECT
                status,
                COUNT(*) AS total
            FROM attendance
            WHERE student_id = ?
            GROUP BY status
        ");

        $stmt->execute([$student['id']]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

            if (isset($attendanceSummary[$row['status']])) {
                $attendanceSummary[$row['status']] = (int) $row['total'];
            }
        }
    }
}


// ==========================================
// LINE CHART COORDINATES
// ==========================================

$chartWidth = 600;
$chartHeight = 220;

$chartLeft = 45;
$chartTop = 15;

$chartBottom = $chartTop + $chartHeight;
$chartRight = $chartLeft + $chartWidth;

$maxValue = !empty($monthlyValues)
    ? max($monthlyValues)
    : 0;

$maxValue = max($maxValue, 5);
$maxValue = ceil($maxValue / 5) * 5;

$chartPoints = [];

foreach ($monthlyValues as $index => $value) {

    $x = $chartLeft + (
        count($monthlyValues) > 1
            ? $index * ($chartWidth / (count($monthlyValues) - 1))
            : $chartWidth / 2
    );

    $y = $chartBottom - (
        ($value / $maxValue) * $chartHeight
    );

    $chartPoints[] = round($x, 2) . ',' . round($y, 2);
}

$chartPolyline = implode(' ', $chartPoints);

$chartArea = $chartLeft . ',' . $chartBottom . ' ' .
    $chartPolyline . ' ' .
    $chartRight . ',' . $chartBottom;


// ==========================================
// LOAD HEADER AND SIDEBAR
// ==========================================

require_once "../includes/header.php";
require_once "../includes/sidebar.php";
?>

<!-- ======================================
     WELCOME SECTION
====================================== -->

<div class="dashboard-welcome">

    <div>
        <span class="welcome-label">
            STUDENT MANAGEMENT SYSTEM
        </span>

        <h2>
            Welcome back, <?= e($fullname) ?>!
        </h2>

        <p>
            You are logged in as
            <strong><?= e($role) ?></strong>.
            Here is your dashboard overview.
        </p>
    </div>

    <div class="dashboard-welcome-icon">
        <i class="fa-solid fa-graduation-cap"></i>
    </div>

</div>


<?php if ($role === 'Admin'): ?>

    <!-- ======================================
         ADMIN SUMMARY CARDS
    ====================================== -->

    <div class="dashboard-stats-grid">

        <div class="dashboard-stat-card">
            <div class="dashboard-stat-icon purple">
                <i class="fa-solid fa-user-graduate"></i>
            </div>
            <div>
                <p>Total Students</p>
                <h2><?= number_format($totalStudents) ?></h2>
                <small>Registered student profiles</small>
            </div>
        </div>

        <div class="dashboard-stat-card">
            <div class="dashboard-stat-icon blue">
                <i class="fa-solid fa-chalkboard-user"></i>
            </div>
            <div>
                <p>Total Teachers</p>
                <h2><?= number_format($totalTeachers) ?></h2>
                <small>Registered teacher profiles</small>
            </div>
        </div>

        <div class="dashboard-stat-card">
            <div class="dashboard-stat-icon orange">
                <i class="fa-solid fa-book-open"></i>
            </div>
            <div>
                <p>Total Courses</p>
                <h2><?= number_format($totalCourses) ?></h2>
                <small>Available courses</small>
            </div>
        </div>

        <div class="dashboard-stat-card">
            <div class="dashboard-stat-icon green">
                <i class="fa-solid fa-school"></i>
            </div>
            <div>
                <p>Total Classes</p>
                <h2><?= number_format($totalClasses) ?></h2>
                <small>Created classes</small>
            </div>
        </div>

    </div>


    <!-- ======================================
         ENROLLMENT STATISTICS
    ====================================== -->

    <div class="dashboard-panel" style="margin-bottom:25px;">

        <div class="dashboard-panel-heading">
            <div>
                <h3>Enrollment Statistics</h3>
                <p>Overview of student class enrollments</p>
            </div>

            <span class="dashboard-panel-icon">
                <i class="fa-solid fa-user-plus"></i>
            </span>
        </div>

        <div class="dashboard-stats-grid">

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon green">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div>
                    <p>Active</p>
                    <h2><?= number_format($activeEnrollments) ?></h2>
                    <small>Currently studying</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon blue">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                <div>
                    <p>Completed</p>
                    <h2><?= number_format($completedEnrollments) ?></h2>
                    <small>Completed enrollments</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon orange">
                    <i class="fa-solid fa-circle-minus"></i>
                </div>
                <div>
                    <p>Dropped</p>
                    <h2><?= number_format($droppedEnrollments) ?></h2>
                    <small>Dropped enrollments</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon purple">
                    <i class="fa-solid fa-user-clock"></i>
                </div>
                <div>
                    <p>Pending Teachers</p>
                    <h2><?= number_format($pendingTeachers) ?></h2>
                    <small>Waiting for approval</small>
                </div>
            </div>

        </div>

    </div>


    <!-- ======================================
         ATTENDANCE SUMMARY
    ====================================== -->

    <div class="dashboard-panel" style="margin-bottom:25px;">

        <div class="dashboard-panel-heading">
            <div>
                <h3>Attendance Summary</h3>
                <p>All recorded attendance</p>
            </div>

            <span class="dashboard-panel-icon">
                <i class="fa-solid fa-calendar-check"></i>
            </span>
        </div>

        <div class="dashboard-stats-grid">

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon green">
                    <i class="fa-solid fa-check"></i>
                </div>
                <div>
                    <p>Present</p>
                    <h2><?= number_format($attendanceSummary['Present']) ?></h2>
                    <small>Present records</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon orange">
                    <i class="fa-solid fa-xmark"></i>
                </div>
                <div>
                    <p>Absent</p>
                    <h2><?= number_format($attendanceSummary['Absent']) ?></h2>
                    <small>Absent records</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon blue">
                    <i class="fa-solid fa-clock"></i>
                </div>
                <div>
                    <p>Late</p>
                    <h2><?= number_format($attendanceSummary['Late']) ?></h2>
                    <small>Late records</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon purple">
                    <i class="fa-solid fa-envelope"></i>
                </div>
                <div>
                    <p>Permission</p>
                    <h2><?= number_format($attendanceSummary['Permission']) ?></h2>
                    <small>Permission records</small>
                </div>
            </div>

        </div>

    </div>


    <!-- ======================================
         CHARTS
    ====================================== -->

    <div class="dashboard-charts-grid">

        <!-- Student Registration Chart -->

        <div class="dashboard-panel">

            <div class="dashboard-panel-heading">
                <div>
                    <h3>Student Enrollment Overview</h3>
                    <p>New students registered in the last 6 months</p>
                </div>

                <span class="dashboard-panel-icon">
                    <i class="fa-solid fa-chart-line"></i>
                </span>
            </div>

            <div class="dashboard-chart-container">

                <svg
                    viewBox="0 0 700 290"
                    class="dashboard-line-chart"
                    role="img"
                    aria-label="Monthly student registration chart"
                >

                    <?php for ($i = 0; $i <= 4; $i++): ?>

                        <?php
                        $gridY = $chartTop + ($i * ($chartHeight / 4));
                        $gridValue = round($maxValue - ($i * $maxValue / 4));
                        ?>

                        <line
                            x1="<?= $chartLeft ?>"
                            y1="<?= $gridY ?>"
                            x2="<?= $chartRight ?>"
                            y2="<?= $gridY ?>"
                            stroke="#E8EAF2"
                            stroke-width="1"
                        />

                        <text
                            x="35"
                            y="<?= $gridY + 5 ?>"
                            text-anchor="end"
                            font-size="12"
                            fill="#777"
                        ><?= $gridValue ?></text>

                    <?php endfor; ?>

                    <defs>
                        <linearGradient
                            id="studentChartGradient"
                            x1="0"
                            y1="0"
                            x2="0"
                            y2="1"
                        >
                            <stop
                                offset="0%"
                                stop-color="#7654E8"
                                stop-opacity="0.35"
                            />
                            <stop
                                offset="100%"
                                stop-color="#7654E8"
                                stop-opacity="0.02"
                            />
                        </linearGradient>
                    </defs>

                    <polygon
                        points="<?= e($chartArea) ?>"
                        fill="url(#studentChartGradient)"
                    />

                    <polyline
                        points="<?= e($chartPolyline) ?>"
                        fill="none"
                        stroke="#7654E8"
                        stroke-width="4"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />

                    <?php foreach ($chartPoints as $point): ?>
                        <?php [$pointX, $pointY] = explode(',', $point); ?>

                        <circle
                            cx="<?= e($pointX) ?>"
                            cy="<?= e($pointY) ?>"
                            r="5"
                            fill="#FFFFFF"
                            stroke="#7654E8"
                            stroke-width="3"
                        />
                    <?php endforeach; ?>

                    <?php foreach ($monthlyLabels as $index => $label): ?>

                        <?php
                        $labelX = $chartLeft + (
                            count($monthlyLabels) > 1
                                ? $index * ($chartWidth / (count($monthlyLabels) - 1))
                                : $chartWidth / 2
                        );
                        ?>

                        <text
                            x="<?= $labelX ?>"
                            y="265"
                            text-anchor="middle"
                            font-size="13"
                            fill="#555"
                        ><?= e($label) ?></text>

                    <?php endforeach; ?>

                </svg>

            </div>

            <div class="dashboard-chart-legend">
                <span class="legend-dot purple-dot"></span>
                <span>New Students</span>
            </div>

        </div>


        <!-- Department Donut Chart -->

        <div class="dashboard-panel">

            <div class="dashboard-panel-heading">
                <div>
                    <h3>Students by Department</h3>
                    <p>Distribution of students by department</p>
                </div>

                <span class="dashboard-panel-icon">
                    <i class="fa-solid fa-chart-pie"></i>
                </span>
            </div>

            <?php if ($majorTotal > 0): ?>

                <div class="dashboard-donut-layout">

                    <div
                        class="dashboard-donut"
                        style="background: conic-gradient(<?= e(implode(', ', $majorGradient)) ?>);"
                    >
                        <div class="dashboard-donut-center">
                            <strong><?= number_format($majorTotal) ?></strong>
                            <span>Students</span>
                        </div>
                    </div>

                    <div class="dashboard-donut-legend">

                        <?php foreach ($majorData as $index => $item): ?>

                            <?php
                            $itemTotal = (int) $item['total'];

                            $percentage = round(
                                ($itemTotal / $majorTotal) * 100
                            );

                            $color = $chartColors[$index % count($chartColors)];
                            ?>

                            <div class="donut-legend-item">

                                <span
                                    class="donut-color"
                                    style="background: <?= e($color) ?>;"
                                ></span>

                                <span class="donut-major-name">
                                    <?= e($item['major_name']) ?>
                                </span>

                                <strong><?= $percentage ?>%</strong>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

            <?php else: ?>

                <div class="dashboard-empty">
                    <i class="fa-solid fa-chart-pie"></i>
                    <p>No student department data available.</p>
                </div>

            <?php endif; ?>

        </div>

    </div>


    <!-- ======================================
         MONTHLY ATTENDANCE
    ====================================== -->

    <div class="dashboard-panel dashboard-recent-panel">

        <div class="dashboard-panel-heading">
            <div>
                <h3>Monthly Attendance Report</h3>
                <p>Attendance records for the last 6 months</p>
            </div>

            <span class="dashboard-panel-icon">
                <i class="fa-solid fa-calendar-days"></i>
            </span>
        </div>

        <div class="dashboard-table-wrapper">

            <table class="dashboard-table">

                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Total</th>
                        <th>Present</th>
                        <th>Absent</th>
                        <th>Late</th>
                        <th>Permission</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($monthlyAttendance as $month): ?>

                        <tr>
                            <td><strong><?= e($month['month']) ?></strong></td>
                            <td><?= number_format($month['total']) ?></td>
                            <td><?= number_format($month['present']) ?></td>
                            <td><?= number_format($month['absent']) ?></td>
                            <td><?= number_format($month['late']) ?></td>
                            <td><?= number_format($month['permission']) ?></td>
                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- ======================================
         RECENT STUDENTS
    ====================================== -->

    <div class="dashboard-panel dashboard-recent-panel">

        <div class="dashboard-panel-heading">
            <div>
                <h3>Recent Students</h3>
                <p>Latest registered students</p>
            </div>

            <a href="students.php" class="dashboard-view-all">
                View All <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>

        <div class="dashboard-table-wrapper">

            <table class="dashboard-table">

                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student Code</th>
                        <th>Full Name</th>
                        <th>Department</th>
                        <th>Registered Date</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!empty($recentStudents)): ?>

                        <?php foreach ($recentStudents as $index => $recent): ?>

                            <tr>
                                <td><?= $index + 1 ?></td>

                                <td>
                                    <span class="student-code-badge">
                                        <?= e($recent['student_code']) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong><?= e($recent['fullname']) ?></strong>
                                </td>

                                <td><?= e($recent['major']) ?></td>

                                <td>
                                    <?= !empty($recent['created_at'])
                                        ? date('d M Y', strtotime($recent['created_at']))
                                        : 'N/A'
                                    ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="dashboard-no-data">
                                No students registered yet.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- ======================================
         RECENT ACTIVITIES
    ====================================== -->

    <div class="dashboard-panel dashboard-recent-panel">

        <div class="dashboard-panel-heading">
            <div>
                <h3>Recent Activities</h3>
                <p>Latest records created in the system</p>
            </div>

            <span class="dashboard-panel-icon">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </span>
        </div>

        <div class="dashboard-table-wrapper">

            <table class="dashboard-table">

                <thead>
                    <tr>
                        <th>Activity</th>
                        <th>Description</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!empty($recentActivities)): ?>

                        <?php foreach ($recentActivities as $activity): ?>

                            <tr>
                                <td>
                                    <strong>
                                        <?= e($activity['activity_type']) ?>
                                    </strong>
                                </td>

                                <td><?= e($activity['description']) ?></td>

                                <td>
                                    <?= !empty($activity['activity_date'])
                                        ? date('d M Y H:i', strtotime($activity['activity_date']))
                                        : 'N/A'
                                    ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="3" class="dashboard-no-data">
                                No recent activities available.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


<?php elseif ($role === 'Teacher'): ?>

    <!-- ======================================
         TEACHER DASHBOARD
    ====================================== -->

    <?php if (!$teacher): ?>

        <div class="alert alert-warning">
            <i class="fa-solid fa-circle-exclamation"></i>
            Your teacher profile has not been created by Admin yet.
        </div>

    <?php else: ?>

        <div class="dashboard-stats-grid">

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon purple">
                    <i class="fa-solid fa-chalkboard"></i>
                </div>
                <div>
                    <p>My Classes</p>
                    <h2><?= number_format($teacherClasses) ?></h2>
                    <small>Classes assigned to you</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon blue">
                    <i class="fa-solid fa-user-graduate"></i>
                </div>
                <div>
                    <p>My Students</p>
                    <h2><?= number_format($teacherStudents) ?></h2>
                    <small>Active enrolled students</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon green">
                    <i class="fa-solid fa-check"></i>
                </div>
                <div>
                    <p>Present</p>
                    <h2><?= number_format($attendanceSummary['Present']) ?></h2>
                    <small>My class records</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon orange">
                    <i class="fa-solid fa-xmark"></i>
                </div>
                <div>
                    <p>Absent</p>
                    <h2><?= number_format($attendanceSummary['Absent']) ?></h2>
                    <small>My class records</small>
                </div>
            </div>

        </div>

        <div class="dashboard-panel dashboard-recent-panel">

            <div class="dashboard-panel-heading">
                <div>
                    <h3>My Attendance Summary</h3>
                    <p>Attendance recorded in your classes</p>
                </div>
            </div>

            <div class="dashboard-stats-grid">

                <div class="dashboard-stat-card">
                    <div class="dashboard-stat-icon green">
                        <i class="fa-solid fa-check"></i>
                    </div>
                    <div>
                        <p>Present</p>
                        <h2><?= number_format($attendanceSummary['Present']) ?></h2>
                    </div>
                </div>

                <div class="dashboard-stat-card">
                    <div class="dashboard-stat-icon orange">
                        <i class="fa-solid fa-xmark"></i>
                    </div>
                    <div>
                        <p>Absent</p>
                        <h2><?= number_format($attendanceSummary['Absent']) ?></h2>
                    </div>
                </div>

                <div class="dashboard-stat-card">
                    <div class="dashboard-stat-icon blue">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                    <div>
                        <p>Late</p>
                        <h2><?= number_format($attendanceSummary['Late']) ?></h2>
                    </div>
                </div>

                <div class="dashboard-stat-card">
                    <div class="dashboard-stat-icon purple">
                        <i class="fa-solid fa-envelope"></i>
                    </div>
                    <div>
                        <p>Permission</p>
                        <h2><?= number_format($attendanceSummary['Permission']) ?></h2>
                    </div>
                </div>

            </div>

        </div>

    <?php endif; ?>


<?php elseif ($role === 'Student'): ?>

    <!-- ======================================
         STUDENT DASHBOARD
    ====================================== -->

    <?php if (!$student): ?>

        <div class="alert alert-warning">
            <i class="fa-solid fa-circle-exclamation"></i>
            Your student profile has not been created yet.
        </div>

    <?php else: ?>

        <div class="dashboard-stats-grid">

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon purple">
                    <i class="fa-solid fa-book-open"></i>
                </div>
                <div>
                    <p>Total Enrollments</p>
                    <h2><?= number_format($enrollmentCount) ?></h2>
                    <small>All enrollment records</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon green">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div>
                    <p>Active Courses</p>
                    <h2><?= number_format($studentActive) ?></h2>
                    <small>Currently studying</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon blue">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                <div>
                    <p>Completed</p>
                    <h2><?= number_format($studentCompleted) ?></h2>
                    <small>Completed courses</small>
                </div>
            </div>

            <div class="dashboard-stat-card">
                <div class="dashboard-stat-icon orange">
                    <i class="fa-solid fa-circle-minus"></i>
                </div>
                <div>
                    <p>Dropped</p>
                    <h2><?= number_format($studentDropped) ?></h2>
                    <small>Dropped enrollments</small>
                </div>
            </div>

        </div>


        <div class="dashboard-panel dashboard-recent-panel">

            <div class="dashboard-panel-heading">
                <div>
                    <h3>My Attendance Summary</h3>
                    <p>Your attendance records</p>
                </div>

                <span class="dashboard-panel-icon">
                    <i class="fa-solid fa-calendar-check"></i>
                </span>
            </div>

            <div class="dashboard-stats-grid">

                <div class="dashboard-stat-card">
                    <div class="dashboard-stat-icon green">
                        <i class="fa-solid fa-check"></i>
                    </div>
                    <div>
                        <p>Present</p>
                        <h2><?= number_format($attendanceSummary['Present']) ?></h2>
                    </div>
                </div>

                <div class="dashboard-stat-card">
                    <div class="dashboard-stat-icon orange">
                        <i class="fa-solid fa-xmark"></i>
                    </div>
                    <div>
                        <p>Absent</p>
                        <h2><?= number_format($attendanceSummary['Absent']) ?></h2>
                    </div>
                </div>

                <div class="dashboard-stat-card">
                    <div class="dashboard-stat-icon blue">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                    <div>
                        <p>Late</p>
                        <h2><?= number_format($attendanceSummary['Late']) ?></h2>
                    </div>
                </div>

                <div class="dashboard-stat-card">
                    <div class="dashboard-stat-icon purple">
                        <i class="fa-solid fa-envelope"></i>
                    </div>
                    <div>
                        <p>Permission</p>
                        <h2><?= number_format($attendanceSummary['Permission']) ?></h2>
                    </div>
                </div>

            </div>

        </div>

    <?php endif; ?>

<?php endif; ?>


<?php require_once "../includes/footer.php"; ?>
