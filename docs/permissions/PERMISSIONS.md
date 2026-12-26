# 权限与数据安全

> 基线：`PROJECT_SPEC.md` 第 5 节。Phase 1–6 已落地内容见下。

## 认证
- 密码 Laravel Hash（bcrypt）；API 认证 Sanctum Bearer Token。
- 登录支持邮箱或手机号（`account`）+ 密码；多租户同账号时可用 `tenant_code` 指定企业。
- 登录限流：10 次/分钟/IP（`throttle:10,1`），超限返回 429。
- 停用员工时立即删除其全部 Token；中间件对停用账号/停用企业返回 403。

## 角色（首版预置，仅作权限集合）
超级管理员、企业管理员、销售经理、销售人员、案件主管、案件经办人、财务人员、只读审计人员。
业务代码不硬编码角色名称；`config/permissions.php` 的 `protected_roles` 控制不可删除的预置角色（当前：超级管理员）。

## 权限点（Phase 1–6，来源 `config/permissions.php`）
| 分组 | 权限点 |
|---|---|
| 工作台 | `dashboard.view` |
| 客户管理 | `customers.view` `customers.create` `customers.update` `customers.status` `customers.assign` `customers.export` `customers.import`；`contacts.view` `contacts.create` `contacts.update` `contacts.delete` `contacts.export` `contacts.import`；`customer-tags.view` `customer-tags.manage` `customer-tags.export` `customer-tags.import` |
| 销售管理 | `leads.view` `leads.create` `leads.update` `leads.assign` `leads.status` `leads.convert` `leads.export` `leads.import`；`follow-ups.view` `follow-ups.create` `follow-ups.export` `follow-ups.import`；`opportunities.view` `opportunities.create` `opportunities.update` `opportunities.stage` `opportunities.export` `opportunities.import`；`opportunity-stages.view` `opportunity-stages.manage` `opportunity-stages.export` `opportunity-stages.import`；`quotes.view` `quotes.create` `quotes.update` `quotes.status` `quotes.export` |
| 合同与订单 | `service-items.view` `service-items.manage` `service-items.export` `service-items.import`；`contracts.view` `contracts.create` `contracts.update` `contracts.status` `contracts.attachments` `contracts.export`；`orders.view` `orders.create` `orders.update` `orders.status` `orders.generate_cases` `orders.export` |
| 案件管理 | `ip-cases.view` `ip-cases.create` `ip-cases.update` `ip-cases.status` `ip-cases.events` `ip-cases.attachments` `ip-cases.export` |
| 财务管理 | `payments.view` `payments.create` `payments.void` `payments.export`；`refunds.view` `refunds.create` `refunds.approve` `refunds.pay` `refunds.export` |
| 统计报表 | `reports.view` `reports.export` |
| 组织与权限 | `users.view` `users.create` `users.update` `users.status`；`departments.view` `departments.create` `departments.update`；`roles.view` `roles.create` `roles.update` `roles.delete`；`permissions.view` |
| 数据字典 | `dictionaries.view` `dictionaries.manage` |
| 操作审计 | `audit-logs.view` |

### 预置角色默认授权（`DatabaseSeeder::ROLE_MATRIX`）
- 超级管理员 / 企业管理员：全部权限（`*`）。
- 销售经理：工作台 + 客户/联系人/标签（含 `customer-tags.manage`）+ 线索 + 跟进 + 商机（含阶段变更）+ 商机阶段维护（含 `opportunity-stages.manage`）+ 报价全部权限 + 服务项目维护（`service-items.view/manage`）+ 合同全部权限 + 订单全部权限（含 `orders.generate_cases`）+ 案件全部权限（`ip-cases.*`）+ 收款查看/登记（`payments.view/create`）+ 退款查看/申请（`refunds.view/create`）+ 报表查看（`reports.view`）+ 14 个业务列表导出权限与 8 个模块导入权限。
- 销售人员：工作台 + 客户/联系人/标签查看与维护（不含 `customer-tags.manage`）+ 线索与跟进 + 商机（含阶段变更）+ 商机阶段查看 + 报价全部权限（不含 `opportunity-stages.manage`）+ 服务项目查看 + 合同/订单全部业务权限（含附件管理与生成案件，不含服务项目维护）+ 案件全部权限（`ip-cases.*`）+ 收款查看/登记（`payments.view/create`）+ 退款查看/申请（`refunds.view/create`）+ 报表查看（`reports.view`）+ 14 个业务列表导出权限 + 客户/联系人/线索/跟进/商机导入权限（不含标签/阶段/服务项目导入）。
- 案件主管：工作台 + 客户查看 + 订单查看 + 案件全部权限（`ip-cases.view/create/update/status/events/attachments`）+ `customers.export`、`orders.export`、`ip-cases.export`。
- 案件经办人：工作台 + 客户查看 + 订单查看 + 案件查看/编辑/状态/进度事件/附件（不含 `ip-cases.create`）+ `ip-cases.export`。
- 只读审计人员：工作台、操作审计、客户/线索/跟进/商机/商机阶段/报价/服务项目/合同/订单/案件查看 + 收款查看、退款查看、报表查看 + 14 个业务列表导出权限（不含导入）。
- 财务人员：工作台 + 收款查看/登记/作废（`payments.view/create/void`）+ 退款查看/申请/审批/登记完成（`refunds.view/create/approve/pay`）+ 报表查看与导出（`reports.view/export`）+ `payments.export`、`refunds.export`。
- 普通销售人员无作废收款、审批退款、登记退款完成、导出报表权限；财务记录不提供物理删除接口。

