<?php
require_once __DIR__ . '/../../app/bootstrap.php';
session_start();

if (!file_exists(SQL_CONFIG)) {
    header("Location: ../install.php");
    exit();
}
require SQL_CONFIG;
ensure_schema($conn);

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// 修改作者
if (is_post() && isset($_POST['update_quote_author'])) {
    csrf_verify();
    $quoteId   = (int) post('quote_id');
    $newAuthor = post('new_author');

    if ($newAuthor === '' || mb_strlen($newAuthor) > 50) {
        flash('作者名需为 1–50 个字符。', 'error');
    } else {
        $stmt = $conn->prepare('UPDATE quotes SET author = ? WHERE id = ?');
        $stmt->bind_param('si', $newAuthor, $quoteId);
        $stmt->execute();
        $stmt->close();
        flash('作者已更新为「' . $newAuthor . '」。');
    }
    redirect('manage_quotes.php');
}

// 删除语录
if (is_post() && isset($_POST['delete_quote'])) {
    csrf_verify();
    $quoteId = (int) post('quote_id');
    $stmt = $conn->prepare('DELETE FROM quotes WHERE id = ?');
    $stmt->bind_param('i', $quoteId);
    $stmt->execute();
    $stmt->close();
    flash('语录已删除。');
    redirect('manage_quotes.php');
}

// 获取所有语录
$sql = "SELECT * FROM quotes ORDER BY add_date DESC";
$result = $conn->query($sql);

?>

<?php admin_header('语录管理'); ?>
<div class="admin-container">

        <div class="back-to-dashboard">
            <a href="index.php">返回后台首页</a>
        </div>

        <h2>管理班级语录</h2>

        <div class="quotes-list">
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <article class="quote-item">
                        <p class="quote-text"><?= e($row['quote']) ?></p>
                        <div class="quote-meta">
                            <span class="quote-author">—— <?= e($row['author']) ?></span>
                            <span class="quote-date"><?= e(date('Y-m-d H:i', strtotime((string) $row['add_date']))) ?></span>
                        </div>
                        <div class="quote-actions">
                            <form action="" method="post" class="quote-edit-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="quote_id" value="<?= (int) $row['id'] ?>">
                                <input type="text" name="new_author" value="<?= e($row['author']) ?>" maxlength="50" required>
                                <button type="submit" name="update_quote_author" class="btn btn-sm btn-primary">保存作者</button>
                            </form>
                            <form action="" method="post" onsubmit="return confirm('确定删除这条语录？')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="quote_id" value="<?= (int) $row['id'] ?>">
                                <button type="submit" name="delete_quote" class="btn btn-sm btn-danger">删除</button>
                            </form>
                        </div>
                    </article>
                <?php endwhile ?>
            <?php else: ?>
                <div class="empty-state">暂无语录</div>
            <?php endif ?>
        </div>
    </div>
<?php admin_footer(); ?>
