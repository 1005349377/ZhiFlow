# 数据库设计

> 基线：`PROJECT_SPEC.md` 第 4 节。字段清单以基线为准，迁移实现后同步更新本文件。

## 实例约定（本机开发环境）
- MySQL 8.0.46，InnoDB，字符集 utf8mb4，排序规则 utf8mb4_unicode_ci。
- 数据库名：`zhiflow`；账号：`zhiflow@127.0.0.1`（密码保存在 `backend/.env`，不入库）。
- 测试环境：SQLite 内存库（`phpunit.xml` 配置），所有迁移同时兼容 MySQL 与 SQLite。

## 全局规范
- 主键 `BIGINT UNSIGNED` 自增；业务表通用字段 `id`、`tenant_id`、`created_at`、`updated_at`。
- 唯一约束包含租户维度，如 `(tenant_id, code)`。
- 状态字段用 VARCHAR + 应用层枚举（`active/disabled` 等），不使用 MySQL ENUM。
- 金额 `DECIMAL(12,2)`；删除优先软删除/停用，合同/案件/收款/退款/审计禁止无痕物理删除。
- 业务编号并发安全生成，唯一索引含 `tenant_id`。

## 已建表（Phase 1）
| 表 | 说明 | 关键字段与约束 |
|---|---|---|
| `tenants` | 租户 | `name`、`code` 唯一、`status`、`timezone`、`settings`(json) |
| `departments` | 部门 | `tenant_id`、`parent_id`(自关联)、`name`、`code`（租户内唯一）、`leader_user_id`、`sort`、`status`；索引 `(tenant_id,parent_id)`、`(tenant_id,status)` |
| `users` | 员工 | `tenant_id`、`department_id`、`name`、`email`/`phone`（可空，租户内唯一）、`password`、`status`、`data_scope`、`last_login_at`、软删除 `deleted_at` |
| `roles` / `permissions` / `model_has_roles` / `model_has_permissions` / `role_has_permissions` | Spatie Permission 表（团队模式，团队键为 `tenant_id`） | `roles` 唯一 `(tenant_id, name, guard_name)`；`model_has_roles` 含 `tenant_id` |
| `personal_access_tokens` | Sanctum Token | 多态 `tokenable` |
| `dictionaries` | 数据字典 | `tenant_id`、`code`（租户内唯一）、`name`、`status`、`remark` |
| `dictionary_items` | 字典项 | `tenant_id`、`dictionary_id`、`label`、`value`、`sort`、`status`；唯一 `(tenant_id, dictionary_id, value)` |
| `audit_logs` | 操作审计 | `tenant_id`、`user_id`、`action`、`subject_type`、`subject_id`、`before`(json)、`after`(json)、`ip_address`、`user_agent`、`created_at`；索引 `(tenant_id, created_at)`、`(tenant_id, user_id)`、`(tenant_id, action)`、`(tenant_id, subject_type, subject_id)` |
| `cache` / `jobs` / `sessions` / `password_reset_tokens` | Laravel 基础表 | 运行时使用 Redis，保留迁移以便切换 |

### 说明与偏差
- `users.data_scope`：数据范围枚举（`self` / `self_and_subordinates` / `department` / `company`），替代独立的 `user_data_scopes` 表；口径见 `docs/permissions/PERMISSIONS.md`。
- `attachments`、`notifications` 延后到实际使用它们的 Phase（附件 Phase 4、通知 Phase 3+）创建，避免空表。

