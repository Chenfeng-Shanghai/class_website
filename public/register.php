<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    redirect('install.php');
}
require SQL_CONFIG;
ensure_schema($conn);

$regEnabled  = setting('reg_enabled', '0') === '1';
$emailRegOn  = $regEnabled && setting('reg_email', '1') === '1' && smtp_ready();
$oauthRegOn  = $regEnabled && setting('reg_oauth', '1') === '1' && oauth_is_configured();

$error   = '';
$notice  = '';
$lastEmail = (string) ($_SESSION['reg_email'] ?? '');
$codeTtl = 10; // 验证码有效分钟数

if (is_post() && $regEnabled) {
    csrf_verify();
    $action = post('action');

    /* ---------- 发送验证码 ---------- */
    if ($action === 'send_code') {
        $email = post('email');

        if (!$emailRegOn) {
            $error = '本站未开启邮箱注册。';
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $error = '请输入有效的邮箱地址。';
        } else {
            $dup = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $dup->bind_param('s', $email);
            $dup->execute();
            $exists = (bool) $dup->get_result()->fetch_assoc();
            $dup->close();

            if ($exists) {
                $error = '该邮箱已被注册，请直接登录。';
            } else {
                $recent = $conn->prepare('SELECT id FROM email_codes WHERE email = ? AND purpose = "register" AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1');
                $recent->bind_param('s', $email);
                $recent->execute();
                $tooSoon = (bool) $recent->get_result()->fetch_assoc();
                $recent->close();

                if ($tooSoon) {
                    $error = '验证码发送太频繁，请 60 秒后再试。';
                } else {
                    $code = (string) random_int(100000, 999999);
                    $hash = hash('sha256', $code);
                    $expires = date('Y-m-d H:i:s', time() + $codeTtl * 60);

                    $ins = $conn->prepare('INSERT INTO email_codes (email, code_hash, purpose, expires_at) VALUES (?, ?, "register", ?)');
                    $ins->bind_param('sss', $email, $hash, $expires);
                    $ins->execute();
                    $ins->close();

                    $body = '<p>你正在注册 <strong>' . e(setting('site_name', '班级网')) . '</strong>，验证码是：</p>'
                        . '<p style="font-size:32px;letter-spacing:8px;font-weight:700;color:#5b5bd6;margin:18px 0">' . e($code) . '</p>'
                        . '<p style="color:#8b93a7;font-size:13px">' . $codeTtl . ' 分钟内有效。如果不是你本人操作，忽略这封邮件即可。</p>';

                    try {
                        smtp_send($email, setting('site_name', '班级网') . ' 注册验证码', mail_html('邮箱验证', $body));
                        $_SESSION['reg_email'] = $email;
                        flash('验证码已发送到 ' . $email . '，请查收。');
                        redirect('register.php');
                    } catch (Throwable $e) {
                        $error = '验证码发送失败，请稍后重试或联系管理员。';
                    }
                }
            }
        }
    }

    /* ---------- 提交注册 ---------- */
    if ($action === 'register') {
        $email    = post('email');
        $code     = post('code');
        $username = post('username');
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['confirm_password'] ?? '');

        if (!$emailRegOn) {
            $error = '本站未开启邮箱注册。';
        } elseif ($username === '' || $password === '' || $email === '' || $code === '') {
            $error = '请把邮箱、验证码、用户名和密码都填写完整。';
        } elseif (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{2,20}$/u', $username)) {
            $error = '用户名需 2–20 位，只能包含中英文、数字、下划线。';
        } elseif (mb_strlen($password) < 6) {
            $error = '密码至少 6 位。';
        } elseif ($password !== $confirm) {
            $error = '两次输入的密码不一致。';
        } else {
            // 校验验证码
            $stmt = $conn->prepare('SELECT id, code_hash, attempts FROM email_codes
                                    WHERE email = ? AND purpose = "register" AND used_at IS NULL AND expires_at > NOW()
                                    ORDER BY id DESC LIMIT 1');
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row && (int) $row['attempts'] >= 5) {
                $error = '验证码错误次数过多，请重新获取。';
            } elseif (!$row || !hash_equals($row['code_hash'], hash('sha256', $code))) {
                // 记一次失败，超过 5 次这条验证码作废
                if ($row) {
                    $up = $conn->prepare('UPDATE email_codes SET attempts = attempts + 1 WHERE id = ?');
                    $up->bind_param('i', $row['id']);
                    $up->execute();
                    $up->close();
                }
                $error = '验证码不正确或已过期。';
            } else {
                $dup = $conn->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
                $dup->bind_param('ss', $username, $email);
                $dup->execute();
                $taken = (bool) $dup->get_result()->fetch_assoc();
                $dup->close();

                if ($taken) {
                    $error = '用户名或邮箱已被占用。';
                } else {
                    $hash = pw_hash($password);
                    $ins = $conn->prepare('INSERT INTO users (username, email, password) VALUES (?, ?, ?)');
                    $ins->bind_param('sss', $username, $email, $hash);
                    $ins->execute();
                    $newId = (int) $conn->insert_id;
                    $ins->close();

                    $mark = $conn->prepare('UPDATE email_codes SET used_at = NOW() WHERE id = ?');
                    $mark->bind_param('i', $row['id']);
                    $mark->execute();
                    $mark->close();

                    unset($_SESSION['reg_email']);
                    session_regenerate_id(true);
                    $_SESSION['username'] = $username;
                    $_SESSION['user_id']  = $newId;
                    unset($_SESSION['is_guest']);

                    flash('注册成功，欢迎加入！');
                    redirect('index.php');
                }
            }
        }
    }
}
?>
<?php page_open('注册', 'page-center'); ?>
<div class="auth-card">
    <p class="eyebrow"><?= e(setting('site_name', '班级网')) ?></p>
    <h1>注册账号</h1>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif ?>

    <?php if (!$regEnabled): ?>
        <p class="auth-sub">本站暂未开放注册，请联系管理员开通账号。</p>
        <a class="btn btn-block" href="login.php">返回登录</a>

    <?php elseif ($emailRegOn): ?>
        <p class="auth-sub">用邮箱验证码注册。</p>

        <form method="post" class="form" style="margin-bottom:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="send_code">
            <label class="field">
                <span>邮箱地址</span>
                <input type="email" name="email" value="<?= e($lastEmail) ?>" autocomplete="email" required>
            </label>
            <button type="submit" class="btn btn-sm">发送验证码</button>
        </form>

        <form method="post" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="register">
            <label class="field">
                <span>邮箱地址</span>
                <input type="email" name="email" value="<?= e($lastEmail) ?>" required>
            </label>
            <label class="field">
                <span>验证码（6 位数字）</span>
                <input type="text" name="code" inputmode="numeric" maxlength="6" pattern="\d{6}" required>
            </label>
            <label class="field">
                <span>用户名</span>
                <input type="text" name="username" minlength="2" maxlength="20" required>
            </label>
            <label class="field">
                <span>密码</span>
                <input type="password" name="password" minlength="6" autocomplete="new-password" required>
            </label>
            <label class="field">
                <span>确认密码</span>
                <input type="password" name="confirm_password" minlength="6" autocomplete="new-password" required>
            </label>
            <button type="submit" class="btn btn-primary btn-block">完成注册</button>
        </form>

    <?php else: ?>
        <p class="auth-sub">
            <?= $oauthRegOn ? '请用第三方账号一键注册。' : '本站未开启邮箱注册，暂时无法注册。' ?>
        </p>
    <?php endif ?>

    <?php if ($oauthRegOn): ?>
        <?php if ($emailRegOn): ?><div class="divider">或</div><?php endif ?>
        <div class="oauth-buttons">
            <a class="oauth-btn qq" href="connect.php?type=qq&reg=1">QQ 一键注册</a>
            <a class="oauth-btn wechat" href="connect.php?type=wx&reg=1">微信一键注册</a>
            <a class="oauth-btn alipay" href="connect.php?type=alipay&reg=1">支付宝一键注册</a>
            <a class="oauth-btn weibo" href="connect.php?type=sina&reg=1">微博一键注册</a>
        </div>
        <p class="hint" style="text-align:center">首次使用会自动创建账号并完成绑定</p>
    <?php endif ?>

    <p class="auth-foot"><a href="login.php">已有账号？去登录</a></p>
</div>
<?php page_close(); ?>
