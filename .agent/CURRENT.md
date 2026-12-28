# CURRENT

## 当前阶段
- Phase 0：仓库与环境初始化 —— 已完成。
- Phase 0.5：前端基础框架与共享组件库 —— 已完成。
- Phase 1：基础框架与权限 —— 已完成。
- Phase 2：客户与线索 —— 已完成。
- Phase 3：销售管理（商机、报价、提醒） —— 已完成。
- Phase 4：合同与订单（服务项目、合同、合同附件、订单、订单生成案件入口） —— 已完成并已提交推送（`3d6ae19`、`99c6210`）。
- Phase 5：知识产权案件（案件列表/详情、商标/专利/版权类型字段、案件主体、进度事件、期限提醒、案件附件） —— 已完成并已提交推送（`557481e`、`c8df4fc`）。
- Phase 6：财务与报表（收款登记、退款申请与审批、收款退款汇总、经营统计、权限范围内 CSV 导出） —— 已完成并已提交推送（`5ac66de`、`fdf2b40`）。
- Phase 7：稳定性与部署（测试补齐、索引检查、生产配置与部署文档、备份恢复演练、发布检查清单） —— 已完成并已提交推送（`7e1f957`，与多标签页合并提交）。
- 增量功能：后台多标签页 —— 已完成并已提交推送（`7e1f957`；标签列表会话持久化、快速切换、单独关闭、滚动位置恢复、列表筛选/分页/排序与详情 Tab 状态保留、退出登录清理）。
- 增量功能：业务列表导入导出 —— 已完成并已提交推送（`787c1c1`；14 个业务列表导出、8 个模块 CSV 导入、模板下载、全量校验事务写入、独立 `*.export` / `*.import` 权限、租户/数据范围/审计、前后端联调验证）。
- 增量功能：工作台经营看板 —— 已完成并已提交推送（`4268003`；权限感知：经营概览 8 项指标、近 7 天跟进提醒与案件期限、近 6 个月回款趋势、最近跟进与最近案件；复用现有接口与数据范围过滤；前端类型检查/lint/构建与浏览器验证通过）。
- 增量功能：客户管理省市区联动 —— 已完成并通过测试/构建与浏览器联调；本地已配置高德 Key 并执行 `regions:sync`（34 省 / 390 市 / 3213 区县）；兼容港澳无城市层级与无区县层级城市；客户列表新增「省市区」列，详情展示省份/城市/区县；README 已补充 6 张界面截图、clone 快速开始与数据库说明。

## 当前模块
- Phase 1–6 业务模块保持稳定：组织权限、客户与线索、商机/报价/提醒、服务项目/合同/订单/案件、收款/退款/报表。
- Phase 7 新增稳定性与运维资产：
  - 测试：`BusinessTenantIsolationTest`、`DataScopeAccessTest`、`FileAccessSecurityTest`、`CriticalFlowTest`。
  - 索引迁移：`2026_12_26_000014_add_query_performance_indexes`（列表/报表索引）。
  - 部署模板：`deploy/nginx/{zhiflow-api,zhiflow-web}.conf`、`deploy/systemd/{zhiflow-web,zhiflow-queue,zhiflow-scheduler}.service|.timer`。
  - 备份恢复脚本：`deploy/scripts/{backup.sh,restore.sh}`。
  - 运维文档：`docs/ops/{DEPLOYMENT,BACKUP_RESTORE,PERFORMANCE,RELEASE_CHECKLIST}.md`。

## 环境（已验证）
- OS：Ubuntu 22.04.5 LTS（Linux），systemd 可用。
- PHP 8.3.37 / Composer 2.11.4 / Node 26.15.1 / npm 11.21.3（Node 位于 `/home/lizhenyu/.trae-cn/binaries/node/versions/26.15.1/bin`，非登录 Shell 需手动加入 PATH）。
- MySQL 8.0.46（库 `zhiflow`，账号 `zhiflow@127.0.0.1`，密码在 `backend/.env`）。
- Redis 6.0.16（本机无密码，仅开发用）。
- Git：分支 main，远程 origin 已推送至 GitHub（Phase 4 提交 `3d6ae19`、`99c6210`；Phase 5 `557481e`、`c8df4fc`；Phase 6 `5ac66de`、`fdf2b40`）。