## 已建表（Phase 2）
| 表 | 说明 | 关键字段与约束 |
|---|---|---|
| `number_sequences` | 业务编号序列 | `tenant_id`、`key`、`current_value`；唯一 `(tenant_id, key)`；事务内 `lockForUpdate` 递增生成 `KH-YYYY-NNNN` / `XS-YYYY-NNNN` |
| `customers` | 客户 | `tenant_id`、`customer_no`（唯一 `(tenant_id, customer_no)`）、`name`、`customer_type`(company/individual)、`source`、`industry`、`credit_code`、`phone`、`email`、`province`/`city`/`district`/`address`、`owner_user_id`、`department_id`、`level`、`status`(active/inactive)、`remark`、`created_by`、`updated_by`、软删除 `deleted_at`；索引 `(tenant_id,name)`、`(tenant_id,owner_user_id)`、`(tenant_id,department_id)`、`(tenant_id,status)` |
| `contacts` | 客户联系人 | `tenant_id`、`customer_id`、`name`、`position`、`phone`、`email`、`wechat`、`is_primary`、`remark`；索引 `(tenant_id,customer_id)`、`(tenant_id,phone)`；外键 `customer_id` 级联删除 |
| `customer_tags` | 客户标签定义 | `tenant_id`、`name`（唯一 `(tenant_id,name)`）、`color`、`sort`、`status`(active/disabled) |
| `customer_tag_relations` | 客户-标签关联 | `tenant_id`、`customer_id`、`customer_tag_id`；唯一 `customer_tag_relations_unique`（`tenant_id, customer_id, customer_tag_id`） |
| `leads` | 线索 | `tenant_id`、`lead_no`（唯一 `(tenant_id,lead_no)`）、`company_name`、`contact_name`、`phone`、`email`、`source`、`demand`、`status`(new/assigned/following/converted/invalid)、`owner_user_id`、`department_id`、`customer_id`、`converted_at`、`created_by`、`updated_by`、软删除 `deleted_at`；索引 `(tenant_id,status)`、`(tenant_id,owner_user_id)`、`(tenant_id,department_id)`、`(tenant_id,source)`、`(tenant_id,customer_id)` |
| `lead_assignments` | 线索分配历史 | `tenant_id`、`lead_id`、`from_user_id`、`to_user_id`、`action`(assign/transfer/return)、`reason`、`assigned_by`、`created_at`；索引 `(tenant_id,lead_id)`、`(tenant_id,created_at)` |
| `follow_ups` | 跟进记录 | `tenant_id`、`customer_id`、`lead_id`、`opportunity_id`、`contact_id`、`user_id`、`type`(call/visit/wechat/email/other)、`content`、`next_follow_at`、`result`；索引 `(tenant_id,customer_id)`、`(tenant_id,lead_id)`、`(tenant_id,user_id)`、`(tenant_id,next_follow_at)` |

## 已建表（Phase 3）
| 表 | 说明 | 关键字段与约束 |
|---|---|---|
| `opportunity_stages` | 商机阶段配置 | `tenant_id`、`code`(30)、`name`(50)、`sort`、`is_won`、`is_lost`、`status`(active/disabled)；唯一 `(tenant_id, code)`、`(tenant_id, name)` |
| `opportunities` | 商机 | `tenant_id`、`opportunity_no`（唯一 `(tenant_id, opportunity_no)`，`SJ-YYYY-NNNN`）、`customer_id`、`contact_id`（可空）、`name`、`service_type`、`amount` decimal(12,2)、`probability` tinyint、`stage`(30)、`expected_close_date`、`owner_user_id`、`department_id`、`status`(open/won/lost)、`lost_reason`、`remark`、`created_by`、`updated_by`、软删除 `deleted_at`；索引 `(tenant_id, customer_id)`、`(tenant_id, stage)`、`(tenant_id, status)`、`(tenant_id, owner_user_id)`、`(tenant_id, department_id)`、`(tenant_id, expected_close_date)`；外键 tenant/customer/contact(nullOnDelete)/owner/department(nullOnDelete) |
| `quotes` | 报价单 | `tenant_id`、`quote_no`（唯一 `(tenant_id, quote_no)`，`BJ-YYYY-NNNN`）、`customer_id`、`opportunity_id`（可空）、`quote_date`、`valid_until`（可空）、`subtotal` / `discount_amount` / `total_amount` decimal(12,2)、`status`(draft/sent/accepted/rejected/expired)、`remark`、`created_by`、`updated_by`；索引 `(tenant_id, customer_id)`、`(tenant_id, opportunity_id)`、`(tenant_id, status)`、`(tenant_id, quote_date)`；外键 tenant/customer/opportunity(nullOnDelete) |
| `quote_items` | 报价明细 | `tenant_id`、`quote_id`、`service_item_id`（可空，Phase 4 服务项目表启用后关联）、`item_name`、`quantity` decimal(10,2)、`unit_price` decimal(12,2)、`discount` decimal(12,2)、`amount` decimal(12,2)、`remark`(255)；外键 `quote_id` 级联删除 |

