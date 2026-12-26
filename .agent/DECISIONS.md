# DECISIONS

按时间倒序记录影响架构、数据模型、权限边界或业务流程的决策。

## D-023 后台多标签页与业务列表导入导出（增量）
- 日期：2026-12-26
- 背景：需要保留多页面访问状态并支持快速切换；同时为业务列表提供统一的导入导出能力，且对导出/导入进行独立权限控制。
- 决策：
  - 多标签页：新增 `PageTabs` 与 `useTabState`，标签列表与页面状态按用户保存在 `sessionStorage`；标签按菜单权限过滤，工作台固定不可关闭；列表筛选/分页/排序、搜索草稿、详情页 Tab 与滚动位置按标签页保留，退出登录统一清理。
  - 列表导入导出：新增 `ListExportService`、`ListImportService`、`ListTransferController`、`Support/Csv`，统一路由 `GET /{module}/export`、`GET /{module}/import-template`、`POST /{module}/import`。14 个业务列表支持导出；客户、联系人、客户标签、线索、跟进记录、商机、商机阶段、服务项目 8 个模块支持导入；报价、合同、订单、案件、收款、退款仅支持导出。
  - CSV 规则：UTF-8 BOM，导出最多 10000 行、导入最多 1000 行且文件不超过 5MB；导入模板使用中文表头，枚举兼容中文标签与英文值；全量校验，任意行失败整批不入库并返回行级错误；成功写 `{实体}.imported` 与逐条创建审计；导出写 `{实体}.exported`，导入失败写 `{实体}.import_failed`；导出对 `= + - @` 开头文本做公式注入防护。
  - 权限：新增独立权限点 14 个 `*.export` 与 8 个 `*.import`（`config/permissions.php`），与 `*.view` / `*.create` / `*.manage` 相互独立；`DatabaseSeeder` 默认角色矩阵同步分配；已有自定义角色需手动勾选。前后端均按同一权限校验，且继续执行租户与数据范围过滤。
  - 测试：新增 `ListTransferTest`（7 个测试 / 157 assertions），覆盖导出筛选、数据范围、独立权限、全部模块导出、金额计算、模板、导入成功、全量校验回滚、重复数据、跨租户与范围外引用；后端全量 92 个测试通过。
- 影响：不新增数据库表与迁移；现有列表与业务服务未改动；新增权限需通过 Seeder 或权限同步步骤生效；前端新增共享组件已登记到 `docs/frontend/COMPONENT_REGISTRY.md`。

## D-022 Phase 7 稳定性与部署关键决策
- 日期：2026-12-26
- 背景：上线前需要补齐关键流程、租户隔离、数据权限、文件访问安全测试，完成索引与慢查询检查、生产配置、备份恢复演练与发布检查清单。
- 决策：
  - 新增 `BusinessTenantIsolationTest`、`DataScopeAccessTest`、`FileAccessSecurityTest`、`CriticalFlowTest`，覆盖业务跨租户列表/详情/导出/附件、四种数据范围、附件 IDOR/跨租户/类型大小/物理文件缺失及线索到退款报表的完整闭环。
  - 后端仅提供 API，通过 `redirectGuestsTo(fn () => null)` 让未认证请求统一抛出 `AuthenticationException` 并返回 401 JSON，避免重定向到不存在的 `login` 路由导致 500。
  - 新增 `config/cors.php`，仅允许 `FRONTEND_URL` / `CORS_ALLOWED_ORIGINS` 配置的来源；`TRUSTED_PROXIES` 通过 `config/trustedproxy.php` 由框架 `TrustProxies` 中间件按需信任反向代理头。
  - 新增迁移 `2026_12_26_000014_add_query_performance_indexes`，为列表/报表查询补充 `(tenant_id, deleted_at, created_at)`、`(tenant_id, created_at)` 与退款 `(tenant_id, status, refunded_at)` 索引，不改动字段与数据。
  - 备份恢复脚本采用 `mysqldump --single-transaction` + 私有附件 `tar.gz`，通过 `MYSQL_PWD` 传递密码；恢复脚本默认拒绝覆盖已存在库与业务库，必须显式 `--allow-overwrite` 并确认。
  - 生产模板包含 Nginx、systemd、`.env.example` 与 `INITIAL_ADMIN_PASSWORD`（Seeder 首次初始化管理员密码，默认开发密码仅本地环境提示）；部署、备份恢复、性能与发布检查文档统一放在 `docs/ops/`。
