# ZhiFlow（知枢）项目开发规范

> 文件名：`PROJECT_SPEC.md`\
> 版本：1.0.0\
> 状态：首版开发基线\
> 产品定位：知识产权行业标准 CRM 管理系统\
> 开发策略：单公司先行，预留 SaaS 多租户扩展\
> 开发模式：单 Agent 顺序开发\
> 文档语言：简体中文

------------------------------------------------------------------------

## 0. 给 AI Agent 的执行声明

你是本项目的唯一开发
Agent。请把本文件作为项目级产品与技术基线，结合仓库中的
`AGENTS.md`、`.agent/CURRENT.md` 和具体模块文档开展工作。

### 必须遵守

1.  **先检查，再设计，再实施。**
    首次接手时先检查仓库、运行环境和已有代码，不得未经检查就覆盖或重建项目。
2.  不要一次性开发整个系统。严格按本文"开发阶段"拆分任务，逐阶段交付。
3.  不得依赖聊天历史作为项目记忆。项目事实、决策、进度必须写入仓库文档。
4.  每个任务只读取完成任务所需的文档和代码；禁止默认扫描、读取或总结整个仓库。
5.  不得擅自改变技术栈、数据库设计原则、业务口径和已确认决策。发现冲突时先说明冲突及影响，再提出最小变更方案。
6.  不得虚构
    API、数据库字段、业务规则或测试结果。未执行测试必须明确标注"未执行"。
7.  修改数据库结构必须提供 Laravel
    Migration；禁止只手工改数据库而不提交迁移文件。
8.  涉及客户、联系人、合同、案件、财务数据时，必须考虑权限、数据隔离、操作审计和敏感信息保护。
9.  默认使用简体中文沟通；代码标识符、表名、字段名使用英文。
10. 每个任务完成后更新 `.agent/CURRENT.md`、`.agent/TASKS.md`
    及必要的模块文档，并给出简短交接摘要。
    

### 首次启动任务

首次启动只执行以下工作，不直接开发全部业务功能：

-   检查 Windows 11、Git、PHP、Composer、Node.js、npm、数据库和 Redis
    环境。
-   检查仓库是否已有前后端代码。
-   按本文确认技术栈和目录结构。
-   建立项目文档与 Agent 上下文文件。
-   输出实施计划、环境差距和需要用户确认的阻塞项。
-   获得确认后再开始第一阶段开发。

------------------------------------------------------------------------

# 1. 产品概述

## 1.1 产品名称

-   中文名称：知枢
-   英文名称：ZhiFlow
-   系统名称：ZhiFlow IP CRM
-   产品类型：知识产权行业客户关系与业务管理系统

## 1.2 产品目标

为知识产权代理机构或相关服务企业提供统一的客户与销售管理平台，覆盖：

-   客户及联系人管理
-   销售线索与客户公海
-   销售跟进与商机管理
-   报价与合同管理
-   订单及服务项目管理
-   商标、专利、版权等案件台账
-   回款、退款及基础财务记录
-   员工、部门、角色与数据权限
-   经营统计及操作审计

首版重点是标准 CRM
的核心业务闭环，不建设复杂的知识产权官方申报系统，不直接对接国家知识产权局或第三方代理业务平台，除非后续明确立项。

## 1.3 使用模式与扩展策略

当前采用**单公司部署**，但从数据库和代码结构上预留 SaaS 多租户能力。

具体原则：

-   首版部署一个企业实例，默认只存在一个租户。
-   核心业务表预留 `tenant_id`，租户上下文由后端统一注入。
-   不在首版建设租户注册、租户套餐、租户计费、租户自助开通等 SaaS
    商业功能。
-   租户隔离不能只依赖前端筛选；后端查询、写入、导出、任务和文件访问均须考虑租户边界。
-   超级管理员不能因为拥有系统权限而绕过租户边界。
-   未来启用多租户时，必须通过自动化测试验证跨租户访问被拒绝。

## 1.4 首版不做的范围

-   多租户 SaaS 运营后台、订阅计费、套餐中心
-   官方商标/专利申报与状态自动同步
-   电子签章、发票平台、银行支付的真实生产对接
-   完整 ERP、进销存、采购和仓储
-   复杂 BPMN 流程设计器
-   原生移动 App
-   AI 自动生成法律意见或保证案件结果

可以预留接口或扩展点，但不得因此增加首版不必要的复杂度。

------------------------------------------------------------------------

# 2. 技术架构

## 2.1 技术选型基线

  层次         技术                                   约束
  ------------ -------------------------------------- ----------------------------------
  管理端前端   Next.js + TypeScript                   App Router
  UI           shadcn/ui + Tailwind CSS               优先使用可复用组件
  图标         lucide-react                           统一图标库
  表单         React Hook Form + Zod                  前后端分别校验
  数据请求     TanStack Query                         服务端状态管理
  后端         Laravel 12                             PHP 8.2+，建议 PHP 8.3
  API          RESTful JSON API                       统一响应结构与错误码
  数据库       MySQL 8.0                              InnoDB、utf8mb4
  缓存/队列    Redis                                  缓存、队列、限流等
  权限         Laravel Policies + Spatie Permission   角色权限与数据范围分层
  文件         本地私有存储起步                       后续可迁移 S3 兼容对象存储
  测试         Pest 或 PHPUnit                        后端测试；前端按需配置
  代码管理     Git                                    功能分支、可审查提交
  本地运行     Windows 11                             可使用 Docker Desktop 或本机服务

**兼容性说明：** Laravel 12 不适用于旧版 PHP
7.3。不得为了兼容旧项目而降低 PHP 版本。开发环境应使用 PHP
8.3；若现有机器或服务器只能运行 PHP
7.3，应先解决运行环境隔离问题，不能直接部署本项目。

## 2.2 总体结构

``` text
Browser
  |
  v
Next.js Admin (frontend)
  |
  | HTTPS / JSON REST API
  v
Laravel API (backend)
  |          |             |
  v          v             v
MySQL 8    Redis       Private File Storage
              |
              v
         Queue Workers
```

