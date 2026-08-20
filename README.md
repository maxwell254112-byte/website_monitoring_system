# Website Monitoring System with Telegram Alert

纯 PHP + MySQL 的管理员专用网站监控系统（无框架）。可自动检测网站在线状态、记录日志，并在 DOWN / STILL DOWN / UP 时发送 Telegram 通知。

打开站点根目录会跳到 `admin/login.php`。首次安装后请**立刻在 Settings 修改管理员密码**，并更换 `CRON_SECRET`、`RECOVERY_KEY`。

**不要把真实 `config/config.php`、数据库密码、Telegram Token 推到公开仓库。** 仓库里只提交 `config/config.example.php`。

## 上线前请立刻轮换（即使还没 push）

若这些值曾经写在本地文件或已上传到服务器，请在 cPanel 立刻改掉：

- 数据库密码
- 后台管理员密码
- `CRON_SECRET`
- `RECOVERY_KEY`

然后改 Cron 命令里的 `key=`，并更新服务器上的 `config/config.php`。

## 界面展示

截图在 `docs/screenshots/`，推到 GitHub 后 README 会直接显示。

| 页面 | 说明 |
|------|------|
| Login | 管理员登录 |
| Dashboard | 总览、UP/DOWN、Telegram 监控状态 |
| Websites | 网站列表与即时探测 |
| Add website | 添加监控目标 |
| Status page | 公开状态页 |
| Monitoring logs | 检查历史 |

### Login

![Admin login](docs/screenshots/01-login.png)

### Dashboard

![Dashboard](docs/screenshots/02-dashboard.png)

### Websites

![Websites](docs/screenshots/03-websites.png)

### Add website

![Add website](docs/screenshots/04-add-website.png)

### Status page

![Public status page](docs/screenshots/05-status-page.png)

### Monitoring logs

![Monitoring logs](docs/screenshots/06-monitoring-logs.png)

## 界面说明

### 1. Login（管理员登录）

- 仅管理员，无注册、无多用户
- 没有管理员时，登录页会让你创建第一个账号（不要使用弱密码）
- 密码可点 **Show** 显示 / 隐藏
- **Forgot password?** 使用你自己在 `config/config.php` 里设置的 `RECOVERY_KEY`

### 2. Dashboard（仪表盘）

顶部统计卡片：

- Total websites
- UP
- DOWN
- Not checked yet

中间状态条：

- **Automatic Telegram monitor is running** 时，会显示上次后台检查时间
- 关掉这个页面后，只要 cPanel Cron 在跑，DOWN / STILL DOWN / UP 仍会发 Telegram
- **Refresh status**：立刻检查全部网站
- 显示最近一次 Telegram 发送成功时间
- 可按名称 / URL 搜索，筛选 All / UP / DOWN
- Auto refresh 可关，或每 15 / 30 / 60 秒刷新

### 3. Websites（网站列表）

- 实时探测：UP / DOWN 数量
- 表格字段：Name、URL、Status、HTTP（如 `200 OK`）、Response time、Last checked、Interval
- 操作：**Check**（单站立即检查）、**Edit**、**Delete**
- 某个站变成 DOWN 时，本页也会尝试发 Telegram
- **Add website** 进入新增表单

### 4. Add website（添加网站）

必填：

- Website name
- Website URL（例如 `https://example.com`）
- Monitoring interval (minutes)，默认 `5`

保存后会立刻检查该 URL。若是 DOWN，马上发 Telegram。

### 5. Status page（公开状态页）

类似 UptimeRobot 的公开页（`status.php`，无需登录）：

- **All systems operational** 或当前故障摘要
- 时区：Asia/Shanghai
- 指标：Services、Operational、Down、Slow、Unknown、Uptime 24h / 7d / 30d
- 每个服务可展开：最近检查、响应时间、24h 统计、HTTP、检查间隔、近期故障条（绿/橙/红，最近 90 天）
- **Open public page**、**Copy public link**、Fullscreen、Alert sound

后台 **Status page** 菜单打开的是带返回按钮的管理预览；公开链接给别人看时用 `status.php`。