- 命名规范：`{资源}.{动作}`（view / create / update / delete / status / export / assign / approve 等）。
- 接口层用路由中间件 `can:{permission}` 校验功能权限；菜单由 `config/menus.php` 按权限过滤后随 `/auth/me` 下发。
- 新增权限流程：在 `config/permissions.php` 登记 → 运行 Seeder（或迁移）同步到 `permissions` 表 → 分配给角色。

## 数据范围（`users.data_scope`）
| 值 | 中文 | 口径 |
|---|---|---|
| `self` | 仅本人 | 仅本人创建/负责的数据 |
| `self_and_subordinates` | 本人及下属 | 本人 + 本部门及全部下级部门人员（部门树即汇报关系） |
| `department` | 所属部门 | 本部门人员（不含下级部门） |
| `company` | 全公司 | 租户内全部数据 |

实现：`App\Services\DataScopeService` 解析可见用户/部门 ID；业务模型使用 `App\Models\Concerns\ScopesByDataScope` 的 `visibleTo($user)` 作用域过滤。Phase 2 已应用于客户（负责人/部门）、线索（负责人/部门，且创建人始终可见自己创建的线索）及跟进记录（按关联客户/线索可见性过滤）；Phase 3 扩展至商机（负责人/部门）、商机跟进（按关联客户/线索/商机任一可见）与报价单（按客户或商机任一可见）；Phase 4 扩展至合同、订单（负责人/部门），Policy 与列表查询均执行同一可见性判断，订单生成案件同样受订单数据范围约束；Phase 5 扩展至案件（负责人/部门），案件详情、主体、进度事件、期限与附件操作均受 `IpCasePolicy` 数据范围校验；Phase 6 扩展至收款（按关联订单优先、无订单时按关联客户的数据范围，`Payment::scopeVisibleTo`）、退款（跟随原收款可见性，`Refund::scopeVisibleTo`）以及报表/导出（所有统计与导出查询统一应用各自模型的数据范围）。已有测试覆盖（`DataScopeTest`、`CustomerTest`、`ContactAndTagTest`、`LeadTest`、`FollowUpTest`、`OpportunityTest`、`QuoteTest`、`FollowUpReminderTest`、`ContractTest`、`OrderTest`、`IpCaseTest`、`PaymentRefundTest`、`ReportTest`）。

## 租户隔离
- 单公司部署，核心业务表保留 `tenant_id`，首版不做租户注册/套餐/计费。
- 模型全局作用域（`BelongsToTenant`）+ 请求中间件（`SetTenantContext`）+ 控制器兜底（`ensureTenant` → 404）。
- Spatie Permission 团队模式以 `tenant_id` 为团队键，角色按租户隔离。
- 超级管理员不能跨租户访问（同样受租户边界约束）。

