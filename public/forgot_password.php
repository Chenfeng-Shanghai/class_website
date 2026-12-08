<?php
require_once __DIR__ . '/../app/bootstrap.php';
$contact = setting('contact');
?>
<?php page_open('找回密码', 'page-center'); ?>
<div class="auth-card">
    <p class="eyebrow">账号</p>
    <h1>找回密码</h1>
    <p class="auth-sub">本站不开放自助重置，请联系管理员处理。</p>

    <?php if ($contact !== ''): ?>
        <div class="contact-box">
            <span>管理员联系方式</span>
            <strong><?= e($contact) ?></strong>
        </div>
    <?php else: ?>
        <p class="hint">管理员还没有在后台填写联系方式。</p>
    <?php endif ?>

    <a class="btn btn-block" href="login.php">返回登录</a>
</div>
<?php page_close(); ?>
