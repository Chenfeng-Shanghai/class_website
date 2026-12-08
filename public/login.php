<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_start();

// 检查数据库连接文件是否存在
if (!file_exists(SQL_CONFIG)) {
    header("Location: install.php");
    exit();
}

// 引入数据库连接
require SQL_CONFIG;
ensure_schema($conn);

// 检查数据库连接
if ($conn->connect_error) {
    die("数据库连接失败: " . $conn->connect_error);
}

// 检查是否有待绑定的第三方账号
$pending_bind_notice = '';
if (isset($_SESSION['oauth_pending_bind']) && $_SESSION['oauth_pending_bind'] && isset($_SESSION['oauth_callback_data'])) {
    $oauth_data = $_SESSION['oauth_callback_data'];
    $oauth_type = $oauth_data['type'];
    
    $platform_names = [
        'qq' => 'QQ',
        'wx' => '微信',
        'alipay' => '支付宝',
        'sina' => '微博'
    ];
    
    $platform_name = isset($platform_names[$oauth_type]) ? $platform_names[$oauth_type] : '第三方';
    
    $pending_bind_notice = "请登录您的账号来绑定" . $platform_name . 
        "账号 (" . htmlspecialchars($oauth_data['nickname'] ?: '未知用户') . ")";
}


// 游客登录处理
if (isset($_GET['guest'])) {
    $_SESSION['is_guest'] = true;
    $_SESSION['guest_login_time'] = date('Y-m-d H:i:s');
    // 记录游客登录日志
    if (file_exists(APP_LIB . '/logger.php')) {
        require_once APP_LIB . '/logger.php';
        if (function_exists('log_login')) {
            log_login('游客');
        }
    }
    header("Location: index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    // 验证输入
    if (empty($username) || empty($password)) {
        $error = "用户名和密码不能为空";
    } else {
        $sql = "SELECT * FROM users WHERE username = ? AND is_banned = 0";
        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            $error = "数据库查询准备失败: " . $conn->error;
        } else {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                [$pwOk, $pwNeedsUpgrade] = pw_check((string) $password, (string) $row['password']);
                if ($pwOk) {
                    if ($pwNeedsUpgrade) {
                        pw_upgrade($conn, (string) $row['username'], (string) $password);
                    }
                    session_regenerate_id(true);
                    $_SESSION['username'] = $username;
                    $_SESSION['user_id'] = $row['id'];
                    unset($_SESSION['is_guest']);
                    
                    // 检查是否有待绑定的第三方账号
                    if (isset($_SESSION['oauth_pending_bind']) && $_SESSION['oauth_pending_bind'] && isset($_SESSION['oauth_callback_data'])) {
                        $oauth_data = $_SESSION['oauth_callback_data'];
                        $oauth_type = $oauth_data['type'];
                        
                        // 检查是否已绑定过同类型的账号
                        $check_bind_sql = "SELECT id FROM user_bindings WHERE user_id = ? AND oauth_type = ?";
                        $check_bind_stmt = $conn->prepare($check_bind_sql);
                        
                        if ($check_bind_stmt) {
                            $check_bind_stmt->bind_param("is", $row['id'], $oauth_type);
                            $check_bind_stmt->execute();
                            $check_bind_result = $check_bind_stmt->get_result();
                            
                            if ($check_bind_result->num_rows > 0) {
                                // 已绑定过同类型，更新信息
                                $update_sql = "UPDATE user_bindings SET social_uid = ?, access_token = ?, nickname = ?, avatar = ? 
                                              WHERE user_id = ? AND oauth_type = ?";
                                $update_stmt = $conn->prepare($update_sql);
                                if ($update_stmt) {
                                    $nickname = $oauth_data['nickname'];
                                    $faceimg = $oauth_data['faceimg'];
                                    
                                    $update_stmt->bind_param("ssssis", 
                                        $oauth_data['social_uid'], 
                                        $oauth_data['access_token'],
                                        $nickname,
                                        $faceimg,
                                        $row['id'],
                                        $oauth_type
                                    );
                                    $update_stmt->execute();
                                    $update_stmt->close();
                                }
                            } else {
                                // 绑定新账号
                                $insert_sql = "INSERT INTO user_bindings (user_id, social_uid, oauth_type, access_token, nickname, avatar, create_time) 
                                              VALUES (?, ?, ?, ?, ?, ?, NOW())";
                                $insert_stmt = $conn->prepare($insert_sql);
                                if ($insert_stmt) {
                                    $nickname = $oauth_data['nickname'];
                                    $faceimg = $oauth_data['faceimg'];
                                    
                                    $insert_stmt->bind_param("isssss", 
                                        $row['id'], 
                                        $oauth_data['social_uid'], 
                                        $oauth_type, 
                                        $oauth_data['access_token'],
                                        $nickname,
                                        $faceimg
                                    );
                                    
                                    if ($insert_stmt->execute()) {
                                        // 绑定成功
                                        $insert_stmt->close();
                                    }
                                }
                            }
                            
                            $check_bind_stmt->close();
                            
                            // 清除绑定session
                            unset($_SESSION['oauth_pending_bind']);
                            unset($_SESSION['oauth_callback_data']);
                            
                            // 记录登录日志
                            if (file_exists(APP_LIB . '/logger.php')) {
                                require_once APP_LIB . '/logger.php';
                                if (function_exists('log_login')) {
                                    log_login($_SESSION['username']);
                                }
                            }
                            
                            // 跳转到绑定成功页面
                            header("Location: bind_oauth.php?bind_success=1");
                            exit();
                        }
                    }
                    
                    // 记录登录日志
                    if (file_exists(APP_LIB . '/logger.php')) {
                        require_once APP_LIB . '/logger.php';
                        if (function_exists('log_login')) {
                            log_login($_SESSION['username']);
                        }
                    }
                    
                    // 检查用户是否已有至少一个第三方账号绑定
                    $check_bindings_sql = "SELECT COUNT(*) as binding_count FROM user_bindings WHERE user_id = ?";
                    $check_bindings_stmt = $conn->prepare($check_bindings_sql);
                    
                    if ($check_bindings_stmt) {
                        $check_bindings_stmt->bind_param("i", $row['id']);
                        $check_bindings_stmt->execute();
                        $check_bindings_result = $check_bindings_stmt->get_result();
                        $binding_info = $check_bindings_result->fetch_assoc();
                        $check_bindings_stmt->close();
                        
                        if ($binding_info['binding_count'] > 0) {
                            // 已绑定过第三方账号，直接进首页
                            header("Location: index.php");
                            exit();
                        } elseif (oauth_is_configured()) {
                            // 未绑定且聚合登录可用：引导去绑定
                            header("Location: bind_oauth.php?login_success=1");
                            exit();
                        } else {
                            // 未配置聚合登录，绑定页没有意义，直接进首页
                            header("Location: index.php");
                            exit();
                        }
                    } else {
                        // 查询失败，默认跳转到首页
                        header("Location: index.php");
                        exit();
                    }
                    
                } else {
                    $error = "用户名或密码错误";
                }
            } else {
                $error = "用户名或密码错误";
            }
            
            $stmt->close();
        }
    }
}