## 2.3 架构原则

-   前后端分离，前端不直连数据库。
-   后端是业务规则、权限、数据校验的唯一可信执行层。
-   Controller 负责请求接入和响应，不堆积业务逻辑。
-   业务逻辑放在 Action/Service 层；复杂查询放在 Query/Repository
    适当封装，不为简单 CRUD 过度抽象。
-   通过 Form Request 校验输入，通过 API Resource 输出数据。
-   统一处理异常、日志、分页、筛选和排序。
-   所有时间统一存储 UTC 或明确的数据库时间策略；首版界面默认展示
    `Asia/Shanghai`，配置必须集中管理。
-   金额使用 `DECIMAL(12,2)`，禁止使用浮点数保存金额。
-   删除优先采用软删除；合同、案件、收款、审计等关键记录禁止无痕物理删除。
-   文件必须通过后端鉴权访问，不得将私有附件放在公开可猜测目录。
-   导出、批量操作和异步任务必须执行相同的数据权限与租户约束。

## 2.4 前端页面布局

采用标准企业后台布局：

-   左侧可折叠导航
-   顶部导航：面包屑、全局搜索入口、通知、当前用户菜单
-   主内容区：页面标题、操作区、筛选区、数据表格/详情
-   统一的新增/编辑抽屉或弹窗规范
-   列表页支持分页、筛选、排序、空状态、加载状态和错误状态
-   详情页使用 Tab
    或分区展示基本信息、联系人、跟进、合同、订单、案件和操作记录

首版菜单建议：

``` text
工作台
客户管理
  - 客户列表
  - 联系人
  - 客户公海
销售管理
  - 线索管理
  - 商机管理
  - 跟进记录
合同与订单
  - 报价管理
  - 合同管理
  - 订单管理
案件管理
  - 案件列表
  - 商标案件
  - 专利案件
  - 版权案件
财务管理
  - 收款记录
  - 退款记录
统计报表
组织与权限
  - 员工管理
  - 部门管理
  - 角色权限
系统设置
  - 字典管理
  - 操作日志
```

------------------------------------------------------------------------

## 2.5 前端统一规范
所有后台页面必须使用统一的 Tailwind CSS + shadcn/ui 设计体系。

必须建立共享组件库，统一管理：

Select、Dropdown、DatePicker

Dialog、Sheet、ConfirmDialog

Button、Input、Textarea

DataTable、Pagination

SearchForm、FilterBar

StatusBadge、EmptyState、LoadingState

不同业务模块必须复用同一套组件，不能出现客户管理模块一种下拉框样式、合同管理模块又一种下拉框样式的情况。

新增组件前必须先检查已有组件，能复用就复用，能扩展就扩展。新增通用组件必须登记到 docs/frontend/COMPONENT_REGISTRY.md。

## 2.6 后端统一规范

后端必须遵循统一分层：

Controller → FormRequest → Action/Service → Model/Query → API Resource。

禁止把所有业务逻辑写在 Controller 中，禁止不同模块复制粘贴相同业务逻辑，也不要建立没有明确职责的万能 Service。

# 3. 业务对象与核心关系

## 3.1 核心实体

-   租户 Tenant：预留的企业边界。
-   部门 Department：组织架构。
-   用户 User：系统登录账号及员工身份。
-   客户 Customer：购买或潜在购买服务的企业/个人。
-   联系人 Contact：客户下的具体联系人员。
-   线索 Lead：尚未转化为正式客户或商机的潜在业务对象。
-   跟进记录 FollowUp：电话、微信、拜访、邮件等销售互动。
-   商机 Opportunity：明确的销售机会。
-   报价 Quote：服务项目及报价明细。
-   合同 Contract：客户与企业之间的服务合同。
-   订单 Order：合同或报价转化后的业务订单。
-   服务项目 ServiceItem：商标、专利、版权等可销售服务。
-   案件 IPCase：具体知识产权代理案件或服务事项。
-   收款 Payment：客户付款记录。
-   退款 Refund：退款记录。
-   附件 Attachment：客户、合同、案件等业务附件。
-   审计日志 AuditLog：关键操作留痕。

## 3.2 关键业务关系

``` text
Customer 1 --- N Contact
Customer 1 --- N Lead (converted customer may be linked)
Customer 1 --- N FollowUp
Customer 1 --- N Opportunity
Opportunity 1 --- N Quote
Customer 1 --- N Contract
Contract 1 --- N Order
Order 1 --- N OrderItem
OrderItem 1 --- N IPCase (as business permits)
IPCase N --- 1 Customer
IPCase N --- 1 Contact (optional)
Order 1 --- N Payment
Payment 1 --- N Refund (refunds reference original payment)
Any business entity 1 --- N Attachment
User / Tenant / Entity --- AuditLog
```

案件必须同时保留客户关系和申请主体信息。**客户不一定等于申请人/权利人**，不能把申请主体直接当作客户表字段处理。

------------------------------------------------------------------------

# 4. 数据库设计

## 4.1 全局数据库规范

1.  表名统一小写英文、复数或项目统一约定；本规范采用业务名复数。
2.  主键首版统一 `BIGINT UNSIGNED` 自增 ID；如未来确有分布式需求再评估
    UUID/ULID。
3.  业务表通用字段建议：
    -   `id`
    -   `tenant_id`
    -   `created_at`
    -   `updated_at`
    -   `deleted_at`（适用时）
4.  重要业务表增加 `created_by`、`updated_by`。
5.  外键应有索引；高频筛选字段建立组合索引。
6.  唯一约束必须考虑租户维度，例如 `(tenant_id, code)`。
7.  对手机号、邮箱、证件号等敏感字段控制访问和日志输出。
8.  状态字段使用稳定的英文枚举值；前端展示中文标签由字典或映射提供。
9.  不将多个联系人、案件、标签或商品 ID 以逗号字符串存储。
10. 不使用 MySQL ENUM 作为频繁变化的业务状态定义；使用 VARCHAR +
    应用层枚举/字典。

