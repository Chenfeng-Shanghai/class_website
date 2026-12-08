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

// 游客可浏览，不可发/改/删
$isGuest = isset($_SESSION['is_guest']) && $_SESSION['is_guest'] === true;
if (!isset($_SESSION['username']) && !$isGuest) {
    redirect('login.php');
}

$me = (string) ($_SESSION['username'] ?? '');
$isAdmin = false;
if ($me !== '') {
    $q = $conn->prepare('SELECT is_admin FROM users WHERE username = ? LIMIT 1');
    if ($q) {
        $q->bind_param('s', $me);
        $q->execute();
        $isAdmin = (int) (($q->get_result()->fetch_assoc()['is_admin'] ?? 0)) === 1;
        $q->close();
    }
}

/* ---------- 提交处理 ---------- */
if (is_post()) {
    $action = post('action', 'add');

    if ($isGuest) {
        flash('游客无权操作语录。', 'error');
        redirect('class_quotes.php');
    }

    if ($action === 'update_author') {
        csrf_verify();
        $quoteId  = (int) post('quote_id');
        $newAuthor = post('new_author');

        if ($newAuthor === '' || mb_strlen($newAuthor) > 50) {
            flash('作者名需为 1–50 个字符。', 'error');
            redirect('class_quotes.php');
        }

        $stmt = $conn->prepare('SELECT author FROM quotes WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $quoteId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            flash('语录不存在。', 'error');
        } elseif ($row['author'] !== $me && !$isAdmin) {
            flash('只能修改自己的语录。', 'error');
        } else {
            $up = $conn->prepare('UPDATE quotes SET author = ? WHERE id = ?');
            $up->bind_param('si', $newAuthor, $quoteId);
            $up->execute();
            $up->close();
            flash('作者已更新为「' . $newAuthor . '」。');
        }
        redirect('class_quotes.php');
    }

    /* 添加语录 */
    csrf_verify();
    $text = post('quote');
    if ($text === '') {
        flash('语录内容不能为空。', 'error');
        redirect('class_quotes.php');
    }

    $stmt = $conn->prepare('INSERT INTO quotes (quote, author, add_date) VALUES (?, ?, NOW())');
    $stmt->bind_param('ss', $text, $me);
    $stmt->execute();
    $stmt->close();

    require_once APP_LIB . '/logger.php';
    log_upload_quote($me, $text);

    flash('语录已发布。');
    redirect('class_quotes.php');
}

$result = $conn->query('SELECT * FROM quotes ORDER BY add_date DESC');
?>
<?php require APP_VIEWS . '/nav.php'; ?>
<?php page_open('班级语录', 'page-inner'); ?>
<?php echo nav_html(); ?>

<main class="page">
    <?= render_flashes() ?>

    <section class="card">
        <header class="card-head">
            <h1>班级语录</h1>
            <span class="badge"><?= $result ? $result->num_rows : 0 ?> 条</span>
        </header>

        <?php if (!$isGuest): ?>
            <form class="add-quote-form" action="class_quotes.php" method="post">
                <?= csrf_field() ?>
                <input type="text" name="quote" placeholder="分享一句语录…" maxlength="300" required>
                <button type="submit" class="btn btn-primary">发布</button>
            </form>
        <?php endif ?>
    </section>

    <div class="quotes-list">
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <?php
                $canEdit = $me !== '' && ($row['author'] === $me || $isAdmin);
                ?>
                <article class="quote-item">
                    <p class="quote-text"><?= e($row['quote']) ?></p>

                    <div class="quote-meta">
                        <span class="quote-author">—— <?= e($row['author']) ?></span>
                        <span class="quote-date"><?= e(date('Y-m-d', strtotime((string) $row['add_date']))) ?></span>
                    </div>

                    <?php if ($canEdit): ?>
                        <div class="quote-actions">
                            <details class="quote-edit">
                                <summary class="btn btn-sm">改作者</summary>
                                <form action="class_quotes.php" method="post" class="quote-edit-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_author">
                                    <input type="hidden" name="quote_id" value="<?= (int) $row['id'] ?>">
                                    <input type="text" name="new_author" value="<?= e($row['author']) ?>" maxlength="50" required>
                                    <button type="submit" class="btn btn-sm btn-primary">保存</button>
                                </form>
                            </details>

                            <form action="delete_quote.php" method="post"
                                  onsubmit="return confirm('确定删除这条语录？删除后不可恢复。')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="quote_id" value="<?= (int) $row['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">删除</button>
                            </form>
                        </div>
                    <?php endif ?>
                </article>
            <?php endwhile ?>
        <?php else: ?>
            <div class="empty-state">暂无语录，来分享第一句吧。</div>
        <?php endif ?>
    </div>
</main>

<?php include APP_VIEWS . '/footer.php'; ?>
<?php page_close(); ?>
