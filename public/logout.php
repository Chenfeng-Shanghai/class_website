<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_start();

if (file_exists(SQL_CONFIG)) {
    require SQL_CONFIG;
ensure_schema($conn);
    if ($conn->connect_error) {
        header("Location: install.php");
        exit();
    }
} else {
    header("Location: install.php");
    exit();
}

session_unset();
session_destroy();

header("Location: login.php");
exit();
?>