## 4.2 表清单

### 平台与组织

  表名                                     用途
  ---------------------------------------- ----------------------------
  tenants                                  租户预留
  departments                              部门树
  users                                    用户/员工
  roles、permissions、model_has_roles 等   Spatie Permission 权限表
  user_data_scopes                         用户数据范围配置（如需要）
  dictionaries、dictionary_items           字典
  audit_logs                               操作审计
  attachments                              业务附件元数据
  notifications                            站内通知（首版可简化）

### CRM 与销售

  表名                     用途
  ------------------------ --------------
  customers                客户主档
  contacts                 客户联系人
  customer_tags            客户标签定义
  customer_tag_relations   客户标签关系
  leads                    销售线索
  lead_assignments         线索分配历史
  follow_ups               跟进记录
  opportunities            商机
  opportunity_stages       商机阶段配置
  quotes                   报价单
  quote_items              报价明细

### 合同、订单与案件

  -----------------------------------------------------------------------
  表名                                用途
  ----------------------------------- -----------------------------------
  service_items                       可销售服务项目

  contracts                           合同

  contract_items                      合同服务明细

  orders                              订单

  order_items                         订单明细

  ip_cases                            知识产权案件主表

  ip_case_events                      案件进度/事件记录

  ip_case_parties                     案件相关主体

  ip_case_attachments                 案件附件关联（也可统一用
                                      attachments 多态关联）
  -----------------------------------------------------------------------

### 财务

  表名       用途
  ---------- ----------
  payments   收款记录
  refunds    退款记录

## 4.3 主要表字段建议

以下为首版建议字段，实施时需根据 Laravel
迁移规范补充索引、外键、默认值及审计字段。不得为了追求一次性完整而创建未使用的复杂字段。

### tenants

  字段                      类型           说明
  ------------------------- -------------- --------------------
  id                        BIGINT         主键
  name                      VARCHAR(120)   企业名称
  code                      VARCHAR(50)    租户编码，唯一
  status                    VARCHAR(20)    active / disabled
  timezone                  VARCHAR(50)    默认 Asia/Shanghai
  settings                  JSON           扩展配置
  created_at / updated_at   TIMESTAMP      时间

### departments

  字段             类型           说明
  ---------------- -------------- -------------------
  id               BIGINT         主键
  tenant_id        BIGINT         租户
  parent_id        BIGINT NULL    上级部门
  name             VARCHAR(100)   部门名称
  code             VARCHAR(50)    部门编码
  leader_user_id   BIGINT NULL    部门负责人
  sort             INT            排序
  status           VARCHAR(20)    active / disabled

唯一索引建议：`(tenant_id, code)`；普通索引：`(tenant_id, parent_id)`。

### users

使用 Laravel 默认 users 表并扩展：

  字段                      类型                说明
  ------------------------- ------------------- -------------------
  id                        BIGINT              主键
  tenant_id                 BIGINT              租户
  department_id             BIGINT NULL         所属部门
  name                      VARCHAR(100)        姓名
  email                     VARCHAR(190) NULL   邮箱
  phone                     VARCHAR(30) NULL    手机号
  password                  VARCHAR(255)        密码哈希
  status                    VARCHAR(20)         active / disabled
  last_login_at             TIMESTAMP NULL      最近登录
  created_at / updated_at   TIMESTAMP           时间

登录账号唯一性按产品决定；首版建议在同一租户内对 email 或 phone
建立可空唯一约束，需处理 MySQL 多 NULL 语义。

### customers

  字段                                   类型                说明
  -------------------------------------- ------------------- ----------------------
  id                                     BIGINT              主键
  tenant_id                              BIGINT              租户
  customer_no                            VARCHAR(40)         客户编号
  name                                   VARCHAR(200)        客户名称
  customer_type                          VARCHAR(20)         company / individual
  source                                 VARCHAR(50) NULL    客户来源
  industry                               VARCHAR(100) NULL   行业
  credit_code                            VARCHAR(50) NULL    统一社会信用代码
  phone                                  VARCHAR(30) NULL    主联系电话
  email                                  VARCHAR(190) NULL   主邮箱
  province/city/district                 VARCHAR(80) NULL    地区
  address                                VARCHAR(255) NULL   地址
  owner_user_id                          BIGINT NULL         客户负责人
  department_id                          BIGINT NULL         归属部门
  level                                  VARCHAR(20)         普通/重点等，字典化
  status                                 VARCHAR(20)         active / inactive
  remark                                 TEXT NULL           备注
  created_by / updated_by                BIGINT NULL         操作人
  created_at / updated_at / deleted_at   TIMESTAMP           时间

索引：`(tenant_id, customer_no)`
唯一；`(tenant_id, name)`；`(tenant_id, owner_user_id)`；`(tenant_id, department_id)`。客户名称不应默认全局唯一。

### contacts

  字段          类型                说明
  ------------- ------------------- ----------------
  id            BIGINT              主键
  tenant_id     BIGINT              租户
  customer_id   BIGINT              所属客户
  name          VARCHAR(100)        联系人姓名
  position      VARCHAR(100) NULL   职务
  phone         VARCHAR(30) NULL    手机
  email         VARCHAR(190) NULL   邮箱
  wechat        VARCHAR(100) NULL   微信
  is_primary    BOOLEAN             是否主要联系人
  remark        TEXT NULL           备注

索引：`(tenant_id, customer_id)`、`(tenant_id, phone)`。

### leads

  -----------------------------------------------------------------------
  字段                    类型                    说明
  ----------------------- ----------------------- -----------------------
  id                      BIGINT                  主键

  tenant_id               BIGINT                  租户

  lead_no                 VARCHAR(40)             线索编号

  company_name            VARCHAR(200) NULL       企业/客户名称

  contact_name            VARCHAR(100) NULL       联系人

  phone                   VARCHAR(30) NULL        联系电话

  email                   VARCHAR(190) NULL       邮箱

  source                  VARCHAR(50) NULL        来源

  demand                  TEXT NULL               需求描述

  status                  VARCHAR(20)             new / assigned /
                                                  following / converted /
                                                  invalid

  owner_user_id           BIGINT NULL             负责人

  department_id           BIGINT NULL             部门

  customer_id             BIGINT NULL             转化后关联客户

  converted_at            TIMESTAMP NULL          转化时间

  created_by              BIGINT NULL             创建人
  -----------------------------------------------------------------------