$conn->close();
?>

<?php page_open('登录', 'page-center'); ?>
<div class="auth-card">
    <p class="eyebrow"><?= e(setting('site_name', '班级网')) ?></p>
    <h1><?= !empty($pending_bind_notice) ? '登录并绑定' : '登录' ?></h1>
    <p class="auth-sub"><?= e(setting('site_tagline', '欢迎回来')) ?></p>

    <?php if (!empty($pending_bind_notice)): ?>
        <div class="bind-notice">
            <strong>待绑定的第三方账号</strong>
            <p><?= $pending_bind_notice ?></p>
            <a class="hint" href="login.php?cancel_bind=1">取消绑定，仅登录</a>
        </div>
    <?php endif ?>

    <?php if (isset($error) && $error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif ?>

    <form action="login.php" method="post" class="form">
        <label class="field">
            <span>用户名</span>
            <input type="text" name="username" id="username" autocomplete="username" required autofocus>
        </label>
        <label class="field">
            <span>密码</span>
            <input type="password" name="password" id="password" autocomplete="current-password" required>
        </label>
        <button type="submit" class="btn btn-primary btn-block">
            <?= !empty($pending_bind_notice) ? '登录并绑定' : '登录' ?>
        </button>
    </form>

    <?php if (empty($pending_bind_notice) && oauth_is_configured()): ?>
        <div class="divider">第三方登录</div>
<div class="oauth-buttons">
                <a href="connect.php?type=qq" class="oauth-btn qq">
                    <svg viewBox="0 0 1024 1024" width="24" height="24">
                        <path fill="#12B7F5" d="M824.8 613.2c-16-51.4-34.4-94.6-62.7-132.4 34.2-22.2 53.3-54.3 53.3-95.5 0-73.5-61.9-133.3-138.2-133.3C604.6 252 544 312 544 385.4c0 41.2 19.1 73.3 53.3 95.5-28.2 37.8-46.6 81-62.7 132.4-34.8 106-66 225.3-66 255.6 0 17.7 14.3 32 32 32 8.6 0 16.5-3.4 22.3-9.1 29.7-29.7 64.2-56.8 102.9-79.1 30.1 14.7 65.2 22.6 101.1 22.6 35.9 0 71-7.9 101.1-22.6 38.7 22.3 73.2 49.4 102.9 79.1 5.8 5.8 13.7 9.1 22.3 9.1 17.7 0 32-14.3 32-32 0-30.3-31.2-149.7-66-255.6z"/>
                    </svg>
                    <span>QQ登录</span>
                </a>
                <a href="connect.php?type=wx" class="oauth-btn wechat">
                    <svg viewBox="0 0 1024 1024" width="24" height="24">
                        <path fill="#09BB07" d="M512 960C265.6 960 64 758.4 64 512S265.6 64 512 64s448 201.6 448 448-201.6 448-448 448z m187.7-531.7c-12.8 0-25.6 12.8-25.6 25.6s12.8 25.6 25.6 25.6 25.6-12.8 25.6-25.6-12.8-25.6-25.6-25.6z m-370.2 0c-12.8 0-25.6 12.8-25.6 25.6s12.8 25.6 25.6 25.6 25.6-12.8 25.6-25.6-12.8-25.6-25.6-25.6z m519.2 152.9c-19.2 54.4-76.8 96-142.4 108.8l38.4 102.4-108.8-64c-25.6 6.4-51.2 12.8-76.8 12.8-25.6 0-51.2-6.4-76.8-12.8l-108.8 64 38.4-102.4c-70.4-12.8-128-54.4-147.2-108.8-6.4-19.2-6.4-38.4 0-57.6 19.2-54.4 76.8-96 147.2-108.8 25.6-6.4 51.2-6.4 76.8 0 70.4 12.8 128 54.4 147.2 108.8 6.4 19.2 6.4 38.4 0 57.6z"/>
                    </svg>
                    <span>微信登录</span>
                </a>
                <a href="connect.php?type=alipay" class="oauth-btn alipay">
                    <svg viewBox="0 0 1024 1024" width="24" height="24">
                        <path fill="#1678FF" d="M789 610.3c-38.7-12.9-90.7-27.9-90.7-27.9s-29.5-11.3-29.5-42.8c0-33.5 38.2-41.7 38.2-41.7S816 503 816 503v307.3S291.5 810 291.5 810l-9.5-9.5 9.5 9.5V399.3S291.5 399 291.5 399l9.5-9.5-9.5 9.5V256.5S291.5 256 291.5 256l9.5-9.5-9.5 9.5V170.5S291.5 170 291.5 170l9.5-9.5-9.5 9.5V96h529v802h-32z"/>
                    </svg>
                    <span>支付宝</span>
                </a>
                <a href="connect.php?type=sina" class="oauth-btn weibo">
                    <svg viewBox="0 0 1024 1024" width="24" height="24">
                        <path fill="#E6162D" d="M512 960C265.6 960 64 758.4 64 512S265.6 64 512 64s448 201.6 448 448-201.6 448-448 448z m-202.7-416c0 44.8 36.3 81.1 81.1 81.1s81.1-36.3 81.1-81.1-36.3-81.1-81.1-81.1-81.1 36.3-81.1 81.1z m215.5 0c0 44.8 36.3 81.1 81.1 81.1s81.1-36.3 81.1-81.1-36.3-81.1-81.1-81.1-81.1 36.3-81.1 81.1z m215.5 0c0 44.8 36.3 81.1 81.1 81.1s81.1-36.3 81.1-81.1-36.3-81.1-81.1-81.1-81.1 36.3-81.1 81.1z"/>
                    </svg>
                    <span>微博</span>
                </a>
            </div>
        <p class="hint" style="text-align:center">仅限已绑定账号的用户使用</p>
    <?php endif ?>

    <p class="auth-foot">
        <?php if (setting('reg_enabled', '0') === '1'): ?>
            <a href="register.php">注册新账号</a> ·
        <?php endif ?>
        <a href="forgot_password.php">忘记密码</a> ·
        <a href="login.php?guest=1">以游客身份浏览</a>
    </p>
</div>
<?php page_close(); ?>
