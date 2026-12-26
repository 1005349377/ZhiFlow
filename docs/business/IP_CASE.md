# 知识产权案件业务规则

> 基线：`PROJECT_SPEC.md` 第 4.3、7.6 节。Phase 5 已落地。

## 案件（`ip_cases`）
- 类型：`trademark`（商标）/ `patent`（专利）/ `copyright`（版权）/ `other`（其他）；类型专属信息复用字段 `application_no`、`category_or_class`、`jurisdiction`，前端按类型展示对应标签（如商标显示「商标申请号」「类别/分类」「受理机关」）。
- 状态：`draft`（草稿）/ `preparing`（准备中）/ `submitted`（已提交）/ `in_review`（审查中）/ `completed`（已完成）/ `rejected`（已驳回）/ `withdrawn`（已撤回）。
- 状态流转矩阵（仅通过 `PATCH /ip-cases/{id}/status` 变更）：
  - `draft → preparing / withdrawn`
  - `preparing → submitted / withdrawn`
  - `submitted → in_review / rejected / withdrawn`
  - `in_review → completed / rejected / withdrawn`
  - `completed / rejected / withdrawn` 为终态
  - 非法流转返回 422 `CASE_STATUS_INVALID`，并写审计 `ip_case.status_changed`。
- 案件编号：`AJ-YYYY-NNNN`，由 `NumberSequenceService` 事务行锁生成，租户内唯一。
- 关联客户、可空来源订单/订单明细；**客户 ≠ 申请人/权利人**，申请主体由 `ip_case_parties` 独立管理。
- 关联订单必须属于所选客户（否则 422 `ORDER_CUSTOMER_MISMATCH`），订单明细必须属于所选订单（否则 422 `ORDER_ITEM_MISMATCH`）；选明细前必须先选订单。
- 经办人 `handler_user_id`、负责人 `owner_user_id`、部门 `department_id`；未传负责人默认当前操作人，部门默认取负责人部门（无则取操作人部门）。
- 下一期限 `next_deadline_at` 仅在创建时可传入；后续只能通过专用期限接口或登记进度事件变更并留痕。
- 编辑：`PUT /ip-cases/{id}` 更新基础信息与经办/负责人/部门，不修改来源订单与下一期限；写审计 `ip_case.updated`。
- 数据范围：按负责人/部门 `visibleTo` 过滤；无权限 403，跨租户 404。
- 订单生成案件：沿用 Phase 4 入口，写入 `order_id`、`order_item_id`、`department_id`，幂等由唯一索引 `(tenant_id, order_item_id)` 保证；生成后的案件可在案件列表继续维护。

## 案件主体（`ip_case_parties`）
- 类型 `party_type`：`applicant`（申请人）/ `right_holder`（权利人）/ `agent`（代理机构）/ `inventor`（发明人）/ `author`（作者）/ `other`（其他）。
- 字段：主体类型、名称、证件号/统一社会信用代码（`identifier`）、联系方式（`contact_info`）、备注。
- 支持新增/编辑/删除，分别写审计 `ip_case.party_created` / `ip_case.party_updated` / `ip_case.party_deleted`；审计快照不记录 `identifier` 与 `contact_info` 敏感内容。
- 客户与案件主体分离：客户是 CRM 交易对象，案件主体是官方申请/权利主体。

## 案件进度事件（`ip_case_events`）
- 类型 `event_type`：`submission`（提交申请）/ `acceptance`（受理）/ `office_action`（审查意见）/ `publication`（公告）/ `registration`（核准/登记）/ `rejection`（驳回）/ `withdrawal`（撤回）/ `other`（其他）。
- 字段：事件类型、事件日期、标题、内容、操作人、可空 `next_deadline_at`。
- 事件只增不改不删（保证进度留痕）；新增写审计 `ip_case.event_created`。
- 登记事件时如填写 `next_deadline_at`，同步更新案件下一期限，并额外写审计 `ip_case.deadline_changed`。

## 期限提醒
- 口径：`next_deadline_at` 不为空、案件状态不为终态（排除 `completed / rejected / withdrawn`），且期限在「当前时间起 `days` 天内」或已逾期。
- 接口：`GET /ip-case-deadlines`；`days` 范围 1–90（默认 7），`status` 可选 `overdue`（已逾期）/ `upcoming`（即将到期）。
- 返回 `reminder_status`（`overdue` / `upcoming`）、`days_left`（负数表示逾期天数）及 `meta{total,overdue,upcoming,days}`；按下一期限升序。
- 调整/清除下一期限：`PATCH /ip-cases/{id}/deadline`，`next_deadline_at` 可为 null（清除）；写审计 `ip_case.deadline_changed`。

## 案件附件（`ip_case_attachments`）
- 存储于 Laravel `local` 私有磁盘，路径 `cases/{tenant_id}/{case_id}/{随机文件名}`；数据库保存原始文件名、大小、MIME、上传人。
- 允许类型：pdf、doc/docx、xls/xlsx、ppt/pptx、jpg/jpeg/png、zip；单文件不超过 10MB。
- 上传/删除需要 `ip-cases.attachments`；下载需要 `ip-cases.view` 且通过 `GET /ip-cases/{id}/attachments/{attachmentId}/download` 鉴权后流式返回。
- 接口响应不返回 `file_path`；前端通过带 Bearer Token 的 blob 请求触发浏览器下载，不暴露公开 URL。
- 删除附件同步删除私有文件；审计 `ip_case.attachment_uploaded` / `ip_case.attachment_deleted`。

## 待后续补充
- [ ] 案件类型专属字段扩展策略（当前复用 `application_no` / `category_or_class` / `jurisdiction` 与进度事件）
- [ ] 期限提醒消息通知（站内/短信/邮件）与定时任务推送
