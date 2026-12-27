# API 规范

> 基线：`PROJECT_SPEC.md` 第 6 节。已实现端点按 Phase 逐步补充。

## 基础约定
- 前缀：`/api/v1`
- JSON 请求与响应；认证：Bearer Token（Sanctum）
- 分页默认 20 条，最大 100 条；分页参数 `page`（从 1 开始）、`per_page`
- 金额以字符串传输（后端计算）；时间 ISO 8601（UTC 存储，前端按 Asia/Shanghai 展示）
- 写操作经 FormRequest 校验；输出经 API Resource

## 统一响应
成功：
```json
{ "success": true, "message": "操作成功", "data": {}, "meta": { "current_page": 1, "per_page": 20, "total": 0, "last_page": 1 } }
```
错误：
```json
{ "success": false, "message": "参数校验失败", "code": "VALIDATION_ERROR", "errors": { "field": ["错误信息"] } }
```

### 错误码
| HTTP | code | 说明 |
|---|---|---|
| 401 | `UNAUTHENTICATED` | 未登录或 Token 失效 |
| 401 | `INVALID_CREDENTIALS` | 账号或密码错误 |
| 403 | `FORBIDDEN` | 无功能权限（`can:` 中间件 / Gate 拒绝） |
| 403 | `ACCOUNT_DISABLED` | 账号已停用（登录或已有 Token 请求） |
| 403 | `TENANT_DISABLED` | 企业已停用 |
| 404 | `NOT_FOUND` | 资源不存在或不属于当前租户 |
| 405 | `METHOD_NOT_ALLOWED` | 方法不支持 |
| 422 | `VALIDATION_ERROR` | 参数校验失败（带 `errors`） |
| 422 | `SELF_OPERATION_NOT_ALLOWED` | 不能停用当前登录账号 |
| 422 | `DEPARTMENT_PARENT_INVALID` | 上级部门不能是自身或其下级 |
| 422 | `ROLE_PROTECTED` | 系统预置角色不可删除 |
| 422 | `ROLE_IN_USE` | 角色下仍有员工，不可删除 |
| 422 | `LEAD_CONVERTED` | 已转化的线索不能编辑、变更负责人或状态 |
| 422 | `LEAD_NOT_ASSIGNED` | 线索未分配，无法转派/退回/标记跟进中 |
| 422 | `LEAD_ALREADY_ASSIGNED` | 线索已有负责人，应使用转派 |
| 422 | `LEAD_OWNER_UNCHANGED` | 线索负责人未发生变化 |
| 422 | `LEAD_INVALID` | 无效线索不能转化为客户 |
| 422 | `LEAD_ASSIGNEE_INVALID` | 目标负责人不存在或已停用 |
| 422 | `STAGE_NOT_FOUND` | 所选商机阶段不存在或已停用 |
| 422 | `STAGE_NOT_CONFIGURED` | 尚未配置可用商机阶段 |
| 422 | `STAGE_IN_USE` | 商机阶段已被商机使用，不能删除 |
| 422 | `LOST_REASON_REQUIRED` | 变更为输单阶段必须填写输单原因 |
| 422 | `OPPORTUNITY_CUSTOMER_MISMATCH` | 报价关联商机不属于所选客户 |
| 422 | `QUOTE_ITEM_AMOUNT_INVALID` | 报价明细折扣超过数量×单价 |
| 422 | `QUOTE_DISCOUNT_EXCEEDED` | 整单折扣超过明细合计 |
| 422 | `QUOTE_NOT_EDITABLE` | 仅草稿状态的报价单可编辑 |
| 422 | `QUOTE_STATUS_INVALID` | 报价状态流转不合法 |
| 429 | `TOO_MANY_REQUESTS` | 请求过于频繁（登录限流 10 次/分钟/IP） |

## Phase 1 已实现端点

### 认证
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| POST | `/auth/login` | 公开（throttle 10/min） | 入参 `account`（邮箱或手机号）、`password`、可选 `tenant_code`；返回 `token`、`user`、`roles`、`permissions`、`menus` |
| POST | `/auth/logout` | 登录 | 注销当前 Token |
| GET | `/auth/me` | 登录 | 当前用户、角色、权限、菜单 |

