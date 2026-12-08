<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    redirect('install.php');
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['username'])) {
    redirect('login.php');
}
if (!chat_enabled()) {
    page_open('聊天室', 'page-inner');
    require APP_VIEWS . '/nav.php';
    echo nav_html();
    echo '<main class="page"><div class="empty-state">聊天室暂未开放。</div></main>';
    include APP_VIEWS . '/footer.php';
    page_close();
    exit;
}

$me    = (string) $_SESSION['username'];
$rows  = chat_fetch(0, 60);
$lastId = 0;
foreach ($rows as $r) {
    $lastId = max($lastId, (int) $r['id']);
}
?>
<?php require APP_VIEWS . '/nav.php'; ?>
<?php page_open('聊天室', 'page-inner'); ?>
<?php echo nav_html(); ?>

<main class="page">
    <section class="card chat-card">
        <header class="card-head">
            <h1>在线聊天室</h1>
            <span class="badge"><span id="chatOnline">在线</span></span>
        </header>

        <div class="chat-list" id="chatList">
            <?php if (!$rows): ?>
                <div class="empty-state" id="chatEmpty">还没有人说话，来打个招呼吧。</div>
            <?php endif ?>
            <?php foreach ($rows as $r): ?>
                <div class="chat-msg<?= (int) $r['is_admin'] === 1 ? ' is-admin' : '' ?>" data-id="<?= (int) $r['id'] ?>">
                    <div class="chat-head">
                        <span class="chat-user"><?= e($r['username']) ?></span>
                        <?php if ((int) $r['is_admin'] === 1): ?>
                            <span class="chat-admin-badge">管理员</span>
                        <?php endif ?>
                        <span class="chat-time"><?= e(date('H:i', strtotime((string) $r['created_at']))) ?></span>
                    </div>
                    <div class="chat-text"><?= e($r['content']) ?></div>
                </div>
            <?php endforeach ?>
        </div>

        <form class="chat-form" id="chatForm" method="post" action="chat_api.php">
            <?= csrf_field() ?>
            <input type="text" name="content" id="chatInput" maxlength="500"
                   placeholder="说点什么…" autocomplete="off" required>
            <button type="submit" class="btn btn-primary">发送</button>
        </form>
    </section>
</main>

<script>
(function () {
    var list = document.getElementById('chatList');
    var form = document.getElementById('chatForm');
    var input = document.getElementById('chatInput');
    var csrf = form.querySelector('input[name="_csrf"]').value;
    var lastId = <?= (int) $lastId ?>;
    var me = <?= json_encode($me, JSON_UNESCAPED_UNICODE) ?>;

    function nearBottom() {
        return list.scrollHeight - list.scrollTop - list.clientHeight < 90;
    }
    function scrollBottom() { list.scrollTop = list.scrollHeight; }

    function append(m) {
        var empty = document.getElementById('chatEmpty');
        if (empty) empty.remove();

        var wrap = document.createElement('div');
        wrap.className = 'chat-msg' + (m.admin ? ' is-admin' : '');
        wrap.dataset.id = m.id;

        var head = document.createElement('div');
        head.className = 'chat-head';

        var user = document.createElement('span');
        user.className = 'chat-user';
        user.textContent = m.user;
        head.appendChild(user);

        if (m.admin) {
            var badge = document.createElement('span');
            badge.className = 'chat-admin-badge';
            badge.textContent = '管理员';
            head.appendChild(badge);
        }

        var time = document.createElement('span');
        time.className = 'chat-time';
        time.textContent = m.time;
        head.appendChild(time);

        var text = document.createElement('div');
        text.className = 'chat-text';
        text.textContent = m.content;

        wrap.appendChild(head);
        wrap.appendChild(text);
        list.appendChild(wrap);
    }

    async function poll() {
        try {
            var r = await fetch('chat_api.php?since=' + lastId, { headers: { 'Accept': 'application/json' } });
            var d = await r.json();
            if (d.ok && d.messages && d.messages.length) {
                var stick = nearBottom();
                d.messages.forEach(function (m) {
                    append(m);
                    lastId = Math.max(lastId, m.id);
                });
                if (stick) scrollBottom();
            }
        } catch (e) {}
        setTimeout(poll, 3000);
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        var content = input.value.trim();
        if (!content) return;
        input.disabled = true;
        try {
            var body = new FormData();
            body.append('_csrf', csrf);
            body.append('content', content);
            var r = await fetch('chat_api.php', { method: 'POST', body: body });
            var d = await r.json();
            if (d.ok) {
                input.value = '';
                var stick = nearBottom();
                if (d.message) { append(Object.assign({ content: content }, d.message)); lastId = Math.max(lastId, d.message.id); }
                if (stick) scrollBottom();
            } else {
                alert(d.error || '发送失败');
            }
        } catch (err) {
            alert('发送失败，请检查网络');
        }
        input.disabled = false;
        input.focus();
    });

    scrollBottom();
    setTimeout(poll, 1500);
})();
</script>

<?php include APP_VIEWS . '/footer.php'; ?>
<?php page_close(); ?>
