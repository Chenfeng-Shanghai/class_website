<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_start();

if (!file_exists(SQL_CONFIG)) {
    header("Location: install.php");
    exit();
}
require SQL_CONFIG;
ensure_schema($conn);

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: class_album.php");
    exit();
}

$photoId = $_POST['photo_id'];
$current_user = $_SESSION['username'];

$sql = "SELECT photo_path FROM photos WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $photoId);
$stmt->execute();
$stmt->store_result();
$stmt->bind_result($photoPath);
$stmt->fetch();

if ($stmt->num_rows > 0) {
    $upload_dir = APP_UPLOADS . '/';
    $file_path = $upload_dir . $photoPath;
    if (file_exists($file_path)) {
        unlink($file_path);
    }

    $deleteSql = "DELETE FROM photos WHERE id = ?";
    $deleteStmt = $conn->prepare($deleteSql);
    $deleteStmt->bind_param("i", $photoId);
    if ($deleteStmt->execute()) {
        echo "<script>alert('文件删除成功！'); window.location.href='../class_album.php';</script>";
    } else {
        echo "<script>alert('删除失败: " . $conn->error . "'); window.location.href='../class_album.php';</script>";
    }

    $deleteStmt->close();
} else {
    echo "<script>alert('文件不存在'); window.location.href='../class_album.php';</script>";
}

$stmt->close();
$conn->close();
exit();
?>