## 后端现状（backend/，Laravel 12.78.0）
- 依赖：laravel/sanctum、spatie/laravel-permission 8.6（团队模式，团队键 `tenant_id`）。
- 迁移：Phase 1–6 全部表 + Phase 7 `2026_12_26_000014_add_query_performance_indexes`（列表/报表索引）；已在本地 MySQL 执行 `migrate`。
- Phase 7 核心变更：
  - 新增 4 个 Feature Test 文件、8 个测试：完整业务闭环、业务跨租户隔离、四种数据范围接口校验、合同/案件附件安全（认证/租户/数据范围/IDOR/类型大小/缺失文件）。
  - 未认证 API 请求统一返回 401 JSON（`bootstrap/app.php` `redirectGuestsTo(fn () => null)`），修复未认证非 JSON 请求重定向到不存在登录路由的问题。
  - 新增 `config/cors.php`（仅允许 `FRONTEND_URL` / `CORS_ALLOWED_ORIGINS`）与 `config/trustedproxy.php`（`TRUSTED_PROXIES` 按需信任代理）。
  - `DatabaseSeeder` 支持 `INITIAL_ADMIN_PASSWORD`，生产环境提示不再输出默认密码。
  - 新增性能索引：各软删除业务表 `(tenant_id, deleted_at, created_at)`、`quotes/follow_ups (tenant_id, created_at)`、`refunds (tenant_id, status, refunded_at)`。
- 测试：`tests/Feature` 92 个测试 / 全部通过（SQLite 内存库，1508 assertions）；全量测试已执行。
- 业务列表导入导出（增量）：
  - 服务：`ListExportService`（14 个模块导出查询、筛选复用、数据范围、10000 行上限）、`ListImportService`（8 个模块模板与导入、全量校验、事务写入、审计）、`Support/Csv`（UTF-8 BOM、公式注入防护）。
  - 控制器与路由：`ListTransferController`（`/{module}/export`、`/{module}/import-template`、`/{module}/import`）；新增独立权限点 14 个 `*.export` 与 8 个 `*.import`（`config/permissions.php`），`DatabaseSeeder` 已为默认角色分配并已重新执行 Seeder 同步本地库；复杂单据（报价/合同/订单/案件/收款/退款）仅支持导出。
  - 导入规则：CSV UTF-8，最大 5MB / 1000 行；表头必须与模板一致；枚举兼容中文标签与英文值；关联数据校验租户与数据范围；任意行失败整批不入库并返回行级错误；成功写 `{实体}.imported` 与逐条创建审计。
  - 测试：新增 `ListTransferTest`（7 个测试 / 157 assertions），覆盖独立导出/导入权限校验，全量 92 个测试通过。

## 前端现状（frontend/，Next.js 16.5.3）
- 共享组件与登记表见 `docs/frontend/COMPONENT_REGISTRY.md`。
- 多标签页：`components/layout/page-tabs.tsx` + `hooks/use-tab-state.ts`，已接入 `DashboardShell`；列表页筛选/分页/排序、`SearchForm` 输入草稿与客户/商机详情页 `activeTab` 按标签页保留；退出登录调用 `clearAllTabStorage()` 清理。
- Phase 7 未改动前端业务代码；`frontend/.env.example` 补充生产 API 地址示例与构建期注入说明；本地 IP 访问新增 `frontend/.env.local` 与 `next.config.ts` 的 `allowedDevOrigins`。
- 业务列表导入导出（增量）：新增 `services/transfer.ts`、`components/shared/import-export-actions.tsx`，已接入客户、联系人（客户详情 Tab）、客户标签、线索、跟进、商机、商机阶段、服务项目、报价、合同、订单、案件、收款、退款列表；导出携带当前筛选/排序参数，按钮按独立 `*.export` / `*.import` 权限显示，导入弹窗支持下载模板、上传文件与行级错误展示。
- 收尾验证：`npx tsc --noEmit`、`npm run lint`、`npm run build` 均通过（26 个页面路由）；浏览器实测客户列表导出成功提示、导入弹窗与模板下载入口正常。
- 工作台经营看板（增量）：`app/(dashboard)/dashboard/page.tsx` 展示权限感知经营概览 8 卡片（客户/线索转化/商机/合同/订单待收/回款净额/案件/待审批退款）、近 7 天跟进提醒与案件期限、近 6 个月回款趋势、最近跟进与最近案件；复用现有接口与数据范围过滤，无新增后端接口或迁移。

