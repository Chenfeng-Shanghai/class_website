<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_start();

if (!file_exists(SQL_CONFIG)) {
    header("Location: install.php");
    exit();
}
require SQL_CONFIG;
ensure_schema($conn);

// 设置时区为北京时间
date_default_timezone_set('Asia/Shanghai');

// 查询最新大事件
$eventSql = "SELECT event_description, event_date FROM big_events ORDER BY id DESC LIMIT 1";
$eventResult = $conn->query($eventSql);
$event = $eventResult->num_rows > 0 ? $eventResult->fetch_assoc() : null;

$conn->close();

// 返回JSON格式的事件数据
header('Content-Type: application/json');
echo json_encode([
    "event_name" => $event ? $event['event_description'] : "未设置事件",
    "event_date" => $event ? $event['event_date'] : "2025-12-31"
]);
?>
