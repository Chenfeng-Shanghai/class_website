<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
session_start();

// 检查用户是否已登录
if (!isset($_SESSION['username'])) {
    header("Location: ../login.php");
    exit();
}

// 检查是否为 POST 请求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../class_quotes.php");
    exit();
}

// 获取语录 ID
$quoteId = $_POST['quote_id'];

// 获取当前用户
$current_user = $_SESSION['username'];

// 查询语录信息
$sql = "SELECT * FROM quotes WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $quoteId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $quote = $result->fetch_assoc();

    // 检查当前用户是否为语录的作者
    if ($quote['author'] === $current_user) {
        // 删除数据库记录
        $deleteSql = "DELETE FROM quotes WHERE id = ?";
        $deleteStmt = $conn->prepare($deleteSql);
        $deleteStmt->bind_param("i", $quoteId);

        if ($deleteStmt->execute()) {
            echo "<script>alert('语录删除成功！'); window.location.href='../class_quotes.php';</script>";
        } else {
            echo "<script>alert('删除失败: " . $conn->error . "'); window.location.href='../class_quotes.php';</script>";
        }

        $deleteStmt->close();
    } else {
        echo "<script>alert('您无权限删除此语录。'); window.location.href='../class_quotes.php';</script>";
    }
} else {
    echo "<script>alert('语录不存在。'); window.location.href='../class_quotes.php';</script>";
}

$stmt->close();
$conn->close();
?>
