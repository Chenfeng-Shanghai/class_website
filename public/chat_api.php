<?php
require_once __DIR__ . '/../app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (!file_exists(SQL_CONFIG)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '站点尚未安装'], JSON_UNESCAPED_UNICODE);
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => '请先登录'], JSON_UNESCAPED_UNICODE);
    exit;
}

$me = (string) $_SESSION['username'];

if (!chat_enabled()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => '聊天室已关闭'], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 拉取 ---------- */
if (!is_post()) {
    $since = (int) query('since', '0');
    $rows  = chat_fetch($since, 60);
    $out   = [];
    foreach ($rows as $r) {
        $out[] = [
            'id'      => (int) $r['id'],
            'user'    => (string) $r['username'],
            'content' => (string) $r['content'],
            'admin'   => (int) $r['is_admin'] === 1,
            'time'    => date('H:i', strtotime((string) $r['created_at'])),
        ];
    }
    echo json_encode(['ok' => true, 'messages' => $out, 'server_time' => date('H:i:s')], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 发送 ---------- */
csrf_verify();

try {
    $last = chat_last_sent_at($me);
    if ($last !== null && time() - strtotime($last) < 2) {
        throw new RuntimeException('发送太快了，歇一下再发');
    }

    $id = chat_send($me, (string) ($_POST['content'] ?? ''), user_is_admin($me));
    echo json_encode([
        'ok' => true,
        'message' => ['id' => $id, 'user' => $me, 'time' => date('H:i')],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
