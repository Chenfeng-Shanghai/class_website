<?php
require_once __DIR__ . '/../app/bootstrap.php';
/* ---------- 基础引入 ---------- */
session_boot();
if (!file_exists(SQL_CONFIG)) { header("Location: install.php"); exit(); }
require SQL_CONFIG;
ensure_schema($conn);
// 游客可浏览，不可上传
$is_guest_album = isset($_SESSION['is_guest']) && $_SESSION['is_guest'] === true;
if (!isset($_SESSION['username']) && !$is_guest_album) { header("Location: login.php"); exit(); }

/* ---------- 实时管理员身份 ---------- */
// 上传大小上限（后台可配，照片与视频分开）
$maxPhotoMb = max(1, (int) setting('upload_photo_max_mb', '15'));
$maxVideoMb = max(1, (int) setting('upload_video_max_mb', '100'));

/* =========================  上传处理  ========================= */


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if (!turnstile_verify_post()) {
        echo "<script>alert('人机验证未通过，请重试'); window.location.href='class_album.php';</script>";
        exit();
    }

    if ($is_guest_album) {
        echo "<script>alert('游客无权上传'); window.location.href='class_album.php';</script>";
        exit();
    }

    $target_dir = APP_UPLOADS . '/';
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        echo "<script>alert('请选择要上传的文件'); window.location.href='class_album.php';</script>";
        exit();
    }

    $tmp_path = $_FILES['file']['tmp_name'];
    $orig_ext = strtolower(pathinfo((string) $_FILES['file']['name'], PATHINFO_EXTENSION));

    $img_exts   = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $video_exts = ['mp4', 'mov', 'avi', 'wmv'];
    $is_img     = in_array($orig_ext, $img_exts, true);
    $is_video   = in_array($orig_ext, $video_exts, true);

    if (!$is_img && !$is_video) {
        echo "<script>alert('仅支持图片或视频文件'); window.location.href='class_album.php';</script>";
        exit();
    }

    // 图片必须真的是图片（读文件头，不信扩展名）
    if ($is_img && @getimagesize($tmp_path) === false) {
        echo "<script>alert('文件内容不是有效图片'); window.location.href='class_album.php';</script>";
        exit();
    }

    // 大小限制由后台设置决定
    $limit = $is_video ? $maxVideoMb * 1024 * 1024 : $maxPhotoMb * 1024 * 1024;
    if ((int) $_FILES['file']['size'] > $limit) {
        $mb = (int) ($limit / 1048576);
        echo "<script>alert('文件不能超过 {$mb}MB'); window.location.href='class_album.php';</script>";
        exit();
    }

    // 随机文件名，避免同名覆盖与畸形文件名
    $new_name    = bin2hex(random_bytes(8)) . '.' . $orig_ext;
    $target_file = $target_dir . $new_name;

    if (move_uploaded_file($tmp_path, $target_file)) {
        /* ===== 1. 服务器备份 ===== */
        $backup_dir = APP_BACKUP . '/photos/';
        if (!is_dir($backup_dir)) {
            mkdir($backup_dir, 0755, true);
        }
        @copy($target_file, $backup_dir . $new_name);

        /* ===== 2. 写数据库（预处理）===== */
        $caption = mb_substr(post('caption'), 0, 200);
        if ($caption === '') {
            $caption = '无描述';
        }
        $uploader = (string) $_SESSION['username'];

        $ins = $conn->prepare('INSERT INTO photos (photo_path, uploader, caption, upload_date) VALUES (?, ?, ?, NOW())');
        $ins->bind_param('sss', $new_name, $uploader, $caption);
        $ins->execute();
        $ins->close();

        /* ===== 3. 记日志 ===== */
        require_once APP_LIB . '/logger.php';
        log_upload_img($uploader, 'uploads/' . $new_name);

        echo "<script>alert('文件上传成功！'); window.location.href='class_album.php';</script>";
    } else {
        echo "<script>alert('上传失败'); window.location.href='class_album.php';</script>";
    }
    exit();
}