## 已建表（Phase 4）
| 表 | 说明 | 关键字段与约束 |
|---|---|---|
| `service_items` | 可销售服务项目 | `tenant_id`、`code`(50)、`name`(100)、`category`(trademark/patent/copyright/other)、`description`、`default_price` decimal(12,2)、`status`(active/disabled)、`created_by`、`updated_by`；唯一 `(tenant_id, code)`、`(tenant_id, name)`；索引 `(tenant_id, category)`、`(tenant_id, status)` |
| `contracts` | 合同 | `tenant_id`、`contract_no`（唯一 `(tenant_id, contract_no)`，`HT-YYYY-NNNN`）、`customer_id`、`quote_id`（可空）、`name`(200)、`sign_date`、`start_date`、`end_date`、`total_amount` decimal(12,2)、`status`(draft/pending/signed/terminated/expired)、`owner_user_id`、`department_id`、`remark`、`created_by`、`updated_by`、软删除 `deleted_at`；索引 customer/quote/status/sign_date/owner/department；外键 tenant/customer/quote(nullOnDelete)/owner/department(nullOnDelete) |
| `contract_items` | 合同服务明细 | `tenant_id`、`contract_id`、`service_item_id`（可空）、`item_name`(200)、`quantity` decimal(10,2)、`unit_price` decimal(12,2)、`amount` decimal(12,2)、`description`；索引 `(tenant_id, contract_id)`；`contract_id` 级联删除 |
| `contract_attachments` | 合同附件元数据 | `tenant_id`、`contract_id`、`file_name`(255)、`file_path`(500，私有磁盘相对路径)、`file_size`、`mime_type`、`uploaded_by`；索引 `(tenant_id, contract_id)`；`contract_id` 级联删除；接口不输出 `file_path` |
| `orders` | 订单 | `tenant_id`、`order_no`（唯一 `(tenant_id, order_no)`，`DD-YYYY-NNNN`）、`customer_id`、`contract_id`（可空）、`order_date`、`total_amount` decimal(12,2)、`received_amount` decimal(12,2)、`status`(pending/in_progress/completed/cancelled)、`owner_user_id`、`department_id`、`remark`、`created_by`、`updated_by`、软删除 `deleted_at`；索引 customer/contract/status/order_date/owner/department；外键 tenant/customer/contract(nullOnDelete)/owner/department(nullOnDelete) |
| `order_items` | 订单明细 | `tenant_id`、`order_id`、`service_item_id`（可空）、`item_name`(200)、`quantity` decimal(10,2)、`unit_price` decimal(12,2)、`amount` decimal(12,2)、`service_category`(trademark/patent/copyright/other)、`delivery_note`；索引 `(tenant_id, order_id)`；`order_id` 级联删除 |
| `ip_cases` | 知识产权案件（Phase 4 最小表，Phase 5 完善） | `tenant_id`、`case_no`（唯一 `(tenant_id, case_no)`，`AJ-YYYY-NNNN`）、`case_type`、`customer_id`、`order_id`（可空）、`order_item_id`（可空）、`case_name`(200)、`applicant_name`、`application_no`、`category_or_class`、`jurisdiction`、`filing_date`、`status`(draft/preparing/submitted/in_review/completed/rejected/withdrawn)、`handler_user_id`、`owner_user_id`、`next_deadline_at`、`remark`、`created_by`、`updated_by`、软删除 `deleted_at`；唯一 `(tenant_id, order_item_id)` 保证订单明细生成案件幂等；索引 customer/order/case_type/status/owner；外键 tenant/customer/order(nullOnDelete) |

