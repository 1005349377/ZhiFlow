# 销售业务规则（线索 / 跟进 / 商机 / 报价）

> 基线：`PROJECT_SPEC.md` 第 4.3、7.3、7.4、7.5 节。Phase 2 已实现线索与跟进，Phase 3 已实现商机、商机阶段、报价与销售跟进提醒。

## 线索
- 线索编号 `lead_no` 租户内唯一，格式 `XS-YYYY-NNNN`，通过 `number_sequences` 表事务行锁生成。
- 状态：`new`（待分配）/ `assigned`（已分配）/ `following`（跟进中）/ `converted`（已转化）/ `invalid`（无效）。
- 状态流转规则：
  - 新建时指定负责人 → `assigned` 并写入一条 `lead_assignments`（`action=assign`，from 为空）；`owner_user_id=null` → `new`（线索池）。
  - `assign`：仅未分配线索可分配；已有负责人时返回 422 `LEAD_ALREADY_ASSIGNED`，需使用转派。
  - `transfer`：仅已分配线索可转派，目标负责人不能与当前负责人相同；状态保持或从 `new`/`invalid` 恢复为 `assigned`。
  - `return`：退回线索池，清空负责人并将状态置为 `new`；未分配线索退回返回 422 `LEAD_NOT_ASSIGNED`。
  - `following`：需已分配负责人，手动标记；未分配返回 422 `LEAD_NOT_ASSIGNED`。
  - `invalid`：非已转化线索可标记无效。
  - `converted`：仅通过转客户产生；已转化线索不可编辑、不可分配/转派/退回、不可变更状态（422 `LEAD_CONVERTED`）。
- 每次分配/转派/退回均写入 `lead_assignments`（`from_user_id`、`to_user_id`、`action`、`reason`、`assigned_by`）并记录审计；线索详情返回 `assignments`，另有 `GET /lead-assignments` 查询历史。
- 数据范围：按负责人/部门过滤，且创建人始终可见自己创建的线索（即使暂未分配）。
- 线索转客户：
  - 在数据库事务中执行，对线索行加锁，具备幂等保护：已转化线索重复提交返回已有客户（HTTP 200，`meta.already_converted=true`），不会产生重复客户或重复转化关系；
  - 生成新客户（客户编号自动递增），企业线索按公司名创建，若存在联系人/电话/邮箱则同步创建主要联系人；线索更新为 `converted`、记录 `customer_id` 与 `converted_at`；
  - 无效线索转化返回 422 `LEAD_INVALID`；记录 `customer.created` 与 `lead.converted` 审计。

## 跟进
- 跟进记录至少关联客户、线索、商机之一；Phase 3 起支持商机关联。
- 关联商机时若未传 `customer_id`，服务层自动取商机所属客户；同时传客户或联系人时校验其必须与商机所属客户一致，否则 422 校验失败。
- 可关联联系人，但联系人必须属于有效客户；仅传联系人未选客户返回校验错误。
- 跟进人固定为当前登录用户；支持下次跟进时间 `next_follow_at` 与跟进结果 `result`。
- 跟进方式：`call` / `visit` / `wechat` / `email` / `other`。
- 数据范围：跟进列表与详情按关联客户/线索/商机的可见性过滤（任一可见即可见）；不能为无权访问的客户、线索或商机新增跟进（403），跨租户返回 404。
- 新增跟进记录 `follow_up.created` 审计。

## 商机阶段
- 阶段配置存于 `opportunity_stages`，租户内 `code`、`name` 唯一；`is_won` 与 `is_lost` 不可同时为 true。
- 默认阶段由 Seeder 初始化：`initial` 初步接洽、`qualification` 需求确认、`proposal` 方案报价、`negotiation` 商务谈判、`won` 赢单（`is_won`）、`lost` 输单（`is_lost`）。
- 阶段编码创建后不可修改；已被任一商机使用的阶段不可删除（422 `STAGE_IN_USE`）。
- 商机创建/阶段变更仅允许使用启用状态的阶段；无启用阶段时创建返回 422 `STAGE_NOT_CONFIGURED`。

## 商机
- 商机编号 `opportunity_no` 租户内唯一，格式 `SJ-YYYY-NNNN`，通过 `number_sequences` 事务行锁生成。
- 状态：`open`（进行中）/ `won`（赢单）/ `lost`（输单）；阶段来自 `opportunity_stages` 配置。
- 创建商机：
  - 必须选择当前用户可见的客户；联系人（可选）必须属于所选客户；
  - 未传阶段时取排序第一的启用阶段；负责人默认当前登录用户，部门默认负责人所属部门；
  - 阶段为赢单时状态 `won`、概率 100；阶段为输单时必须填写 `lost_reason`，状态 `lost`、概率 0。
