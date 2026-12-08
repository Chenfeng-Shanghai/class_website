<?php
require_once __DIR__ . '/../../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: ../install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['admin_logged_in'])) {
    redirect('login.php');
}

$current = settings_all();

if (is_post()) {
    csrf_verify();
    $action = post('action');

    try {
        if ($action === 'save_site') {
            settings_save([
                'site_name'    => post('site_name', '班级网'),
                'site_tagline' => post('site_tagline'),
                'footer_text'  => post('footer_text'),
                'contact'      => post('contact'),
                'icp'          => post('icp'),
                'home_notice'  => post('home_notice'),
            ]);
            flash('站点信息已保存。');
        } elseif ($action === 'upload_logo') {
            $path = upload_image('logo', 'logo');
            if ($path !== null) {
                delete_uploaded($current['site_logo']);
                settings_save(['site_logo' => $path]);
                flash('Logo 已更新。');
            } else {
                flash('没有选择文件。', 'error');
            }
        } elseif ($action === 'remove_logo') {
            delete_uploaded($current['site_logo']);
            settings_save(['site_logo' => '']);
            flash('Logo 已移除。');
        } elseif ($action === 'save_music') {
            $url = post('bg_music');
            $uploaded = upload_audio('bg_music_file');
            if ($uploaded !== null) {
                $url = $uploaded;
            }
            settings_save(['bg_music' => $url]);
            flash('背景音乐已保存。');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'error');
    }

    redirect('settings.php');
}

admin_header('站点设置', '<a class="btn btn-sm" href="../index.php" target="_blank" rel="noreferrer">查看站点</a>');
?>

<section class="panel">
    <h2 class="panel-title">基本信息</h2>
    <form method="post" class="form form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_site">
        <label class="field">
            <span>站点名称</span>
            <input type="text" name="site_name" value="<?= e($current['site_name']) ?>" required>
        </label>
        <label class="field">
            <span>站点副标题</span>
            <input type="text" name="site_tagline" value="<?= e($current['site_tagline']) ?>" placeholder="显示在导航栏站点名下方">
        </label>
        <label class="field field-wide">
            <span>首页公告条（留空则不显示）</span>
            <input type="text" name="home_notice" value="<?= e($current['home_notice']) ?>" placeholder="例如：本周五下午第三节课后班级大扫除">
        </label>
        <label class="field">
            <span>联系方式（找回密码页显示）</span>
            <input type="text" name="contact" value="<?= e($current['contact']) ?>" placeholder="QQ / 微信 / 邮箱">
        </label>
        <label class="field">
            <span>备案号</span>
            <input type="text" name="icp" value="<?= e($current['icp']) ?>" placeholder="例如：沪ICP备00000000号">
        </label>
        <label class="field field-wide">
            <span>页脚文字</span>
            <input type="text" name="footer_text" value="<?= e($current['footer_text']) ?>" placeholder="留空自动使用「© 年份 站点名称」">
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存基本信息</button>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">站点 Logo</h2>
    <div class="logo-editor">
        <div class="logo-preview">
            <?php if ($current['site_logo'] !== ''): ?>
                <img src="../<?= e($current['site_logo']) ?>" alt="当前 Logo">
            <?php else: ?>
                <span class="logo-placeholder"><?= e(mb_substr($current['site_name'], 0, 1)) ?></span>
            <?php endif ?>
        </div>
        <div class="logo-controls">
            <form method="post" enctype="multipart/form-data" class="form form-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload_logo">
                <input type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp" required>
                <button type="submit" class="btn btn-primary btn-sm">上传 Logo</button>
            </form>
            <?php if ($current['site_logo'] !== ''): ?>
                <form method="post" class="form form-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="remove_logo">
                    <button type="submit" class="btn btn-ghost btn-sm">移除当前 Logo</button>
                </form>
            <?php endif ?>
            <p class="hint">建议正方形 PNG，尺寸 128×128 以上，不超过 3 MB。留空时用站点名首字代替。</p>
        </div>
    </div>
</section>

<section class="panel">
    <h2 class="panel-title">背景音乐</h2>
    <form method="post" enctype="multipart/form-data" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_music">
        <label class="field">
            <span>音乐地址</span>
            <input type="text" name="bg_music" value="<?= e($current['bg_music']) ?>" placeholder="可填外链 https://… 或已上传文件的路径">
        </label>
        <label class="field">
            <span>或上传新音频（会覆盖上面的地址）</span>
            <input type="file" name="bg_music_file" accept="audio/mpeg,audio/wav,audio/ogg,audio/mp4">
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存背景音乐</button>
        </div>
    </form>
</section>

<?php admin_footer(); ?>