/* =========================  读取照片  ========================= */
$result = $conn->query("SELECT * FROM photos ORDER BY upload_date DESC");
$conn->close();
?>
<?php require APP_VIEWS . '/nav.php'; ?>
<?php page_open('班级相册', 'page-inner'); ?>
<?php echo nav_html(); ?>
<div class="album-container">
    <h2>班级相册</h2>
        </a>声明：本页面所有照片与视频如有纠纷由上传者负责，本站可以联系删除！</a>
        <br>
    <div class="upload-limits">
        上传上限：照片 <strong><?= (int) $maxPhotoMb ?> MB</strong>，视频 <strong><?= (int) $maxVideoMb ?> MB</strong>
    </div>
    <p class="upload-links">
        <a href="https://imagesplitter.vip/zh/image-compress#google_vignette">上传图片前点击此处进行压缩</a>
        <br>
        <a href="https://www.freeconvert.com/zh/video-compressor/download">上传视频前点击此处进行压缩</a>
    </p>

    <!-- 上传 -->
    <form action="class_album.php" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="file" name="file" id="file" accept="image/*,video/*" required>
        <input type="text" name="caption" placeholder="添加描述">
        <?= turnstile_widget() ?>
        <button type="submit" class="btn btn-primary">上传</button>
    </form>

    <!-- 展示 -->
    <div class="photo-gallery">
    <?php while ($row = $result->fetch_assoc()):
        $file_path = $row["photo_path"];
        $file_type = pathinfo($file_path, PATHINFO_EXTENSION);
        $isVideo   = in_array($file_type, ['mp4','avi','mov']);
    ?>
        <div class="photo-item" data-caption="<?=htmlspecialchars($row['caption'])?>" data-uploader="<?=htmlspecialchars($row['uploader'])?>">
            <?php if ($isVideo): ?>
                <video class="thumb" src="uploads/<?= e($file_path) ?>"></video>
            <?php else: ?>
                <img src="uploads/<?= e($file_path) ?>" alt="<?= e($row['caption']) ?>">
            <?php endif; ?>

            <div class="photo-info">
                <p class="photo-caption"><?=htmlspecialchars($row['caption'])?></p>
                <p class="photo-uploader">上传人: <?=htmlspecialchars($row['uploader'])?></p>
            </div>

            <?php if ($_SESSION['username'] === $row['uploader']): ?>
                <form action="delete_photo.php" method="post" style="margin-top:10px" data-confirm="确定删除这张照片？文件会一并删除。">
                    <?= csrf_field() ?>
                    <input type="hidden" name="photo_id" value="<?=$row['id']?>">
                    <button type="submit" class="btn btn-sm btn-danger">删除</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endwhile; ?>
    </div>
</div>

<!-- 通用模态框 -->
<div class="modal hidden" id="mediaModal">
    <span class="close-modal" id="closeModal">&times;</span>
    <div class="modal-content">
        <div id="mediaBox"></div>
        <div class="modal-caption" id="modalCaption"></div>
        <div class="modal-uploader" id="modalUploader"></div>
    </div>
</div>

<script>
/* 点击媒体弹出模态框 */
document.querySelectorAll('.photo-item').forEach(item=>{
    item.addEventListener('click',function(){
        const modal   = document.getElementById('mediaBox');
        const caption = this.dataset.caption;
        const uploader= this.dataset.uploader;
        const isVideo = this.querySelector('video');

        modal.innerHTML = '';   // 清空旧内容

        if(isVideo){
            const v = document.createElement('video');
            v.src = isVideo.src;
            v.className = 'modal-video';
            v.controls = true;
            v.autoplay = true;
            modal.appendChild(v);
        }else{
            const i = document.createElement('img');
            i.src = this.querySelector('img').src;
            i.className = 'modal-image';
            modal.appendChild(i);
        }

        document.getElementById('modalCaption').textContent = caption;
        document.getElementById('modalUploader').textContent = '上传人: ' + uploader;
        document.getElementById('mediaModal').classList.remove('hidden');
    });
});

/* 关闭模态框 */
document.getElementById('closeModal').onclick = () => 
    document.getElementById('mediaModal').classList.add('hidden');

window.onclick = e => {
    if(e.target === document.getElementById('mediaModal'))
        document.getElementById('mediaModal').classList.add('hidden');
};
</script><?php include APP_VIEWS . '/footer.php'; ?>
<?php page_close(); ?>
