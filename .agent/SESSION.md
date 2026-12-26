# Session Handoff

## Completed
- Phase 7 测试补齐：新增 `BusinessTenantIsolationTest`（业务跨租户列表/详情/导出/附件）、`DataScopeAccessTest`（四种数据范围与部门子树、跨模块列表/报表/写操作）、`FileAccessSecurityTest`（合同/案件附件认证、租户、数据范围、IDOR、类型/大小、缺失文件）、`CriticalFlowTest`（线索→客户→商机→报价→合同→订单→案件→收款→退款→报表/导出/审计）。
- 后端加固与配置：未认证 API 请求统一 401 JSON（修复重定向到不存在登录路由）；新增 `config/cors.php` 限制来源；`TRUSTED_PROXIES` 支持；`DatabaseSeeder` 支持 `INITIAL_ADMIN_PASSWORD`；新增迁移 `2026_12_26_000014_add_query_performance_indexes`。
- 运维资产：`deploy/nginx/{zhiflow-api,zhiflow-web}.conf`、`deploy/systemd/{zhiflow-web,zhiflow-queue,zhiflow-scheduler}.service|.timer`、`deploy/scripts/{backup.sh,restore.sh}`。
- 备份恢复演练：使用 `/tmp` 临时独立 MySQL 实例（端口 3307）恢复备份，逐表对比 44 张表 / 564 行行数与 `CHECKSUM TABLE` 0 差异；私有附件 2/2 文件 SHA-256 一致；临时库、临时实例与临时目录已清理，开发库未修改。
- 文档：新增 `docs/ops/{DEPLOYMENT,BACKUP_RESTORE,PERFORMANCE,RELEASE_CHECKLIST}.md`；更新 README、API、DATABASE、ARCHITECTURE、DECISIONS（D-022）、CURRENT、TASKS、SESSION。

## Changed Files
- 后端新增/修改：`backend/tests/Feature/{BusinessTenantIsolationTest,DataScopeAccessTest,FileAccessSecurityTest,CriticalFlowTest}.php`、`backend/database/migrations/2026_12_26_000014_add_query_performance_indexes.php`、`backend/bootstrap/app.php`、`backend/config/{cors,trustedproxy}.php`、`backend/database/seeders/DatabaseSeeder.php`、`backend/.env.example`。
- 部署与脚本：`deploy/nginx/{zhiflow-api,zhiflow-web}.conf`、`deploy/systemd/{zhiflow-web,zhiflow-queue,zhiflow-scheduler}.service|.timer`、`deploy/scripts/{backup.sh,restore.sh}`。
- 前端：`frontend/.env.example`。
- 文档：`docs/ops/*`、`docs/{api/API.md,database/DATABASE.md,architecture/ARCHITECTURE.md}`、`README.md`、`.agent/{CURRENT,TASKS,DECISIONS,SESSION}.md`。

## Decisions
- D-022：API 未认证统一 401 JSON；CORS 仅允许配置来源；新增列表/报表组合索引；备份恢复脚本通过 `MYSQL_PWD` 传递密码并默认拒绝覆盖已有库/业务库；生产管理员初始密码通过 `INITIAL_ADMIN_PASSWORD` 设置；运维文档统一放在 `docs/ops/`。

## Tests
- `cd backend && php artisan test` → 85 passed（1351 assertions，SQLite 内存库；Phase 7 新增 8 个测试）。
- `cd backend && php artisan migrate --force` → 已执行 `2026_12_26_000014_add_query_performance_indexes`。
- 本地 MySQL `EXPLAIN` 验证：列表查询命中新增索引并消除 filesort；案件期限查询命中 `ip_cases_tenant_id_next_deadline_at_index`。
- 备份恢复演练：`backup.sh` 生成 db + storage 备份；`restore.sh` 恢复到临时库与临时附件目录；44 表 / 564 行行数与 CHECKSUM 0 差异；附件 2/2 文件 SHA 一致。
- 前端校验：`npx tsc --noEmit`、`npm run lint`、`npm run build` 均通过（26 个页面路由）。
- 健康检查：本地 `GET http://127.0.0.1:8000/up` 返回 200。

## Known Issues
- Phase 7 改动尚未提交推送，等待用户确认。
- 本地开发库保留 Phase 3–6 联调数据；清理需明确授权执行 `migrate:fresh --seed`。
- 生产恢复账号需具备目标库创建/恢复权限，或由 DBA 预建目标库并授权（本地开发账号无 `CREATE DATABASE` 权限）。
- 本地数据量小，部分报表聚合查询优化器仍可能选择 `tenant_id` 前缀；生产需开启慢查询日志并按 `docs/ops/PERFORMANCE.md` 复核。

## Next Task
- 提交并推送 Phase 7；随后按 `docs/ops/DEPLOYMENT.md` 与 `docs/ops/RELEASE_CHECKLIST.md` 准备生产环境上线。

## Context To Load
- `AGENTS.md`、`.agent/CURRENT.md`、`.agent/TASKS.md`
- `docs/ops/DEPLOYMENT.md`、`docs/ops/BACKUP_RESTORE.md`、`docs/ops/PERFORMANCE.md`、`docs/ops/RELEASE_CHECKLIST.md`
- `deploy/` 模板与脚本
