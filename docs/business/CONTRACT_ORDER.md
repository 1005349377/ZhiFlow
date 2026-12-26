# 合同与订单业务规则

> 基线：`PROJECT_SPEC.md` 第 4.3、7.5 节。Phase 4 已落地。

## 服务项目（`service_items`）
- 字段：`code`、`name`、`category`、`description`、`default_price`、`status`。
- 类别：`trademark / patent / copyright / other`（对应商标 / 专利 / 版权 / 其他）。
- 租户内 `code` 与 `name` 唯一；停用服务项目仍可被历史合同/订单引用，但不出现在 `/options` 可选列表中。
- 权限：`service-items.view`（查看）、`service-items.manage`（新增/编辑）。
- 默认 Seeder 初始化 3 个示例服务项目：商标注册、发明专利申请、软件著作权登记。

## 合同（`contracts` / `contract_items`）
- 合同编号：`HT-YYYY-NNNN`，通过 `NumberSequenceService` 事务行锁生成，租户内唯一。
- 字段：客户、可空关联报价单、合同名称、签约日期、开始/结束日期、合同金额、状态、负责人、部门、备注；软删除。
- 状态：`draft / pending / signed / terminated / expired`。
- 状态流转矩阵（仅通过 `PATCH /contracts/{id}/status` 变更，前端不可任意修改）：
  - `draft → pending`
  - `pending → signed / expired`
  - `signed → terminated / expired`
  - `terminated / expired` 为终态
  - 非法流转返回 422 `CONTRACT_STATUS_INVALID`，并写审计 `contract.status_changed`。
- 金额一致性：合同总额 = Σ(数量 × 单价)，由 `ContractService` 后端计算并保留两位小数，忽略前端提交的 `total_amount`；合同无整单折扣字段。
- 明细：至少 1 条、最多 100 条；可关联服务项目（`service_item_id` 可空）并保存项目名称/数量/单价/金额/服务说明快照。
- 仅 `draft` 状态可编辑（否则 422 `CONTRACT_NOT_EDITABLE`），编辑时明细整体替换并重算金额。
- 关联报价单必须属于所选客户且当前用户可见，否则 422 `QUOTE_CUSTOMER_MISMATCH`。
- 数据范围：按合同负责人/部门 `visibleTo` 过滤；无权限访问返回 403，跨租户 404。

## 合同附件（`contract_attachments`）
- 文件存储于 Laravel `local` 私有磁盘，路径 `contracts/{tenant_id}/{contract_id}/{随机文件名}`，数据库保存原始文件名、大小、MIME 与上传人。
- 允许类型：pdf、doc/docx、xls/xlsx、ppt/pptx、jpg/jpeg/png、zip；单文件不超过 10MB。
- 上传/删除需要 `contracts.attachments`；下载需要 `contracts.view` 且通过 `GET /contracts/{id}/attachments/{attachmentId}/download` 鉴权后流式返回。
- 接口响应不返回 `file_path`；前端通过带 Bearer Token 的 blob 请求触发浏览器下载，不暴露公开 URL。
- 删除附件时同步删除私有文件并写审计；附件操作审计 `contract.attachment_uploaded` / `contract.attachment_deleted`。

## 订单（`orders` / `order_items`）
- 订单编号：`DD-YYYY-NNNN`，租户内唯一。
- 字段：客户、可空来源合同、订单日期、订单总额、已收金额、状态、负责人、部门、备注；软删除。
- 状态：`pending / in_progress / completed / cancelled`。
- 状态流转矩阵：
  - `pending → in_progress / cancelled`
  - `in_progress → completed / cancelled`
  - `completed / cancelled` 为终态
  - 非法流转返回 422 `ORDER_STATUS_INVALID`，并写审计 `order.status_changed`。
- 创建方式：
  1. 由合同创建：仅 `signed` 合同可生成订单（否则 422 `CONTRACT_NOT_SIGNED`）；客户取合同客户，明细与金额由后端按合同明细带出，忽略前端提交的明细与金额；`service_category` 取服务项目类别，无服务项目时为 `other`；`delivery_note` 取合同明细服务说明。
  2. 手动创建：必须指定客户与至少 1 条明细；金额 = Σ(数量 × 单价)，由后端计算。
- 已收金额 Phase 4 固定初始化为 `0.00`，待 Phase 6 收款记录汇总更新。
- 编辑：仅 `pending` 状态且非合同生成的手动订单可编辑（否则 422 `ORDER_NOT_EDITABLE`）；编辑时明细整体替换并重算金额。
- 数据范围：按订单负责人/部门 `visibleTo` 过滤；跨租户 404。

## 订单生成案件（Phase 4 最小入口）
- 接口：`POST /orders/{id}/generate-cases`，权限 `orders.generate_cases`，需订单数据范围可见。
- 已取消订单禁止生成，返回 422 `ORDER_CANCELLED`。
- 按订单明细逐条写入 `ip_cases`：案件编号 `AJ-YYYY-NNNN`、案件类型取明细 `service_category`、`customer_id` 取订单客户、记录来源 `order_id` 与 `order_item_id`、案件名称 `客户名-项目名称`、初始状态 `draft`、负责人取订单负责人。
- 幂等：同一订单明细已存在案件（含软删除）则跳过；数据库唯一索引 `(tenant_id, order_item_id)` 兜底。重复调用返回 `generated_count=0` 与 `skipped_count`。
- 每次生成写入审计 `order.cases_generated`（含生成数量、跳过数量、案件编号）。
- 订单详情返回 `cases` 列表与每条明细的 `cases_count`；案件完整管理（列表、主体、进度、期限、附件）在 Phase 5 交付。
