<?php
require_once __DIR__ . '/../../app/bootstrap.php';
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// 处理音乐上传
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_music'])) {
    $target_dir = APP_PUBLIC . '/music/';
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    $target_file = $target_dir . basename($_FILES["music"]["name"]);
    $uploadOk = 1;
    $musicFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

    // 检查文件类型
    if ($musicFileType != "mp3" && $musicFileType != "wav") {
        echo "<script>alert('只允许上传 MP3 和 WAV 文件'); window.location.href='manage_music.php';</script>";
        exit();
    }

    // 上传文件
    if (move_uploaded_file($_FILES["music"]["tmp_name"], $target_file)) {
        if (!file_exists(SQL_CONFIG)) {
    header('Location: ../install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
        $musicPath = "music/" . basename($_FILES["music"]["name"]);
        $sql = "INSERT INTO music (music_path) VALUES ('$musicPath')";
        if ($conn->query($sql) === TRUE) {
            $_SESSION['music_url'] = $musicPath;
            // 同步到站点设置，首页读取的是这一项
            settings_save(['bg_music' => $musicPath]);
            echo "<script>alert('音乐上传成功！'); window.location.href='manage_music.php';</script>";
        } else {
            echo "<script>alert('上传失败: " . $conn->error . "'); window.location.href='manage_music.php';</script>";
        }

        
    } else {
        echo "<script>alert('上传失败'); window.location.href='manage_music.php';</script>";
    }
}

// 处理音乐删除
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_music'])) {
    $musicId = $_POST['music_id'];

    require SQL_CONFIG;
ensure_schema($conn);

    // 查询音乐路径
    $sql = "SELECT music_path FROM music WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $musicId);
    $stmt->execute();
    $result = $stmt->get_result();
    $music = $result->fetch_assoc();

    if ($music) {
        // 删除文件
        $file_path = APP_PUBLIC . '/' . $music['music_path'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }

        // 删除数据库记录
        $deleteSql = "DELETE FROM music WHERE id = ?";
        $deleteStmt = $conn->prepare($deleteSql);
        $deleteStmt->bind_param("i", $musicId);
        if ($deleteStmt->execute()) {
            if ($_SESSION['music_url'] == $music['music_path']) {
                $_SESSION['music_url'] = '';
            }
            // 删掉的正好是当前背景音乐，则清空设置
            if (setting('bg_music') === $music['music_path']) {
                settings_save(['bg_music' => '']);
            }
            echo "<script>alert('音乐删除成功！'); window.location.href='manage_music.php';</script>";
        } else {
            echo "<script>alert('删除失败: " . $conn->error . "'); window.location.href='manage_music.php';</script>";
        }

        $deleteStmt->close();
    }

    $stmt->close();
    
    exit();
}

require SQL_CONFIG;
ensure_schema($conn);
$sql = "SELECT * FROM music";
$result = $conn->query($sql);

?>

<?php admin_header('背景音乐'); ?>
<div class="admin-container">

        <div class="back-to-dashboard">
            <a href="index.php">返回后台首页</a>
        </div>

        <h2>管理音乐</h2>

        <!-- 上传音乐表单 -->
        <form class="upload-music-form" action="manage_music.php" method="post" enctype="multipart/form-data">
            <h3>上传音乐</h3>
            <div class="form-group">
                <label for="music">选择音乐文件 (MP3 或 WAV):</label>
                <input type="file" name="music" id="music" accept=".mp3,.wav" required>
            </div>
            <button type="submit" name="upload_music">上传音乐</button>
        </form>

        <!-- 音乐列表 -->
        <div class="music-list">
            <?php
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    echo "<div class='music-item'>";
                    echo "<div class='music-info'>";
                    echo "<p>音乐文件: " . basename($row['music_path']) . "</p>";
                    echo "</div>";
                    echo "<div class='music-actions'>";
                    echo "<form action='manage_music.php' method='post'>";
                    echo "<input type='hidden' name='music_id' value='" . $row['id'] . "'>";
                    echo "<button type='submit' name='delete_music'>删除</button>";
                    echo "</form>";
                    echo "</div>";
                    echo "</div>";
                }
            } else {
                echo "<p>暂无音乐文件，上传一些吧！</p>";
            }
            ?>
        </div>
    </div>
<?php admin_footer(); ?>
