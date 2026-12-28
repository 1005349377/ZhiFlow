# TASKS

状态说明：`[ ]` 待办、`[~]` 进行中、`[x]` 已完成。

## Phase 0：仓库与环境初始化（已完成）
- [x] 检查开发环境版本（PHP / Composer / Node / MySQL / Redis / Git）
- [x] 检查现有仓库和 Git 状态（仅 PROJECT_SPEC.md，无代码）
- [x] 建立前后端目录与 deploy 目录
- [x] 创建 Agent 上下文文件（AGENTS.md、.agent/*）
- [x] 建立架构、数据库、API、业务、权限文档骨架
- [x] 确认本地启动方式和环境变量模板（README.md、*.env.example）

## Phase 0.5：前端框架与共享组件库（已完成）
- [x] Next.js 16 初始化（App Router + TypeScript + Tailwind v4 + shadcn/ui）
- [x] 全局 Provider（TanStack Query、Tooltip、Sonner Toaster）与中文布局
- [x] 基础组件 ui/*（Button、Input、Textarea、Select、DropdownMenu、Dialog、Sheet、Table、Badge、Card、Tabs、Alert、Checkbox、Switch、Calendar、Popover、Skeleton、Sonner、Tooltip、Separator、Field、Empty、Pagination）
- [x] 共享组件 shared/*（DataTable、Pagination、SearchForm、FilterBar、DatePicker、ConfirmDialog、StatusBadge、EmptyState、LoadingState）
- [x] 组件登记表 docs/frontend/COMPONENT_REGISTRY.md
- [x] 类型检查、ESLint、生产构建与浏览器交互验证

## Phase 1：基础框架与权限（已完成）
- [x] Laravel API 初始化（Laravel 12，`/api/v1` 前缀）
- [x] Next.js 管理端初始化（基座与共享组件 + 登录页/后台布局/业务页面）
- [x] 数据库连接与迁移（tenants、departments、users、dictionaries、audit_logs、权限表）
- [x] Redis 连接（缓存/队列，配置完成）
- [x] 登录、退出、当前用户信息（Sanctum，含登录限流与 Token 注销）
- [x] 部门与员工基础管理
- [x] 角色、权限、菜单（Spatie 团队模式 + config/menus.php 按权限下发）
- [x] 数据权限中间层/Policy（DataScopeService + ScopesByDataScope + Policy + ensureTenant）
- [x] 操作审计基础能力（AuditLogger + 操作日志查询页面）
- [x] 字典管理（Phase 1 一并交付）
- [x] 后端 Feature Tests（30 个通过）与浏览器联调验证

## Phase 2：客户与线索（已完成）
- [x] 客户列表、新增、编辑、详情（含负责人变更历史、状态启用/停用）
- [x] 联系人管理（含主要联系人唯一）
- [x] 客户标签（标签定义维护 + 客户标签同步）
- [x] 线索管理（列表/新增/编辑/分配/转派/退回/跟进中/无效）
- [x] 线索分配历史（lead_assignments + 详情/列表接口）
- [x] 线索转客户（事务 + 幂等保护）
- [x] 跟进记录（客户/线索关联、联系人校验、下次跟进时间）
- [x] 后端 Feature Tests（46 个通过）与真实接口/浏览器联调验证

## Phase 3：销售管理（已完成）
- [x] 商机管理（列表/筛选/排序、新增、编辑、详情、阶段变更、数据范围与审计）
- [x] 商机阶段配置（默认阶段、CRUD、赢单/输单互斥、使用中不可删除）
- [x] 报价单与报价明细（编号、后端金额计算、草稿编辑、状态流转）
- [x] 销售跟进提醒（逾期/即将到期、按目标最新跟进计算、商机关联跟进）
- [x] 客户详情商机 Tab 接入真实数据
- [x] 后端 Feature Tests（56 个通过）与真实接口/浏览器联调验证

## Phase 4：合同与订单（已完成）
- [x] 服务项目管理（列表/筛选/新增/编辑、租户内编码与名称唯一）
- [x] 合同管理（编号、金额后端计算、明细、草稿编辑、状态流转与审计）
- [x] 合同附件（私有磁盘、上传/删除、鉴权下载、跨租户 404）
- [x] 订单管理（合同生成/手动创建、编号、金额后端计算、状态流转与审计）
- [x] 订单明细（服务类别、交付说明、可编辑规则与整体替换）
- [x] 订单生成案件入口（幂等写入 ip_cases、已取消拦截、审计）
- [x] 后端 Feature Tests（65 个通过）与真实接口/浏览器联调验证

## Phase 5：知识产权案件（已完成）
- [x] 案件列表和详情
- [x] 商标案件类型
- [x] 专利案件类型
- [x] 版权案件类型
- [x] 案件主体
- [x] 案件进度事件
- [x] 期限提醒
- [x] 案件附件
- [x] 后端 Feature Tests（72 个通过）与真实接口/浏览器联调验证

## Phase 6：财务与报表（已完成）
- [x] 收款登记
- [x] 退款申请与审批状态
- [x] 收款退款汇总
- [x] 客户、销售、合同、订单、案件统计
- [x] 权限范围内的数据导出
- [x] 后端 Feature Tests（77 个通过）与真实接口/浏览器联调验证

## Phase 7：稳定性与部署（已完成）
- [x] 关键流程 Feature Tests（`CriticalFlowTest`：线索→客户→商机→报价→合同→订单→案件→收款→退款→报表/导出→审计）
- [x] 租户隔离测试（`BusinessTenantIsolationTest`：11 类业务列表、报表、导出与附件跨租户隔离）
- [x] 数据权限测试（`DataScopeAccessTest`：四种数据范围、部门子树、跨模块列表/报表/写操作）
- [x] 文件访问安全测试（`FileAccessSecurityTest`：认证、租户、数据范围、IDOR、类型/大小、物理文件缺失）
- [x] 慢查询和索引检查（`2026_12_26_000014_add_query_performance_indexes` + `docs/ops/PERFORMANCE.md`）
- [x] 生产环境配置与部署文档（`deploy/nginx`、`deploy/systemd`、`.env.example`、`docs/ops/DEPLOYMENT.md`）
- [x] 数据备份与恢复演练（`deploy/scripts/backup.sh|restore.sh`，临时实例逐表校验 44 表/564 行 0 差异 + 附件校验，`docs/ops/BACKUP_RESTORE.md`）
- [x] 发布检查清单（`docs/ops/RELEASE_CHECKLIST.md`）
- [x] 后端 Feature Tests（85 个通过）

## 增量功能：后台多标签页（已完成）
- [x] 多标签页栏（工作台固定、其他页面可单独关闭、按菜单权限过滤）
- [x] 标签列表与页面状态会话持久化（筛选、分页、排序、搜索草稿、详情 Tab）
- [x] 滚动位置恢复与退出登录清理
- [x] 前端 TypeScript / ESLint / 构建校验与浏览器交互验证

## 增量功能：业务列表导入导出（已完成，已提交推送 `787c1c1`）
- [x] 14 个业务列表导出（CSV UTF-8 BOM、复用筛选与数据范围、10000 行上限、审计）
- [x] 8 个模块导入（客户/联系人/标签/线索/跟进/商机/阶段/服务项目）：模板下载、全量校验、事务写入、行级错误、审计
- [x] 复杂单据（报价/合同/订单/案件/收款/退款）仅导出，不开放导入
- [x] 新增独立权限点 14 个 `*.export` 与 8 个 `*.import`，前后端按独立权限校验，并同步默认角色 Seeder
- [x] 后端 Feature Tests（92 个通过）与前端 TypeScript / ESLint / 构建校验、浏览器交互验证

## 增量功能：工作台经营看板（已完成，已提交推送 `4268003`）
- [x] 经营概览 8 项指标卡片（按 `reports.view` 权限显示，无权限时回退系统概览）
- [x] 待办与提醒：近 7 天跟进提醒（`follow-ups.view`）与案件期限（`ip-cases.view`）
- [x] 趋势与动态：近 6 个月回款趋势、最近 5 条跟进记录、最近 5 条案件
- [x] 复用现有接口、权限与数据范围过滤，补齐加载/失败重试/空状态
- [x] 前端 TypeScript / ESLint / 构建校验与浏览器交互验证

## 增量功能：客户管理省市区联动（已完成）
- [x] 新增 `regions` 表与客户省市区编码字段迁移，本地 MySQL 已执行
- [x] 高德行政区划同步命令 `php artisan regions:sync`（支持 `--fresh`）与 `AMAP_WEB_KEY` 配置
- [x] 区域查询接口 `GET /api/v1/regions`（省/市/区按父级查询）
- [x] 客户新增/编辑校验省市区编码层级并回写标准名称，历史仅名称数据兼容
- [x] 客户表单省市区三级联动 UI 与加载/空/错误状态
- [x] 抽取可复用共享组件 `RegionCascader` 并登记到 `docs/frontend/COMPONENT_REGISTRY.md`（含属性、用法与行为约定）
- [x] 客户详情页「基本信息」展示「所在地区」
- [x] 后端 `RegionTest` 与全量 97 个测试通过；前端 TypeScript / ESLint / 构建通过
- [x] 配置真实高德 Web 服务 Key 并执行 `regions:sync`（34 省 / 390 市 / 3213 区县）
- [x] 浏览器联调客户新增/编辑省市区联动、保存与详情展示
- [x] 修复无城市层级（港澳）与无区县层级（东莞/中山等）地区的联动与参数校验问题
- [x] 后端 `RegionTest` 增至 7 个、全量 99 个测试通过；前端 TypeScript / ESLint / 构建通过；浏览器实测澳门联动保存成功
- [x] 客户列表新增「省市区」列，客户详情基本信息展示「省份」「城市」「区县」；浏览器验证通过
- [x] README 补充 `docs/images/` 6 张界面截图、功能概览、项目结构、clone 快速开始、数据库是否入库说明与生产部署入口