- 影响：上线前安全边界与运维流程可验证、可回滚；本地开发库数据未因演练被修改；后续新增模块需继续补充租户/数据范围/附件安全测试。

## D-021 Phase 6 财务与报表关键业务规则
- 日期：2026-12-26
- 背景：需要落地收款登记、退款申请与审批、收款退款汇总、经营统计与权限范围内数据导出。
- 决策：
  - 新增 `payments`、`refunds` 独立表，编号 `SK-YYYY-NNNN` / `TK-YYYY-NNNN`；财务记录仅状态流转、软删除，不提供物理删除接口。
  - 收款可关联订单（须同客户且非已取消），关联时由 `PaymentService::recalculateOrderReceived()` 事务内同步 `orders.received_amount = max(Σ已确认收款 - Σ已退款, 0)`；作废仅 `confirmed` 且无未驳回退款时允许。
  - 退款状态机 `pending → approved/rejected`、`approved → paid`；申请退款对原收款行 `lockForUpdate` 校验可退余额（原收款金额 - `pending/approved/paid` 退款占用），超额 422 `REFUND_EXCEEDS_BALANCE`；审批与退款完成分别要求 `refunds.approve` / `refunds.pay`。
  - 数据范围：`Payment::scopeVisibleTo` 优先按关联订单、无订单时按关联客户可见性；`Refund::scopeVisibleTo` 跟随原收款；报表与导出统一复用各模型 `visibleTo`。
  - 报表 `GET /reports/summary` 由 `ReportService` 汇总客户/线索/商机/合同/订单/财务/案件与员工/部门业绩；员工与部门业绩基于订单/合同及订单已收金额（已由收款退款同步），按当前账号数据范围裁剪；日期筛选口径按业务日期（合同 `sign_date`、订单 `order_date`、收款 `paid_at`、退款 `created_at`，其余 `created_at`）。
  - 导出 `GET /reports/export` 输出 UTF-8 BOM CSV（最多 5000 行），需 `reports.export` 且限流 `throttle:10,1`；每次导出写审计 `report.exported`；客户/线索导出不含手机号、邮箱、证件号等敏感字段。
- 影响：财务报表与业务单据金额一致；后续 Phase 7 可在此基础上补充性能索引检查与更多安全测试。

## D-020 Phase 5 知识产权案件关键业务规则
- 日期：2026-12-26
- 状态机：`draft → preparing → submitted → in_review → completed / rejected`，进行中状态均可 `withdrawn`；终态 `completed / rejected / withdrawn`；非法流转 422 `CASE_STATUS_INVALID`。
- 期限变更：`next_deadline_at` 仅创建时可传入，后续通过 `PATCH /ip-cases/{id}/deadline`（可清除）或登记进度事件同步更新，并写审计 `ip_case.deadline_changed`。
- 期限提醒：`GET /ip-case-deadlines`，`days` 1–90 默认 7，排除终态案件，返回 `reminder_status`、`days_left` 与 `meta{total,overdue,upcoming,days}`。
- 案件主体、进度事件、附件独立成表；事件只增不改不删；主体审计快照不记录 `identifier`/`contact_info`；附件复用私有磁盘模式 `cases/{tenant_id}/{case_id}/`。
- 订单生成案件补充写入 `department_id`，保证案件数据范围按负责人/部门生效；生成后案件可在案件模块继续维护。

