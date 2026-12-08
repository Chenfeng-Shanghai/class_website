<?php
/**
 * 作者信息完整性校验
 * ==================================================================
 * 本项目由「尘封雁归」（QQ 918559636）原创。
 * 使用、二次开发或分发时，必须保留后台侧栏底部的作者信息，
 * 不得删除、修改，也不得用样式覆盖隐藏。
 *
 * 校验两条：
 *   1) 常量 APP_ATTRIBUTION 必须与下方 REQUIRED 完全一致（防止改文案）；
 *   2) 后台页面最终输出里必须真的出现这段文字（防止删掉渲染那一行）。
 * 任意一条不满足，全站 HTML 页面都会被替换为提示页。
 *
 * 注意：PHP 源码对使用者完全可见，这是「删了会被发现」的约束，
 * 不是加密保护；真要删除的人仍可连同本文件一起改掉。
 * ==================================================================
 */

const ATTRIBUTION_REQUIRED = '尘封雁归出品 QQ918559636';

/** 当前实际使用的作者信息 */
function attribution_text(): string
{
    return defined('APP_ATTRIBUTION') ? (string) APP_ATTRIBUTION : '';
}

/** 作者信息是否完整 */
function attribution_ok(): bool
{
    return hash_equals(ATTRIBUTION_REQUIRED, attribution_text());
}

/**
 * 是否为后台请求
 * 用脚本路径判断，而不是依赖某个函数有没有被调用，
 * 这样即使有人删掉侧栏渲染，也仍然会被识别为后台。
 */
function attribution_is_admin_request(): bool
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (strpos($script, '/admin/') === false) {
        return false;
    }
    // 登录、退出页不渲染侧栏，不能要求它们出现作者信息
    $page = basename($script);
    return !in_array($page, ['login.php', 'logout.php'], true);
}

/** 作者信息被改动时显示的整页提示 */
function attribution_warning_page(): string
{
    $msg  = '请在恢复后台的作者信息代码，否则无法使用本项目';
    $safe = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');

    return '<!DOCTYPE html>' . "\n"
        . '<html lang="zh-CN"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . $safe . '</title>'
        . '<style>'
        . 'html,body{height:100%;margin:0}'
        . 'body{display:grid;place-items:center;background:#0f1117;color:#e6e8ee;'
        . 'font:16px/1.7 -apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;padding:24px}'
        . '.al-card{max-width:560px;padding:40px 36px;border-radius:22px;background:#171a23;'
        . 'border:1px solid #2a2f3d;box-shadow:0 30px 80px -40px #000;text-align:center}'
        . '.al-card h1{margin:0 0 18px;font-size:1.24rem;line-height:1.6;color:#ffb4a2;font-weight:650}'
        . '.al-card p{margin:8px 0;color:#9aa3b5;font-size:0.92rem}'
        . '.al-card strong{color:#e6e8ee;font-weight:600}'
        . '.al-card a{color:#8ab4ff;text-decoration:none}'
        . '.al-card a:hover{text-decoration:underline}'
        . '</style></head><body>'
        . '<div class="al-card">'
        . '<h1>' . $safe . '</h1>'
        . '<p>作者信息应保持为：<strong>' . htmlspecialchars(ATTRIBUTION_REQUIRED, ENT_QUOTES, 'UTF-8') . '</strong></p>'
        . '<p>请恢复后刷新本页。</p>'
        . '</div></body></html>';
}

/** 请求结束时校验，必要时整页替换 */
function attribution_shutdown_check(): void
{
    $html = '';
    while (ob_get_level() > 0) {
        $chunk = ob_get_clean();
        if ($chunk === false) {
            break;
        }
        $html = $chunk . $html;
    }

    if ($html === '') {
        return; // 重定向 / 空响应
    }

    // 非完整 HTML（JSON 接口、附件片段等）原样输出
    if (stripos($html, '<!DOCTYPE') === false) {
        echo $html;
        return;
    }

    $broken = !attribution_ok();

    // 后台页面里必须真的出现这段文字，否则视为被删除
    if (!$broken && attribution_is_admin_request() && strpos($html, ATTRIBUTION_REQUIRED) === false) {
        $broken = true;
    }

    echo $broken ? attribution_warning_page() : $html;
}