- 编辑商机：可修改客户（校验可见）、联系人、名称、服务类型、金额、概率、预计成交日期、负责人、备注；负责人变更时同步部门；阶段变更只能通过专用接口。
- 阶段变更 `PATCH /opportunities/{id}/stage`：
  - 事务内对商机加锁；赢单 → `status=won`、概率 100、清空 `lost_reason`；
  - 输单 → 必须填写 `lost_reason`（否则 422 `LOST_REASON_REQUIRED`），`status=lost`、概率 0；
  - 其他阶段 → `status=open`、清空 `lost_reason`；
  - 记录审计 `opportunity.stage_changed`（变更前后阶段、状态、概率、输单原因）。
- 数据范围：按负责人/部门过滤（`Opportunity::visibleTo`），跨租户 404。
- 列表筛选：`keyword`（名称/编号/客户名）、`stage`、`status`、`service_type`、`customer_id`、`owner_user_id`、`department_id`、预计成交日期与创建日期区间；支持金额、概率、预计成交日期等排序。

## 报价
- 报价单编号 `quote_no` 租户内唯一，格式 `BJ-YYYY-NNNN`，通过 `number_sequences` 事务行锁生成。
- 报价单包含多项明细（至少 1 条、最多 100 条）；每项字段：项目名称、数量、单价、折扣、备注（`service_item_id` 预留）。
- 金额全部由后端 `QuoteService` 计算，不信任前端合计：
  - 明细金额 = `round(quantity × unit_price - discount, 2)`；结果小于 0 返回 422 `QUOTE_ITEM_AMOUNT_INVALID`；
  - `subtotal` = 各明细金额之和；整单折扣 `discount_amount` 大于 `subtotal` 返回 422 `QUOTE_DISCOUNT_EXCEEDED`；
  - `total_amount` = `subtotal - discount_amount`。
- 创建/编辑报价单时校验客户可见、商机（可选）可见且商机必须属于所选客户（否则 422 `OPPORTUNITY_CUSTOMER_MISMATCH`）；`valid_until` 不得早于 `quote_date`。
- 仅草稿 `draft` 状态的报价单可编辑（否则 422 `QUOTE_NOT_EDITABLE`）；编辑时明细整体替换并重新计算金额。
- 状态流转严格限制：
  - `draft → sent`
  - `sent → accepted / rejected / expired`
  - 其他流转返回 422 `QUOTE_STATUS_INVALID`（终态不可再变更）
- 数据范围：按客户或商机任一可见过滤；跨租户 404。
- 审计：`quote.created`、`quote.updated`、`quote.status_changed`。

## 销售跟进提醒
- 接口 `GET /follow-up-reminders?days=7`（`days` 范围 1–90，默认 7），权限 `follow-ups.view`。
- 计算口径：对当前用户可见的跟进记录按最新一条（按 ID 倒序）归并到目标：
  - 目标优先级：商机（`opportunity:{id}`）> 客户（`customer:{id}`）> 线索（`lead:{id}`）；
  - 若最新一条跟进记录没有 `next_follow_at`，视为已完成/未安排下次跟进，清除该目标提醒；
  - 最新记录存在 `next_follow_at` 且不晚于「当前时间 + days 天」则纳入提醒；
  - `next_follow_at` 早于当前时间为 `overdue`（已逾期），否则为 `upcoming`（即将到期）。
- 返回列表按 `next_follow_at` 升序，附带 `meta{total, overdue, upcoming, days}`；前端支持未来 7/14/30 天与提醒状态筛选。
- 数据范围：仅统计当前用户可见的客户、线索与商机下的跟进；跨租户数据不参与计算。

## 已覆盖测试
- `OpportunityTest`：阶段配置 CRUD 与 `STAGE_IN_USE`、商机创建/编号/校验/权限、数据范围、租户隔离、编辑与阶段变更（输单原因必填、赢单概率 100、重新打开）、审计。
- `QuoteTest`：后端金额计算（忽略前端伪造合计）、明细/整单折扣校验、编号递增、商机客户不一致校验、草稿编辑与明细替换、非草稿不可编辑、状态流转与非法流转、权限、数据范围、租户隔离。
- `FollowUpReminderTest`：逾期/即将到期/days 过滤、最新跟进覆盖旧提醒、商机关联自动推导客户与联系人校验、无权商机 403、数据范围、跨租户 404、权限。