## 已建表（Phase 5）
| 表 | 说明 | 关键字段与约束 |
|---|---|---|
| `ip_cases`（扩展） | 案件补充部门与期限索引 | 新增 `department_id`（可空）；索引 `(tenant_id, handler_user_id)`、`(tenant_id, department_id)`、`(tenant_id, next_deadline_at)`；迁移回填 `department_id` 取负责人所在部门 |
| `ip_case_parties` | 案件主体 | `tenant_id`、`ip_case_id`、`party_type`(applicant/right_holder/agent/inventor/author/other)、`name`、`identifier`、`contact_info`、`remark`、`created_by`、`updated_by`、timestamps；索引 `(tenant_id, ip_case_id)`；外键 tenant、`ip_case_id` 级联删除 |
| `ip_case_events` | 案件进度事件 | `tenant_id`、`ip_case_id`、`event_type`(submission/acceptance/office_action/publication/registration/rejection/withdrawal/other)、`event_date`、`title`、`content`、`operator_user_id`、`next_deadline_at`（可空）、timestamps；索引 `(tenant_id, ip_case_id)`、`(tenant_id, event_date)`、`(tenant_id, next_deadline_at)`；外键 tenant、`ip_case_id` 级联删除 |
| `ip_case_attachments` | 案件附件元数据 | `tenant_id`、`ip_case_id`、`file_name`(255)、`file_path`(500，私有磁盘相对路径)、`file_size`、`mime_type`、`uploaded_by`、timestamps；索引 `(tenant_id, ip_case_id)`；外键 tenant、`ip_case_id` 级联删除；接口不输出 `file_path` |

### Phase 5 说明
- 案件主体、进度事件、附件均独立成表并保留 `tenant_id`，统一由 `BelongsToTenant` 全局作用域隔离。
- 案件下一期限 `next_deadline_at` 仅通过专用期限接口或登记事件同步变更，并写审计 `ip_case.deadline_changed`。
- 案件附件使用 `local` 私有磁盘 `cases/{tenant_id}/{case_id}/`，删除附件记录时同步删除文件。

## 已建表（Phase 6）
| 表 | 说明 | 关键字段与约束 |
|---|---|---|
| `payments` | 收款记录 | `tenant_id`、`payment_no`（唯一 `(tenant_id, payment_no)`，`SK-YYYY-NNNN`）、`customer_id`、`order_id`（可空）、`amount` decimal(12,2)、`payment_method`(cash/bank/online/other)、`paid_at`、`status`(confirmed/voided)、`reference_no`(100)、`received_by`、`remark`、`created_by`、`updated_by`、软删除 `deleted_at`；索引 customer/order/status/paid_at/received_by；外键 tenant/customer/order(nullOnDelete)/received_by |
| `refunds` | 退款记录 | `tenant_id`、`refund_no`（唯一 `(tenant_id, refund_no)`，`TK-YYYY-NNNN`）、`payment_id`、`order_id`（可空）、`amount` decimal(12,2)、`reason`、`status`(pending/approved/paid/rejected)、`requested_by`、`approved_by`（可空）、`approved_at`、`refunded_at`、软删除 `deleted_at`；索引 payment/order/status/requested_by；外键 tenant/payment/order(nullOnDelete)/requested_by/approved_by(nullOnDelete) |

### Phase 6 说明
- 财务记录不允许物理删除（软删除 + 状态流转），作废、审批、退款完成均写审计。
- 退款申请在事务内对原收款行加锁校验可退余额；可退余额 = 原收款金额 - 占用中退款（pending/approved/paid）。
- `orders.received_amount` 由收款/退款服务在事务内重算：Σ已确认收款 - Σ已退款（下限 0）。
- 收款数据范围跟随关联订单（优先）或客户；退款数据范围跟随原收款；报表与导出统一复用这些可见性规则。

## 租户隔离实现
- 模型层：`App\Models\Concerns\BelongsToTenant` 全局作用域自动追加 `tenant_id` 条件，创建时自动填充 `tenant_id`。
- 请求层：`SetTenantContext` 中间件在认证后注入租户上下文，并设置 Spatie 团队 ID。
- 控制器层：`ensureTenant()` 兜底校验，跨租户按 ID 访问统一返回 404。