### 工作台
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/dashboard/summary` | `dashboard.view` | 员工/部门/角色/字典数量统计 |

### 员工
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/users` | `users.view` | 分页列表；筛选 `keyword`、`department_id`、`status`、`role_id`；排序 `sort_by`（created_at/name/last_login_at）、`sort_dir` |
| POST | `/users` | `users.create` | 新增员工（含 `role_ids`、`data_scope`） |
| GET | `/users/{id}` | `users.view` | 员工详情（跨租户返回 404） |
| PUT | `/users/{id}` | `users.update` | 编辑员工；`password` 留空不修改 |
| PATCH | `/users/{id}/status` | `users.status` | 启用/停用；停用后立即失效该员工全部 Token；不能停用自己 |

### 部门
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/departments` | `departments.view` | 返回部门树（含负责人、人数） |
| POST | `/departments` | `departments.create` | 新增部门；`code` 租户内唯一 |
| PUT | `/departments/{id}` | `departments.update` | 编辑部门；上级部门不能是自身或下级 |

### 角色与权限
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/permissions` | `permissions.view` | 权限点分组列表（来源 `config/permissions.php`） |
| GET | `/roles` | `roles.view` | 角色列表（含权限、员工数、`is_protected`） |
| POST | `/roles` | `roles.create` | 新增角色并同步权限 |
| PUT | `/roles/{id}` | `roles.update` | 编辑角色名称与权限 |
| DELETE | `/roles/{id}` | `roles.delete` | 删除角色（预置角色、有员工使用的角色不可删） |

### 字典
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/dictionaries` | `dictionaries.view` | 字典及字典项；筛选 `code`、`keyword`、`status` |
| POST | `/dictionaries` | `dictionaries.manage` | 新增字典；`code` 租户内唯一、小写字母开头 |
| PUT | `/dictionaries/{id}` | `dictionaries.manage` | 编辑名称/状态/备注（`code` 不可改） |
| PUT | `/dictionaries/{id}/items` | `dictionaries.manage` | 全量同步字典项（按 `value` 增删改） |

### 操作日志
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/audit-logs` | `audit-logs.view` | 分页列表；筛选 `keyword`、`action`、`user_id`、`date_from`、`date_to` |

## Phase 2 已实现端点

### 通用选项
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/options` | 登录 | 返回当前租户启用的 `users`（id/name/department_id）、`departments`（id/name/parent_id）、`dictionaries`（code → [{value,label}]），供业务表单与筛选项使用 |

### 行政区划
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/regions` | 登录 | 查询行政区划字典；不传参数返回省份列表，传 `parent_code` 返回下级城市/区县列表，传 `level`（province/city/district）按级别查询；返回 `code`、`name`、`parent_code`、`level` |

### 客户
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/customers` | `customers.view` | 分页列表（数据范围过滤）；筛选 `keyword`（名称/编号/电话/联系人）、`customer_type`、`source`、`level`、`status`、`owner_user_id`、`department_id`、`created_from`、`created_to`；排序 `sort_by`（created_at/updated_at/name/customer_no）、`sort_dir` |
| POST | `/customers` | `customers.create` | 新增客户；自动生成 `customer_no`（`KH-YYYY-NNNN`）；同名客户不阻止创建，`meta.duplicate_name` / `meta.duplicate_count` 返回重复提醒；支持 `tag_ids`；省市区支持 `province_code`/`city_code`/`district_code`，后端校验层级并回写标准名称 |
| GET | `/customers/{id}` | `customers.view` | 详情（含联系人、标签、最近跟进时间、负责人变更历史 `owner_histories`）；无权数据范围返回 403，跨租户 404 |
| PUT | `/customers/{id}` | `customers.update` | 编辑客户；变更负责人需额外具备 `customers.assign`，并写入 `customer.owner_changed` 历史；省市区编码同新增规则 |
| PATCH | `/customers/{id}/status` | `customers.status` | 启用/停用（`active` / `inactive`） |
| PUT | `/customers/{id}/tags` | `customers.update` | 全量同步客户标签 `tag_ids` |

### 联系人
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/contacts` | `contacts.view` | 分页列表（仅可见客户下的联系人）；筛选 `customer_id`、`keyword` |
| POST | `/contacts` | `contacts.create` | 新增联系人；`is_primary=true` 时自动取消同客户其他主要联系人 |
| GET | `/contacts/{id}` | `contacts.view` | 联系人详情 |
| PUT | `/contacts/{id}` | `contacts.update` | 编辑联系人（含主要联系人标记） |
| DELETE | `/contacts/{id}` | `contacts.delete` | 删除联系人 |