### 6. Monitoring logs（监控日志）

- 完整历史：Website、Status（UP/DOWN）、Response time、HTTP、Checked at、是否状态变化
- 可按名称 / URL 搜索
- 筛选 All status / UP / DOWN
- 勾选 **Status changes only** 只看状态变化
- **Filter** / **Reset**

### 7. Settings（设置）

- 启动 / 停止自动监控
- 检查全部网站
- Telegram Bot token、Chat ID、Send test message
- Slow threshold（默认 3000 ms）、HTTP timeout（默认 15 秒）
- DOWN 期间重复提醒间隔（默认 5 分钟，`0` = 只发一次）
- 修改管理员密码
- cPanel Cron 命令（关掉后台后仍要告警，必须加 Cron）

## 功能一览

- 仅管理员 Session 登录，表单带 CSRF
- 网站增删改查；间隔按分钟
- HTTP 探测：UP = 200–399；DOWN = 超时 / 连不上 / 4xx / 5xx
- 日志与公开状态页
- Telegram：首次 DOWN、每隔 N 分钟 STILL DOWN、恢复 UP、可选 SLOW
- 发送成功后才标记 `last_notified_status`，失败会重试
- 管理页心跳检查；cPanel 用每分钟 Cron 在关后台后继续跑

## 目录结构

```
website_monitoring_system/
├── admin/                 管理后台（login、dashboard、websites、logs、settings）
├── assets/css, assets/js  样式与脚本
├── docs/screenshots/      GitHub README 展示截图
├── config/                config.example.php、database.php（真实 config.php 不要提交）
├── includes/              登录、Telegram、巡检引擎、auto_monitor.php
├── sql/schema.sql         本地安装用（含 CREATE DATABASE）
├── sql/cpanel_import.sql  cPanel 导入用（不要 CREATE DATABASE）
├── cron.php               浏览器 / Cron 触发巡检（需要 CRON_SECRET）
├── status.php             公开状态页
├── install.php            本地 XAMPP 安装向导
└── index.php              跳转到 admin/login.php
```

## 配置（提交 example，不提交真实文件）

1. 复制 `config/config.example.php` → `config/config.php`
2. 填入你自己的数据库和密钥（`your_db_password` 等只是占位符）：

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');
define('APP_URL', 'https://example.com/website_monitoring_system');
define('CRON_SECRET', 'change_this_cron_secret');
define('RECOVERY_KEY', 'change_this_recovery_key');
```

`config/config.php` 已列入 `.gitignore`，请勿 `git add -f` 强制加入。

## cPanel 上传

完整步骤见 **`CPANEL.md`**。

1. 上传源代码（不要带真实 config、zip、sql dump）
2. 在服务器上复制 example 为 `config/config.php` 并填写
3. phpMyAdmin 导入 `sql/cpanel_import.sql`（仅表结构 + 空 settings，无管理员密码）
4. 打开登录页，**自己创建管理员**，然后立刻改强密码
5. Settings 填 Telegram（保存在数据库，不要写进 Git）
6. 加 Cron，否则关掉 Dashboard 后不会发 Telegram

## XAMPP 本地安装

1. 启动 Apache 和 MySQL
2. 项目放到 `C:\xampp\htdocs\website_monitoring_system`
3. `php.ini` 启用 `mysqli`、`curl`
4. 打开 `http://localhost/website_monitoring_system/install.php`
5. 数据库：主机 `localhost`，库名如 `website_monitor`，用户 `root`，密码默认空
6. 创建管理员（密码至少 6 位）后进入 `admin/login.php`

若安装向导写不了配置：导入 `sql/schema.sql`，再手改 `config/config.php`，并用 `password_hash()` 写入 `admins` 表。

## Telegram