线索转客户必须在事务中执行，并避免重复转化。

### lead_assignments

记录线索分配、转派和退回历史：`lead_id`、`from_user_id`、`to_user_id`、`action`、`reason`、`assigned_by`、`created_at`。

### follow_ups

  字段                      类型               说明
  ------------------------- ------------------ ---------------------------------------
  id                        BIGINT             主键
  tenant_id                 BIGINT             租户
  customer_id               BIGINT NULL        客户
  lead_id                   BIGINT NULL        线索
  opportunity_id            BIGINT NULL        商机
  contact_id                BIGINT NULL        联系人
  user_id                   BIGINT             跟进人
  type                      VARCHAR(30)        call / visit / wechat / email / other
  content                   TEXT               跟进内容
  next_follow_at            TIMESTAMP NULL     下次跟进时间
  result                    VARCHAR(50) NULL   跟进结果
  created_at / updated_at   TIMESTAMP          时间

业务校验：至少关联客户、线索或商机中的一个；是否允许同时关联多个对象由业务层统一定义。

### opportunities

  字段                  类型            说明
  --------------------- --------------- -------------------
  id                    BIGINT          主键
  tenant_id             BIGINT          租户
  opportunity_no        VARCHAR(40)     商机编号
  customer_id           BIGINT          客户
  contact_id            BIGINT NULL     联系人
  name                  VARCHAR(200)    商机名称
  service_type          VARCHAR(50)     服务类型
  amount                DECIMAL(12,2)   预计金额
  probability           TINYINT         成交概率 0-100
  stage                 VARCHAR(30)     商机阶段
  expected_close_date   DATE NULL       预计成交日期
  owner_user_id         BIGINT          负责人
  department_id         BIGINT NULL     部门
  status                VARCHAR(20)     open / won / lost
  lost_reason           TEXT NULL       输单原因

### service_items

服务项目目录：`id`、`tenant_id`、`code`、`name`、`category`、`description`、`default_price DECIMAL(12,2)`、`status`、时间字段。服务类别首版至少支持
trademark、patent、copyright、other。

### quotes / quote_items

`quotes`：报价编号、客户、商机、报价日期、有效期、总金额、折扣、状态（draft/sent/accepted/rejected/expired）、创建人。

`quote_items`：报价 ID、服务项目
ID、项目名称快照、数量、单价、折扣、金额、备注。

金额应在后端计算，不能信任前端传入的合计值。

### contracts / contract_items

`contracts`：合同编号、客户、合同名称、签约日期、开始/结束日期、合同金额、状态（draft/pending/signed/terminated/expired）、负责人、合同文件附件
ID、备注。

`contract_items`：合同 ID、服务项目
ID、项目名称快照、数量、单价、金额、服务说明。

合同签署状态不得仅由前端任意修改；关键状态变更应记录审计日志。

### orders / order_items

`orders`：订单编号、客户、合同
ID（可空）、订单日期、总金额、已收金额（可按支付记录汇总或维护一致性快照）、状态（pending/in_progress/completed/cancelled）、负责人、备注。

`order_items`：订单 ID、服务项目
ID、项目名称快照、数量、单价、金额、服务类别、交付说明。

### ip_cases

案件主表，适配商标、专利、版权等类型：

  -----------------------------------------------------------------------
  字段                    类型                    说明
  ----------------------- ----------------------- -----------------------
  id                      BIGINT                  主键

  tenant_id               BIGINT                  租户

  case_no                 VARCHAR(50)             内部案件编号

  case_type               VARCHAR(30)             trademark / patent /
                                                  copyright / other

  customer_id             BIGINT                  客户

  order_id                BIGINT NULL             来源订单

  order_item_id           BIGINT NULL             来源订单明细

  case_name               VARCHAR(200)            案件名称

  applicant_name          VARCHAR(200) NULL       申请人/权利人名称

  application_no          VARCHAR(100) NULL       官方申请号

  category_or_class       VARCHAR(100) NULL       类别/分类

  jurisdiction            VARCHAR(100) NULL       国家/地区

  filing_date             DATE NULL               申请日期

  status                  VARCHAR(30)             draft / preparing /
                                                  submitted / in_review /
                                                  completed / rejected /
                                                  withdrawn

  handler_user_id         BIGINT NULL             经办人

  owner_user_id           BIGINT NULL             业务负责人

  next_deadline_at        DATETIME NULL           下一期限

  remark                  TEXT NULL               备注

  created_by / updated_by BIGINT NULL             操作人

  created_at / updated_at TIMESTAMP               时间
  / deleted_at                                    
  -----------------------------------------------------------------------

商标、专利、版权各自特殊字段首版采用 `ip_case_events`
和按需扩展字段策略。若后续出现大量稳定且类型专属的字段，再拆分
`trademark_case_details`、`patent_case_details`、`copyright_case_details`，不要提前堆入大量
nullable 字段。

### ip_case_parties

案件相关主体：`tenant_id`、`ip_case_id`、`party_type`（applicant/right_holder/agent/inventor/author/other）、`name`、`identifier`（敏感信息需保护）、`contact_info`、`remark`。

### ip_case_events

案件进度记录：`tenant_id`、`ip_case_id`、`event_type`、`event_date`、`title`、`content`、`operator_user_id`、`next_deadline_at`、`created_at`。事件记录原则上不可无痕修改或删除。