## 后续 Phase 表清单（规划）
| 模块 | 表 | 计划 Phase |
|---|---|---|
| CRM 与销售 | opportunities, opportunity_stages, quotes, quote_items | 已完成（Phase 3） |
| 合同/订单/案件 | service_items, contracts, contract_items, contract_attachments, orders, order_items, ip_cases | 已完成（Phase 4 最小表） |
| 案件完善 | ip_case_parties, ip_case_events, ip_case_attachments（及 ip_cases.department_id 扩展） | 已完成（Phase 5） |
| 财务 | payments, refunds | 已完成（Phase 6） |

## 关系完整性
- 删除客户不得级联删除合同、订单、案件和财务记录；重要记录优先停用/归档。
- 客户采用软删除；联系人、客户标签关联随客户物理删除时级联清理。
- 线索转化后通过 `leads.customer_id` 关联客户，转化幂等由事务行锁 + 状态检查保证。
- 客户负责人变更历史复用 `audit_logs`（`action=customer.owner_changed`，记录变更前后负责人 ID 与姓名），详情接口聚合返回 `owner_histories`。
- `follow_ups.opportunity_id` 为预留字段，Phase 3 启用商机关联；为避免 SQLite 与 MySQL 的 ALTER 外键差异未添加物理外键，归属一致性由 `StoreFollowUpRequest` 与 `FollowUpController` 服务层校验。
- 报价明细随报价单整体替换（草稿编辑时删除旧明细后重建）；`quotes` 与 `quote_items` 均保留 `tenant_id`，金额全部由 `QuoteService` 后端计算并保留两位小数。
- 合同明细、订单明细在各自可编辑状态下整体替换并重算金额；合同附件使用 `local` 私有磁盘，删除附件记录时同步删除文件。
- 订单明细生成案件通过 `ip_cases.order_item_id` 唯一索引 `(tenant_id, order_item_id)` 保证幂等（该列为空时不受限制，兼容 Phase 5 手动创建案件）。
- `contracts.quote_id` 使用 `nullOnDelete` 保留合同历史；合同/订单/案件禁止无痕物理删除，统一软删除。
- 收款/退款使用软删除且仅允许状态流转（作废、审批、退款完成），不提供删除接口；删除订单时 `payments.order_id`/`refunds.order_id` 置空保留财务历史。

## Phase 7 索引补充（性能检查）
迁移：`2026_12_26_000014_add_query_performance_indexes`，仅新增索引，不改字段与数据。

| 表 | 新增索引 | 用途 |
|---|---|---|
| `customers` / `leads` / `opportunities` / `contracts` / `orders` / `ip_cases` / `payments` / `refunds` | `(tenant_id, deleted_at, created_at)` | 列表按创建时间倒序分页、日期筛选与报表时间范围统计，避免 filesort |
| `quotes` / `follow_ups` | `(tenant_id, created_at)` | 无软删除表的列表按创建时间倒序分页 |
| `refunds` | `(tenant_id, status, refunded_at)` | 报表已退款月度汇总 |

检查方法、EXPLAIN 结果与生产慢查询监控建议见 `docs/ops/PERFORMANCE.md`。

## 增量功能：客户省市区联动
迁移：`2026_12_26_000015_create_regions_table`，仅新增表与可空字段。

| 表/字段 | 说明 | 关键字段与约束 |
|---|---|---|
| `regions` | 全国省市区行政区划字典（全局共享，非租户表） | `code`（唯一，高德 adcode）、`name`、`parent_code`（可空，顶级省份为空）、`level`（province/city/district）、`center_lng`、`center_lat`、timestamps；索引 `(level, parent_code)`、`parent_code` |
| `customers`（扩展） | 客户省市区编码 | 新增 `province_code`、`city_code`、`district_code`（可空 string(20)），与原有 `province`/`city`/`district` 名称字段并存 |

说明：区域数据由 `php artisan regions:sync` 从高德行政区划 API 拉取并 upsert（`--fresh` 先清空再写入）；客户保存时由 `RegionService` 校验编码层级并回写标准名称。
