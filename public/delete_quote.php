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
if (!is_post()) {
    redirect('class_quotes.php');
}

csrf_verify();

$me      = (string) $_SESSION['username'];
$quoteId = (int) post('quote_id');

if ($quoteId < 1) {
    flash('语录不存在。', 'error');
    redirect('class_quotes.php');
}

$stmt = $conn->prepare('SELECT author FROM quotes WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $quoteId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    flash('语录不存在。', 'error');
    redirect('class_quotes.php');
}

// 作者本人或管理员可删除
$isAdmin = false;
$q = $conn->prepare('SELECT is_admin FROM users WHERE username = ? LIMIT 1');
if ($q) {
    $q->bind_param('s', $me);
    $q->execute();
    $isAdmin = (int) (($q->get_result()->fetch_assoc()['is_admin'] ?? 0)) === 1;
    $q->close();
}

if ($row['author'] !== $me && !$isAdmin) {
    flash('只能删除自己的语录。', 'error');
    redirect('class_quotes.php');
}

$del = $conn->prepare('DELETE FROM quotes WHERE id = ?');
$del->bind_param('i', $quoteId);
$del->execute();
$del->close();

flash('语录已删除。');
redirect('class_quotes.php');
