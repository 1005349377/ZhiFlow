# ZhiFlow 生产环境部署指南

> 适用版本：Phase 0–7（Laravel 12 + PHP 8.3 + MySQL 8 + Redis + Next.js 16）
> 本地开发环境为 Ubuntu 22.04（见 `.agent/DECISIONS.md` D-001），本文按 Linux 生产服务器编写。

## 1. 部署拓扑

```text
Browser
  ├─ https://crm.example.com  → Nginx → Next.js 管理端（127.0.0.1:3000）
  └─ https://api.example.com  → Nginx → PHP-FPM 8.3 → Laravel API
                                                ├─ MySQL 8.0
                                                ├─ Redis（缓存/队列/限流）
                                                └─ 私有附件 storage/app/private
```

- 前后端分离部署，前端不直连数据库。
- 后端是权限、租户隔离、金额计算与数据范围的唯一可信执行层。
- 私有附件仅通过后端鉴权接口下载，Nginx 不暴露 `backend/storage` 目录。

## 2. 服务器要求

| 组件 | 要求 | 说明 |
|---|---|---|
| OS | Ubuntu 22.04 LTS | systemd 管理服务 |
| PHP | 8.3（CLI + FPM） | 扩展：pdo_mysql、redis、mbstring、xml、curl、zip、bcmath、intl、gd |
| Composer | 2.x | 生产使用 `--no-dev --optimize-autoloader` |
| Node.js / npm | Node 22 LTS 或经本地验证的 26.15.1 | 需与 `frontend/package-lock.json` 匹配 |
| MySQL | 8.0 | InnoDB、utf8mb4、`utf8mb4_unicode_ci` |
| Redis | 6.0+ | 生产必须设置密码并仅监听内网/本机 |
| Nginx | 1.18+ | 反向代理 + TLS |
| 其他 | Certbot（可选）、rsync、mysqldump | 证书与备份 |

PHP 上传限制需不小于附件上限（10MB）：确认 `php.ini` 中 `upload_max_filesize >= 12M`、`post_max_size >= 12M`。

## 3. 目录与权限

```text
/var/www/zhiflow/
  ├─ backend/                 Laravel 12
  │   ├─ .env                 640，仅运行用户可读，禁止入库
  │   ├─ public/              Nginx root，仅暴露该目录
  │   ├─ storage/             运行用户可写
  │   │   ├─ app/private/     私有附件（700/750）
  │   │   ├─ framework/       缓存、会话、视图编译
  │   │   └─ logs/            应用日志
  │   └─ bootstrap/cache/     运行用户可写
  ├─ frontend/                Next.js 16 管理端
  └─ deploy/                  nginx / systemd / scripts 模板
```

```bash
sudo useradd -r -s /usr/sbin/nologin zhiflow || true
sudo mkdir -p /var/www/zhiflow /var/backups/zhiflow
sudo chown -R www-data:www-data /var/www/zhiflow
sudo find /var/www/zhiflow/backend/storage -type d -exec chmod 750 {} \;
sudo find /var/www/zhiflow/backend/storage -type f -exec chmod 640 {} \;
sudo chmod -R 775 /var/www/zhiflow/backend/storage /var/www/zhiflow/backend/bootstrap/cache
sudo chmod 640 /var/www/zhiflow/backend/.env
```

> 若使用独立部署用户，请同步调整 `deploy/systemd/*.service` 中的 `User` / `Group`。

## 4. 数据库与 Redis

```sql
CREATE DATABASE zhiflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'zhiflow'@'127.0.0.1' IDENTIFIED BY '<强密码>';
GRANT ALL PRIVILEGES ON zhiflow.* TO 'zhiflow'@'127.0.0.1';
FLUSH PRIVILEGES;
```

- 生产环境使用独立强密码，禁止沿用本地开发密码。
- Redis 建议配置 `bind 127.0.0.1`、`requirepass <强密码>`，并在 `.env` 中填写 `REDIS_PASSWORD`。
- 发布或迁移前先执行备份，见 `docs/ops/BACKUP_RESTORE.md`。

## 5. 后端部署

```bash
cd /var/www/zhiflow/backend

# 1) 安装依赖
composer install --no-dev --optimize-autoloader

# 2) 配置环境变量（首次部署）
cp .env.example .env
php artisan key:generate --force
# 编辑 .env，参考下方生产配置项

# 3) 数据库迁移与首次初始化
php artisan migrate --force
# 首次部署执行；执行前设置 INITIAL_ADMIN_PASSWORD
# 已有环境新增权限点（如列表导入导出的 *.export / *.import）后也需重新执行以同步权限与默认角色
php artisan db:seed --force

# 3.5) 同步全国省市区字典（需先在 .env 配置 AMAP_WEB_KEY）
php artisan regions:sync

# 4) 生成缓存
php artisan optimize

# 5) 权限
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod 640 .env
```

### 生产环境关键配置项（`.env`）

```dotenv
APP_NAME=ZhiFlow
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com
APP_TIMEZONE=UTC
APP_LOCALE=zh_CN
APP_DISPLAY_TIMEZONE=Asia/Shanghai

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=14

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=zhiflow
DB_USERNAME=zhiflow
DB_PASSWORD=<强密码>

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=<强密码>
CACHE_STORE=redis
CACHE_PREFIX=zhiflow
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

FRONTEND_URL=https://crm.example.com
CORS_ALLOWED_ORIGINS=https://crm.example.com
SANCTUM_STATEFUL_DOMAINS=crm.example.com
TRUSTED_PROXIES=127.0.0.1,::1

SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax

FILESYSTEM_DISK=local

# 首次 db:seed 前设置强密码；首次登录后立即修改
INITIAL_ADMIN_PASSWORD=<首次管理员强密码>

# 高德地图 Web 服务 API Key（用于 php artisan regions:sync 同步全国省市区数据）
AMAP_WEB_KEY=<高德 Web 服务 Key>
```

