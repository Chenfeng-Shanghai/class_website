# 班级网 3.9.0

一个不依赖框架的轻量班级站点：公告、班级相册、语录、大事件倒计时、背景音乐，
附带完整的管理后台。纯 PHP + MySQL，把 `public/` 设为网站根目录即可运行。

作者：**尘封雁归** · <https://xieyc.net>

## 在线演示

| 项目 | 地址 / 账号 |
| --- | --- |
| 演示站点 | <https://class.xieyc.net> |
| 前台账号 | `demo` / `demo123456` |
| 后台 | 不公开演示账号，避免被随意改动数据 |

演示数据会不定期重置；如需体验后台，请按下面的安装步骤在自己的服务器上部署。

## 功能特性

| 模块 | 说明 |
| --- | --- |
| 首页 | 公告弹窗（支持图文与视频）、下次大事件倒计时、背景音乐、Notice 通知条 |
| 班级相册 | 图片 / 视频上传（全体用户），游客可浏览，上传自动备份原图；上限可在后台按图片/视频分别设置 |
| 班级语录 | 提交、展示、删除语录 |
| 在线聊天室 | 登录用户实时聊天，管理员发言带醒目徽章，后台可整体启停 |
| 用户系统 | 登录、改密、账号绑定、封禁与上传权限控制 |
| 管理后台 | 仪表盘、公告、大事件、相册、语录、音乐、用户、站点设置、聚合登录 |
| 第三方登录 | 彩虹聚合登录（QQ / 微信 / 支付宝 / 微博），后台可视化配置 |
| 品牌定制 | 后台可改站点名称、副标题、Logo、页脚、备案号、联系方式 |
| 密码安全 | `password_hash()` 存储，旧站明文密码登录时自动升级 |
| 注册 | 邮箱验证码注册、第三方一键注册，两种方式可分别开关 |
| 密码找回 | 支持邮件自助重置（SMTP 可配），也保留「联系管理员」方式 |
| 界面 | 全站自绘样式，含文件选择、确认弹窗、复选框、下拉框；左下角可切换亮色/暗色（记住选择）；手机端自适应 |

## 环境要求

- PHP **7.4+**（本项目在 8.2 下完成测试）
- MySQL 5.7+ / MariaDB 10+
- PHP 扩展：`mysqli`；建议安装 `mbstring`（缺失时程序自带 UTF-8 降级实现）
- Nginx 或 Apache

## 目录结构

```
.
├── app/                        应用代码（不在网站根内，不可直接访问）
│   ├── bootstrap.php           路径常量 + 公共库加载
│   ├── version.php             版本与作者信息（发版改这里）
│   ├── config/
│   │   └── sql.php             ← 安装时生成，含数据库密码（已 gitignore）
│   ├── lib/
│   │   ├── auth.php            密码哈希、校验、旧密码升级
│   │   ├── db.php              表结构维护（自动补表 / 放宽字段）
│   │   ├── settings.php        站点设置读写
│   │   ├── upload.php          图片与音频上传
│   │   ├── mailer.php          SMTP 发信（无 composer 依赖）
│   │   ├── layout.php          页面骨架、后台侧边栏
│   │   ├── helpers.php         转义、跳转、提示、CSRF
│   │   ├── Oauth.class.php     聚合登录 SDK
│   │   └── logger.php          JSON 操作日志
│   └── views/
│       ├── nav.php             顶部导航（读站点设置）
│       ├── oauth-buttons.php   第三方登录按钮组（登录页/绑定页共用）
│       └── footer.php          页脚
├── public/                     ← 网站运行目录应指向这里
│   ├── index.php               首页
│   ├── install.php             安装向导（装完请删除）
│   ├── login.php  logout.php  process_login.php
│   ├── register.php            注册（邮箱验证码 / 第三方一键）
│   ├── forgot_password.php     忘记密码（邮件 / 联系管理员）
│   ├── reset_password.php      凭邮件链接重置密码
│   ├── change_password.php  my_account.php
│   ├── class_album.php  class_quotes.php  delete_photo.php  delete_quote.php
│   ├── chat.php  chat_api.php   在线聊天室与消息接口
│   ├── get_announcement.php  get_event_date.php    前端 AJAX 接口
│   ├── connect.php  oauth_callback.php  bind_oauth.php
│   ├── admin/                  管理后台
│   │   ├── index.php           仪表盘
│   │   ├── manage_announcements.php  manage_events.php
│   │   ├── manage_album.php  manage_quotes.php  manage_music.php
│   │   ├── manage_users.php    用户：新增 / 重置密码 / 封禁 / 授权 / 删除
│   │   ├── chat.php            聊天室：管理员发言与消息管理
│   │   ├── settings.php        站点设置：名称、Logo、页脚、音乐
│   │   └── oauth.php           聚合登录配置
│   ├── assets/style.css        全站样式（设计系统）
│   ├── assets/app.js           表单控件增强（文件选择 / 确认弹窗等）
│   ├── assets/theme-apple.css  苹果风格圆角主题（可选）
│   ├── uploads/                相册与 Logo（运行时）
│   └── music/                  背景音乐（运行时）
├── backup/photos/              相册原图备份（运行时）
├── data/                       操作日志（运行时）
├── docs/安装说明.md
└── CHANGELOG.md
```