### 客户标签
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/customer-tags` | `customer-tags.view` | 标签列表（含 `customers_count`）；筛选 `keyword`、`status` |
| POST | `/customer-tags` | `customer-tags.manage` | 新增标签；`name` 租户内唯一；`color` 取值 primary/info/success/warning/danger/neutral |
| PUT | `/customer-tags/{id}` | `customer-tags.manage` | 编辑标签 |
| DELETE | `/customer-tags/{id}` | `customer-tags.manage` | 删除标签并解除客户关联 |

### 线索
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/leads` | `leads.view` | 分页列表（数据范围过滤 + 创建人可见自己创建的线索）；筛选 `keyword`（名称/联系人/电话/编号）、`status`、`source`、`owner_user_id`、`department_id`、`created_from`、`created_to`；排序 `sort_by`（created_at/updated_at/company_name/lead_no） |
| POST | `/leads` | `leads.create` | 新增线索；自动生成 `lead_no`（`XS-YYYY-NNNN`）；指定负责人时状态为 `assigned` 并写入分配记录，`owner_user_id=null` 时为 `new` |
| GET | `/leads/{id}` | `leads.view` | 详情（含 `assignments` 分配历史） |
| PUT | `/leads/{id}` | `leads.update` | 编辑基础信息；已转化线索返回 422 `LEAD_CONVERTED` |
| POST | `/leads/{id}/assign` | `leads.assign` | 分配/转派/退回：`action` 为 `assign` / `transfer` / `return`，`to_user_id`（assign/transfer 必填）、`reason` 可选；写入 `lead_assignments` 与审计 |
| PATCH | `/leads/{id}/status` | `leads.status` | 标记 `following`（需已分配）或 `invalid`；已转化返回 422 |
| POST | `/leads/{id}/convert` | `leads.convert` | 线索转客户（事务 + 幂等）；首次 201 返回新客户，重复请求 200 返回已有客户且 `meta.already_converted=true` |

### 线索分配历史
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/lead-assignments` | `leads.view` | 分页列表（仅可见线索）；筛选 `lead_id`；按时间倒序 |

### 跟进记录与提醒
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/follow-ups` | `follow-ups.view` | 分页列表（按关联客户/线索/商机的数据范围过滤）；筛选 `customer_id`、`lead_id`、`opportunity_id`、`user_id`、`type`、`keyword`（内容/结果） |
| POST | `/follow-ups` | `follow-ups.create` | 新增跟进；`customer_id`、`lead_id`、`opportunity_id` 至少一个；关联商机且未传客户时自动取商机所属客户；`contact_id` 必须属于有效客户；`type` 为 call/visit/wechat/email/other；支持 `next_follow_at`、`result` |
| GET | `/follow-up-reminders` | `follow-ups.view` | 销售跟进提醒；`days`（1–90，默认 7）；按每个目标（商机优先，其次客户，其次线索）最新一条跟进记录计算：最新记录无 `next_follow_at` 则清除提醒；返回 `reminder_status`（`overdue` / `upcoming`）与 `meta{total,overdue,upcoming,days}`，按下次跟进时间升序 |
| GET | `/follow-ups/{id}` | `follow-ups.view` | 跟进详情 |

## Phase 3 已实现端点

