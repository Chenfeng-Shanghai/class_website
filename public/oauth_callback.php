<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_start();

// 检查数据库连接文件是否存在
if (!file_exists(SQL_CONFIG)) {
    die("数据库配置文件不存在");
}

// 引入数据库连接
require SQL_CONFIG;
ensure_schema($conn);

// 检查数据库连接
if ($conn->connect_error) {
    die("数据库连接失败: " . $conn->connect_error);
}

// 包含聚合登录SDK文件
require_once APP_LIB . '/Oauth.class.php';

// 配置来自后台「聚合登录」设置
// 注意：本文件是备用回调入口；若要启用它，后台的回调地址需指向 .../oauth_callback.php
$Oauth_config = oauth_config();
if (!oauth_is_configured($Oauth_config)) {
    die('尚未配置彩虹聚合登录：请登录后台，在「聚合登录」中填写接口地址、APPID、APPKEY 与回调地址。');
}

$Oauth = new Oauth($Oauth_config);

if (isset($_GET['code'])) {
    $arr = $Oauth->callback();
    
    if (isset($arr['code']) && $arr['code'] == 0) {
        $social_uid = $arr['social_uid'];
        $access_token = $arr['access_token'];
        $type = isset($_GET['type']) ? $_GET['type'] : (isset($_SESSION['binding_type']) ? $_SESSION['binding_type'] : 'qq');
        
        // 检查该第三方账号是否已绑定
        $check_sql = "SELECT ub.*, u.username FROM user_bindings ub 
                     JOIN users u ON ub.user_id = u.id 
                     WHERE ub.social_uid = ? AND ub.oauth_type = ?";
        $check_stmt = $conn->prepare($check_sql);
        
        if (!$check_stmt) {
            die("数据库查询准备失败");
        }
        
        $check_stmt->bind_param("ss", $social_uid, $type);
        $check_stmt->execute();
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
            
            // 更新access_token
            $update_sql = "UPDATE user_bindings SET access_token = ?, nickname = ?, avatar = ? 
                          WHERE social_uid = ? AND oauth_type = ?";
            $update_stmt = $conn->prepare($update_sql);
            if ($update_stmt) {
                $update_stmt->bind_param("sssss", 
                    $access_token,
                    isset($arr['nickname']) ? $arr['nickname'] : '',
                    isset($arr['faceimg']) ? $arr['faceimg'] : '',
                    $social_uid,
                    $type
                );
                $update_stmt->execute();
                $update_stmt->close();
            }
            
            $check_stmt->close();
            $conn->close();
            
            header("Location: index.php");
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
                    // 已绑定过同类型，更新信息
                    $update_sql = "UPDATE user_bindings SET social_uid = ?, access_token = ?, nickname = ?, avatar = ? 
                                  WHERE user_id = ? AND oauth_type = ?";
                    $update_stmt = $conn->prepare($update_sql);
                    if ($update_stmt) {
                        $update_stmt->bind_param("ssssis", 
                            $social_uid, 
                            $access_token,
                            isset($arr['nickname']) ? $arr['nickname'] : '',
                            isset($arr['faceimg']) ? $arr['faceimg'] : '',
                            $user_id,
                            $type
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
                        $insert_stmt->bind_param("isssss", 
                            $user_id, 
                            $social_uid, 
                            $type, 
                            $access_token,
                            isset($arr['nickname']) ? $arr['nickname'] : '',
                            isset($arr['faceimg']) ? $arr['faceimg'] : ''
                        );
                        
                        $insert_stmt->execute();
                        $insert_stmt->close();
                    }
                }
                
                $check_user_stmt->close();
            }
            
            // 清除绑定session
            if (isset($_SESSION['binding_oauth'])) {
                unset($_SESSION['binding_oauth']);
            }
            if (isset($_SESSION['binding_type'])) {
                unset($_SESSION['binding_type']);
            }
            
            $check_stmt->close();
            $conn->close();
            
            header("Location: bind_oauth.php?bind_success=1");
            exit();
            
        } else {
            // 未绑定且未登录，保存数据到session，跳转到登录页面进行绑定
            $_SESSION['oauth_data'] = [
                'social_uid' => $social_uid,
                'access_token' => $access_token,
                'nickname' => isset($arr['nickname']) ? $arr['nickname'] : '',
                'faceimg' => isset($arr['faceimg']) ? $arr['faceimg'] : '',
                'type' => $type
            ];
            
            $check_stmt->close();
            $conn->close();
            
            header("Location: login.php?oauth_bind=1");
            exit();
        }
        
    } else {
        die('登录失败: ' . (isset($arr['msg']) ? $arr['msg'] : '未知错误'));
    }
} else {
    die('无效的回调请求');
}
?>