说明：
- `APP_KEY` 由 `key:generate` 生成，已加密数据依赖该密钥，禁止随意轮换。
- 修改 `.env` 后执行 `php artisan optimize`（或至少 `php artisan config:cache`）。
- 当前使用 Sanctum Bearer Token 认证，`supports_credentials=false`；如后续改为 Cookie SPA 模式需同步调整 CORS 与 Sanctum 配置。
- 默认管理员账号为 `admin@zhiflow.test`，生产首次登录后必须立即修改密码；`db:seed` 幂等，不会覆盖已存在账号的密码。

## 6. 前端部署

```bash
cd /var/www/zhiflow/frontend
# .env.production（或 .env.local）中配置构建期 API 地址
# NEXT_PUBLIC_APP_NAME=ZhiFlow
# NEXT_PUBLIC_API_BASE_URL=https://api.example.com/api/v1
npm ci
npm run build
```

- `NEXT_PUBLIC_*` 在构建时注入，修改 API 地址后必须重新构建。
- 使用 `deploy/systemd/zhiflow-web.service` 托管生产进程（`npm run start -- -p 3000`）。
- 构建与运行用户需具备 `frontend/.next` 读写权限。

## 7. Nginx 与 systemd

```bash
# Nginx
sudo cp deploy/nginx/zhiflow-api.conf /etc/nginx/sites-available/zhiflow-api.conf
sudo cp deploy/nginx/zhiflow-web.conf /etc/nginx/sites-available/zhiflow-web.conf
# 修改域名与证书路径后启用
sudo ln -s /etc/nginx/sites-available/zhiflow-api.conf /etc/nginx/sites-enabled/
sudo ln -s /etc/nginx/sites-available/zhiflow-web.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx

# systemd
sudo cp deploy/systemd/zhiflow-web.service /etc/systemd/system/
sudo cp deploy/systemd/zhiflow-queue.service /etc/systemd/system/
sudo cp deploy/systemd/zhiflow-scheduler.service /etc/systemd/system/
sudo cp deploy/systemd/zhiflow-scheduler.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now zhiflow-web zhiflow-queue zhiflow-scheduler.timer
```

- 若服务器 Node/npm 路径不是 `/usr/bin/npm`，请调整 `zhiflow-web.service` 的 `ExecStart`。
- 队列 worker 当前用于预留异步任务能力，建议保持运行；日志通过 `journalctl -u zhiflow-queue -f` 查看。
- 定时任务由 `zhiflow-scheduler.timer` 每分钟执行 `php artisan schedule:run`；也可改用 cron：
  ```cron
  * * * * * cd /var/www/zhiflow/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
  ```
- 防火墙仅开放 22/80/443，MySQL 与 Redis 不对外开放。

## 8. 健康检查与冒烟验证

```bash
curl -fsS https://api.example.com/up
```

- `/up` 返回 200 表示 Laravel 应用与基础引导正常。
- 冒烟检查：管理员登录 → 工作台 → 客户列表 → 合同/订单 → 案件 → 收款/退款 → 报表与导出 → 附件上传下载 → 操作日志。
- 浏览器控制台无 error；Nginx 与 Laravel 日志无异常。

## 9. 发布与回滚

### 发布步骤

1. 备份数据库与私有附件，确认备份文件校验通过。
2. 拉取目标版本代码（建议使用 tag 或固定 commit）。
3. 后端：`composer install --no-dev --optimize-autoloader` → `php artisan migrate --force` → `php artisan optimize`。
4. 前端：`npm ci && npm run build`。
5. 重启 `zhiflow-web`、`zhiflow-queue`，重载 Nginx。
6. 执行冒烟验证与发布检查清单（`docs/ops/RELEASE_CHECKLIST.md`）。

### 回滚

- 代码回滚到上一稳定 tag/commit，重新安装依赖并构建前端。
- 若本次包含迁移且必须回滚结构，先确认迁移 `down()` 可安全执行并已备份；仅在明确授权后执行 `php artisan migrate:rollback --step=N`。
- 涉及数据破坏或无法安全回滚时，按 `docs/ops/BACKUP_RESTORE.md` 恢复数据库与私有附件备份。
- 回滚后重新执行 `php artisan optimize`、重启服务并做冒烟验证。

## 10. 安全加固清单

- [ ] `APP_ENV=production`、`APP_DEBUG=false`、`LOG_LEVEL=warning`。
- [ ] 独立数据库/Redis 强密码，MySQL/Redis 仅本机监听。
- [ ] HTTPS 证书有效，稳定后开启 HSTS。
- [ ] `CORS_ALLOWED_ORIGINS`、`FRONTEND_URL` 仅包含实际前端域名。
- [ ] Nginx 仅指向 `backend/public`，禁止访问 `.env`、日志、备份与隐藏文件。
- [ ] `backend/storage` 与 `backend/bootstrap/cache` 权限最小化。
- [ ] 首次登录后修改默认管理员密码，按岗位创建独立账号并分配最小权限。
- [ ] 私有附件经鉴权下载，备份文件权限 `600` 并异地保存。
- [ ] 定期检查操作日志、异常日志与队列日志，不记录密码/Token/敏感证件信息。