### 商机阶段
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/opportunity-stages` | `opportunity-stages.view` | 阶段列表（按 `sort`、`id` 升序）；筛选 `status` |
| POST | `/opportunity-stages` | `opportunity-stages.manage` | 新增阶段；`code`（小写字母/数字/下划线，租户内唯一）、`name`（租户内唯一）、`sort`、`is_won`、`is_lost`（不可同时为 true）、`status` |
| PUT | `/opportunity-stages/{id}` | `opportunity-stages.manage` | 编辑阶段（`code` 不可修改） |
| DELETE | `/opportunity-stages/{id}` | `opportunity-stages.manage` | 删除阶段；已被商机使用返回 422 `STAGE_IN_USE` |

### 商机
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/opportunities` | `opportunities.view` | 分页列表（数据范围过滤）；筛选 `keyword`（名称/编号/客户名）、`stage`、`status`、`service_type`、`customer_id`、`owner_user_id`、`department_id`、`expected_close_from/to`、`created_from/to`；排序 `sort_by`（created_at/updated_at/amount/expected_close_date/probability） |
| POST | `/opportunities` | `opportunities.create` | 新增商机；自动生成 `opportunity_no`（`SJ-YYYY-NNNN`）；校验客户可见、联系人归属客户；默认阶段为第一个启用阶段；阶段为赢单/输单时同步状态与概率；输单必须 `lost_reason` |
| GET | `/opportunities/{id}` | `opportunities.view` | 详情（含客户、联系人、负责人、部门、阶段配置与报价数量） |
| PUT | `/opportunities/{id}` | `opportunities.update` | 编辑基础信息（阶段变更使用专用接口）；负责人变更同步部门 |
| PATCH | `/opportunities/{id}/stage` | `opportunities.stage` | 变更阶段；赢单→`status=won`、概率 100、清空输单原因；输单→`status=lost`、概率 0、必须填写 `lost_reason`；其他→`status=open` |

### 报价单
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/quotes` | `quotes.view` | 分页列表（按客户或商机可见性过滤）；筛选 `keyword`（单号/客户/商机）、`status`、`customer_id`、`opportunity_id`、`quote_date_from/to`、`created_from/to`；排序 `sort_by`（created_at/updated_at/quote_date/total_amount） |
| POST | `/quotes` | `quotes.create` | 新增报价单；自动生成 `quote_no`（`BJ-YYYY-NNNN`）；校验客户与商机可见且商机属于该客户；后端计算明细金额、小计、整单折扣与总金额（忽略前端合计）；明细至少 1 条、最多 100 条 |
| GET | `/quotes/{id}` | `quotes.view` | 详情（含明细 `items`、客户、商机、创建人） |
| PUT | `/quotes/{id}` | `quotes.update` | 编辑报价单；仅 `draft` 可编辑（否则 422 `QUOTE_NOT_EDITABLE`），明细整体替换并重新计算金额 |
| PATCH | `/quotes/{id}/status` | `quotes.status` | 状态流转：`draft → sent`，`sent → accepted / rejected / expired`；其他流转返回 422 `QUOTE_STATUS_INVALID` |

## Phase 4 已实现端点

### 服务项目
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/service-items` | `service-items.view` | 分页列表；筛选 `keyword`（编码/名称）、`category`、`status`；按 `id` 倒序 |
| POST | `/service-items` | `service-items.manage` | 新增服务项目；`code`、`name` 租户内唯一；`category` 为 trademark/patent/copyright/other；`default_price` ≥ 0；默认 `status=active` |
| PUT | `/service-items/{id}` | `service-items.manage` | 编辑服务项目；跨租户 404 |

