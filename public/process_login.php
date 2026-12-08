<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!is_post()) {
    redirect('login.php');
}

$username = post('username');
$password = (string) ($_POST['password'] ?? '');

if ($username === '' || $password === '') {
    redirect('login.php?error=invalid');
}

$stmt = $conn->prepare('SELECT id, username, password FROM users WHERE username = ? AND is_banned = 0 LIMIT 1');
if (!$stmt) {
    redirect('login.php?error=server');
}
$stmt->bind_param('s', $username);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    redirect('login.php?error=banned');
}

[$ok, $needsRehash] = pw_check($password, (string) $row['password']);
if (!$ok) {
    redirect('login.php?error=invalid');
}

// 旧明文密码：登录成功后自动升级为哈希
if ($needsRehash) {
    pw_upgrade($conn, (string) $row['username'], $password);
}

session_regenerate_id(true);
$_SESSION['username'] = (string) $row['username'];
$_SESSION['user_id']  = (int) $row['id'];
unset($_SESSION['is_guest']);

$conn->close();
redirect('index.php');
