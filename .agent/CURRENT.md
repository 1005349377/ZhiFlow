# CURRENT

## 当前阶段
- Phase 0：仓库与环境初始化 —— 已完成。
- Phase 0.5：前端基础框架与共享组件库 —— 已完成。
- Phase 1：基础框架与权限 —— 已完成。
- Phase 2：客户与线索 —— 已完成。
- Phase 3：销售管理（商机、报价、提醒） —— 已完成。
- Phase 4：合同与订单（服务项目、合同、合同附件、订单、订单生成案件入口） —— 已完成并已提交推送（`3d6ae19`、`99c6210`）。
- Phase 5：知识产权案件（案件列表/详情、商标/专利/版权类型字段、案件主体、进度事件、期限提醒、案件附件） —— 已完成并已提交推送（`557481e`）。
- Phase 6：财务与报表（收款登记、退款申请与审批、收款退款汇总、经营统计、权限范围内 CSV 导出） —— 已完成（后端 API + 前端页面 + 77 个测试通过 + 真实接口与浏览器联调验证），尚未提交 Git。
- 下一步：Phase 7 稳定性与部署，等待用户确认。

## 当前模块
- 收款记录 `/payments`：列表/筛选/排序、登记收款（客户/订单联动、带出待收金额）、详情（已退/占用中/可退余额与退款记录）、作废收款。
- 退款记录 `/refunds`：列表/筛选/排序、申请退款（可退余额校验）、详情、审批通过/驳回、登记退款完成。
- 统计报表 `/reports`：日期筛选、客户/线索/商机/合同/订单/财务/案件统计卡片、客户新增趋势、收款退款月度汇总、商机阶段/订单状态/案件类型与状态分布、员工与部门业绩、CSV 导出。
- 订单 `received_amount` 已与收款/退款打通：Σ已确认收款 - Σ已退款。

## 环境（已验证）
- OS：Ubuntu 22.04.5 LTS（Linux），systemd 可用。
- PHP 8.3.37 / Composer 2.11.4 / Node 26.15.1 / npm 11.21.3（Node 位于 `/home/lizhenyu/.trae-cn/binaries/node/versions/26.15.1/bin`，非登录 Shell 需手动加入 PATH）。
- MySQL 8.0.46（库 `zhiflow`，账号 `zhiflow@127.0.0.1`，密码在 `backend/.env`）。
- Redis 6.0.16（本机无密码，仅开发用）。
- Git：分支 main，远程 origin 已推送至 GitHub（Phase 4 提交 `3d6ae19`、`99c6210`；Phase 5 已提交并推送 `557481e`、`c8df4fc`；Phase 6 改动尚未提交）。

## 后端现状（backend/，Laravel 12.78.0）
- 依赖：laravel/sanctum、spatie/laravel-permission 8.6（团队模式，团队键 `tenant_id`）。
- 迁移：Phase 1–5 全部表 + Phase 6 `2026_12_26_000013_create_payments_and_refunds_tables`（新建 `payments`、`refunds`）；已在本地 MySQL 执行 `migrate` 与 `db:seed`。
- Phase 6 核心：
  - 枚举：`PaymentStatus`（confirmed/voided）、`PaymentMethod`（cash/bank/online/other）、`RefundStatus`（pending/approved/paid/rejected，含占用状态集合）。
  - 模型：`Payment`、`Refund`（软删除、自定义 `scopeVisibleTo`）；`Order` 增加 `payments/refunds`，`Customer` 增加 `payments/refunds`。
  - 服务：`PaymentService`（收款创建/作废、订单已收金额重算 `recalculateOrderReceived`）、`RefundService`（退款申请行锁余额校验、审批、退款完成与订单回写）、`ReportService`（经营统计与 8 类 CSV 导出）。
  - Policy：`PaymentPolicy`（view/void）、`RefundPolicy`（view/approve/pay），租户 + 数据范围校验。
  - 控制器：`PaymentController`（index/show/store/void/options）、`RefundController`（index/show/store/status/paid）、`ReportController`（summary/export）。
  - 权限：`config/permissions.php` 新增「财务管理」7 个权限点与「统计报表」2 个权限点；`config/menus.php` 新增「财务管理」（`/payments`、`/refunds`）与「统计报表」（`/reports`）；Seeder 角色矩阵补充销售经理/销售人员/财务人员/只读审计人员权限。
  - 路由：`routes/api.php` 新增 12 条收款/退款/报表路由，导出路由 `can:reports.export` + `throttle:10,1`。
  - 审计：`payment.created`、`payment.voided`、`refund.created`、`refund.approved`、`refund.rejected`、`refund.paid`、`report.exported`。
- 测试：`tests/Feature` 77 个测试 / 全部通过（SQLite 内存库）；Phase 6 新增 `PaymentRefundTest`（3 个测试）与 `ReportTest`（2 个测试）。

## 前端现状（frontend/，Next.js 16.5.3）
- 共享组件与登记表见 `docs/frontend/COMPONENT_REGISTRY.md`。
- Phase 6 新增：`services/payments.ts`、`services/refunds.ts`、`services/reports.ts`；`components/payments/{payment-form-sheet,payment-detail-sheet}.tsx`；`components/refunds/{refund-form-sheet,refund-detail-sheet}.tsx`；页面 `/payments`、`/refunds`、`/reports`；扩展 `types/api.ts`（Payment/Refund/PaymentFormOptions/ReportSummary）、`lib/constants.ts`（收款/退款状态与方式映射、审计动作与主体类型）、`sidebar.tsx` 图标（`Wallet`、`RotateCcw`、`BarChart3`）。
- 类型检查、ESLint、生产构建均通过；真实接口联调（登录→选项→登记收款 SK-2026-0001→申请/审批/完成退款 TK-2026-0001→订单已收回写 400→报表统计→CSV 导出）与浏览器实测（`/payments`、详情含退款记录、`/refunds`、`/reports` 及导出成功提示，控制台无 error）通过。

## 阻塞项 / 待确认
- 是否提交并推送 Phase 6 改动。
- 是否进入 Phase 7（稳定性与部署）。
- 本地开发库中留有 Phase 3–6 联调数据（`Phase3 联调客户`、`HT-2026-0001`、`DD-2026-0001`、`AJ-2026-0001/0002/0003`、`SK-2026-0001`、`TK-2026-0001` 等）；需要干净数据可执行 `php artisan migrate:fresh --seed`（仅本地开发库，属破坏性操作，需明确授权）。

## 下一任务
- Phase 7：稳定性与部署（详见 `.agent/TASKS.md`）。
