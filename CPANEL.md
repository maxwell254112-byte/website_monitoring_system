# cPanel 上传说明

把整个 `website_monitoring_system` 文件夹上传到 cPanel（File Manager 或 FTP），例如 `public_html/website_monitoring_system/`。

**不要上传**带真实密码的 `config/config.php` 到公开仓库。服务器上应单独复制并填写。

## 1. 配置文件

1. 复制 `config/config.example.php` → `config/config.php`
2. 填入你自己的值（不要用文档里的示例字面量当密码）：

- `DB_HOST`：一般是 `localhost`
- `DB_NAME`：`your_database_name`
- `DB_USER`：`your_db_user`
- `DB_PASS`：`your_db_password`
- `APP_URL`：`https://example.com/website_monitoring_system`
- `CRON_SECRET`：自己生成的随机字符串
- `RECOVERY_KEY`：自己生成的恢复密钥

cPanel → **MySQL Databases**：创建数据库，把用户勾上 **ALL PRIVILEGES** 加到这个库。

## 2. 导入表结构

phpMyAdmin → 选中你的数据库 → Import → `sql/cpanel_import.sql`

不要用带 `CREATE DATABASE` 的 `sql/schema.sql`（除非是本地空库）。

导入后打开登录页，**自己创建第一个管理员**。创建后请立刻在 Settings 改密码。

## 3. PHP

需要 `mysqli`、`curl`。

## 4. Cron（关掉网页也能发 Telegram）

cPanel → **Cron Jobs** → Common Settings: **Once Per Minute**。

Command 示例（把域名和密钥换成你的）：

```text
curl -fsS "https://example.com/website_monitoring_system/cron.php?key=YOUR_CRON_SECRET" >/dev/null 2>&1
```

或 PHP CLI：

```text
/usr/local/bin/php /home/USER/public_html/website_monitoring_system/includes/auto_monitor.php
```

`YOUR_CRON_SECRET` 必须和 `config/config.php` 里的 `CRON_SECRET` 一致。不要把真实 key 写进 README 或公开仓库。

后台 Settings 也会显示当前服务器上的命令。

## 5. 打开网站

`https://example.com/website_monitoring_system/` → `admin/login.php`

公开状态页：`https://example.com/website_monitoring_system/status.php`

## 6. Telegram

登录后 → Settings → 填 Bot Token 和 Chat ID → Send test message。Token 存在数据库里，不要写进 Git。

## 不要上传到 GitHub

- `config/config.php`（有真实值的那份）
- `.env`、数据库 dump、`*.zip`、`config/installed.lock`、`*.pid`、日志
- Telegram Token / Chat ID、SSH 私钥
