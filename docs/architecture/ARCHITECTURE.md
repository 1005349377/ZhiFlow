# 架构说明

> 基线：`PROJECT_SPEC.md` 第 2 节。本文件记录已确认的实现约定，随开发推进补充。

## 总体结构
- 前后端分离：`frontend/`（Next.js 管理端）通过 HTTPS JSON REST API 调用 `backend/`（Laravel 12）。
- 后端是业务规则、权限、数据校验的唯一可信执行层。
- 存储：MySQL 8（业务数据）、Redis（缓存/队列/限流）、本地私有文件存储（后续可迁移 S3 兼容存储）。

## 后端分层
`Controller → FormRequest → Action/Service → Model/Query → API Resource`

- 业务逻辑放 `app/Actions` 或 `app/Services`；复杂查询放 `Query/Repository` 适当封装。
- 权限：Laravel Policies + Spatie Permission，功能权限与数据范围分层。
- 统一异常处理、响应结构、分页、筛选、排序（白名单字段）。
- 业务列表导入导出：`ListExportService`（按模块复用列表筛选与数据范围，输出 UTF-8 BOM CSV，单次最多 10000 行）、`ListImportService`（CSV 模板、表头与行级校验、全量校验通过后事务写入，单次最多 1000 行）、`ListTransferController` 统一分发 `/{module}/export`、`/{module}/import-template`、`/{module}/import`；`Support/Csv` 统一处理 BOM 与公式注入防护。导出/导入分别校验独立权限 `*.export` / `*.import` 并写审计日志。

## 多租户预留
- 单公司部署，核心业务表保留 `tenant_id`，后端统一注入租户上下文。
- 所有查询/写入/导出/任务/文件访问都必须带租户边界。
- 首版不做租户注册、套餐、计费。

## 时间与金额
- 时间统一 UTC 存储，界面默认展示 `Asia/Shanghai`，配置集中管理。
- 金额 `DECIMAL(12,2)`，API 以字符串传输。

## 本地运行（Phase 0 已验证）
- 环境：Ubuntu 22.04.5 LTS，PHP 8.3.37，Composer 2.11.4，Node 26.15.1 / npm 11.21.3，MySQL 8.0.46，Redis 6.0.16。
- MySQL、Redis 由 systemd 管理（`systemctl status mysql redis-server`）。
- 详细启动命令在 Phase 1 框架初始化后补充到 `README.md`。

## 部署与运维（Phase 7）
- 部署拓扑：Nginx（`crm.example.com` → Next.js 3000，`api.example.com` → PHP-FPM → Laravel `public/`）+ MySQL 8 + Redis + 私有附件存储。
- 模板与脚本：`deploy/nginx/*.conf`、`deploy/systemd/*.service|*.timer`、`deploy/scripts/backup.sh|restore.sh`。
- 文档：`docs/ops/DEPLOYMENT.md`（生产配置与部署）、`docs/ops/BACKUP_RESTORE.md`（备份恢复与演练）、`docs/ops/PERFORMANCE.md`（慢查询与索引）、`docs/ops/RELEASE_CHECKLIST.md`（发布检查清单）。
- 认证：API 未认证请求统一返回 401 JSON；CORS 仅允许配置的前端域名；位于本机反向代理后通过 `TRUSTED_PROXIES` 信任代理头。
- 私有附件仍使用 `local` 私有磁盘 `backend/storage/app/private`，不进入 Web 根目录，备份脚本随数据库一起归档。

## 前端后台交互（增量）
- 多标签页：`DashboardShell` 内置 `PageTabs`，按用户维度在 `sessionStorage` 保留已打开页面，支持标签切换、单独关闭、滚动位置恢复；标签按菜单权限过滤，工作台固定不可关闭；退出登录清理全部标签与状态。
- 页面状态保留：列表页通过 `useTabState` 按标签页保存筛选、分页、排序与搜索草稿；客户/商机详情页保存当前 Tab；`SearchForm` 支持输入草稿持久化。
- 列表导入导出：共享组件 `ImportExportActions` 统一提供导出、模板下载与导入弹窗（展示行级校验错误）；按钮按独立 `*.export` / `*.import` 权限显示，成功后自动失效 TanStack Query 缓存。

## 待补充
- [ ] 后续如需对象存储或队列异步任务，再补充对应部署与迁移方案
