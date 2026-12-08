<?php
require_once __DIR__ . '/../../app/bootstrap.php';
session_start();

// 销毁会话并清除所有 session 数据
session_unset();
session_destroy();

// 重定向到后台登录页面
header("Location: login.php");
exit();
?>
