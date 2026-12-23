
<?php

$currentPage = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? '';

?>

<aside class="sidebar">

    <!-- BRAND LOGO -->
    <div class="brand">

        <img
            src="/studentMS/assets/images/logo.jpg"
            alt="StudentMS Logo"
            class="sidebar-logo"
        >

        <div class="brand-text">
            <h2>StudentMS</h2>
            <small>Management System</small>
        </div>

    </div>


    <!-- MAIN MENU -->
    <div class="sidebar-section">
        MAIN MENU
    </div>

    <!-- DASHBOARD -->
    <a
        href="dashboard.php"
        class="menu-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>"
    >
        <i class="fa-solid fa-gauge-high"></i>
        <span>Dashboard</span>
    </a>


    <?php if ($role === 'Admin'): ?>

        <!-- MANAGEMENT -->
        <div class="sidebar-section">
            MANAGEMENT
        </div>

        <a href="students.php"
           class="menu-link <?= $currentPage === 'students.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-user-graduate"></i>
            <span>Students</span>
        </a>

        <a href="teachers.php"
           class="menu-link <?= $currentPage === 'teachers.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-chalkboard-user"></i>
            <span>Teachers</span>
        </a>

        <a href="courses.php"
           class="menu-link <?= $currentPage === 'courses.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-book-open"></i>
            <span>Courses</span>
        </a>

        <a href="classes.php"
           class="menu-link <?= $currentPage === 'classes.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-school"></i>
            <span>Classes</span>
        </a>

        <a href="enrollments.php"
           class="menu-link <?= $currentPage === 'enrollments.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-user-plus"></i>
            <span>Enrollments</span>
        </a>

        <a href="attendance.php"
           class="menu-link <?= $currentPage === 'attendance.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-calendar-check"></i>
            <span>Attendance</span>
        </a>

        <a href="scores.php"
           class="menu-link <?= $currentPage === 'scores.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-chart-column"></i>
            <span>Scores</span>
        </a>

        <a href="users.php"
           class="menu-link <?= $currentPage === 'users.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-users-gear"></i>
            <span>Users</span>
        </a>


        <!-- ACADEMIC -->
        <div class="sidebar-section">
            ACADEMIC
        </div>

        <a href="academic_years.php"
           class="menu-link <?= $currentPage === 'academic_years.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-calendar-days"></i>
            <span>Academic Years</span>
        </a>

        <a href="semesters.php"
           class="menu-link <?= $currentPage === 'semesters.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-calendar-week"></i>
            <span>Semesters</span>
        </a>


        <!-- SYSTEM -->
        <div class="sidebar-section">
            SYSTEM
        </div>

        <a href="settings.php"
           class="menu-link <?= $currentPage === 'settings.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-gear"></i>
            <span>Settings</span>
        </a>


    <?php elseif ($role === 'Teacher'): ?>

        <!-- TEACHING -->
        <div class="sidebar-section">
            TEACHING
        </div>

        <a href="students.php"
           class="menu-link <?= $currentPage === 'students.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-user-graduate"></i>
            <span>Students</span>
        </a>

        <a href="classes.php"
           class="menu-link <?= $currentPage === 'classes.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-chalkboard"></i>
            <span>My Classes</span>
        </a>

        <a href="attendance.php"
           class="menu-link <?= $currentPage === 'attendance.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-calendar-check"></i>
            <span>Attendance</span>
        </a>

        <a href="scores.php"
           class="menu-link <?= $currentPage === 'scores.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-chart-column"></i>
            <span>Scores</span>
        </a>


    <?php elseif ($role === 'Student'): ?>

        <!-- MY LEARNING -->
        <div class="sidebar-section">
            MY LEARNING
        </div>

        <a href="my_courses.php"
           class="menu-link <?= $currentPage === 'my_courses.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-book-open"></i>
            <span>My Courses</span>
        </a>

        <a href="my_scores.php"
           class="menu-link <?= $currentPage === 'my_scores.php' ? 'active' : '' ?>">
            <i class="fa-solid fa-award"></i>
            <span>My Scores</span>
        </a>

    <?php endif; ?>


    <!-- ACCOUNT -->
    <div class="sidebar-section">
        ACCOUNT
    </div>

    <a
        href="profile.php"
        class="menu-link profile-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>"
    >
        <i class="fa-regular fa-circle-user"></i>
        <span>My Profile</span>
    </a>


    <!-- SECURE LOGOUT -->
    <form
        action="../auth/logout.php"
        method="POST"
        class="logout-form"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <button type="submit" class="menu-link logout-link">

            <i class="fa-solid fa-right-from-bracket"></i>

            <span>Logout</span>

        </button>

    </form>

</aside>
