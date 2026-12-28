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

## 增量功能：业务列表导入导出（2026-12-26）
- 后端：`ListExportService`（14 模块导出）、`ListImportService`（8 模块导入与模板）、`ListTransferController`、`Support/Csv`；路由 `GET /{module}/export`、`GET /{module}/import-template`、`POST /{module}/import`；新增独立权限点 14 个 `*.export` 与 8 个 `*.import`，已重新执行 Seeder 同步本地默认角色。
- 前端：`services/transfer.ts`、`components/shared/import-export-actions.tsx`，接入客户、联系人（客户详情 Tab）、客户标签、线索、跟进、商机、商机阶段、服务项目、报价、合同、订单、案件、收款、退款列表。
- 测试：`php artisan test` → 92 passed（1508 assertions）；`npx tsc --noEmit`、`npm run lint`、`npm run build` 通过；浏览器实测客户列表导出成功提示、导入弹窗与模板下载入口正常；真实接口验证管理员已获得 `customers.export` / `customers.import`。
- 文档：更新 API.md、COMPONENT_REGISTRY.md、CURRENT.md、TASKS.md、SESSION.md。

## 增量功能：工作台经营看板（2026-12-26）
- 前端：`frontend/src/app/(dashboard)/dashboard/page.tsx` 重构为权限感知看板；复用 `/reports/summary`、`/follow-up-reminders`、`/ip-case-deadlines`、`/follow-ups`、`/ip-cases` 接口，不新增后端接口与迁移。
- 模块：经营概览 8 卡片、待办与提醒（跟进提醒/案件期限）、趋势与动态（近 6 个月回款趋势/最近跟进/最近案件）、当前账号与快捷入口。
- 验证：`npx tsc --noEmit`、`npm run lint`、`npm run build` 通过；浏览器实测管理员工作台 8 张经营概览卡片、跟进提醒（已逾期 0 / 即将到期 2）、案件期限（已逾期 0 / 即将到期 1）、回款趋势、最近跟进与最近案件均正常渲染，控制台无错误。
- 文档：更新 README.md、CURRENT.md、TASKS.md、SESSION.md；已提交推送（`4268003`）。

## 增量功能：客户管理省市区联动（2026-12-27）
- 后端：新增 `regions` 字典表迁移 `2026_12_26_000015_create_regions_table`（已执行本地 MySQL）；新增 `Region`、`RegionResource`、`RegionController`（`GET /api/v1/regions`）、`RegionService`、`SyncRegions`（`php artisan regions:sync [--fresh]`）；`customers` 新增 `province_code`/`city_code`/`district_code`；客户新增/编辑校验编码存在性与父子层级并回写标准名称，子级编码缺父级时自动补全；`config/services.php` 增加 `services.amap`，`.env.example` 增加 `AMAP_WEB_KEY`。
- 前端：新增 `services/regions.ts`；`types/api.ts` 增加 `RegionOption` 与客户编码字段；新增共享组件 `components/shared/region-cascader.tsx`（受控省市区三级联动，含加载/空/错误/历史名称提示）并接入 `customer-form-sheet.tsx`；组件文档已登记到 `docs/frontend/COMPONENT_REGISTRY.md`。
- 测试：`php artisan test` → 97 passed（1541 assertions，新增 `RegionTest` 5 个）；前端 `npx tsc --noEmit`、`npm run lint`、`npm run build` 通过。
- 文档：更新 API.md、CUSTOMER.md、DATABASE.md、DEPLOYMENT.md、README.md、CURRENT.md、TASKS.md、SESSION.md。
- 联调：本地 `backend/.env` 已配置高德 Web 服务 Key（不写入文档/提交），执行 `php artisan regions:sync` 成功同步 3637 条（34 省 / 390 市 / 3213 区县）；浏览器实测新增客户选择广东省/深圳市/南山区保存成功、编辑回填正常；客户详情页补充「所在地区」展示并验证通过（`广东省 / 深圳市 / 南山区`）。本地开发库新增联调客户「省市区联调客户」（KH-2026-0006）。
- BUG 修复（无城市/无区县层级）：`RegionCascader` 根据下级 `level` 识别非标准三级结构；香港/澳门特别行政区城市选择禁用并显示「无城市层级」、区县直接从省下级加载，东莞/中山等无区县城市显示「无区县」；缺失层级提交 `null`，后端 `RegionService` 已兼容。新增 2 个后端测试，`RegionTest` 7 个、全量 99 个测试通过（1555 assertions）；前端类型检查/Lint/构建通过；浏览器实测澳门特别行政区→花王堂区保存成功（新增联调客户「澳门联调客户」KH-2026-0008）。
- 展示调整：客户列表新增「省市区」列（省 / 市 / 区拼接）；客户详情基本信息拆分为「省份」「城市」「区县」三项。前端类型检查/Lint/构建通过，浏览器验证列表与详情展示正确。
- README：新增 `docs/images/` 6 张桌面端界面截图（工作台、客户管理、客户详情、合同管理、案件管理、统计报表）；补充功能概览、项目结构、从 clone 到本地运行的快速开始、数据库是否随仓库提交说明（仅迁移与 Seeder 入库，本地数据/`.sql`/`.env` 不入库）、省市区同步与生产部署入口。

## Known Issues
- 暂无代码阻塞项；Phase 7 与多标签页已于 `7e1f957` 提交推送，业务列表导入导出与独立权限控制已于 `787c1c1` 提交推送；生产上线前需同步执行 Seeder 以写入新增权限点。
- 本地开发库保留 Phase 3–6 联调数据；清理需明确授权执行 `migrate:fresh --seed`。
- 生产恢复账号需具备目标库创建/恢复权限，或由 DBA 预建目标库并授权（本地开发账号无 `CREATE DATABASE` 权限）。
- 本地数据量小，部分报表聚合查询优化器仍可能选择 `tenant_id` 前缀；生产需开启慢查询日志并按 `docs/ops/PERFORMANCE.md` 复核。

## Next Task
- 按 `docs/ops/DEPLOYMENT.md` 与 `docs/ops/RELEASE_CHECKLIST.md` 准备生产环境上线；部署时执行 `php artisan migrate --force` 与 `php artisan db:seed --force`（同步新增权限点）。

## Context To Load
- `AGENTS.md`、`.agent/CURRENT.md`、`.agent/TASKS.md`
- `docs/ops/DEPLOYMENT.md`、`docs/ops/BACKUP_RESTORE.md`、`docs/ops/PERFORMANCE.md`、`docs/ops/RELEASE_CHECKLIST.md`
- `deploy/` 模板与脚本
