# 客户与联系人业务规则

> 基线：`PROJECT_SPEC.md` 第 4.3、7.2 节。Phase 2 已实现。

## 客户
- 客户名称允许重复；创建时后端返回 `meta.duplicate_name` 与 `meta.duplicate_count`，前端仅作提醒，不阻止创建。
- 客户编号 `customer_no` 在租户内唯一，格式 `KH-YYYY-NNNN`，通过 `number_sequences` 表事务行锁并发安全生成，禁止 `max + 1`。
- 客户状态：`active`（启用）/ `inactive`（停用）。删除客户优先停用，不做物理删除；客户表启用软删除，且不得级联删除合同、订单、案件与财务记录。
- 客户负责人变更（`owner_user_id` 变化）：
  - 接口额外校验 `customers.assign` 权限；
  - 记录审计动作 `customer.owner_changed`（包含变更前后负责人 ID 与姓名）；
  - 客户详情通过 `owner_histories` 返回负责人变更历史；
  - 未显式传 `department_id` 时，默认跟随新负责人所属部门。
- 新建客户默认负责人为当前登录用户，默认部门取负责人所属部门。
- 数据范围：列表按 `visibleTo($user)` 过滤（负责人/部门）；详情、编辑、状态变更等操作在控制器中通过 Policy 校验，超出数据范围返回 403，跨租户返回 404。

## 联系人
- 客户可关联多个联系人，其中一个可标记为主要联系人（`is_primary`）。
- 新增或编辑联系人时设置 `is_primary=true`，自动取消同一客户下其他联系人的主要标记。
- 联系人的查看/新增/编辑/删除均受所属客户的数据范围约束（无权访问客户即不能操作其联系人）。
- 删除联系人记录 `contact.deleted` 审计；删除后不可恢复（联系人非财务/合同类业务记录）。

## 客户标签
- 标签定义按租户隔离，`name` 租户内唯一，字段：`name`、`color`（primary/info/success/warning/danger/neutral）、`sort`、`status`（active/disabled）。
- 客户与标签为多对多关系（`customer_tag_relations`），客户新增/编辑可携带 `tag_ids`，也可通过 `PUT /customers/{id}/tags` 全量同步。
- 删除标签定义时同步解除全部客户关联（不删除客户）。
- 标签管理（新增/编辑/删除）需 `customer-tags.manage`；查看标签需 `customer-tags.view`。

## 审计
- 客户：`customer.created`、`customer.updated`、`customer.owner_changed`、`customer.status_changed`、`customer.tags_synced`。
- 联系人：`contact.created`、`contact.updated`、`contact.deleted`。
- 标签：`customer_tag.created`、`customer_tag.updated`、`customer_tag.deleted`。
