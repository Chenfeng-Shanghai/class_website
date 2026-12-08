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

csrf_verify();

$photoId = (int) ($_POST['photo_id'] ?? 0);
$current_user = (string) $_SESSION['username'];

$sql = "SELECT photo_path, uploader FROM photos WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $photoId);
$stmt->execute();
$res = $stmt->get_result();
$photo = $res ? $res->fetch_assoc() : null;

// 只有上传者本人或管理员可以删除
if ($photo && ((string) $photo['uploader'] === $current_user || user_is_admin($current_user))) {
    $photoPath = (string) $photo['photo_path'];
    $upload_dir = APP_UPLOADS . '/';
    $file_path = $upload_dir . $photoPath;
    if (file_exists($file_path)) {
        unlink($file_path);
    }

    $deleteSql = "DELETE FROM photos WHERE id = ?";
    $deleteStmt = $conn->prepare($deleteSql);
    $deleteStmt->bind_param("i", $photoId);
    if ($deleteStmt->execute()) {
        echo "<script>alert('文件删除成功！'); window.location.href='class_album.php';</script>";
    } else {
        echo "<script>alert('删除失败: " . $conn->error . "'); window.location.href='class_album.php';</script>";
    }

    $deleteStmt->close();
} else {
    echo "<script>alert('照片不存在，或你没有权限删除'); window.location.href='class_album.php';</script>";
}

$stmt->close();
$conn->close();
exit();
?>