## D-019 Phase 4 合同与订单关键业务规则
- 日期：2026-12-26
- 背景：需要落地服务项目、合同及附件、订单及明细、订单生成案件入口，并保证金额与状态流转由后端可信执行。
- 决策：
  - 服务项目独立表 `service_items`，类别 `trademark/patent/copyright/other`，租户内 code/name 唯一；通过 `/options` 下发启用项目供合同/订单表单复用。
  - 合同金额由 `ContractService` 按明细后端计算（总额 = Σ 数量×单价），忽略前端合计；仅 `draft` 可编辑且明细整体替换；状态机 `draft→pending→signed→terminated/expired`，非法流转 422 `CONTRACT_STATUS_INVALID`。
  - 合同附件使用独立 `contract_attachments` 表 + `local` 私有磁盘（路径 `contracts/{tenant_id}/{contract_id}/...`）；下载必须登录且具备 `contracts.view` 与合同数据范围，流式返回不暴露存储路径；前端用带 Token 的 blob 请求触发下载。
  - 订单可由 `signed` 合同生成（后端从合同明细带出客户/明细/金额并锁定不可编辑）或手动创建（需客户与至少 1 条明细）；金额后端计算，`received_amount` Phase 4 初始化为 0；仅 `pending` 手动订单可编辑；状态机 `pending→in_progress/cancelled`、`in_progress→completed/cancelled`。
  - Phase 4 建立最小 `ip_cases` 表支撑订单生成案件：`POST /orders/{id}/generate-cases` 按明细逐条生成 `AJ-YYYY-NNNN` 案件，记录 `order_id/order_item_id`；通过先查（含软删除）+ `(tenant_id, order_item_id)` 唯一索引保证幂等；已取消订单禁止生成；每次生成写审计 `order.cases_generated`。完整案件功能在 Phase 5 扩展。
  - 合同与订单使用 `ScopesByDataScope::visibleTo`（负责人/部门）+ Policy 双层校验；跨租户统一 404；`UpdateServiceItemRequest::authorize()` 显式校验租户边界，避免路由绑定先于租户中间件导致校验信息泄露。
- 影响：合同/订单业务规则集中在 Service 与 Request；金额与状态以服务端为准；Phase 5 可直接在 `ip_cases` 最小表上扩展案件主体、进度、期限与附件。

## D-018 Phase 3 销售管理关键业务规则
- 日期：2026-12-26
- 背景：需要落地商机阶段、商机状态、报价金额与状态流转、销售跟进提醒等规则。
- 决策：
  - 商机阶段独立配置表 `opportunity_stages`（租户内 code/name 唯一，`is_won`/`is_lost` 互斥），默认 6 个阶段由 Seeder 初始化；已被商机使用的阶段禁止删除（`STAGE_IN_USE`）。
  - 商机阶段变更统一走 `OpportunityService::changeStage()`（事务 + 行锁）：赢单同步 `status=won`、概率 100、清空输单原因；输单必须填写 `lost_reason`、`status=lost`、概率 0；其他阶段恢复 `status=open`；记录 `opportunity.stage_changed` 审计。
  - 报价单金额由 `QuoteService` 后端计算（明细金额 = 数量×单价-折扣，小计求和，总金额 = 小计-整单折扣），忽略前端合计；仅 `draft` 可编辑且明细整体替换；状态流转严格为 `draft→sent→accepted/rejected/expired`。
  - 跟进提醒按每个目标（商机优先 > 客户 > 线索）最新一条跟进记录计算：最新记录无 `next_follow_at` 则清除提醒；在 `days` 范围内的纳入提醒并按下次跟进时间升序返回。
  - 商机关联跟进时若未传客户自动取商机所属客户，并校验联系人归属；`follow_ups.opportunity_id` 不新增物理外键，归属一致性由请求校验与服务层保证。
- 影响：商机/报价/提醒业务规则集中在 Service 与 Request 层，前后端均复用；后续合同/订单可基于报价明细继续扩展。

## D-017 客户负责人变更历史复用 audit_logs
- 日期：2026-12-26
- 背景：需求要求记录客户负责人变更历史，但未规划独立的负责人变更表。
- 决策：不新增历史表；变更负责人时额外写入 `audit_logs`（`action=customer.owner_changed`，`before/after` 记录负责人 ID 与姓名），客户详情通过 `Customer::ownerHistories()` 聚合返回 `owner_histories`。
- 影响：负责人变更历史与操作审计统一存储，天然带租户与操作人信息；后续如需独立历史表可在不改变接口字段的前提下迁移。

