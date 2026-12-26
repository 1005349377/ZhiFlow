# CURRENT

## 当前阶段
- Phase 0：仓库与环境初始化 —— 已完成。
- Phase 0.5：前端基础框架与共享组件库 —— 已完成。
- Phase 1：基础框架与权限 —— 已完成。
- Phase 2：客户与线索 —— 已完成。
- Phase 3：销售管理（商机、报价、提醒） —— 已完成（后端 API + 前端页面 + 56 个测试通过 + 真实接口与浏览器联调验证）。
- 下一步：Phase 4 合同与订单，等待用户确认。

## 当前模块
- 无进行中业务模块；Phase 3 已交付商机管理、商机阶段配置、报价单与报价明细（后端金额计算与状态流转）、销售跟进提醒，并扩展跟进记录支持商机关联；客户详情商机 Tab 已接入真实数据。

## 环境（已验证）
- OS：Ubuntu 22.04.5 LTS（Linux），systemd 可用。
- PHP 8.3.37 / Composer 2.11.4 / Node 26.15.1 / npm 11.21.3。
- MySQL 8.0.46（库 `zhiflow`，账号 `zhiflow@127.0.0.1`，密码在 `backend/.env`）。
- Redis 6.0.16（本机无密码，仅开发用）。
- Git 2.34.1，分支 main，尚未提交任何 commit。

## 后端现状（backend/，Laravel 12.78.0）
- 依赖：laravel/sanctum、spatie/laravel-permission 8.6（团队模式，团队键 `tenant_id`）。
- 迁移：Phase 1 基础表 + Phase 2 客户/线索/跟进表 + Phase 3 `opportunity_stages`、`opportunities`、`quotes`、`quote_items`（已在本地 MySQL 执行 `migrate` 与 `db:seed`）。
- Phase 3 核心：枚举 `OpportunityStatus` / `QuoteStatus`；模型 `OpportunityStage` / `Opportunity` / `Quote` / `QuoteItem`；服务 `OpportunityService`（阶段变更）与 `QuoteService`（金额计算与状态流转）；Policy `OpportunityPolicy` / `QuotePolicy`；控制器 `OpportunityStageController` / `OpportunityController` / `QuoteController`；`FollowUpController` 新增 `reminders` 并扩展商机关联。
- 配置：`config/permissions.php` 新增商机/商机阶段/报价权限点；`config/menus.php` 客户中心新增商机管理、报价管理、跟进提醒、商机阶段菜单；`config/permission.php`（teams=true）。
- Seeder：角色矩阵补充商机/阶段/报价权限（销售经理含阶段维护，销售人员含阶段查看，只读审计含查看）；新增 `service_type` 字典；新增默认商机阶段（初步接洽/需求确认/方案报价/商务谈判/赢单/输单）。
- 路由：`routes/api.php` 新增 `/opportunity-stages` CRUD、`/opportunities` CRUD + `PATCH /opportunities/{id}/stage`、`/quotes` CRUD + `PATCH /quotes/{id}/status`、`/follow-up-reminders`。
- 测试：`tests/Feature` 56 个测试 / 553 断言全部通过（SQLite 内存库）；Phase 3 新增 `OpportunityTest`、`QuoteTest`、`FollowUpReminderTest`。

## 前端现状（frontend/，Next.js 16.5.3）
- 共享组件与登记表见 `docs/frontend/COMPONENT_REGISTRY.md`。
- Phase 3 新增：`services/{opportunity-stages,opportunities,quotes}.ts`、`services/follow-ups.ts` 提醒接口、`components/opportunities/{opportunity-form-sheet,opportunity-stage-dialog}.tsx`、`components/quotes/{quote-form-sheet,quote-detail-sheet}.tsx`；扩展 `types/api.ts`、`lib/constants.ts`、`FollowUpFormSheet`、`sidebar.tsx` 图标映射。
- 页面：`/opportunities`（列表/筛选/排序/新增/编辑/变更阶段）、`/opportunities/[id]`（基本信息/跟进记录/报价单 + 新增跟进/报价/阶段变更）、`/quotes`（列表/筛选/排序/新增/详情/编辑/状态流转）、`/opportunity-stages`（阶段 CRUD）、`/follow-up-reminders`（7/14/30 天与状态筛选/快速新增跟进）；`/follow-ups` 与 `/customers/[id]` 支持商机关联与商机列表。
- 类型检查、ESLint、生产构建均通过；真实接口联调（登录→客户→商机→阶段→报价→发送→商机跟进→提醒）与浏览器页面/表单弹层实测通过。

## 阻塞项 / 待确认
- 是否进入 Phase 4（合同与订单）。
- 是否允许执行 Git 提交（当前所有文件未 commit）。
- 本地开发库中留有 Phase 1–3 联调产生的测试数据（含 `Phase3 联调客户`、商机 `SJ-2026-0001`、报价 `BJ-2026-0001` 等）；需要干净数据可执行 `php artisan migrate:fresh --seed`（仅本地开发库，属破坏性操作，需明确授权）。

## 下一任务
- Phase 4：合同与订单（详见 `.agent/TASKS.md`）。