1. Telegram 搜索 [@BotFather](https://t.me/BotFather)，`/newbot`，复制 Bot Token
2. 打开你的机器人，先发一条消息（例如 `hello`）
3. 浏览器访问：`https://api.telegram.org/bot<TOKEN>/getUpdates`
4. JSON 里 `chat.id` 就是 Chat ID
5. Settings 保存 Token 和 Chat ID → **Send test message**

告警示例：

```
🔴 ALERT: Website DOWN

Website: Delivery_system
URL: https://example.com/delivery_system/
Status: DOWN
HTTP Code: 521 Web server is down
Response Time: N/A
Time: 2026-08-20 11:44:16
Reason: HTTP 521
```

- 第一次 DOWN：立即发
- 仍 DOWN：按 Settings 里的分钟数发 STILL DOWN（默认 5 分钟）
- 恢复 UP：发 RECOVERY
- 响应超过阈值：可选 SLOW
- 已通知过且未到提醒时间：不会重复发

## Cron（关掉后台仍要告警）

cPanel 共享主机**不会**在关网页后自己一直跑 PHP。必须加每分钟任务。

cPanel → **Cron Jobs** → Common Settings: **Once Per Minute**，Command 示例：

```text
curl -fsS "https://example.com/website_monitoring_system/cron.php?key=YOUR_CRON_SECRET" >/dev/null 2>&1
```

`YOUR_CRON_SECRET` 必须和 `config/config.php` 里的 `CRON_SECRET` 一致。不要把真实 key 写进文档或 Git。密钥不对会返回 403。

也可用 PHP CLI：

```text
* * * * * /usr/local/bin/php /home/USER/public_html/website_monitoring_system/includes/auto_monitor.php >/dev/null 2>&1
```

后台 Settings 会显示当前可用命令。超过约 2 分钟没有自动检查，Settings 会红字提醒 Cron 没在跑。

### Windows 本机

- Settings → **Start automatic monitor**
- 或双击 `start_auto_monitor.bat`
- 或管理员运行 `install_windows_task.bat`（每分钟一次）

电脑关机后监控会停。

## 状态判断

| 状态 | 含义 |
|------|------|
| **UP** | HTTP 200–399 |
| **DOWN** | 连不上、超时，或 4xx / 5xx |
| **SLOW** | 当前 UP，但响应时间超过阈值（默认 3000 ms） |
| **UNKNOWN** | 还未检查过 |

## 日常使用

1. 用你自己创建的管理员登录（安装后请立刻改密码）
2. Add website：名称、URL、间隔
3. Settings 配置 Telegram 并测试
4. 加上 cPanel Cron
5. Dashboard / Websites 看 UP、DOWN、响应时间
6. Status page 给别人看公开状态
7. Monitoring logs 查历史

## 安全 / 不要推到 GitHub 的内容

- 密码、密钥、Token：数据库、Telegram Bot Token、Chat ID、API Key、SSH 私钥、`.pem` / `.key`
- 真实配置：`.env`、`config/config.php`（有真实值的那份）、cPanel 账号
- 带真实用户/日志/告警的 SQL dump；**空表结构可以放**（`sql/schema.sql`、`sql/cpanel_import.sql`）
- 运行时：`cron/*.pid`、`config/installed.lock`、日志、缓存、上传文件
- 压缩包：`website_monitoring_system_cpanel.zip` 等（里面往往有完整配置）
- 源代码、CSS/JS、空表 SQL 可以放

管理员密码用 `password_hash()`；表单有 CSRF；`config/` 与 `includes/` 有 `.htaccess`。

## 常见问题

**Database connection failed**  
复制 `config.example.php` 为 `config/config.php`，填真实库名/用户/密码，并确认用户已授权该库。

**Invalid username or password**  
没有默认生产密码。若还没有管理员，打开登录页创建第一个账号。忘记密码用你自己的 `RECOVERY_KEY`。

**关掉 Dashboard 后 DOWN 不发 Telegram**  
没加 Cron。按上面 curl 命令每分钟跑一次 `cron.php`。并确认 Settings 里 Token / Chat ID 已保存、测试消息能收到。

**Telegram 测试失败**  
Token、Chat ID 要正确；必须先给机器人发过消息；服务器要能访问 `api.telegram.org`。

**网站一直 UNKNOWN**  
还没巡检。点 **Check**、**Refresh status** 或等待 Cron。

**cURL error**  
启用 `extension=curl` 后重启 PHP / Apache。
