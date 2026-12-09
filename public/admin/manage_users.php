<?php
require_once __DIR__ . '/../../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: ../install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_boot();
}
if (empty($_SESSION['admin_logged_in'])) {
    redirect('login.php');
}

$self = (string) ($_SESSION['admin_username'] ?? '');
$note = '';

if (is_post()) {
    csrf_verify();
    $action = post('action');
    $target = post('username');

    try {
        switch ($action) {
            case 'create':
                $newName = post('new_username');
                $newPass = post('new_password');
                $newEmail = post('new_email');
                $isAdmin = post('new_is_admin') === '1' ? 1 : 0;

                if ($newEmail !== '' && filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false) {
                    throw new RuntimeException('邮箱格式不正确。');
                }

                if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{2,50}$/u', $newName)) {
                    throw new RuntimeException('用户名需 2–50 位，只能包含中英文、数字、下划线。');
                }
                if ($newPass === '') {
                    $newPass = random_password(10);
                }
                if (mb_strlen($newPass) < 6) {
                    throw new RuntimeException('初始密码至少 6 位。');
                }

                $exists = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
                $exists->bind_param('s', $newName);
                $exists->execute();
                if ($exists->get_result()->fetch_assoc()) {
                    throw new RuntimeException('用户名已存在。');
                }
                $exists->close();

                if ($newEmail !== '') {
                    $dup = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                    $dup->bind_param('s', $newEmail);
                    $dup->execute();
                    if ($dup->get_result()->fetch_assoc()) {
                        throw new RuntimeException('该邮箱已被其他账号使用。');
                    }
                    $dup->close();
                }

                $hash = pw_hash($newPass);
                $stmt = $conn->prepare('INSERT INTO users (username, email, password, is_admin) VALUES (?, ?, ?, ?)');
                $stmt->bind_param('sssi', $newName, $newEmail, $hash, $isAdmin);
                $stmt->execute();
                $stmt->close();

                flash('已创建用户 ' . $newName . '，初始密码：' . $newPass . '（请转告并让其自行修改）');
                break;

            case 'set_email':
                $email = post('email');
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    throw new RuntimeException('邮箱格式不正确。');
                }
                if ($email !== '') {
                    $dup = $conn->prepare('SELECT id FROM users WHERE email = ? AND username <> ? LIMIT 1');
                    $dup->bind_param('ss', $email, $target);
                    $dup->execute();
                    if ($dup->get_result()->fetch_assoc()) {
                        throw new RuntimeException('该邮箱已被其他账号使用。');
                    }
                    $dup->close();
                }
                $stmt = $conn->prepare('UPDATE users SET email = ? WHERE username = ?');
                $stmt->bind_param('ss', $email, $target);
                $stmt->execute();
                $stmt->close();
                flash($email === '' ? '已清空 ' . $target . ' 的邮箱' : '已更新 ' . $target . ' 的邮箱');
                break;

            case 'reset_password':
                if ($target === '') {
                    throw new RuntimeException('缺少用户名。');
                }
                if (is_password_locked($target)) {
                    throw new RuntimeException($target . ' 是受保护账号，密码不可重置。');
                }
                $newPass = random_password(10);
                $hash = pw_hash($newPass);
                $stmt = $conn->prepare('UPDATE users SET password = ? WHERE username = ?');
                $stmt->bind_param('ss', $hash, $target);
                $stmt->execute();
                if ($stmt->affected_rows < 1) {
                    throw new RuntimeException('用户不存在。');
                }
                $stmt->close();
                flash($target . ' 的密码已重置为：' . $newPass);
                break;

            case 'ban':
            case 'unban':
                $flag = $action === 'ban' ? 1 : 0;
                if ($target === $self && $flag === 1) {
                    throw new RuntimeException('不能封禁当前登录的账号。');
                }
                $stmt = $conn->prepare('UPDATE users SET is_banned = ? WHERE username = ?');
                $stmt->bind_param('is', $flag, $target);
                $stmt->execute();
                $stmt->close();
                flash($flag ? '已封禁 ' . $target : '已解封 ' . $target);
                break;

            case 'allow_upload':
            case 'deny_upload':
                $flag = $action === 'allow_upload' ? 1 : 0;
                $stmt = $conn->prepare('UPDATE users SET can_upload = ? WHERE username = ?');
                $stmt->bind_param('is', $flag, $target);
                $stmt->execute();
                $stmt->close();
                flash($flag ? '已开启上传权限：' . $target : '已关闭上传权限：' . $target);
                break;

            case 'toggle_admin':
                if ($target === $self) {
                    throw new RuntimeException('不能修改自己的管理员身份。');
                }
                $stmt = $conn->prepare('SELECT is_admin FROM users WHERE username = ? LIMIT 1');
                $stmt->bind_param('s', $target);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$row) {
                    throw new RuntimeException('用户不存在。');
                }
                if ((int) $row['is_admin'] === 1) {
                    $count = (int) $conn->query('SELECT COUNT(*) AS c FROM users WHERE is_admin = 1')->fetch_assoc()['c'];
                    if ($count <= 1) {
                        throw new RuntimeException('至少需要保留一名管理员。');
                    }
                }
                $next = ((int) $row['is_admin'] === 1) ? 0 : 1;
                $stmt = $conn->prepare('UPDATE users SET is_admin = ? WHERE username = ?');
                $stmt->bind_param('is', $next, $target);
                $stmt->execute();
                $stmt->close();
                flash($next ? '已设为管理员：' . $target : '已取消管理员：' . $target);
                break;

            case 'delete':
                if ($target === $self) {
                    throw new RuntimeException('不能删除当前登录的账号。');
                }
                $stmt = $conn->prepare('SELECT is_admin FROM users WHERE username = ? LIMIT 1');
                $stmt->bind_param('s', $target);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$row) {
                    throw new RuntimeException('用户不存在。');
                }
                if ((int) $row['is_admin'] === 1) {
                    $count = (int) $conn->query('SELECT COUNT(*) AS c FROM users WHERE is_admin = 1')->fetch_assoc()['c'];
                    if ($count <= 1) {
                        throw new RuntimeException('至少需要保留一名管理员。');
                    }
                }
                $stmt = $conn->prepare('DELETE FROM users WHERE username = ?');
                $stmt->bind_param('s', $target);
                $stmt->execute();
                $stmt->close();
                flash('已删除用户 ' . $target);
                break;

            default:
                throw new RuntimeException('未知操作。');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'error');
    }

    redirect('manage_users.php');
}

