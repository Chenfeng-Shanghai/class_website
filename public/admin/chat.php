<?php
require_once __DIR__ . '/../../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    redirect('../install.php');
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['admin_logged_in'])) {
    redirect('login.php');
}

$adminName = (string) ($_SESSION['admin_username'] ?? 'admin');

if (is_post()) {
    csrf_verify();
    $action = post('action');

    try {
        if ($action === 'send') {
            chat_send($adminName, (string) post('content'), true);
            flash('已以管理员身份发送。');
        } elseif ($action === 'delete') {
            chat_delete((int) post('id'));
            flash('消息已删除。');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('chat.php');
}

$rows = chat_fetch(0, 100);
?>
<?php admin_header('聊天室'); ?>

<section class="panel">
    <h2 class="panel-title">以管理员身份发言</h2>
    <p class="hint">发出的消息在聊天室里会带橙色「管理员」标识，并高亮显示。</p>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="send">
        <label class="field">
            <span>消息内容</span>
            <input type="text" name="content" maxlength="500" placeholder="例如：今晚 8 点线上班会，请准时参加" required>
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">发送</button>
            <a class="btn" href="../chat.php" target="_blank" rel="noreferrer">打开聊天室</a>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">最近消息 <span class="badge"><?= count($rows) ?> 条</span></h2>

    <div class="chat-list chat-list-admin">
        <?php if (!$rows): ?>
            <div class="empty-state">还没有消息</div>
        <?php endif ?>
        <?php foreach ($rows as $r): ?>
            <div class="chat-msg<?= (int) $r['is_admin'] === 1 ? ' is-admin' : '' ?>">
                <div class="chat-head">
                    <span class="chat-user"><?= e($r['username']) ?></span>
                    <?php if ((int) $r['is_admin'] === 1): ?>
                        <span class="chat-admin-badge">管理员</span>
                    <?php endif ?>
                    <span class="chat-time"><?= e(date('m-d H:i', strtotime((string) $r['created_at']))) ?></span>
                    <form method="post" style="margin-left:auto"
                          onsubmit="return confirm('删除这条消息？')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">删除</button>
                    </form>
                </div>
                <div class="chat-text"><?= e($r['content']) ?></div>
            </div>
        <?php endforeach ?>
    </div>
</section>

<?php admin_footer(); ?>
