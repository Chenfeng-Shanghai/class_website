<?php
require_once __DIR__ . '/../../app/bootstrap.php';
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// 处理音乐上传
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_music'])) {
    csrf_verify();

    $target_dir = APP_PUBLIC . '/music/';
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    if (!isset($_FILES['music']) || $_FILES['music']['error'] !== UPLOAD_ERR_OK) {
        echo "<script>alert('请选择要上传的音乐文件'); window.location.href='manage_music.php';</script>";
        exit();
    }

    $tmp   = $_FILES['music']['tmp_name'];
    $ext   = strtolower(pathinfo((string) $_FILES['music']['name'], PATHINFO_EXTENSION));
    $allow = ['mp3' => 'audio/mpeg', 'wav' => 'audio/wav'];

    if (!isset($allow[$ext])) {
        echo "<script>alert('只允许上传 MP3 和 WAV 文件'); window.location.href='manage_music.php';</script>";
        exit();
    }

    // 大小上限 30MB
    if ((int) $_FILES['music']['size'] > 30 * 1024 * 1024) {
        echo "<script>alert('音乐文件不能超过 30MB'); window.location.href='manage_music.php';</script>";
        exit();
    }

    // 读文件头判断真实类型，不只看扩展名
    if (class_exists('finfo')) {
        $fi = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $fi->file($tmp);
        if ($mime !== '' && strpos($mime, 'audio') !== 0 && strpos($mime, 'application/octet-stream') !== 0) {
            echo "<script>alert('文件内容不是有效的音频'); window.location.href='manage_music.php';</script>";
            exit();
        }
    }

    // 随机文件名，避免覆盖与畸形文件名
    $new_name = bin2hex(random_bytes(8)) . '.' . $ext;
    $target_file = $target_dir . $new_name;

    if (move_uploaded_file($tmp, $target_file)) {
        $musicPath = 'music/' . $new_name;

        $ins = $conn->prepare('INSERT INTO music (music_path) VALUES (?)');
        $ins->bind_param('s', $musicPath);
        $ins->execute();
        $ins->close();

        echo "<script>alert('音乐上传成功！'); window.location.href='manage_music.php';</script>";
        exit();
    }

    echo "<script>alert('上传失败'); window.location.href='manage_music.php';</script>";
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_music'])) {
    csrf_verify();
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
        <?= csrf_field() ?>
            <h3>上传音乐</h3>
            <div class="form-group">
                <label for="music">选择音乐文件 (MP3 或 WAV):</label>
                <input type="file" name="music" id="music" accept=".mp3,.wav" required>
            </div>
            <button type="submit" name="upload_music" class="btn btn-primary">上传音乐</button>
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
                    echo csrf_field();
                    echo "<input type='hidden' name='music_id' value='" . $row['id'] . "'>";
                    echo "<button type='submit' name='delete_music' class='btn btn-sm btn-danger'>删除</button>";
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
