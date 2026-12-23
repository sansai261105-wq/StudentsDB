<?php

require_once "includes/functions.php";

if (!is_logged_in()) {
    header("Location: auth/login.php");
    exit;
}

header("Location: pages/dashboard.php");
exit;