### 合同与附件
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/contracts` | `contracts.view` | 分页列表（数据范围过滤）；筛选 `keyword`（编号/名称/客户）、`status`、`customer_id`、`quote_id`、`owner_user_id`、`department_id`、`sign_date_from/to`、`created_from/to`；排序 `sort_by`（created_at/updated_at/sign_date/total_amount） |
| POST | `/contracts` | `contracts.create` | 新增合同；自动生成 `contract_no`（`HT-YYYY-NNNN`）；后端计算明细与总额（忽略前端合计）；校验客户/报价可见且报价属于客户；明细至少 1 条 |
| GET | `/contracts/{id}` | `contracts.view` | 详情（含明细 `items`、附件 `attachments`、客户、报价、负责人、部门、创建人） |
| PUT | `/contracts/{id}` | `contracts.update` | 编辑合同；仅 `draft` 可编辑（422 `CONTRACT_NOT_EDITABLE`），明细整体替换并重算金额 |
| PATCH | `/contracts/{id}/status` | `contracts.status` | 状态流转：`draft→pending`，`pending→signed/expired`，`signed→terminated/expired`；非法流转 422 `CONTRACT_STATUS_INVALID` |
| POST | `/contracts/{id}/attachments` | `contracts.attachments` | 上传合同附件（multipart `file`，≤10MB，pdf/office/图片/zip）；私有 `local` 磁盘存储 |
| DELETE | `/contracts/{id}/attachments/{attachmentId}` | `contracts.attachments` | 删除附件并清理私有文件 |
| GET | `/contracts/{id}/attachments/{attachmentId}/download` | `contracts.view` | 鉴权下载附件（流式响应，不暴露存储路径） |

### 订单与案件生成
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/orders` | `orders.view` | 分页列表（数据范围过滤）；筛选 `keyword`（订单号/客户/合同）、`status`、`customer_id`、`contract_id`、`owner_user_id`、`department_id`、`order_date_from/to`、`created_from/to`；排序 `sort_by`（created_at/updated_at/order_date/total_amount） |
| POST | `/orders` | `orders.create` | 新增订单；自动生成 `order_no`（`DD-YYYY-NNNN`）；传 `contract_id` 时须为已签署合同（422 `CONTRACT_NOT_SIGNED`）并由合同带出客户/明细/金额，否则手动创建需 `customer_id` + `items`；`received_amount` 初始化为 0 |
| GET | `/orders/{id}` | `orders.view` | 详情（含明细 `items`（带 `cases_count`）、已生成案件 `cases`、客户、合同、负责人、部门、创建人） |
| PUT | `/orders/{id}` | `orders.update` | 编辑订单；仅 `pending` 且非合同生成的手动订单可编辑（422 `ORDER_NOT_EDITABLE`），明细整体替换并重算金额 |
| PATCH | `/orders/{id}/status` | `orders.status` | 状态流转：`pending→in_progress/cancelled`，`in_progress→completed/cancelled`；非法流转 422 `ORDER_STATUS_INVALID` |
| POST | `/orders/{id}/generate-cases` | `orders.generate_cases` | 按订单明细生成待办理案件（幂等，已生成明细跳过；已取消订单 422 `ORDER_CANCELLED`）；返回 `generated_count`、`skipped_count`、`cases` |

### 通用选项扩展
- `GET /options` 新增返回当前租户启用状态的服务项目 `service_items`（id/code/name/category/default_price），供合同、订单表单使用。

## Phase 5 已实现端点

### 案件
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/ip-cases` | `ip-cases.view` | 分页列表（数据范围过滤）；筛选 `keyword`（编号/名称/申请主体/申请号/客户名）、`case_type`、`status`、`customer_id`、`order_id`、`handler_user_id`、`owner_user_id`、`department_id`、`deadline_from/to`、`filing_date_from/to`、`created_from/to`；排序 `sort_by`（created_at/updated_at/filing_date/next_deadline_at）、`sort_dir` |
| POST | `/ip-cases` | `ip-cases.create` | 新增案件；自动生成 `case_no`（`AJ-YYYY-NNNN`）；校验客户可见；可空 `order_id`/`order_item_id` 须归属一致（422 `ORDER_CUSTOMER_MISMATCH` / `ORDER_ITEM_MISMATCH`）；支持类型、申请主体、申请号、类别、受理机关、申请日、经办/负责人/部门、下一期限、备注 |
| GET | `/ip-cases/{id}` | `ip-cases.view` | 详情（含客户、订单/明细、经办、负责人、部门、创建人、主体 `parties`、事件 `events`、附件 `attachments`） |
| PUT | `/ip-cases/{id}` | `ip-cases.update` | 编辑基础信息与经办/负责人/部门（不修改来源订单与下一期限） |
| PATCH | `/ip-cases/{id}/status` | `ip-cases.status` | 状态流转：`draft→preparing/withdrawn`，`preparing→submitted/withdrawn`，`submitted→in_review/rejected/withdrawn`，`in_review→completed/rejected/withdrawn`；非法流转 422 `CASE_STATUS_INVALID` |
| PATCH | `/ip-cases/{id}/deadline` | `ip-cases.update` | 调整/清除下一期限；`next_deadline_at` 可空；写审计 `ip_case.deadline_changed` |
| GET | `/ip-case-deadlines` | `ip-cases.view` | 期限提醒（数据范围过滤，排除终态）；`days`（1–90，默认 7）、`status`（overdue/upcoming）；返回 `reminder_status`、`days_left` 与 `meta{total,overdue,upcoming,days}` |

### 案件主体
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| POST | `/ip-cases/{id}/parties` | `ip-cases.update` | 新增案件主体；`party_type`（applicant/right_holder/agent/inventor/author/other）、`name` 必填，`identifier`、`contact_info`、`remark` 可选 |
| PUT | `/ip-cases/{id}/parties/{partyId}` | `ip-cases.update` | 编辑案件主体 |
| DELETE | `/ip-cases/{id}/parties/{partyId}` | `ip-cases.update` | 删除案件主体 |

### 案件进度事件
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/ip-cases/{id}/events` | `ip-cases.events` | 案件进度事件列表（按事件日期倒序） |
| POST | `/ip-cases/{id}/events` | `ip-cases.events` | 登记进度事件（不可改删）；`event_type`、`event_date`、`title` 必填；传 `next_deadline_at` 时同步更新案件下一期限并写期限审计 |

