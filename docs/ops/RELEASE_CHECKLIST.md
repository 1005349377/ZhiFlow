# ZhiFlow 发布检查清单

> 每次发布前复制本清单或按项勾选；未通过项禁止发布。涉及数据库恢复或不可逆迁移时必须获得明确授权。

## 1. 发布前：代码与测试

- [ ] 目标版本已合并到发布分支，记录 commit/tag。
- [ ] `git status` 无未提交改动；无 `.env`、密钥、Token、真实客户数据、日志或构建产物入库。
- [ ] 后端全量测试通过：`cd backend && php artisan test`。
- [ ] 前端类型检查、Lint、生产构建通过：
  - [ ] `cd frontend && npx tsc --noEmit`
  - [ ] `cd frontend && npm run lint`
  - [ ] `cd frontend && npm run build`
- [ ] 依赖变更已审查：`composer.lock`、`package-lock.json` 与代码一致。
- [ ] 新增/修改迁移已评审：字段、索引、默认值、回滚 `down()` 与大数据量执行风险。
- [ ] API、权限、数据范围、业务规则变更已同步更新对应文档。
- [ ] 已准备回滚版本（上一稳定 tag/commit）与回滚说明。

## 2. 发布前：环境与备份

- [ ] 已执行数据库与私有附件备份，备份文件校验通过（`gzip -t`、大小合理）。
- [ ] 备份已复制到异地或安全位置（生产要求）。
- [ ] MySQL、Redis 服务正常；磁盘空间充足（含数据库、附件、日志与备份）。
- [ ] PHP 上传限制满足附件需求（`upload_max_filesize`、`post_max_size >= 12M`）。
- [ ] HTTPS 证书有效且未临近过期。
- [ ] 生产 `.env` 检查：
  - [ ] `APP_ENV=production`、`APP_DEBUG=false`、`LOG_LEVEL=warning`
  - [ ] `APP_URL`、`FRONTEND_URL`、`CORS_ALLOWED_ORIGINS`、`SANCTUM_STATEFUL_DOMAINS` 为实际域名
  - [ ] `TRUSTED_PROXIES` 仅包含实际反向代理 IP
  - [ ] `SESSION_SECURE_COOKIE=true`
  - [ ] 数据库、Redis 使用独立强密码
  - [ ] `INITIAL_ADMIN_PASSWORD` 已设置（首次部署）且不沿用默认密码
- [ ] Nginx 配置检查通过：`sudo nginx -t`。
- [ ] 队列 worker 与定时任务状态正常：`systemctl status zhiflow-queue zhiflow-scheduler.timer`。
- [ ] 已通知相关用户维护窗口（如需）。

## 3. 发布执行

- [ ] 可选：开启维护模式 `php artisan down`。
- [ ] 拉取目标版本代码（tag/commit）。
- [ ] 后端：`composer install --no-dev --optimize-autoloader`。
- [ ] 后端：`php artisan migrate --force`（首次部署执行 `php artisan db:seed --force`；如本次新增权限点，也需重新执行以同步 `permissions` 表与默认角色，自定义角色随后手动勾选新权限）。
- [ ] 后端：`php artisan optimize`。
- [ ] 前端：`npm ci && npm run build`。
- [ ] 重启服务：`zhiflow-web`、`zhiflow-queue`；重载 Nginx。
- [ ] 如开启维护模式：`php artisan up`。
- [ ] 修正文件权限：`storage`、`bootstrap/cache` 属主为运行用户，`.env` 为 `640`。

## 4. 发布后验证

- [ ] `GET https://api.example.com/up` 返回 200。
- [ ] 管理员可登录、退出，菜单与权限正常。
- [ ] 工作台数据加载正常。
- [ ] 核心列表与详情可用：客户、线索、商机、报价、合同、订单、案件、收款、退款、报表。
- [ ] 权限与数据范围抽检：不同角色/数据范围账号可见范围符合预期；无权限接口返回 403。
- [ ] 附件上传、详情不暴露存储路径、鉴权下载、删除清理正常。
- [ ] 报表统计数字与业务单据一致；CSV 导出成功并写审计日志。
- [ ] 业务列表导入导出抽检：有 `*.export` / `*.import` 权限的账号可见对应按钮并成功导出/导入模板；无权限账号接口返回 403；导入错误行整批回滚且提示行级错误。
- [ ] 关键操作审计日志正常记录。
- [ ] 队列与定时任务日志无异常；Laravel 日志无新增错误。
- [ ] 浏览器控制台无 error，静态资源加载正常。

## 5. 回滚预案

- [ ] 触发条件：核心流程不可用、权限/数据错误、接口大量 5xx、迁移导致数据异常。
- [ ] 代码回滚：切回上一稳定版本 → 重装依赖 → 重新构建前端 → 重启服务。
- [ ] 数据库回滚：优先使用经过评审且已备份的 `down()` 迁移；不可逆变更按 `docs/ops/BACKUP_RESTORE.md` 恢复备份，恢复前开启维护模式并停止队列。
- [ ] 回滚后重新执行冒烟验证，并记录回滚原因与影响范围。

## 6. 安全与合规复核

- [ ] 默认管理员密码已修改；离职人员账号已停用。
- [ ] 未在日志、接口响应、导出文件或前端暴露密码、Token、证件号等敏感信息。
- [ ] Nginx 禁止访问隐藏文件、`.env`、日志与备份文件；`backend/storage` 不在 Web 根目录。
- [ ] 操作审计日志保留策略与备份策略已确认。
- [ ] 生产环境未使用本地开发默认凭据与测试数据。

## 7. 发布记录

| 日期 | 版本/Commit | 操作人 | 结果 | 备注 |
|---|---|---|---|---|
|  |  |  |  |  |