$users = [];
$res = $conn->query('SELECT id, username, email, is_admin, is_banned, can_upload FROM users ORDER BY id');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $users[] = $row;
    }
}
$adminCount = 0;
foreach ($users as $u) {
    $adminCount += (int) $u['is_admin'];
}
?>
<?php admin_header('用户管理'); ?>

<section class="panel">
    <h2 class="panel-title">新增用户</h2>
    <form method="post" class="form form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <label class="field">
            <span>用户名</span>
            <input type="text" name="new_username" required maxlength="50">
        </label>
        <label class="field">
            <span>初始密码（留空自动生成）</span>
            <input type="text" name="new_password" minlength="6" placeholder="至少 6 位">
        </label>
        <label class="field">
            <span>邮箱（用于自助找回密码，可留空）</span>
            <input type="email" name="new_email" placeholder="student@example.com">
        </label>
        <label class="field field-check">
            <input type="checkbox" name="new_is_admin" value="1">
            <span>设为管理员</span>
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">创建用户</button>
        </div>
    </form>
</section>

<section class="panel">
    <h2 class="panel-title">用户列表 <span class="badge"><?= count($users) ?> 人</span></h2>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>用户名</th>
                    <th>邮箱</th>
                    <th>状态</th>
                    <th>上传</th>
                    <th>身份</th>
                    <th class="table-actions-head">操作</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php
                $name = (string) $u['username'];
                $isSelf = $name === $self;
                $isAdmin = (int) $u['is_admin'] === 1;
                $isBanned = (int) $u['is_banned'] === 1;
                $canUpload = (int) $u['can_upload'] === 1;
                ?>
                <tr>
                    <td class="cell-strong">
                        <?= e($name) ?>
                        <?php if ($isSelf): ?><span class="badge badge-muted">我</span><?php endif ?>
                    </td>
                    <td>
                        <form method="post" class="inline-email">
                            <?= csrf_field() ?>
                            <input type="hidden" name="username" value="<?= e($name) ?>">
                            <input type="hidden" name="action" value="set_email">
                            <input type="email" name="email" value="<?= e((string) ($u['email'] ?? '')) ?>" placeholder="未设置">
                            <button class="btn btn-sm" type="submit">保存</button>
                        </form>
                    </td>
                    <td>
                        <?= $isBanned
                            ? '<span class="badge badge-danger">封禁</span>'
                            : '<span class="badge badge-ok">正常</span>' ?>
                    </td>
                    <td>
                        <?= $canUpload
                            ? '<span class="badge badge-ok">开启</span>'
                            : '<span class="badge badge-muted">关闭</span>' ?>
                    </td>
                    <td>
                        <?= $isAdmin
                            ? '<span class="badge badge-primary">管理员</span>'
                            : '<span class="badge badge-muted">成员</span>' ?>
                    </td>
                    <td>
                        <div class="table-actions">
                            <form method="post"><?= csrf_field() ?>
                                <input type="hidden" name="username" value="<?= e($name) ?>">
                                <input type="hidden" name="action" value="reset_password">
                                <?php if (is_password_locked($name)): ?>
                                    <button class="btn btn-sm" type="button" disabled title="受保护账号">密码已锁定</button>
                                <?php else: ?>
                                    <button class="btn btn-sm" type="submit">重置密码</button>
                                <?php endif ?>
                            </form>
                            <form method="post"><?= csrf_field() ?>
                                <input type="hidden" name="username" value="<?= e($name) ?>">
                                <input type="hidden" name="action" value="<?= $isBanned ? 'unban' : 'ban' ?>">
                                <button class="btn btn-sm" type="submit"><?= $isBanned ? '解封' : '封禁' ?></button>
                            </form>
                            <form method="post"><?= csrf_field() ?>
                                <input type="hidden" name="username" value="<?= e($name) ?>">
                                <input type="hidden" name="action" value="<?= $canUpload ? 'deny_upload' : 'allow_upload' ?>">
                                <button class="btn btn-sm" type="submit"><?= $canUpload ? '关上传' : '开上传' ?></button>
                            </form>
                            <?php if (!$isSelf): ?>
                                <form method="post"><?= csrf_field() ?>
                                    <input type="hidden" name="username" value="<?= e($name) ?>">
                                    <input type="hidden" name="action" value="toggle_admin">
                                    <button class="btn btn-sm" type="submit"><?= $isAdmin ? '降为成员' : '设为管理员' ?></button>
                                </form>
                                <form method="post" data-confirm="确定删除用户 <?= e($name) ?>？该操作不可恢复。">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="username" value="<?= e($name) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <button class="btn btn-sm btn-danger" type="submit">删除</button>
                                </form>
                            <?php endif ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</section>

<?php admin_footer(); ?>
