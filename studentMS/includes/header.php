
<?php

require_once __DIR__ . "/functions.php";

require_login();

$pageTitle = $pageTitle ?? "Dashboard";

$user = current_user();
$flash = get_flash();

// Current user role
$role = $_SESSION['role'] ?? ($user['role'] ?? 'Student');

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | StudentMS</title>

    <!-- Main CSS -->
   <link rel="stylesheet" href="/studentMS/assets/css/style.css?v=10">

    <!-- Font Awesome -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
    >

</head>

<body>

<div class="app-layout">

    <!-- SIDEBAR -->
    <?php require_once __DIR__ . "/sidebar.php"; ?>


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- TOPBAR -->
        <header class="topbar">

            <!-- PAGE TITLE -->
            <div class="topbar-left">

                <h2><?= e($pageTitle) ?></h2>

                <p>Student Management System</p>

            </div>


            <!-- USER INFORMATION -->
            <div class="topbar-user">

                <!-- USER AVATAR -->
                <div class="avatar">

                    <?= e(strtoupper(substr($user['fullname'] ?? $user['name'] ?? 'U', 0, 1))) ?>

                </div>


                <!-- USER NAME AND ROLE -->
                <div class="topbar-user-info">

                    <strong>
                        <?= e($user['fullname'] ?? $user['name'] ?? 'User') ?>
                    </strong>

                    <small>
                        <?= e($role) ?>
                    </small>

                </div>

            </div>

        </header>


        <!-- PAGE CONTENT -->
        <div class="page-content">


            <!-- FLASH MESSAGE -->
            <?php if ($flash): ?>

                <div class="alert alert-<?= e($flash['type'] ?? 'success') ?>">

                    <?= e($flash['message'] ?? '') ?>

                </div>

            <?php endif; ?>