## 安装

1. 上传整个项目到服务器，例如 `/www/wwwroot/class.example.com/`
2. **把网站运行目录指向 `public/`**
   - 宝塔面板：网站 → 设置 → 网站目录 → *运行目录* 选 `/public`
   - Nginx：`root /www/wwwroot/class.example.com/public;`
   - Apache：`DocumentRoot` 指向 `public/`
3. 授权可写目录：
   ```sh
   chown -R www:www public/uploads public/music data backup app/config
   chmod -R 755 public/uploads public/music data backup app/config
   ```
4. 访问域名，安装向导会先做环境自检，再填写数据库信息
5. 初始管理员 `admin` / `123456`
6. **安装完成后删除 `public/install.php`**，并马上修改管理员密码

> ⚠️ 不要把项目根目录直接设为网站根：`app/config/sql.php` 存着数据库密码，
> `data/` 存着操作日志，暴露在 Web 下可被直接下载。

## 后台说明

登录 `/admin/` 后：

| 菜单 | 能做什么 |
| --- | --- |
| 仪表盘 | 用户、相片、语录、封禁数量；运行环境信息 |
| 公告管理 | 新增 / 编辑 / 停用公告，支持图片与视频 |
| 大事件 | 设置下一次班级大事件，首页显示倒计时 |
| 相册 / 语录 | 内容维护 |
| 背景音乐 | 全站生效；支持本站文件或在线歌单（网易云 / QQ 音乐），底部实时滚动歌词，播放器可展开歌单、切歌、拖拽进度，换页续播 |
| 用户管理 | 新增用户、重置密码（生成随机密码）、封禁解封、上传授权、设为管理员、删除 |
| 站点设置 | 站点名、副标题、Notice 条、联系方式、备案号、页脚、Logo 上传、界面风格（默认 / 苹果圆角） |
| 注册设置 | 注册总开关、是否允许邮箱注册、是否允许第三方一键注册 |
| 邮件设置 | SMTP 服务器、端口、加密方式、登录用户名、密码、发件地址、发件人显示名、测试发信 |
| 聊天室 | 以管理员身份发言（带「管理员」徽章）、删除任意消息、整体启停 |
| 聚合登录 | 接口地址、APPID、APPKEY、回调地址，含配置完整性检查 |

聚合登录的 APPKEY 等敏感项保存在数据库 `site_settings` 表中，不写入任何源码文件，
也不会随仓库提交。

## 注册方式

后台「站点设置 → 注册设置」里有三个开关：

