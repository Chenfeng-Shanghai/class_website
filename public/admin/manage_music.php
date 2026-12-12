<?php
require_once __DIR__ . '/../../app/bootstrap.php';
session_boot();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// 先把数据库接上，后面的设置保存与列表都要用
if (!file_exists(SQL_CONFIG)) {
    header('Location: ../install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);

// 保存音乐来源设置
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_music'])) {
    csrf_verify();

    $platform = post('music_platform') === 'qq' ? 'qq' : 'netease';
    $type     = post('music_api_type') === 'playlist' ? 'playlist' : 'top';
    $apiId    = preg_replace('/[^0-9]/', '', post('music_api_id'));
    if ($apiId === '') {
        $apiId = $platform === 'qq' ? '26' : '3778678';
    }
    settings_save([
        'music_source'      => post('music_source') === 'online' ? 'online' : 'local',
        'music_platform'    => $platform,
        'music_api_type'    => $type,
        'music_api_id'      => $apiId,
        'music_local_lyric' => post('music_local_lyric') === '1' ? '1' : '0',
    ]);
    flash('音乐设置已保存。');
    redirect('manage_music.php');
}

// 处理音乐上传
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_music'])) {
    csrf_verify();
    if (!turnstile_verify_post()) {
        echo "<script>alert('人机验证未通过，请重试'); window.location.href='manage_music.php';</script>";
        exit();
    }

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

$sql = "SELECT * FROM music";
$result = $conn->query($sql);

?>

<?php $currentMusic = settings_all(); ?>
<?php admin_header('背景音乐'); ?>

<section class="panel">
    <h2 class="panel-title">音乐来源</h2>
    <p class="hint">
        可选「本站文件」或「在线歌单」。在线歌单来自 XF 音乐接口，支持网易云音乐与 QQ 音乐，
        可播放榜单（热歌榜等）或任意公开歌单；播放器、歌单与歌词都由本站渲染。
    </p>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="save_music" value="1">
        <div class="form-grid">
            <label class="field">
                <span>音乐来源</span>
                <select name="music_source">
                    <option value="local"  <?= $currentMusic['music_source'] === 'online' ? '' : 'selected' ?>>本站上传的文件</option>
                    <option value="online" <?= $currentMusic['music_source'] === 'online' ? 'selected' : '' ?>>在线歌单</option>
                </select>
            </label>
            <label class="field">
                <span>音乐平台</span>
                <select name="music_platform" id="musicPlatform">
                    <?php foreach (online_music_platforms() as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= $currentMusic['music_platform'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        </div>
        <div class="form-grid">
            <label class="field">
                <span>歌单类型</span>
                <select name="music_api_type" id="musicType">
                    <option value="top" <?= $currentMusic['music_api_type'] === 'playlist' ? '' : 'selected' ?>>歌榜（热歌榜等）</option>
                    <option value="playlist" <?= $currentMusic['music_api_type'] === 'playlist' ? 'selected' : '' ?>>用户歌单</option>
                </select>
            </label>
            <label class="field">
                <span>歌单 / 榜单 ID</span>
                <input type="text" name="music_api_id" id="musicApiId" value="<?= e($currentMusic['music_api_id']) ?>"
                       placeholder="网易云：3778678，QQ：26">
            </label>
        </div>
        <label class="field field-check">
            <input type="checkbox" name="music_local_lyric" value="1" <?= $currentMusic['music_local_lyric'] === '1' ? 'checked' : '' ?>>
            <span>本站文件也自动匹配在线歌词</span>
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存音乐设置</button>
            <button type="button" class="btn" id="musicPreviewBtn">预览歌单</button>
        </div>
        <p class="hint" id="musicPreview">网易云热门榜单：3778678 热歌榜 · 19723756 飙升榜 · 2884035 原创榜 · 3779629 新歌榜；QQ 音乐：26 热歌榜。</p>
    </form>
</section>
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
            <?= turnstile_widget() ?>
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
<script>
(function () {
    var btn = document.getElementById('musicPreviewBtn');
    if (!btn) return;
    btn.addEventListener('click', function () {
        var out = document.getElementById('musicPreview');
        var p = document.getElementById('musicPlatform').value;
        var ty = document.getElementById('musicType').value;
        var id = document.getElementById('musicApiId').value.trim();
        out.textContent = '正在拉取…';
        fetch('../music_api.php?action=list&platform=' + encodeURIComponent(p) +
              '&type=' + encodeURIComponent(ty) + '&id=' + encodeURIComponent(id))
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) { out.textContent = '拉取失败：' + (d.error || '未知错误'); return; }
                if (!d.count) { out.textContent = '歌单为空，请检查平台与 ID。'; return; }
                var names = d.songs.slice(0, 5).map(function (s, i) {
                    return (i + 1) + '. ' + s.title + (s.artist ? ' - ' + s.artist : '');
                });
                out.textContent = '共 ' + d.count + ' 首：' + names.join('；') + (d.count > 5 ? ' …' : '');
            })
            .catch(function () { out.textContent = '拉取失败，请检查网络或接口。'; });
    });
})();
</script>
<?php admin_footer(); ?>