### payments

  字段             类型                说明
  ---------------- ------------------- ------------------------------
  id               BIGINT              主键
  tenant_id        BIGINT              租户
  payment_no       VARCHAR(50)         收款编号
  customer_id      BIGINT              客户
  order_id         BIGINT NULL         关联订单
  amount           DECIMAL(12,2)       收款金额
  payment_method   VARCHAR(30)         cash / bank / online / other
  paid_at          DATETIME            收款时间
  status           VARCHAR(20)         confirmed / voided
  reference_no     VARCHAR(100) NULL   外部流水号
  received_by      BIGINT              经办人
  remark           TEXT NULL           备注

### refunds

退款记录：`tenant_id`、`refund_no`、`payment_id`、`order_id`、`amount DECIMAL(12,2)`、`reason`、`status`（pending/approved/paid/rejected）、`requested_by`、`approved_by`、`refunded_at`。退款金额不得超过原收款可退余额；审批和实际退款状态应区分。

### attachments

统一附件元数据：`tenant_id`、`disk`、`path`、`original_name`、`mime_type`、`size`、`sha256`、`attachable_type`、`attachable_id`、`uploaded_by`、时间字段。下载必须先鉴权；限制文件类型和大小；文件名不可直接作为存储路径。

### audit_logs

记录：`tenant_id`、`user_id`、`action`、`subject_type`、`subject_id`、`before`
JSON、`after`
JSON、`ip_address`、`user_agent`、`created_at`。不得记录密码、Token、完整身份证件、银行卡号等敏感内容。

## 4.4 关系完整性与编号规则

-   客户、线索、商机、报价、合同、订单、案件、收款、退款均使用独立业务编号。
-   编号生成必须并发安全；不能简单读取最大编号再加一。
-   可采用数据库序列表或事务内唯一号生成策略。
-   编号唯一索引包含 `tenant_id`。
-   关键关联采用外键或服务层一致性校验。
-   删除客户时不得级联删除合同、订单、案件和财务记录。
-   重要记录优先停用/归档，不做物理删除。

------------------------------------------------------------------------

# 5. 权限与数据安全

## 5.1 角色建议

首版角色：

-   超级管理员
-   企业管理员
-   销售经理
-   销售人员
-   案件主管
-   案件经办人
-   财务人员
-   只读审计人员

角色仅作为权限集合，不应在业务代码中大量硬编码角色名称。业务授权以
permission 为主。

## 5.2 权限维度

至少区分：

1.  功能权限：能否访问菜单/API。
2.  操作权限：查看、新增、编辑、删除、导出、分配、审批。
3.  数据权限：本人、本人及下属、所属部门、全公司。
4.  字段权限：手机号、邮箱、身份证明等敏感字段是否可见。
5.  租户权限：只能访问当前租户数据。

所有 API 必须在后端鉴权。隐藏前端按钮不构成安全控制。

## 5.3 安全要求

-   密码使用 Laravel 安全哈希机制。
-   API 使用 Sanctum 或经评估的安全认证方案。
-   登录、密码重置、敏感操作实施限流。
-   防止越权 IDOR：每次按 ID 读取或修改都校验租户和数据范围。
-   文件下载走授权控制器或短时签名 URL。
-   生产环境强制 HTTPS。
-   记录关键数据的新增、修改、删除、导出、分配、审批操作。
-   日志脱敏，不输出认证凭据及敏感个人信息。
-   对导出功能增加权限、数据范围、操作记录和必要的频率限制。

------------------------------------------------------------------------

# 6. API 规范

## 6.1 基础约定

-   前缀：`/api/v1`
-   JSON 请求和响应
-   认证：Bearer Token（按选定认证方案）
-   分页默认 20 条，最大 100 条
-   筛选、排序使用白名单字段
-   日期使用 ISO 8601 或项目统一格式
-   金额以字符串或安全 decimal 形式传输，避免前端浮点精度问题

统一成功响应：

``` json
{
  "success": true,
  "message": "操作成功",
  "data": {},
  "meta": {}
}
```

统一错误响应：

``` json
{
  "success": false,
  "message": "参数校验失败",
  "code": "VALIDATION_ERROR",
  "errors": {}
}
```

## 6.2 API 模块

``` text
/api/v1/auth
/api/v1/dashboard
/api/v1/users
/api/v1/departments
/api/v1/roles
/api/v1/permissions
/api/v1/customers
/api/v1/contacts
/api/v1/customer-tags
/api/v1/leads
/api/v1/lead-assignments
/api/v1/follow-ups
/api/v1/opportunities
/api/v1/service-items
/api/v1/quotes
/api/v1/contracts
/api/v1/orders
/api/v1/ip-cases
/api/v1/ip-cases/{id}/events
/api/v1/payments
/api/v1/refunds
/api/v1/attachments
/api/v1/reports
/api/v1/dictionaries
/api/v1/audit-logs
```

每个资源至少考虑列表、详情、创建、更新、状态变更；是否允许删除需按业务规则决定。

------------------------------------------------------------------------

# 7. 首版功能需求与验收标准

## 7.1 登录与工作台

-   用户登录、退出、获取当前用户信息。
-   登录用户只能访问授权菜单和 API。
-   工作台展示待跟进客户、近期跟进、商机概览、待处理案件、回款概览。
-   无权限的数据不得出现在统计数字中。

## 7.2 客户管理

-   客户列表：分页、关键词、客户类型、来源、负责人、部门、创建时间筛选。
-   客户新增、编辑、详情、停用。
-   客户可关联多个联系人。
-   客户详情展示跟进记录、商机、合同、订单、案件。
-   支持客户负责人变更并记录操作历史。
-   客户名称允许重复；重复提醒可作为辅助能力，不能误阻止合法客户创建。

验收：不同数据范围用户看到的数据不同；通过直接构造 API
请求也不能越权访问。

## 7.3 线索管理

-   线索新增、编辑、分配、转派、退回、无效处理。
-   线索可转化为客户；转化操作具备幂等保护。
-   记录分配历史。
-   线索列表支持来源、状态、负责人和创建时间筛选。

验收：同一线索重复提交转化请求不会产生重复客户或重复转化关系。

## 7.4 跟进与商机