### 案件附件
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| POST | `/ip-cases/{id}/attachments` | `ip-cases.attachments` | 上传案件附件（multipart `file`，≤10MB，pdf/office/图片/zip）；私有 `local` 磁盘存储 |
| DELETE | `/ip-cases/{id}/attachments/{attachmentId}` | `ip-cases.attachments` | 删除附件并清理私有文件 |
| GET | `/ip-cases/{id}/attachments/{attachmentId}/download` | `ip-cases.view` | 鉴权下载附件（流式响应，不暴露存储路径） |

## Phase 6 已实现端点

### 收款
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/payments/options` | `payments.view` | 表单选项：当前用户数据范围内客户（最多 200）与订单（最多 200，可按 `customer_id` 过滤）；不暴露敏感字段 |
| GET | `/payments` | `payments.view` | 分页列表（数据范围跟随关联订单/客户）；筛选 `keyword`（收款编号/外部流水号/客户名/订单号）、`status`、`payment_method`、`customer_id`、`order_id`、`received_by`、`paid_at_from/to`、`created_from/to`；排序 `sort_by`（created_at/updated_at/paid_at/amount）；返回 `refunded_amount`、`reserved_refund_amount`、`refundable_amount` |
| POST | `/payments` | `payments.create` | 登记收款；自动生成 `payment_no`（`SK-YYYY-NNNN`）；`customer_id`、`amount`、`payment_method`、`paid_at` 必填；`order_id` 可空，须属于所选客户（422 `ORDER_CUSTOMER_MISMATCH`）且不能为已取消订单（422 `ORDER_CANCELLED`）；关联订单时同步 `orders.received_amount`；写审计 `payment.created` |
| GET | `/payments/{id}` | `payments.view` | 收款详情（含客户、订单、经办人、创建人、退款记录与可退金额）；跨租户 404 |
| PATCH | `/payments/{id}/void` | `payments.void` | 作废收款；仅 `confirmed` 可作废（422 `PAYMENT_STATUS_INVALID`）；存在未驳回退款时禁止（422 `PAYMENT_HAS_REFUNDS`）；写审计 `payment.voided` 并重算订单已收金额 |

### 退款
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/refunds` | `refunds.view` | 分页列表（数据范围跟随原收款）；筛选 `keyword`（退款编号/原收款编号/客户名/订单号）、`status`、`payment_id`、`order_id`、`requested_by`、`approved_by`、`created_from/to`；排序 `sort_by`（created_at/updated_at/amount） |
| POST | `/refunds` | `refunds.create` | 申请退款；自动生成 `refund_no`（`TK-YYYY-NNNN`）；`payment_id`、`amount`、`reason` 必填；原收款须为 `confirmed`（422 `PAYMENT_NOT_REFUNDABLE`）且金额不超过可退余额（422 `REFUND_EXCEEDS_BALANCE`，事务行锁）；写审计 `refund.created` |
| GET | `/refunds/{id}` | `refunds.view` | 退款详情（含原收款与客户、订单、申请人、审批人、时间节点）；跨租户 404 |
| PATCH | `/refunds/{id}/status` | `refunds.approve` | 退款审批：`status=approved` 通过或 `rejected` 驳回；仅 `pending` 可审批（422 `REFUND_STATUS_INVALID`）；写审计 `refund.approved` / `refund.rejected` |
| PATCH | `/refunds/{id}/paid` | `refunds.pay` | 登记退款完成：仅 `approved` 可操作（422 `REFUND_STATUS_INVALID`）；写审计 `refund.paid` 并重算关联订单已收金额 |

