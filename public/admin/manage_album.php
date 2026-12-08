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

/* ---------- 删除处理（保持原样） ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_photo'])) {
    csrf_verify();
    $photoId = $_POST['photo_id'];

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
            echo "<script>alert('相片删除成功！'); window.location.href='manage_album.php';</script>";
        } else {
            echo "<script>alert('删除失败: " . $conn->error . "'); window.location.href='manage_album.php';</script>";
        }
        $deleteStmt->close();
    } else {
        echo "<script>alert('相片不存在'); window.location.href='manage_album.php';</script>";
    }
    $stmt->close();
    
    exit();
}

/* ---------- 读取列表 ---------- */
$sql = "SELECT * FROM photos ORDER BY upload_date DESC";
$result = $conn->query($sql);

?>
<?php admin_header('相册管理'); ?>
<div class="admin-container">

        <div class="back-to-dashboard">
            <a href="index.php">返回后台首页</a>
        </div>

        <h2>管理班级相册</h2>

        <div class="photo-gallery">
        <?php
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $filePath = $row['photo_path'];
                // 文件系统路径用于读写，URL 路径用于 <img src>
                $fullPath = APP_UPLOADS . '/' . $filePath;
                $fileUrl  = '../uploads/' . implode('/', array_map('rawurlencode', explode('/', $filePath)));
                $ext      = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                $isVideo  = in_array($ext, ['mp4','webm','ogg']);

                echo "<div class='photo-item'>";

                /* 媒体展示 */
                if ($isVideo) {
                    echo "<video controls preload='metadata'>
                            <source src='{$fileUrl}' type='video/".($ext==='mp4'?'mp4':$ext)."'>
                            您的浏览器不支持视频播放
                          </video>";
                } else {
                    echo "<img src='{$fileUrl}' alt='".htmlspecialchars($row['caption'])."'>";
                }

                /* 信息块 */
                echo "<div class='photo-info'>";
                echo "<p class='photo-caption'>" . htmlspecialchars($row['caption']) . "</p>";
                echo "<p class='photo-uploader'>上传人: " . htmlspecialchars($row['uploader']) . "</p>";
                echo "<p class='photo-date'>上传时间: " . date("Y-m-d", strtotime($row['upload_date'])) . "</p>";
                echo "</div>";

                /* 删除按钮 */
                echo "<div class='photo-actions'>
                        <form action='' method='post' style='margin-top:10px;' data-confirm='确定删除这张照片？'>
        <?= csrf_field() ?>
                          <input type='hidden' name='photo_id' value='".$row['id']."'>
                          <button type='submit' name='delete_photo' class='btn btn-sm btn-danger'>删除</button>
                        </form>
                      </div>";

                echo "</div>";
            }
        } else {
            echo "<p>暂无相片</p>";
        }
        ?>
        </div>
    </div>
<?php admin_footer(); ?>
