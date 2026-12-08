<?php
/**
 * 在线聊天室
 */

/** 聊天室是否开启 */
function chat_enabled(): bool
{
    return setting('chat_enabled', '1') === '1';
}

/** 判断某个用户名是否为管理员 */
function user_is_admin(string $username): bool
{
    $db = db();
    if (!$db || $username === '') {
        return false;
    }
    $stmt = $db->prepare('SELECT is_admin FROM users WHERE username = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['is_admin'] ?? 0) === 1;
}

/**
 * 拉取消息
 * @param int $sinceId 大于该 ID 的消息；0 表示取最新一屏
 */
function chat_fetch(int $sinceId = 0, int $limit = 60): array
{
    $db = db();
    if (!$db) {
        return [];
    }
    $limit = max(1, min(200, $limit));

    if ($sinceId > 0) {
        $stmt = $db->prepare('SELECT id, username, content, is_admin, created_at FROM chat_messages WHERE id > ? ORDER BY id ASC LIMIT ?');
        $stmt->bind_param('ii', $sinceId, $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    $stmt = $db->prepare('SELECT id, username, content, is_admin, created_at FROM chat_messages ORDER BY id DESC LIMIT ?');
    $stmt->bind_param('i', $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return array_reverse($rows);
}

/** 发送消息，返回新消息 ID */
function chat_send(string $username, string $content, bool $isAdmin = false): int
{
    $db = db();
    if (!$db) {
        throw new RuntimeException('数据库不可用');
    }

    $content = trim($content);
    if ($content === '') {
        throw new RuntimeException('消息不能为空');
    }
    if (mb_strlen($content) > 500) {
        throw new RuntimeException('消息不能超过 500 字');
    }

    $flag = $isAdmin ? 1 : 0;
    $stmt = $db->prepare('INSERT INTO chat_messages (username, content, is_admin) VALUES (?, ?, ?)');
    $stmt->bind_param('ssi', $username, $content, $flag);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();
    return $id;
}

/** 删除消息 */
function chat_delete(int $id): void
{
    $db = db();
    if (!$db) {
        return;
    }
    $stmt = $db->prepare('DELETE FROM chat_messages WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
}

/** 最近一条消息时间，用于发送频率限制 */
function chat_last_sent_at(string $username): ?string
{
    $db = db();
    if (!$db) {
        return null;
    }
    $stmt = $db->prepare('SELECT created_at FROM chat_messages WHERE username = ? ORDER BY id DESC LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row['created_at'] ?? null;
}
