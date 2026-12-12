<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_boot();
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
        'microsoft' => '微软'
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
    csrf_verify();

    $username = post('username');
    $password = (string) ($_POST['password'] ?? '');

    // 验证输入
    if ($username === '' || $password === '') {
        $error = "用户名和密码不能为空";
    } elseif (login_throttle_blocked($username)) {
        $error = "失败次数过多，请 10 分钟后再试。";
    } elseif (!turnstile_verify_post()) {
        $error = "人机验证未通过，请重试。";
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
                login_record_attempt($username, $pwOk);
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
                // 用户不存在也记一次失败，防止被用来枚举账号
                login_record_attempt($username, false);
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
    <p class="auth-sub"><?= e(tagline_text() !== '' ? tagline_text() : '欢迎回来') ?></p>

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
        <?= csrf_field() ?>
        <label class="field">
            <span>用户名</span>
            <input type="text" name="username" id="username" autocomplete="username" required autofocus>
        </label>
        <label class="field">
            <span>密码</span>
            <input type="password" name="password" id="password" autocomplete="current-password" required>
        </label>
        <?= turnstile_widget() ?>
        <button type="submit" class="btn btn-primary btn-block">
            <?= !empty($pending_bind_notice) ? '登录并绑定' : '登录' ?>
        </button>
    </form>

    <?php
    // 后台同时开启「注册总开关」与「第三方注册」时，未绑定的第三方账号会直接建号
    $oauthAutoRegister = setting('reg_enabled', '0') === '1'
        && setting('reg_oauth', '1') === '1'
        && oauth_is_configured();
    ?>
    <?php if (empty($pending_bind_notice) && oauth_is_configured()): ?>
        <div class="divider">第三方登录</div>
<?php include APP_VIEWS . '/oauth-buttons.php'; ?>
        <p class="hint" style="text-align:center">
            <?= $oauthAutoRegister ? '未注册的第三方账号将自动注册' : '仅限已绑定账号的用户使用' ?>
        </p>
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