## D-016 业务编号采用 number_sequences 事务行锁生成
- 日期：2026-12-26
- 背景：规范要求客户编号租户内唯一且并发安全，禁止 `max + 1`。
- 决策：新增 `number_sequences(tenant_id, key, current_value)` 表；`NumberSequenceService::next()` 在事务内 `insertOrIgnore` + `lockForUpdate` 递增，生成 `KH-YYYY-NNNN`（客户）与 `XS-YYYY-NNNN`（线索）。
- 影响：SQLite 测试环境忽略行锁，但 MySQL 生产通过行锁串行化；编号唯一索引 `(tenant_id, customer_no)` / `(tenant_id, lead_no)` 兜底。

## D-015 通用业务选项接口 /options
- 日期：2026-12-26
- 背景：销售角色没有 `users.view` / `departments.view` / `dictionaries.view` 权限，但客户/线索表单与筛选需要负责人、部门与字典选项。
- 决策：新增登录即可访问的 `GET /api/v1/options`，返回当前租户启用状态的员工（id/name/department_id）、部门（id/name/parent_id）与字典项（code → value/label）；不暴露敏感字段。
- 影响：避免为业务角色开放系统管理权限或菜单；后续业务模块表单统一复用该接口。

## D-014 线索转客户幂等与线索状态机
- 日期：2026-12-26
- 背景：需求要求线索转客户事务执行并避免重复客户/重复转化关系。
- 决策：`LeadService::convert()` 在事务内对线索行 `lockForUpdate`；若线索已为 `converted` 且存在 `customer_id`，直接返回已有客户（HTTP 200，`meta.already_converted=true`）；无效线索返回 422 `LEAD_INVALID`。分配/转派/退回统一走 `POST /leads/{id}/assign`，写入 `lead_assignments`；已转化线索禁止编辑/分配/变更状态。
- 影响：重复提交或并发转化只产生一个客户；线索创建人在数据范围外仍可见自己创建的线索（`visibleToWithCreator`）。

## D-001 本地开发环境适配为 Ubuntu 22.04（Linux）
- 日期：2026-12-26
- 背景：PROJECT_SPEC.md 2.1 中本地运行环境为 Windows 11；实际开发机为 Ubuntu 22.04.5 LTS，且具备 systemd。
- 决策：沿用规范全部技术栈（Laravel 12 + PHP 8.3 + MySQL 8 + Redis + Next.js），仅将本地运行方式适配为 Linux（apt 安装服务、systemd 管理 MySQL/Redis）。
- 影响：部署文档按 Linux 编写；不影响任何业务规则、数据模型与 API 约定。
- 回滚：如后续需回到 Windows 开发，服务安装方式变化，代码无需调整。

## D-002 PHP 版本通过 ondrej/php PPA 提供
- 日期：2026-12-26
- 背景：Ubuntu 22.04 官方源仅提供 PHP 8.1，不满足 Laravel 12（PHP 8.2+）要求；规范建议 PHP 8.3。
- 决策：添加 `ppa:ondrej/php`，安装 PHP 8.3.37 及必要扩展，并将默认 `php` 指向 8.3。
- 影响：系统存在多个 PHP 候选时以 `update-alternatives` 控制的 8.3 为准；`php8.3-fpm` 已安装备用。

## D-003 本地数据库与 Redis 约定
- 日期：2026-12-26
- 决策：库名 `zhiflow`，字符集 `utf8mb4`，排序规则 `utf8mb4_unicode_ci`，引擎 InnoDB；专用账号 `zhiflow@localhost`、`zhiflow@127.0.0.1`；本机 Redis 无密码仅用于开发。
- 影响：`backend/.env` 使用该账号；生产环境必须使用独立强密码与开启 Redis 认证。

## D-004 上下文与文档策略
- 日期：2026-12-26
- 决策：按 PROJECT_SPEC.md 第 9 节执行上下文分层；项目状态只写入仓库文件，不依赖聊天历史。