## 部署与运维资产（Phase 7）
- 生产配置模板：`backend/.env.example`（含 `CORS_ALLOWED_ORIGINS`、`TRUSTED_PROXIES`、`INITIAL_ADMIN_PASSWORD` 等生产说明）。
- Nginx：`deploy/nginx/zhiflow-api.conf`（Laravel public + PHP-FPM）、`deploy/nginx/zhiflow-web.conf`（Next.js 反向代理）。
- systemd：`zhiflow-web`、`zhiflow-queue`、`zhiflow-scheduler.timer`。
- 备份恢复：`deploy/scripts/backup.sh`（mysqldump 单事务 + 私有附件归档 + 保留天数清理）与 `restore.sh`（覆盖保护、确认、归档路径校验）。
- 备份恢复演练（2026-12-26）：临时独立 MySQL 实例恢复后逐表对比 44 张表 / 564 行 `CHECKSUM` 与行数 0 差异，附件 2/2 文件 SHA 一致，临时库/实例/目录已清理；本地开发库未被修改。
- 文档：`docs/ops/DEPLOYMENT.md`、`docs/ops/BACKUP_RESTORE.md`、`docs/ops/PERFORMANCE.md`、`docs/ops/RELEASE_CHECKLIST.md`；同步更新 README、API、DATABASE、ARCHITECTURE、DECISIONS（D-022）。

## 客户省市区联动（增量）
- 后端：迁移 `2026_12_26_000015_create_regions_table` 已执行（新增 `regions` 表与 `customers.province_code/city_code/district_code`）；新增 `Region` 模型、`RegionController`（`GET /api/v1/regions`）、`RegionResource`、`RegionService`、`SyncRegions` 命令（`regions:sync [--fresh]`）；客户新增/编辑校验区域编码层级并回写标准名称；新增 `RegionTest` 5 个测试。
- 配置：`backend/config/services.php` 增加 `services.amap.key`（`AMAP_WEB_KEY`）与 `district_url`；`backend/.env.example` 已补充。
- 前端：`types/api.ts` 增加 `RegionOption` 与客户编码字段；新增 `services/regions.ts`；新增可复用共享组件 `components/shared/region-cascader.tsx`（受控省市区三级联动，内置加载/空/错误/历史名称提示），并接入 `customer-form-sheet.tsx`。
- 验证：后端全量 99 个测试通过（1555 assertions）；前端 `tsc --noEmit`、`lint`、`build` 通过；本地 `regions:sync` 成功同步 3637 条（34 省 / 390 市 / 3213 区县）；浏览器实测新增客户选择广东省/深圳市/南山区保存成功，编辑回填正常，详情页「所在地区」显示正确。
- 修复：兼容非标准三级结构——香港/澳门特别行政区为「省 → 区县」（无城市层级），城市选择禁用并显示「无城市层级」，区县直接从省下级加载；东莞、中山等无区县层级城市区县显示「无区县」；缺失层级编码提交 `null`，后端校验通过。浏览器实测澳门特别行政区→花王堂区保存成功。
- 展示：客户列表新增「省市区」列（按 省 / 市 / 区 拼接，缺失层级自动省略）；客户详情「基本信息」拆分为「省份」「城市」「区县」三项展示。浏览器验证通过。
- 数据：本地开发库新增联调客户「省市区联调客户」（KH-2026-0006）与「澳门联调客户」（KH-2026-0008）。

## 阻塞项 / 待确认
- 暂无代码阻塞项；生产上线前需按 `docs/ops/DEPLOYMENT.md` 与 `docs/ops/RELEASE_CHECKLIST.md` 准备服务器、域名、HTTPS、环境变量，并在新增权限点后执行 Seeder 同步权限。
- 本地开发库中留有 Phase 3–6 联调数据（`Phase3 联调客户`、`HT-2026-0001`、`DD-2026-0001`、`AJ-2026-0001/0002/0003`、`SK-2026-0001`、`TK-2026-0001` 等）；需要干净数据可执行 `php artisan migrate:fresh --seed`（仅本地开发库，属破坏性操作，需明确授权）。
- 生产上线前需按 `docs/ops/DEPLOYMENT.md` 配置真实域名、HTTPS、强密码、`INITIAL_ADMIN_PASSWORD`、Nginx/systemd，并按 `docs/ops/RELEASE_CHECKLIST.md` 执行发布检查。

## 下一任务
- 按 `docs/ops/DEPLOYMENT.md` 与 `docs/ops/RELEASE_CHECKLIST.md` 准备生产环境上线；部署时执行 `php artisan migrate --force` 与 `php artisan db:seed --force`（同步新增权限点）。
