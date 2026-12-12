<?php
require_once __DIR__ . '/../app/bootstrap.php';
/**
 * 彩虹聚合登录SDK
 * 1.0
**/

// 开启错误显示
// 线上不显示 PHP 错误细节，避免泄露路径与 SQL
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

session_boot();
@header('Content-Type: text/html; charset=UTF-8');

// 聚合登录配置保存在数据库，必须先建立连接再读取
if (!file_exists(SQL_CONFIG)) {
    exit('站点尚未安装，请先访问 install.php 完成安装。');
}
require SQL_CONFIG;
ensure_schema($conn);
if ($conn->connect_error) {
    exit('数据库连接失败：' . $conn->connect_error);
}

// 读取聚合登录配置（保存在数据库，由后台「聚合登录」维护）
$Oauth_config = oauth_config();
if (!oauth_is_configured($Oauth_config)) {
    exit('尚未配置彩虹聚合登录：请登录后台，在「聚合登录」中填写接口地址、APPID、APPKEY 与回调地址。');
}

// 包含Oauth.class.php
if (!file_exists(APP_LIB . '/Oauth.class.php')) {
    die("Oauth.class.php 文件不存在");
}
require_once APP_LIB . '/Oauth.class.php';

$type = isset($_GET['type']) ? (string) $_GET['type'] : 'qq';
if (!in_array($type, ['qq', 'wx', 'alipay', 'microsoft'], true)) {
    $type = 'qq';
}