## D-005 前端共享组件库先行（Phase 0.5）
- 日期：2026-12-26
- 背景：用户要求先写好前端复用组件再进入 Phase 1。
- 决策：在 `frontend/` 初始化 Next.js + shadcn/ui 基座并实现全部共享组件，登记到 `docs/frontend/COMPONENT_REGISTRY.md`；Phase 1 只需补登录页、后台布局与权限对接。
- 影响：后端仍为空，Phase 1 以后端为主。

## D-006 @tanstack/react-table 锁定 v8
- 日期：2026-12-26
- 背景：npm 最新为 v9.3.8，ColumnDef 需要 TFeatures 泛型，共享 DataTable 的列类型对业务代码不友好；shadcn 生态示例均基于 v8。
- 决策：安装 `@tanstack/react-table@^8`（实际 8.21.3）。
- 回滚：后续如需升级 v9，只需调整 `src/components/shared/data-table.tsx` 与各页面列定义。

## D-007 关闭 Next.js cacheComponents 与 partialPrefetching
- 日期：2026-12-26
- 背景：create-next-app 默认启用 Cache Components，Next 16 预渲染检查发现 TanStack Table v8 内部 `memo` 在渲染期调用 `Date.now()`，导致客户端组件预渲染报错。
- 决策：在 `frontend/next.config.ts` 移除 `cacheComponents` 与 `partialPrefetching`，保留 Turbopack + Tailwind 配置。
- 影响：恢复 Next 16 默认渲染行为；后续若启用需为表格加 Suspense 或升级方案。

## D-008 前端字体使用系统字体栈
- 日期：2026-12-26
- 背景：本机可访问 fonts.googleapis.com 但不可访问 fonts.gstatic.com，next/font/google 构建时无法下载字体。
- 决策：移除 Geist 字体，`globals.css` 使用系统中英文字体栈（含 PingFang SC / Microsoft YaHei / Noto Sans SC）。

## D-009 Spatie Permission 团队模式按 tenant_id 隔离角色
- 日期：2026-12-26
- 背景：规范要求预留多租户，角色权限数据需按租户隔离。
- 决策：`config/permission.php` 启用 `teams => true`、`team_foreign_key => tenant_id`；中间件在认证后设置团队 ID，请求结束清理。
- 影响：创建角色/分配角色需在租户上下文内执行（Seeder、测试辅助方法均已处理）。

## D-010 租户隔离三层兜底
- 日期：2026-12-26
- 决策：模型全局作用域 `BelongsToTenant` + 请求中间件 `SetTenantContext` + 控制器 `ensureTenant()`。
- 背景：Laravel 的 `SubstituteBindings` 在 api 路由组中先于认证中间件执行，按 ID 绑定模型时尚未注入租户上下文，因此控制器需兜底校验并返回 404，避免跨租户读取/修改。

## D-011 数据范围使用 users.data_scope 字段
- 日期：2026-12-26
- 决策：不新建 `user_data_scopes` 表，数据范围（self / self_and_subordinates / department / company）直接存于员工记录；「下属」定义为本部门及下级部门人员。
- 实现：`DataScopeService` 解析可见用户/部门 ID；`ScopesByDataScope::scopeVisibleTo` 供后续业务模型使用。

## D-012 后端测试使用 SQLite 内存库
- 日期：2026-12-26
- 决策：`phpunit.xml` 使用 SQLite :memory:（Laravel 默认），迁移同时兼容 MySQL 8 与 SQLite；开发库仍为 MySQL 8。
- 风险：少数 MySQL 特有行为（如大小写不敏感比较、严格模式）未在测试中覆盖，关键查询上线前需在 MySQL 环境回归。

## D-013 前端 401 统一处理方式
- 日期：2026-12-26
- 决策：请求层清 Token 并派发 `zhiflow:unauthorized` 事件，由 `DashboardShell` 监听跳转 `/login`，不在 `api.ts` 中直接操作 `window.location`（避免与 Next.js 路由冲突与 Lint 报错）。

