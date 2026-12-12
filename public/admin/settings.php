<?php
require_once __DIR__ . '/../../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: ../install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_boot();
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
        } elseif ($action === 'save_turnstile') {
            settings_save([
                'turnstile_enabled'  => post('turnstile_enabled') === '1' ? '1' : '0',
                'turnstile_site_key' => trim(post('turnstile_site_key')),
            ]);
            // 密钥留空表示不修改
            $secret = (string) ($_POST['turnstile_secret'] ?? '');
            if ($secret !== '') {
                settings_save(['turnstile_secret' => $secret]);
            }
            flash('人机验证设置已保存。');
        } elseif ($action === 'save_upload') {
            settings_save([
                'upload_photo_max_mb' => (string) max(1, min(500, (int) post('upload_photo_max_mb', '15'))),
                'upload_video_max_mb' => (string) max(1, min(2000, (int) post('upload_video_max_mb', '100'))),
            ]);
            flash('上传限制已保存。');
        } elseif ($action === 'save_theme') {
            settings_save(['ui_theme' => post('ui_theme') === 'apple' ? 'apple' : 'default']);
            flash('界面风格已保存。');
        } elseif ($action === 'save_chat') {
            settings_save(['chat_enabled' => post('chat_enabled') === '1' ? '1' : '0']);
            flash('聊天室设置已保存。');
        } elseif ($action === 'save_reg') {
            settings_save([
                'reg_enabled' => post('reg_enabled') === '1' ? '1' : '0',
                'reg_email'   => post('reg_email') === '1' ? '1' : '0',
                'reg_oauth'   => post('reg_oauth') === '1' ? '1' : '0',
            ]);
            flash('注册设置已保存。');
        } elseif ($action === 'save_mail') {
            settings_save([
                'smtp_enabled'    => post('smtp_enabled') === '1' ? '1' : '0',
                'smtp_host'       => post('smtp_host'),
                'smtp_port'       => (string) max(1, (int) post('smtp_port', '465')),
                'smtp_secure'     => in_array(post('smtp_secure'), ['ssl', 'tls', 'none'], true) ? post('smtp_secure') : 'ssl',
                'smtp_user'       => post('smtp_user'),
                'smtp_from_email' => post('smtp_from_email'),
                'smtp_from_name'  => post('smtp_from_name'),
                'reset_enabled'   => post('reset_enabled') === '1' ? '1' : '0',
                'reset_ttl'       => (string) max(5, (int) post('reset_ttl', '30')),
            ]);
            // 密码单独处理：留空表示不修改
            $pass = (string) ($_POST['smtp_pass'] ?? '');
            if ($pass !== '') {
                settings_save(['smtp_pass' => $pass]);
            }
            flash('邮件设置已保存。');
        } elseif ($action === 'test_mail') {
            $to = post('test_to');
            try {
                smtp_send($to, '邮件配置测试', mail_html('配置成功', '<p>如果你收到这封邮件，说明 SMTP 配置可用。</p>'));
                flash('测试邮件已发送到 ' . $to);
            } catch (Throwable $e) {
                flash('发送失败：' . $e->getMessage(), 'error');
            }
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
            <input type="text" name="site_tagline" value="<?= e($current['site_tagline']) ?>" placeholder="显示在导航栏站点名下方，可用 {version} 表示当前版本号">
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
    <h2 class="panel-title">人机验证</h2>
    <p class="hint">
        使用 Cloudflare Turnstile，免费且无需用户点击图形码。到
        <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noreferrer">Cloudflare 控制台 → Turnstile</a>
        添加站点后，把「站点密钥」和「密钥」填到这里即可启用。启用后覆盖：
        前台登录、后台登录、邮箱注册、相册上传、背景音乐上传。
    </p>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_turnstile">
        <label class="field field-check">
            <input type="checkbox" name="turnstile_enabled" value="1" <?= $current['turnstile_enabled'] === '1' ? 'checked' : '' ?>>
            <span>开启人机验证</span>
        </label>
        <div class="form-grid">
            <label class="field">
                <span>站点密钥（Site Key）</span>
                <input type="text" name="turnstile_site_key" value="<?= e($current['turnstile_site_key']) ?>"
                       placeholder="0x4AAAAAAA..." autocomplete="off">
            </label>
            <label class="field">
                <span>密钥（Secret Key）</span>
                <input type="password" name="turnstile_secret" value=""
                       placeholder="<?= $current['turnstile_secret'] !== '' ? '已设置，留空则不修改' : '粘贴 Secret Key' ?>"
                       autocomplete="new-password">
            </label>
        </div>
        <p class="hint">
            当前状态：<?= turnstile_enabled() ? '<strong>已启用</strong>' : '未启用（缺少密钥或未开启开关）' ?>
        </p>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存人机验证设置</button>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">上传限制</h2>
    <p class="hint">相册上传的单文件大小上限，照片与视频分别设置。留空或超范围会按默认值处理。</p>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_upload">
        <div class="form-grid">
            <label class="field">
                <span>照片上限（MB）</span>
                <input type="number" name="upload_photo_max_mb" min="1" max="500"
                       value="<?= (int) $current['upload_photo_max_mb'] ?>">
            </label>
            <label class="field">
                <span>视频上限（MB）</span>
                <input type="number" name="upload_video_max_mb" min="1" max="2000"
                       value="<?= (int) $current['upload_video_max_mb'] ?>">
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存上传限制</button>
            <a class="btn" href="../class_album.php" target="_blank" rel="noreferrer">查看相册页</a>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">界面风格</h2>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_theme">
        <label class="field">
            <span>圆角风格</span>
            <select name="ui_theme">
                <option value="default" <?= $current['ui_theme'] === 'apple' ? '' : 'selected' ?>>默认（标准圆角）</option>
                <option value="apple" <?= $current['ui_theme'] === 'apple' ? 'selected' : '' ?>>苹果风格（连续圆角 / 超椭圆）</option>
            </select>
        </label>
        <p class="hint">
            苹果风格会把全站圆角换成 iOS 那种「连续曲率」超椭圆，并整体放大圆角与阴影；
            浏览器不支持 <code>corner-shape</code> 时会自动回退为普通圆角，不会错版。
        </p>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存风格</button>
            <a class="btn" href="../index.php" target="_blank" rel="noreferrer">预览站点</a>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">在线聊天室</h2>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_chat">
        <label class="field field-check">
            <input type="checkbox" name="chat_enabled" value="1" <?= $current['chat_enabled'] === '1' ? 'checked' : '' ?>>
            <span>开启聊天室（关闭后前台入口与接口同时停用）</span>
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存</button>
            <a class="btn" href="../chat.php" target="_blank" rel="noreferrer">打开聊天室</a>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">注册设置</h2>
    <p class="hint">关闭总开关后，前台不再显示注册入口；已注册用户不受影响。</p>

    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_reg">

        <label class="field field-check">
            <input type="checkbox" name="reg_enabled" value="1" <?= $current['reg_enabled'] === '1' ? 'checked' : '' ?>>
            <span>开放注册（总开关）</span>
        </label>
        <label class="field field-check">
            <input type="checkbox" name="reg_email" value="1" <?= $current['reg_email'] === '1' ? 'checked' : '' ?>
                <?= smtp_ready() ? '' : 'disabled' ?>>
            <span>允许邮箱验证码注册<?= smtp_ready() ? '' : '（需先在下方配置 SMTP）' ?></span>
        </label>
        <label class="field field-check">
            <input type="checkbox" name="reg_oauth" value="1" <?= $current['reg_oauth'] === '1' ? 'checked' : '' ?>
                <?= oauth_is_configured() ? '' : 'disabled' ?>>
            <span>允许第三方账号一键注册<?= oauth_is_configured() ? '' : '（需先配置聚合登录）' ?></span>
        </label>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存注册设置</button>
            <a class="btn" href="../register.php" target="_blank" rel="noreferrer">预览注册页</a>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">邮件设置（SMTP）</h2>
    <p class="hint">
        用于「忘记密码」发送重置链接。登录用户名与发件地址是两个独立参数：
        很多邮箱要求用账号名登录、但发件地址必须写成完整邮箱，两者不同时才需要分开填。
    </p>

    <form method="post" class="form form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_mail">

        <label class="field field-check field-wide">
            <input type="checkbox" name="smtp_enabled" value="1" <?= $current['smtp_enabled'] === '1' ? 'checked' : '' ?>>
            <span>启用邮件发送</span>
        </label>

        <label class="field">
            <span>SMTP 服务器</span>
            <input type="text" name="smtp_host" value="<?= e($current['smtp_host']) ?>" placeholder="smtp.example.com">
        </label>
        <label class="field">
            <span>端口</span>
            <input type="number" name="smtp_port" value="<?= e($current['smtp_port']) ?>" placeholder="465">
        </label>
        <label class="field">
            <span>加密方式</span>
            <select name="smtp_secure">
                <?php foreach (['ssl' => 'SSL（常用 465）', 'tls' => 'STARTTLS（常用 587）', 'none' => '不加密（25）'] as $val => $label): ?>
                    <option value="<?= e($val) ?>" <?= $current['smtp_secure'] === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label class="field">
            <span>登录用户名</span>
            <input type="text" name="smtp_user" value="<?= e($current['smtp_user']) ?>" placeholder="noreply@example.com">
        </label>
        <label class="field">
            <span>登录密码</span>
            <input type="password" name="smtp_pass" value="" autocomplete="new-password"
                   placeholder="<?= $current['smtp_pass'] !== '' ? '已设置，留空表示不修改' : '邮箱授权码或密码' ?>">
        </label>
        <label class="field">
            <span>发件邮箱地址</span>
            <input type="email" name="smtp_from_email" value="<?= e($current['smtp_from_email']) ?>" placeholder="noreply@example.com">
        </label>
        <label class="field">
            <span>发件人显示名</span>
            <input type="text" name="smtp_from_name" value="<?= e($current['smtp_from_name']) ?>" placeholder="留空则用站点名称">
        </label>

        <label class="field field-check">
            <input type="checkbox" name="reset_enabled" value="1" <?= $current['reset_enabled'] === '1' ? 'checked' : '' ?>>
            <span>开启「忘记密码」自助重置</span>
        </label>
        <label class="field">
            <span>重置链接有效期（分钟）</span>
            <input type="number" name="reset_ttl" value="<?= e($current['reset_ttl']) ?>" min="5" max="1440">
        </label>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存邮件设置</button>
        </div>
    </form>

    <hr style="border:none;border-top:1px solid var(--border);margin:22px 0">

    <form method="post" class="form form-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_mail">
        <input type="email" name="test_to" placeholder="收件邮箱，用于测试" required>
        <button type="submit" class="btn btn-sm">发送测试邮件</button>
    </form>
</section>

<?php admin_footer(); ?>