| 开关 | 作用 |
| --- | --- |
| 开放注册（总开关） | 关闭后前台不显示注册入口，已有账号不受影响 |
| 邮箱验证码注册 | 需先配置 SMTP；用户填邮箱收 6 位验证码，10 分钟内有效 |
| 第三方一键注册 | 需先配置聚合登录；首次用第三方登录会自动建号并绑定 |

未配置 SMTP 时「邮箱验证码注册」自动置灰，未配置聚合登录时「第三方一键注册」自动置灰，
避免出现点了没反应的入口。

## 在线聊天室

登录后访问 `chat.php` 即可聊天，页面每 3 秒拉取一次增量消息，不会整页刷新。

- 管理员在后台「聊天室」页发言，消息带橙色**管理员**徽章、暖色底色与左侧强调条
- 管理员可在后台删除任意消息
- 「站点设置 → 在线聊天室」可关闭整个功能，入口与接口同时失效

## 邮件与密码找回

后台「站点设置 → 邮件设置」填写 SMTP 后，登录页的「忘记密码」会切换为邮箱自助重置：

1. 用户在 `forgot_password.php` 填账号绑定的邮箱；
2. 系统生成一次性 token（30 分钟内有效，仅存哈希）并发送重置链接；
3. 用户打开 `reset_password.php?token=…` 设置新密码，token 立即作废。

**登录用户名与发件地址是两个独立字段**：不少邮箱服务商要求用「账号名」登录，
但 From 必须是完整邮箱地址，二者不同时分别填写即可。

未配置 SMTP 时，页面自动回落到后台填写的「管理员联系方式」，不影响使用。
用户的邮箱在「用户管理」里设置，可留空。

## 安全说明

3.6.1 起做了系统性的安全加固：

- 全站写操作带 CSRF token；SQL 统一走预处理语句
- 公告 HTML 使用 DOM 白名单过滤，属性全部丢弃
- 会话 Cookie 带 HttpOnly / SameSite，HTTPS 下自动加 Secure
- 登录失败 10 分钟 5 次即锁定；邮箱验证码错误 5 次作废
- SMTP 密码与聚合登录 APPKEY 使用 AES-256-GCM 加密存储，
  密钥在 `app/config/secret.key`（web 根之外，权限 600）
- 响应头带 `X-Content-Type-Options`、`X-Frame-Options`、`Referrer-Policy`、`HSTS`
- 支持「受保护账号」：创建 `app/config/protected_users.php` 后，名单内账号的密码不可修改、
  不可重置、不可自行找回（演示站用它保护 `demo`）

## 密码与安全

- 密码使用 PHP `password_hash()`（bcrypt）存储，登录用 `password_verify()` 校验。
- **从 2.x 升级**：旧数据里的明文密码仍然可以登录，登录成功后会自动改写为哈希，无需手工迁移。
  `ensure_schema()` 会在首次请求时把 `users.password` 放宽到 255 位，以容纳哈希。
- 修改密码需要验证当前密码，接口不会仅凭会话就改密。
- 后台关键表单（设置、聚合登录、用户管理）带 CSRF 校验。
- 操作日志写入 `data/*.json`，位于 Web 根之外；日志不记录密码明文。

## 从 2.x 升级到 3.6.x

1. 备份整站与数据库。
2. 覆盖上传代码（保留 `app/config/sql.php` 与 `public/uploads/`）。
3. 把网站运行目录改为 `public/`。
4. 首次访问任意页面时会自动补建 `site_settings`、`announcements`、`user_bindings`、
   `password_resets`、`email_codes` 表，补 `users.email` 列，并把 `users.password` 放宽到 255 位。
5. 进后台「站点设置」填站点名称与 Logo，去「聚合登录」填 APPKEY（2.x 的
   `Oauth.config.php` 已取消，配置改存数据库）。
6. 检查 `public/install.php` 是否已删除。

## 作者

尘封雁归 · <https://xieyc.net>

版本变更见 [CHANGELOG.md](CHANGELOG.md)。