-   跟进记录可关联客户、线索、商机和联系人。
-   可设置下次跟进时间。
-   商机支持阶段、预计金额、概率、预计成交日期和输单原因。
-   商机阶段变更记录操作日志。

验收：普通员工不能查看无权访问客户的跟进记录或商机。

## 7.5 报价、合同与订单

-   报价支持多项服务明细，金额由后端计算。
-   报价可标记发送、接受、拒绝、过期。
-   合同可关联客户、报价和服务项目。
-   合同附件私有存储。
-   订单可由合同创建，也允许按权限手动创建。
-   订单明细可生成待办理案件。

验收：金额计算、状态流转、关联关系和权限有自动化测试。

## 7.6 案件管理

-   案件支持商标、专利、版权和其他类型。
-   案件关联客户、订单及订单明细。
-   申请人/权利人通过案件主体管理，不假设其等于客户。
-   支持案件状态、经办人、进度事件、下一期限和附件。
-   关键状态和期限变更留痕。

验收：案件列表支持按类型、状态、客户、经办人、期限筛选；无权限用户不能通过详情接口获取案件资料。

## 7.7 财务基础记录

-   支持订单收款登记、收款查询。
-   支持退款申请、审批状态和退款完成登记。
-   退款总额不得超过原收款可退金额。
-   财务记录不能被普通销售人员无痕修改或删除。

验收：金额边界、并发退款、权限和审计测试通过。

## 7.8 报表

首版提供基础统计：

-   客户新增趋势
-   线索转化数量
-   商机金额与阶段分布
-   合同金额
-   订单金额
-   收款与退款汇总
-   案件类型及状态分布
-   员工个人/部门业绩（按权限）

所有统计必须应用租户和数据范围过滤。

------------------------------------------------------------------------

# 8. 完整目录结构

建议采用单仓库、前后端分目录：

``` text
zhiflow/
├── AGENTS.md
├── PROJECT_SPEC.md
├── README.md
├── .gitignore
├── .editorconfig
│
├── .agent/
│   ├── CURRENT.md
│   ├── TASKS.md
│   ├── SESSION.md
│   ├── DECISIONS.md
│   ├── archive/
│   └── skills/
│       ├── frontend/
│       │   └── SKILL.md
│       ├── backend/
│       │   └── SKILL.md
│       ├── database/
│       │   └── SKILL.md
│       └── ip-business/
│           └── SKILL.md
│
├── docs/
│   ├── architecture/
│   │   └── ARCHITECTURE.md
│   ├── database/
│   │   ├── DATABASE.md
│   │   └── ERD.md
│   ├── api/
│   │   └── API.md
│   ├── business/
│   │   ├── CUSTOMER.md
│   │   ├── SALES.md
│   │   ├── CONTRACT_ORDER.md
│   │   ├── IP_CASE.md
│   │   └── FINANCE.md
│   ├── permissions/
│   │   └── PERMISSIONS.md
│   └── decisions/
│       └── ADR.md
│
├── frontend/
│   ├── src/
│   │   ├── app/
│   │   │   ├── (auth)/
│   │   │   └── (dashboard)/
│   │   ├── components/
│   │   │   ├── ui/
│   │   │   ├── layout/
│   │   │   ├── data-table/
│   │   │   └── shared/
│   │   ├── features/
│   │   │   ├── auth/
│   │   │   ├── customers/
│   │   │   ├── leads/
│   │   │   ├── follow-ups/
│   │   │   ├── opportunities/
│   │   │   ├── contracts/
│   │   │   ├── orders/
│   │   │   ├── cases/
│   │   │   ├── finance/
│   │   │   └── reports/
│   │   ├── hooks/
│   │   ├── lib/
│   │   ├── services/
│   │   ├── types/
│   │   └── styles/
│   ├── public/
│   ├── package.json
│   └── ...
│
├── backend/
│   ├── app/
│   │   ├── Actions/
│   │   ├── Enums/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/
│   │   │   ├── Requests/
│   │   │   ├── Resources/
│   │   │   └── Middleware/
│   │   ├── Models/
│   │   ├── Policies/
│   │   ├── Services/
│   │   ├── Jobs/
│   │   └── Support/
│   ├── database/
│   │   ├── migrations/
│   │   ├── seeders/
│   │   └── factories/
│   ├── routes/
│   ├── tests/
│   │   ├── Feature/
│   │   └── Unit/
│   ├── storage/
│   └── ...
│
└── deploy/
    ├── docker/
    ├── nginx/
    └── scripts/
```

如果 Agent
初始化时发现已有仓库结构，应优先适配已有结构，不得为了完全匹配示例而大规模搬迁代码。

------------------------------------------------------------------------

# 9. Agent 上下文优化配置

## 9.1 设计目标

解决每次请求重复发送大量聊天历史和项目资料的问题。核心策略：

**短规则常驻 + 当前状态摘要 + 任务相关文档按需读取 + 代码按需检索 +
完成后持久化交接。**

不要把所有文档塞进 Agent
的全局规则。不要假设新会话会自动继承旧会话内容。

## 9.2 上下文分层

  层   内容                                加载策略
  ---- ----------------------------------- --------------------------------
  L0   Agent 平台内置系统指令              平台控制
  L1   根目录 `AGENTS.md`                  每个任务读取，保持精简
  L2   `.agent/CURRENT.md`                 每个新任务读取
  L3   本任务说明及验收标准                每个任务读取
  L4   对应模块业务文档、API、数据库文档   按需读取
  L5   相关源代码、测试、迁移文件          按需检索和读取
  L6   历史会话、归档、旧日志              默认不加载，仅在明确需要时查阅

## 9.3 文件职责

-   `AGENTS.md`：行为规则、任务流程、上下文纪律，不存放完整产品需求。
-   `PROJECT_SPEC.md`：产品和技术基线，首次规划或涉及架构决策时读取。
-   `.agent/CURRENT.md`：当前阶段、当前模块、已完成内容、阻塞项、下一任务。
-   `.agent/TASKS.md`：任务清单及状态。
-   `.agent/SESSION.md`：最近一次会话交接摘要，只保留最新一份。
-   `.agent/DECISIONS.md`：重要决策及原因。
-   `docs/**`：长期业务、架构、数据库、API 规范。
-   `.agent/archive/**`：历史交接与已关闭任务，默认不读取。

