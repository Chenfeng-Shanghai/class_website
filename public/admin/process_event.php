<?php
require_once __DIR__ . '/../../app/bootstrap.php';
session_start();

if (!file_exists(SQL_CONFIG)) {
    header("Location: ../install.php");
    exit();
}
require SQL_CONFIG;
ensure_schema($conn);

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $eventDescription = post('event_description');
    $eventDate = $_POST['event_date'];
    $eventTime = $_POST['event_time'];
    $eventDateTime = $eventDate . ' ' . $eventTime . ':00';

    $checkSql = "SELECT COUNT(*) as count FROM big_events";
    $checkResult = $conn->query($checkSql);
    $count = $checkResult->fetch_assoc()['count'];

    if ($count == 0) {
        $sql = "INSERT INTO big_events (event_description, event_date) VALUES (?, ?)";
    } else {
        $sql = "UPDATE big_events SET event_description = ?, event_date = ? ORDER BY id DESC LIMIT 1";
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $eventDescription, $eventDateTime);

    if ($stmt->execute()) {
        header("Location: ../admin/manage_events.php?success=1");
        exit();
    } else {
        echo "<script>alert('更新失败: " . $conn->error . "'); window.location.href='../manage_events.php';</script>";
        exit();
    }

    $stmt->close();
    $conn->close();
    exit();
}
?>