if(isset($_GET['code'])){
    if($_GET['state'] != ($_SESSION['Oauth_state'] ?? '')){
        exit("The state does not match. You may be a victim of CSRF.");
    }
    
    $Oauth = new Oauth($Oauth_config);
    $arr = $Oauth->callback();
    
    if(isset($arr['code']) && $arr['code']==0){
        $openid = $arr['social_uid'];
        $access_token = $arr['access_token'];
        
        // 保存数据到session
        $_SESSION['oauth_callback_data'] = [
            'social_uid' => $openid,
            'access_token' => $access_token,
            'nickname' => isset($arr['nickname']) ? $arr['nickname'] : '',
            'faceimg' => isset($arr['faceimg']) ? $arr['faceimg'] : '',
            'type' => $type,
            'full_data' => $arr
        ];
        
        // 数据库连接已在上方建立
        if (isset($conn) && !$conn->connect_error) {
            // 检查该第三方账号是否已绑定
            $check_sql = "SELECT ub.*, u.username FROM user_bindings ub 
                         JOIN users u ON ub.user_id = u.id 
                         WHERE ub.social_uid = ? AND ub.oauth_type = ?";
            $check_stmt = $conn->prepare($check_sql);
            
            if (!$check_stmt) {
                die("数据库查询准备失败: " . $conn->error . "<br>SQL: " . $check_sql);
            }
            
            $check_stmt->bind_param("ss", $openid, $type);
            
            if (!$check_stmt->execute()) {
                die("查询执行失败: " . $check_stmt->error);
            }
            
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                // 已绑定，直接登录
                $binding_row = $check_result->fetch_assoc();
                
                $_SESSION['username'] = $binding_row['username'];
                $_SESSION['user_id'] = $binding_row['user_id'];
                $_SESSION['user'] = $arr;
                
                // 记录登录日志
                if (file_exists(APP_LIB . '/logger.php')) {
                    require_once APP_LIB . '/logger.php';
                    if (function_exists('log_login')) {
                        log_login($_SESSION['username']);
                    }
                }
                
                // 更新access_token - 修复参数传递问题
                $update_sql = "UPDATE user_bindings SET access_token = ?, nickname = ?, avatar = ? 
                              WHERE social_uid = ? AND oauth_type = ?";
                $update_stmt = $conn->prepare($update_sql);
                if ($update_stmt) {
                    $nickname = isset($arr['nickname']) ? $arr['nickname'] : '';
                    $faceimg = isset($arr['faceimg']) ? $arr['faceimg'] : '';
                    
                    $update_stmt->bind_param("sssss", 
                        $access_token,
                        $nickname,
                        $faceimg,
                        $openid,
                        $type
                    );
                    $update_stmt->execute();
                    $update_stmt->close();
                }
                
                $check_stmt->close();
                $conn->close();
                
                echo "<script>alert('登录成功！'); window.location.href='index.php';</script>";
                exit();
                
            } else if (isset($_SESSION['user_id'])) {
                // 已登录用户，绑定新账号
                $user_id = $_SESSION['user_id'];
                
                // 检查是否已绑定过同类型的账号
                $check_user_sql = "SELECT id FROM user_bindings WHERE user_id = ? AND oauth_type = ?";
                $check_user_stmt = $conn->prepare($check_user_sql);
                
                if ($check_user_stmt) {
                    $check_user_stmt->bind_param("is", $user_id, $type);
                    $check_user_stmt->execute();
                    $check_user_result = $check_user_stmt->get_result();
                    
                    if ($check_user_result->num_rows > 0) {
                        // 已绑定过同类型，更新信息 - 修复参数传递问题
                        $update_sql = "UPDATE user_bindings SET social_uid = ?, access_token = ?, nickname = ?, avatar = ? 
                                      WHERE user_id = ? AND oauth_type = ?";
                        $update_stmt = $conn->prepare($update_sql);
                        if ($update_stmt) {
                            $nickname = isset($arr['nickname']) ? $arr['nickname'] : '';
                            $faceimg = isset($arr['faceimg']) ? $arr['faceimg'] : '';
                            
                            $update_stmt->bind_param("ssssis", 
                                $openid, 
                                $access_token,
                                $nickname,
                                $faceimg,
                                $user_id,
                                $type
                            );
                            $update_stmt->execute();
                            $update_stmt->close();
                        }
                    } else {
                        // 绑定新账号 - 修复参数传递问题
                        $insert_sql = "INSERT INTO user_bindings (user_id, social_uid, oauth_type, access_token, nickname, avatar, create_time) 
                                      VALUES (?, ?, ?, ?, ?, ?, NOW())";
                        $insert_stmt = $conn->prepare($insert_sql);
                        if ($insert_stmt) {
                            $nickname = isset($arr['nickname']) ? $arr['nickname'] : '';
                            $faceimg = isset($arr['faceimg']) ? $arr['faceimg'] : '';
                            
                            $insert_stmt->bind_param("isssss", 
                                $user_id, 
                                $openid, 
                                $type, 
                                $access_token,
                                $nickname,
                                $faceimg
                            );
                            
                            if ($insert_stmt->execute()) {
                                echo "<!-- 调试: 绑定成功 -->\n";
                            }
                            $insert_stmt->close();
                        }
                    }
                    
                    $check_user_stmt->close();
                }
                
                $check_stmt->close();
                $conn->close();
                
                echo "<script>alert('绑定成功！'); window.location.href='bind_oauth.php';</script>";
                exit();
                
            } else {
                // 未绑定且未登录
                $check_stmt->close();

                $oauthRegOn = setting('reg_enabled', '0') === '1' && setting('reg_oauth', '1') === '1';

                if ($oauthRegOn) {
                    // 一键注册：第三方账号直接建号并绑定
                    $nickname = trim((string) ($arr['nickname'] ?? ''));
                    $base = preg_replace('/[^A-Za-z0-9_\x{4e00}-\x{9fa5}]/u', '', $nickname);
                    $base = $base !== '' ? mb_substr($base, 0, 12) : '新同学';

                    $username = $base;
                    $suffix = 1;
                    $chk = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
                    while (true) {
                        $chk->bind_param('s', $username);
                        $chk->execute();
                        if (!$chk->get_result()->fetch_assoc()) {
                            break;
                        }
                        $suffix++;
                        $username = $base . $suffix;
                        if ($suffix > 9999) {
                            $username = $base . random_int(10000, 99999);
                            break;
                        }
                    }
                    $chk->close();

                    $randomPass = bin2hex(random_bytes(12));
                    $hash = pw_hash($randomPass);
                    $ins = $conn->prepare('INSERT INTO users (username, password) VALUES (?, ?)');
                    $ins->bind_param('ss', $username, $hash);
                    $ins->execute();
                    $newUserId = (int) $conn->insert_id;
                    $ins->close();

                    $bindNick = (string) ($arr['nickname'] ?? '');
                    $bindAvatar = (string) ($arr['faceimg'] ?? '');
                    $bind = $conn->prepare('INSERT INTO user_bindings (user_id, social_uid, oauth_type, access_token, nickname, avatar, create_time)
                                            VALUES (?, ?, ?, ?, ?, ?, NOW())');
                    $bind->bind_param('isssss', $newUserId, $openid, $type, $access_token, $bindNick, $bindAvatar);
                    $bind->execute();
                    $bind->close();

                    if (file_exists(APP_LIB . '/logger.php')) {
                        require_once APP_LIB . '/logger.php';
                        if (function_exists('log_login')) {
                            log_login($username);
                        }
                    }

                    session_regenerate_id(true);
                    $_SESSION['username'] = $username;
                    $_SESSION['user_id']  = $newUserId;
                    unset($_SESSION['is_guest'], $_SESSION['oauth_pending_bind']);

                    $conn->close();
                    echo "<script>alert('注册成功，已用" . addslashes((string) ($arr['nickname'] ?? '第三方账号')) . "登录'); window.location.href='index.php';</script>";
                    exit();
                }

                // 未开放第三方注册：引导去绑定已有账号
                $_SESSION['oauth_pending_bind'] = true;
                $conn->close();

                echo "<script>
                        alert('该第三方账号未绑定，请先登录您的账号进行绑定。');
                        window.location.href='login.php';
                      </script>";
                exit();
            }
            
        } else {
            echo "<script>
                    alert('数据库配置错误，请检查。');
                    window.location.href='login.php';
                  </script>";
            exit();
        }

    } elseif(isset($arr['code'])) {
        exit('登录失败，返回错误原因：'.$arr['msg']);
    } else {
        exit('获取登录数据失败');
    }
} else {
    $Oauth = new Oauth($Oauth_config);
    $arr = $Oauth->login($type);
    
    if(isset($arr['code']) && $arr['code']==0){
        exit("<script>window.location.href='{$arr['url']}';</script>");
    } elseif(isset($arr['code'])) {
        exit('登录接口返回：'.$arr['msg']);
    } else {
        exit('获取登录地址失败');
    }
}
?>