## 9.4 建议上下文预算

以下为初始目标，不是模型硬限制；应根据任务复杂度和模型上下文窗口调整。

  内容                              常规任务目标
  ------------------- --------------------------
  AGENTS.md                           500 tokens
  CURRENT.md                          500 tokens
  本次任务描述                    300-800 tokens
  相关业务/技术文档             500-2,000 tokens
  相关代码与测试        视任务而定，优先精确读取
  工具输出                        只保留必要片段

普通小任务尽量控制在 5k-12k 输入 Token
的工作范围。跨模块重构、复杂业务和安全任务允许更高预算，不得为达到预算而遗漏关键约束。

## 9.5 单 Agent 工作流

``` text
收到任务
   |
   v
读取 AGENTS.md + CURRENT.md
   |
   v
判断任务涉及哪些模块
   |
   v
按需读取业务文档 / API / 数据库文档
   |
   v
搜索并读取相关代码和测试
   |
   v
输出简短计划与风险
   |
   v
实施最小必要修改
   |
   v
运行相关测试、检查差异
   |
   v
更新 CURRENT.md / TASKS.md / 模块文档
   |
   v
输出交接摘要并结束任务
```

## 9.6 强制上下文规则

1.  不要把整段历史聊天复制到新会话。
2.  不要在每次请求中重新粘贴 `PROJECT_SPEC.md`
    全文；只在首次初始化、架构任务或用户明确要求时读取。
3.  不要默认读取所有 `docs/` 文件。
4.  不要默认读取所有源代码；先用文件搜索定位，再读取必要范围。
5.  同一会话中已读取且未变化的文件，不要无意义重复读取。
6.  大型日志只提取错误摘要、关键堆栈和时间，不要完整粘贴。
7.  命令输出使用必要范围，例如测试失败摘要、变更文件清单。
8.  不要为了"记忆完整"无限扩充 CURRENT.md；过期内容迁移到归档。
9.  当前任务完成后，更新项目文件，而不是要求模型记住。
10. 只有真正需要历史决策时才查 `.agent/DECISIONS.md` 或归档。

## 9.7 任务拆分规则

不允许将"开发完整 CRM"作为单次编码任务。每个任务必须有：

-   明确模块
-   明确范围
-   输入依赖
-   预期修改文件或目录
-   验收标准
-   测试要求
-   文档更新要求

推荐任务粒度：一个独立业务能力或一组紧密相关的 API +
页面。例如"客户列表查询与筛选"可以单独作为任务；不要把客户、线索、合同、案件和财务混成一个任务。

## 9.8 会话交接模板

每次完成较大任务后更新 `.agent/SESSION.md`：

``` md
# Session Handoff

## Completed
- 本次完成内容

## Changed Files
- 文件路径及修改目的

## Decisions
- 本次新增或确认的决策

## Tests
- 执行的命令与结果
- 未执行的测试及原因

## Known Issues
- 尚未解决的问题

## Next Task
- 下一项明确任务

## Context To Load
- 下一任务需要读取的文档和代码路径
```

## 9.9 Token 统计与优化验证

若 Agent 平台或模型供应商提供 usage 信息，应记录：

-   input tokens
-   output tokens
-   cached input tokens（如有）
-   单任务 Token
-   任务类型
-   是否新会话
-   是否加载了历史记录

每完成 5-10 个任务，比较优化前后的平均输入 Token。没有 usage
数据时，不得编造节省比例。

Prompt Caching
是供应商层面的缓存能力，不等于减少上下文发送量。优先减少无关上下文，再利用供应商缓存降低重复静态前缀的处理成本。不要假设所有模型或中转站都支持相同缓存机制。

------------------------------------------------------------------------

# 10. 根目录 AGENTS.md 建议内容

首次初始化时创建以下精简版 `AGENTS.md`：

``` md
# ZhiFlow Agent Rules

## Project
- Product: ZhiFlow（知枢），知识产权行业 CRM。
- Language: Simplified Chinese.
- Follow PROJECT_SPEC.md as the product and technical baseline.
- Do not change approved architecture without explaining impact and receiving approval.

## Context Discipline
- At task start, read AGENTS.md and .agent/CURRENT.md.
- Read PROJECT_SPEC.md only for initialization, architecture or relevant product questions.
- Load docs and source files only when relevant to the current task.
- Never replay or paste the entire chat history.
- Do not scan or read the entire repository by default.
- Search first, then read the smallest relevant file range.
- Do not repeat unchanged context.

## Task Workflow
1. Understand scope and acceptance criteria.
2. Inspect relevant code and dependencies.
3. Provide a concise plan for non-trivial tasks.
4. Implement the smallest safe change.
5. Run relevant tests and inspect the diff.
6. Update CURRENT.md and TASKS.md.
7. Update affected docs when contracts or business rules change.
8. Report changed files, tests, risks and next step.

## Engineering
- Frontend: Next.js + TypeScript + shadcn/ui.
- Backend: Laravel 12 + PHP 8.3.
- Database: MySQL 8.
- Cache/Queue: Redis.
- Use migrations for schema changes.
- Enforce authorization and tenant scope on the backend.
- Never trust frontend permissions or calculated totals.
- Never claim tests passed unless they were executed.
- Do not modify unrelated files.

## Safety
- Do not expose secrets, credentials or personal data in logs.
- Do not perform destructive database or file operations without approval.
- Do not delete business records with financial, contract or case history.
```

------------------------------------------------------------------------

# 11. 开发阶段与任务计划

严格按阶段推进。每个阶段验收通过后再进入下一阶段。

## Phase 0：仓库与环境初始化

-   [ ] 检查开发环境版本
-   [ ] 检查现有仓库和 Git 状态
-   [ ] 建立前后端目录
-   [ ] 创建 Agent 上下文文件
-   [ ] 建立架构、数据库、API 文档骨架
-   [ ] 确认本地启动方式和环境变量模板

