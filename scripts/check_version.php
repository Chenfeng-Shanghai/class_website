<?php
/**
 * 版本号一致性检查
 * 用法：php scripts/check_version.php
 * 发布前跑一次，确保各处标题与 APP_VERSION 一致。
 */
$root = dirname(__DIR__);
require $root . '/app/version.php';

$expect = APP_VERSION;
$errors = [];

$checks = [
    'README.md'            => '/^# 班级网 ([\d.]+)/m',
    'docs/安装说明.md'     => '/^# 安装说明 · 班级网 ([\d.]+)/m',
    'CHANGELOG.md'         => '/^## ([\d.]+)$/m',
];

foreach ($checks as $file => $pattern) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        $errors[] = "$file 不存在";
        continue;
    }
    $text = (string) file_get_contents($path);
    if (!preg_match($pattern, $text, $m)) {
        $errors[] = "$file 里没找到版本号";
        continue;
    }
    if ($m[1] !== $expect) {
        $errors[] = sprintf('%s 写的是 %s，应为 %s', $file, $m[1], $expect);
    }
}

if ($errors) {
    echo "版本号不一致：\n";
    foreach ($errors as $e) {
        echo "  - $e\n";
    }
    exit(1);
}

echo "版本号一致：$expect\n";