## 操作审计（`audit_logs`）
- 已记录动作：`auth.login`、`auth.logout`、`auth.login_failed`、`user.created`、`user.updated`、`user.status_changed`、`department.created`、`department.updated`、`role.created`、`role.updated`、`role.deleted`、`dictionary.created`、`dictionary.updated`、`dictionary.items_synced`。
- Phase 2 新增：`customer.created`、`customer.updated`、`customer.owner_changed`、`customer.status_changed`、`customer.tags_synced`、`contact.created`、`contact.updated`、`contact.deleted`、`customer_tag.created`、`customer_tag.updated`、`customer_tag.deleted`、`lead.created`、`lead.updated`、`lead.assigned`、`lead.transferred`、`lead.returned`、`lead.status_changed`、`lead.converted`、`follow_up.created`。
- Phase 3 新增：`opportunity.created`、`opportunity.updated`、`opportunity.stage_changed`、`opportunity_stage.created`、`opportunity_stage.updated`、`opportunity_stage.deleted`、`quote.created`、`quote.updated`、`quote.status_changed`。
- Phase 4 新增：`service_item.created`、`service_item.updated`、`contract.created`、`contract.updated`、`contract.status_changed`、`contract.attachment_uploaded`、`contract.attachment_deleted`、`order.created`、`order.updated`、`order.status_changed`、`order.cases_generated`。
- Phase 5 新增：`ip_case.created`、`ip_case.updated`、`ip_case.status_changed`、`ip_case.deadline_changed`、`ip_case.party_created`、`ip_case.party_updated`、`ip_case.party_deleted`、`ip_case.event_created`、`ip_case.attachment_uploaded`、`ip_case.attachment_deleted`；案件主体审计快照不记录 `identifier` 与 `contact_info`。
- Phase 6 新增：`payment.created`、`payment.voided`、`refund.created`、`refund.approved`、`refund.rejected`、`refund.paid`、`report.exported`（记录导出类型、筛选条件与行数）。
- 业务列表导入导出新增：`customer.exported/imported/import_failed`、`contact.*`、`customer_tag.*`、`lead.*`、`follow_up.*`、`opportunity.*`、`opportunity_stage.*`、`service_item.*`、`quote.exported`、`contract.exported`、`order.exported`、`ip_case.exported`、`payment.exported`、`refund.exported`。
- `AuditLogger` 自动剔除敏感字段（password、token、remember_token 等）。
- 审计日志仅可查询，无修改/删除接口。

## 文件访问安全（Phase 4–5）
- 合同附件与案件附件均存储于 `local` 私有磁盘（`storage/app/private`），不生成公开 URL。
- 合同附件下载必须携带登录 Token 并通过 `contracts.view` 权限与合同数据范围校验，上传/删除需 `contracts.attachments`；案件附件下载需 `ip-cases.view` 与案件数据范围校验，上传/删除需 `ip-cases.attachments`。
- 跨租户访问附件按 404 处理；接口响应不输出服务器存储路径。

## 数据导出安全（Phase 6）
- 导出接口 `GET /reports/export` 需 `reports.export` 权限，路由中间件 `throttle:10,1` 限流。
- 导出查询与报表统一应用租户隔离与当前用户数据范围，仅导出可见数据。
- 每次导出写审计 `report.exported`（类型、筛选条件、行数）；CSV 最多 5000 行。
- 客户/线索导出不包含手机号、邮箱、证件号等敏感字段。

## 业务列表导入导出安全（增量）
- 导出需对应模块 `*.export` 权限（14 个模块），导入与模板下载需对应模块 `*.import` 权限（8 个模块）；与 `*.view` / `*.create` / `*.manage` 相互独立，前端按钮与后端接口按同一权限校验。
- 导出复用列表筛选与数据范围，单次最多 10000 行，写 `{实体}.exported` 审计；导入单次最多 1000 行、最大 5MB，全量校验失败整批不入库并写 `{实体}.import_failed` 审计，成功写 `{实体}.imported` 与逐条创建审计。
- 导入引用的客户编号、线索编号、商机编号、阶段编码、标签、负责人邮箱均校验当前租户与当前用户数据范围；跨租户或范围外引用返回 422 行级错误。
- CSV 导出对以 `= + - @` 开头的文本加单引号前缀，防止 Excel 公式注入。
- 权限点新增后需执行 Seeder 同步到 `permissions` 表并更新默认角色权限；已有自定义角色需在角色权限页手动勾选新权限。

## 待补充（后续 Phase）
- [ ] 敏感字段权限（手机号、邮箱、证件等字段级可见性）
- [ ] 文件下载签名 URL（当前为鉴权流式下载，满足首版私有存储要求）
