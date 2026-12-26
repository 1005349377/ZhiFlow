# CURRENT

## 当前阶段
- Phase 0：仓库与环境初始化 —— 已完成。
- Phase 0.5：前端基础框架与共享组件库 —— 已完成。
- Phase 1：基础框架与权限 —— 已完成。
- Phase 2：客户与线索 —— 已完成。
- Phase 3：销售管理（商机、报价、提醒） —— 已完成。
- Phase 4：合同与订单（服务项目、合同、合同附件、订单、订单生成案件入口） —— 已完成并已提交推送（`3d6ae19`、`99c6210`）。
- Phase 5：知识产权案件（案件列表/详情、商标/专利/版权类型字段、案件主体、进度事件、期限提醒、案件附件） —— 已完成并已提交推送（后端 API + 前端页面 + 72 个测试通过 + 真实接口与浏览器联调验证，`557481e`）。
- 下一步：Phase 6 财务与报表，等待用户确认。

## 当前模块
- Phase 5 已交付案件列表 `/cases`（筛选/排序/详情/新增编辑/状态流转/期限/主体/事件/附件）、期限提醒 `/case-deadlines`（天数范围/逾期与即将到期统计）、客户详情案件 Tab 接入真实数据。
- 订单生成案件入口保留并补充 `department_id`，生成后的案件纳入案件管理。

## 环境（已验证）
- OS：Ubuntu 22.04.5 LTS（Linux），systemd 可用。
- PHP 8.3.37 / Composer 2.11.4 / Node 26.15.1 / npm 11.21.3（Node 位于 `/home/lizhenyu/.trae-cn/binaries/node/versions/26.15.1/bin`，非登录 Shell 需手动加入 PATH）。
- MySQL 8.0.46（库 `zhiflow`，账号 `zhiflow@127.0.0.1`，密码在 `backend/.env`）。
- Redis 6.0.16（本机无密码，仅开发用）。
- Git：分支 main，远程 origin 已推送至 GitHub（Phase 4 提交 `3d6ae19`、`99c6210`；Phase 5 已提交并推送 `557481e`）。

## 后端现状（backend/，Laravel 12.78.0）
- 依赖：laravel/sanctum、spatie/laravel-permission 8.6（团队模式，团队键 `tenant_id`）。
- 迁移：Phase 1–4 全部表 + Phase 5 `2026_12_26_000012_create_ip_case_details_tables`（`ip_cases` 新增 `department_id` 与期限/经办/部门索引并回填；新建 `ip_case_parties`、`ip_case_events`、`ip_case_attachments`）；已在本地 MySQL 执行 `migrate` 与 `db:seed`。
- Phase 5 核心：
  - 枚举：`IpCasePartyType`、`IpCaseEventType`（扩展既有 `IpCaseStatus`、`ServiceCategory`）。
  - 模型：`IpCase` 扩展 `department_id` 与 `department/creator/parties/events/attachments` 关联；新增 `IpCaseParty`、`IpCaseEvent`、`IpCaseAttachment`。
  - 服务：`IpCaseService`（创建 AJ 编号、编辑、状态流转矩阵与 422 `CASE_STATUS_INVALID`、期限变更、主体 CRUD 脱敏审计、进度事件登记与期限同步、附件私有存储与删除）。
  - Policy：`IpCasePolicy`（租户 + 数据范围，覆盖 view/update/changeStatus/manageEvents/manageAttachments）。
  - 控制器：`IpCaseController`（index/show/store/update/status/deadline/主体 CRUD/events/附件上传删除下载/deadlines）；校验客户可见、订单归属客户 `ORDER_CUSTOMER_MISMATCH`、订单明细归属订单 `ORDER_ITEM_MISMATCH`。
  - 权限：`config/permissions.php` 新增「案件管理」分组 6 个权限点；`config/menus.php` 新增顶层「案件管理」菜单组（`/cases`、`/case-deadlines`）；Seeder 角色矩阵补充销售经理/销售人员/案件主管/案件经办人/只读审计人员案件权限。
  - 路由：`routes/api.php` 新增 15 条 `/ip-cases`、`/ip-case-deadlines` 路由。
- 测试：`tests/Feature` 72 个测试 / 932 断言全部通过（SQLite 内存库）；Phase 5 新增 `IpCaseTest`（7 个测试）。

## 前端现状（frontend/，Next.js 16.5.3）
- 共享组件与登记表见 `docs/frontend/COMPONENT_REGISTRY.md`。
- Phase 5 新增：`services/ip-cases.ts`；`components/cases/{case-form-sheet,case-detail-sheet,case-party-dialog,case-event-dialog,case-deadline-dialog}.tsx`；页面 `/cases`、`/case-deadlines`；扩展 `types/api.ts`、`lib/constants.ts`（`PARTY_TYPE_OPTIONS`、`EVENT_TYPE_OPTIONS`、`caseTypeFieldLabels`、审计与主体类型映射）、`sidebar.tsx` 图标（`Briefcase`、`CalendarClock`）。
- `/customers/[id]` 案件 Tab 已接入真实案件列表、新增案件（预设客户）与详情弹层。
- 类型检查、ESLint、生产构建均通过；真实接口联调（登录→创建案件→主体→事件→状态→期限→提醒→按客户筛选→删除主体）与浏览器实测（`/cases`、`/case-deadlines`、`/customers/5` 案件 Tab 及详情，控制台无 error）通过。

## 阻塞项 / 待确认
- 是否进入 Phase 6（财务与报表）。
- Phase 5 已提交并推送至 origin/main（`557481e`）。
- 本地开发库中留有 Phase 3–5 联调数据（`Phase3 联调客户`、`HT-2026-0001`、`DD-2026-0001`、`AJ-2026-0001/0002/0003` 等）；需要干净数据可执行 `php artisan migrate:fresh --seed`（仅本地开发库，属破坏性操作，需明确授权）。

## 下一任务
- Phase 6：财务与报表（详见 `.agent/TASKS.md`）。
