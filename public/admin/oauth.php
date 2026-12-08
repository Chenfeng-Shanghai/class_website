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
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$suggestedHost = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
if (!filter_var($suggestedHost, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
    $suggestedHost = 'localhost';
}
$suggestedCallback = $scheme . '://' . $suggestedHost . '/connect.php';

if (is_post()) {
    csrf_verify();
    settings_save([
        'oauth_apiurl'   => post('apiurl'),
        'oauth_appid'    => post('appid'),
        'oauth_callback' => post('callback'),
    ]);
    // APPKEY 留空表示不修改，避免明文回显
    $appkey = (string) ($_POST['appkey'] ?? '');
    if ($appkey !== '') {
        settings_save(['oauth_appkey' => $appkey]);
    }
    flash('聚合登录配置已保存。');
    redirect('oauth.php');
}

$config = oauth_config();
$configured = oauth_is_configured($config);
?>
<?php admin_header('聚合登录'); ?>

<section class="panel">
    <h2 class="panel-title">
        彩虹聚合登录
        <?php if ($configured): ?>
            <span class="badge badge-ok">已配置</span>
        <?php else: ?>
            <span class="badge badge-warn">未配置</span>
        <?php endif ?>
    </h2>
    <p class="hint">
        密钥保存在数据库 <code>site_settings</code> 表，不会写进任何源码文件，也不会随仓库提交。
        未配置时，登录页的第三方登录入口会提示需要先完成配置。
    </p>

    <form method="post" class="form form-grid">
        <?= csrf_field() ?>
        <label class="field field-wide">
            <span>接口地址 apiurl</span>
            <input type="text" name="apiurl" value="<?= e($config['apiurl']) ?>" placeholder="https://你的聚合站点/">
        </label>
        <label class="field">
            <span>APPID</span>
            <input type="text" name="appid" value="<?= e($config['appid']) ?>">
        </label>
        <label class="field">
            <span>APPKEY（密钥）</span>
            <input type="password" name="appkey" value="" placeholder="<?= $config['appkey'] !== '' ? '已设置，留空则不修改' : '粘贴 APPKEY' ?>" autocomplete="new-password">
        </label>
        <label class="field field-wide">
            <span>回调地址 callback</span>
            <input type="text" name="callback" value="<?= e($config['callback']) ?>" placeholder="<?= e($suggestedCallback) ?>">
        </label>
        <p class="hint field-wide">
            推荐填写：<code><?= e($suggestedCallback) ?></code>
            —— 需与聚合后台登记的回调地址完全一致，否则授权后会报 state 不匹配。
        </p>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存配置</button>
            <a class="btn" href="../login.php" target="_blank" rel="noreferrer">去登录页验证</a>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">配置检查</h2>
    <ul class="check-list">
        <li class="<?= $config['apiurl'] !== '' ? 'is-ok' : 'is-bad' ?>">
            <span class="check-mark"><?= $config['apiurl'] !== '' ? '✓' : '✕' ?></span>接口地址已填写
        </li>
        <li class="<?= $config['appid'] !== '' ? 'is-ok' : 'is-bad' ?>">
            <span class="check-mark"><?= $config['appid'] !== '' ? '✓' : '✕' ?></span>APPID 已填写
        </li>
        <li class="<?= $config['appkey'] !== '' ? 'is-ok' : 'is-bad' ?>">
            <span class="check-mark"><?= $config['appkey'] !== '' ? '✓' : '✕' ?></span>APPKEY 已填写
        </li>
        <li class="<?= $config['callback'] !== '' ? 'is-ok' : 'is-bad' ?>">
            <span class="check-mark"><?= $config['callback'] !== '' ? '✓' : '✕' ?></span>回调地址已填写
        </li>
    </ul>
</section>

<?php admin_footer(); ?>