### 统计报表与导出
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/reports/summary` | `reports.view` | 经营统计（强制租户 + 数据范围过滤）；筛选 `date_from`、`date_to`（`date_from` 不能晚于 `date_to`）；返回 `customers`（总数/新增/月度趋势）、`leads`（转化率）、`opportunities`（金额/赢单/阶段分布）、`contracts`（金额/已签署）、`orders`（金额/已收/待收/状态分布）、`finance`（收款/退款/待审批/净额/月度汇总）、`cases`（类型与状态分布）、`performance`（员工与部门业绩） |
| GET | `/reports/export` | `reports.export` + `throttle:10,1` | 导出 CSV（UTF-8 BOM，最多 5000 行）；`type` 必填：`customers/leads/opportunities/contracts/orders/payments/refunds/ip_cases`；可选 `date_from`、`date_to`、`status`、`payment_method`、`case_type`；应用数据范围过滤并写审计 `report.exported`（含类型、筛选条件、行数） |

### 业务列表导入导出
| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| GET | `/{module}/export` | 对应模块 `*.export` + `throttle:30,1` | 按当前列表筛选/排序参数导出 CSV（UTF-8 BOM，单次最多 10000 行，超出返回 422 `EXPORT_TOO_MANY_ROWS`）；严格执行租户与数据范围，写审计 `{实体}.exported`（含模块与行数） |
| GET | `/{module}/import-template` | 对应模块 `*.import` + `throttle:30,1` | 下载 CSV 导入模板（仅表头）；仅支持导入的模块可用，复杂单据模块返回 404 |
| POST | `/{module}/import` | 对应模块 `*.import` + `throttle:10,1` | 上传 `file`（CSV/TXT，最大 5MB，UTF-8，单次最多 1000 行）；全量校验，任意行失败返回 422 `IMPORT_VALIDATION_FAILED`（`errors` 按“第 N 行”列出原因，`meta.row_errors` 为结构化行错误），不写入任何数据；全部通过后事务写入并写审计 |

- 支持导出的业务模块（14 个）：`customers`、`contacts`、`customer-tags`、`leads`、`follow-ups`、`opportunities`、`opportunity-stages`、`quotes`、`service-items`、`contracts`、`orders`、`ip-cases`、`payments`、`refunds`；导出权限为对应 `*.export`（如 `customers.export`、`contracts.export`）。
- 支持导入的业务模块（8 个）：`customers`、`contacts`、`customer-tags`、`leads`、`follow-ups`、`opportunities`、`opportunity-stages`、`service-items`；导入权限为对应 `*.import`（如 `customers.import`、`service-items.import`），与查看/新增权限相互独立。
- 报价、合同、订单、案件、收款、退款仅支持导出；导出筛选参数与对应列表接口保持一致（忽略 `page`、`per_page`）。
- 导入模板使用中文表头；枚举字段兼容中文标签与英文值（如客户类型“企业/company”、状态“启用/active”）；关联数据（客户编号、线索编号、商机编号、阶段编码、标签、负责人邮箱）必须在当前租户且当前账号数据范围内可见。
- 审计动作：`customer.exported/imported/import_failed`、`contact.*`、`customer_tag.*`、`lead.*`、`follow_up.*`、`opportunity.*`、`opportunity_stage.*`、`service_item.*`、`quote.exported`、`contract.exported`、`order.exported`、`ip_case.exported`、`payment.exported`、`refund.exported`。

## Phase 7 稳定性与部署（无新增业务端点）
- 未认证的 API 请求统一返回 `401 UNAUTHENTICATED` JSON（不再重定向到不存在的登录页路由）。
- 健康检查使用 Laravel 内置 `GET /up`（无需认证，返回 200）。
- CORS 仅允许 `FRONTEND_URL` / `CORS_ALLOWED_ORIGINS` 配置的前端来源；跨域响应暴露 `Content-Disposition` 以便前端下载附件。
- 新增索引迁移不改变任何接口字段与响应结构；部署、备份恢复与发布检查见 `docs/ops/`。