交付：可运行的前后端空项目、初始化文档、环境检查报告。

## Phase 1：基础框架与权限

-   [ ] Laravel API 初始化
-   [ ] Next.js 管理端初始化
-   [ ] 数据库连接与迁移
-   [ ] Redis 连接（本地无 Redis 时允许先使用明确标注的开发替代方案）
-   [ ] 登录、退出、当前用户信息
-   [ ] 部门与员工基础管理
-   [ ] 角色、权限、菜单
-   [ ] 数据权限中间层/Policy
-   [ ] 操作审计基础能力

交付：用户可登录，菜单和 API 权限生效。

## Phase 2：客户与线索

-   [ ] 客户列表、新增、编辑、详情
-   [ ] 联系人管理
-   [ ] 客户标签
-   [ ] 线索管理
-   [ ] 线索分配历史
-   [ ] 线索转客户
-   [ ] 跟进记录

交付：客户与线索闭环可用。

## Phase 3：销售管理

-   [ ] 商机管理
-   [ ] 商机阶段配置
-   [ ] 报价单与报价明细
-   [ ] 销售跟进提醒

交付：从线索到商机和报价的销售流程可用。

## Phase 4：合同与订单

-   [ ] 服务项目管理
-   [ ] 合同管理
-   [ ] 合同附件
-   [ ] 订单管理
-   [ ] 订单明细
-   [ ] 订单生成案件入口

交付：销售成交后可以形成合同、订单。

## Phase 5：知识产权案件

-   [ ] 案件列表和详情
-   [ ] 商标案件类型
-   [ ] 专利案件类型
-   [ ] 版权案件类型
-   [ ] 案件主体
-   [ ] 案件进度事件
-   [ ] 期限提醒
-   [ ] 案件附件

交付：可以按客户和订单追踪知识产权服务案件。

## Phase 6：财务与报表

-   [ ] 收款登记
-   [ ] 退款申请与审批状态
-   [ ] 收款退款汇总
-   [ ] 客户、销售、合同、订单、案件统计
-   [ ] 权限范围内的数据导出

交付：标准 CRM 经营数据闭环。

## Phase 7：稳定性与部署

-   [ ] 关键流程 Feature Tests
-   [ ] 租户隔离测试
-   [ ] 数据权限测试
-   [ ] 文件访问安全测试
-   [ ] 慢查询和索引检查
-   [ ] 生产环境配置与部署文档
-   [ ] 数据备份与恢复演练
-   [ ] 发布检查清单

------------------------------------------------------------------------

# 12. 代码质量与交付标准

每个功能任务必须满足：

-   代码符合项目现有风格。
-   请求参数经过后端验证。
-   API 权限和数据范围经过验证。
-   数据库变更有 Migration。
-   关键业务逻辑有自动化测试。
-   前端具备加载、空数据、错误和成功反馈。
-   不提交 `.env`、密钥、Token、真实客户数据或生产日志。
-   不引入无必要依赖。
-   不产生未解释的调试代码和临时文件。
-   更新受影响的 API、数据库或业务文档。

每个任务最终汇报格式：

``` text
任务结果：完成 / 部分完成 / 未完成

1. 完成内容
2. 修改文件
3. 数据库变更
4. API 变更
5. 测试命令及真实结果
6. 遗留问题和风险
7. 文档更新
8. 下一步建议
```

------------------------------------------------------------------------

# 13. 首次交给 Agent 的启动指令

将以下内容发送给 Agent：

``` text
现在开始初始化 ZhiFlow（知枢）知识产权行业 CRM 项目。

请先完整阅读项目根目录 PROJECT_SPEC.md，并严格遵循 AGENTS.md（如果尚不存在，请根据 PROJECT_SPEC.md 第 10 节创建）。

当前项目决策已经确定：
- 使用模式：先单公司使用，但预留 SaaS 多租户扩展。
- Agent 模式：单 Agent。
- 业务范围：标准 CRM。
- 前端：Next.js + TypeScript + shadcn/ui。
- 后端：Laravel 12 + PHP 8.3。
- 数据库：MySQL 8。
- 缓存与队列：Redis。

第一轮只执行 Phase 0，不要直接开发业务模块。

执行步骤：
1. 检查当前仓库和开发环境。
2. 检查是否已有代码，避免覆盖。
3. 创建或整理目录结构。
4. 创建 AGENTS.md、.agent/CURRENT.md、.agent/TASKS.md、.agent/SESSION.md。
5. 创建 docs 文档骨架。
6. 输出环境检查报告、项目初始化结果和 Phase 1 计划。

Token 优化要求：
- 不依赖聊天历史保存项目状态。
- 不要每次重复加载整个 PROJECT_SPEC.md。
- 每次任务只加载当前任务需要的文档和代码。
- 完成任务后更新项目文件。
- 不要无意义地重复读取未变化的文件。
- 输出简明，避免重复解释。
- 每次任务结束更新项目状态文件，记录完成内容、修改文件、测试结果和下一步。

如发现技术环境不满足要求，请先报告问题和解决方案，不要擅自降级技术栈。
完成 Phase 0 后等待我确认，再进入 Phase 1。
不要擅自更换技术栈，不要覆盖已有代码，不要虚构测试结果。

```

------------------------------------------------------------------------

# 14. 项目最终原则

ZhiFlow 的开发始终遵循以下优先级：

1.  业务正确性高于开发速度。
2.  数据安全和权限隔离高于界面便利。
3.  可维护性高于过度设计。
4.  模块化高于一次性堆砌功能。
5.  项目文档高于聊天历史记忆。
6.  按需加载高于全量上下文。
7.  可验证的测试结果高于 Agent 的口头保证。

**本文件是首版开发基线。**
任何影响技术栈、核心数据模型、权限边界或业务流程的变更，都必须先说明原因、影响范围、迁移方案和回滚方案，并更新相应文档。
