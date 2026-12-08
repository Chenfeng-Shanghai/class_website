<?php
/**
 * 应用引导文件
 * ------------------------------------------------------------------
 * 定义全项目使用的路径常量。public/ 下每个入口文件的第一行都要
 * require 本文件，之后就可以用 SQL_CONFIG、APP_VIEWS 等常量定位资源，
 * 不再依赖「程序必须部署在网站根目录」这一前提。
 */

if (defined('APP_ROOT')) {
    return;
}

// 项目根目录（app/ 的上一级，即与 public/ 同级）
define('APP_ROOT', dirname(__DIR__));
// 应用代码目录
define('APP_PATH', __DIR__);
// 配置目录：sql.php（安装时生成，含数据库连接信息）
define('APP_CONFIG', __DIR__ . '/config');
// 类库与公共函数
define('APP_LIB', __DIR__ . '/lib');
// 模板片段（nav.php、footer.php）
define('APP_VIEWS', __DIR__ . '/views');
// 网站根目录（部署时应把 Web 根指向这里）
define('APP_PUBLIC', APP_ROOT . '/public');
// 用户上传：相册、背景音乐
define('APP_UPLOADS', APP_PUBLIC . '/uploads');
define('APP_MUSIC', APP_PUBLIC . '/music');
// 运行期数据：JSON 日志、照片备份（不对外暴露）
define('APP_DATA', APP_ROOT . '/data');
define('APP_BACKUP', APP_ROOT . '/backup');
// 安装程序生成的数据库配置文件
define('SQL_CONFIG', APP_CONFIG . '/sql.php');

// 公共库
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/settings.php';
require_once __DIR__ . '/lib/chat.php';
require_once __DIR__ . '/lib/attribution.php';
require_once __DIR__ . '/lib/upload.php';
require_once __DIR__ . '/lib/mailer.php';
require_once __DIR__ . '/lib/layout.php';

// 作者信息校验需要拿到最终输出，先做输出缓冲
ob_start();
register_shutdown_function('attribution_shutdown_check');
