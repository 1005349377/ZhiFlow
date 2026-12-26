# CURRENT

## 当前阶段
- Phase 0：仓库与环境初始化 —— 已完成。
- Phase 0.5：前端基础框架与共享组件库 —— 已完成。
- Phase 1：基础框架与权限 —— 已完成。
- Phase 2：客户与线索 —— 已完成。
- Phase 3：销售管理（商机、报价、提醒） —— 已完成。
- Phase 4：合同与订单（服务项目、合同、合同附件、订单、订单生成案件入口） —— 已完成（后端 API + 前端页面 + 65 个测试通过 + 真实接口与浏览器联调验证）。
- 下一步：Phase 5 知识产权案件，等待用户确认。

## 当前模块
- 无进行中业务模块；Phase 4 已交付服务项目管理、合同及明细（后端金额计算与状态流转）、合同私有附件（鉴权下载）、订单及明细（合同生成与手动创建）、订单生成待办理案件幂等入口；客户详情合同/订单 Tab 已接入真实数据。

## 环境（已验证）
- OS：Ubuntu 22.04.5 LTS（Linux），systemd 可用。
- PHP 8.3.37 / Composer 2.11.4 / Node 26.15.1 / npm 11.21.3（Node 位于 `/home/lizhenyu/.trae-cn/binaries/node/versions/26.15.1/bin`，非登录 Shell 需手动加入 PATH）。
- MySQL 8.0.46（库 `zhiflow`，账号 `zhiflow@127.0.0.1`，密码在 `backend/.env`）。
- Redis 6.0.16（本机无密码，仅开发用）。
- Git：分支 main，远程 origin 已推送至 GitHub（Phase 3 结束提交 `f4e727d`；Phase 4 已提交并推送 `3d6ae19`）。

## 后端现状（backend/，Laravel 12.78.0）
- 依赖：laravel/sanctum、spatie/laravel-permission 8.6（团队模式，团队键 `tenant_id`）。
- 迁移：Phase 1 基础表 + Phase 2 客户/线索/跟进表 + Phase 3 商机/报价表 + Phase 4 `service_items`、`contracts`、`contract_items`、`contract_attachments`、`orders`、`order_items`、`ip_cases`（最小表）；已在本地 MySQL 执行 `migrate` 与 `db:seed`。
- Phase 4 核心：
  - 枚举：`ServiceCategory`、`ContractStatus`、`OrderStatus`、`IpCaseStatus`。
  - 模型：`ServiceItem`、`Contract`、`ContractItem`、`ContractAttachment`、`Order`、`OrderItem`、`IpCase`。
  - 服务：`ContractService`（金额计算、状态流转、附件私有存储与删除）、`OrderService`（合同/手动创建、金额计算、状态流转、生成案件幂等）。
  - Policy：`ContractPolicy`、`OrderPolicy`（租户 + 数据范围）。
  - 控制器：`ServiceItemController`、`ContractController`（含附件上传/删除/下载）、`OrderController`（含 `generateCases`）。
  - 编号：新增合同 `HT-YYYY-NNNN`、订单 `DD-YYYY-NNNN`、案件 `AJ-YYYY-NNNN`（复用 `NumberSequenceService`）。
- 配置：`config/permissions.php` 新增合同与订单分组 11 个权限点；`config/menus.php` 新增「合同与订单」菜单组（合同管理、订单管理、服务项目）；`OptionController` 新增 `service_items`。
- Seeder：角色矩阵补充服务项目/合同/订单权限；新增默认服务项目（商标注册、发明专利申请、软件著作权登记）。
- 路由：`routes/api.php` 新增 `/service-items`、`/contracts`（含附件上传/删除/下载）、`/orders`（含状态与 `generate-cases`）。
- 测试：`tests/Feature` 65 个测试 / 748 断言全部通过（SQLite 内存库）；Phase 4 新增 `ContractTest`、`OrderTest`。

## 前端现状（frontend/，Next.js 16.5.3）
- 共享组件与登记表见 `docs/frontend/COMPONENT_REGISTRY.md`。
- Phase 4 新增：`services/{service-items,contracts,orders}.ts`；`components/service-items/service-item-form-sheet.tsx`；`components/contracts/{contract-form-sheet,contract-detail-sheet}.tsx`；`components/orders/{order-form-sheet,order-detail-sheet}.tsx`；扩展 `types/api.ts`、`lib/constants.ts`、`lib/api.ts`（导出 `API_BASE_URL`）、`sidebar.tsx` 图标映射。
- 页面：`/service-items`（列表/筛选/新增/编辑）、`/contracts`（列表/筛选/排序/新增/编辑/详情/状态流转/附件管理/生成订单）、`/orders`（列表/筛选/排序/新增/编辑/详情/状态流转/生成案件）；`/customers/[id]` 合同 Tab 与订单 Tab 接入真实列表、新增入口与详情弹层。
- 类型检查、ESLint、生产构建均通过；真实接口联调（登录→服务项目→合同→签署→附件上传下载→合同生成订单→订单生成案件幂等）与浏览器页面/弹层实测通过。
- 已修复控制台 hydration 报错：`DashboardShell` 首屏因服务端无法读取 localStorage Token 导致服务端/客户端渲染不一致，改用 `useSyncExternalStore` 检测挂载后统一首屏渲染加载占位；浏览器复验 `/contracts`、`/orders`、`/customers/5` 控制台无 error。

## 阻塞项 / 待确认
- 是否进入 Phase 5（知识产权案件）。
- Phase 4 已完成 Git commit 并推送至 origin/main（`3d6ae19`）。
- 本地开发库中留有 Phase 3–4 联调数据（`Phase3 联调客户`、`HT-2026-0001`、`DD-2026-0001`、`AJ-2026-0001/0002` 等）；需要干净数据可执行 `php artisan migrate:fresh --seed`（仅本地开发库，属破坏性操作，需明确授权）。

## 下一任务
- Phase 5：知识产权案件（详见 `.agent/TASKS.md`）。
