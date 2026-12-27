# ZhiFlow（知枢）IP CRM

知识产权行业 CRM 管理系统。产品与技术基线见 `PROJECT_SPEC.md`，Agent 协作规则见 `AGENTS.md`。

## 当前状态
- Phase 0：环境初始化、目录骨架、文档骨架 —— 已完成。
- Phase 0.5：前端框架与共享组件库（见 `docs/frontend/COMPONENT_REGISTRY.md`）—— 已完成。
- Phase 1：基础框架与权限（登录、员工、部门、角色权限、字典、操作日志、数据范围中间层、租户隔离）—— 已完成。
- Phase 2：客户与线索 —— 已完成。
- Phase 3：销售管理（商机、阶段配置、报价、跟进提醒）—— 已完成。
- Phase 4：合同与订单（服务项目、合同及附件、订单、订单生成案件）—— 已完成。
- Phase 5：知识产权案件（案件、主体、进度、期限提醒、附件）—— 已完成。
- Phase 6：财务与报表（收款、退款、经营统计、CSV 导出）—— 已完成。
- **Phase 7：稳定性与部署**（关键流程/租户隔离/数据权限/文件安全测试、索引检查、生产部署配置、备份恢复演练、发布检查清单）—— 已完成，文档见 `docs/ops/`。
- **增量功能：后台多标签页** —— 已完成（标签会话持久化、快速切换、单独关闭、滚动位置与列表筛选/分页/排序/详情 Tab 状态保留）。
- **增量功能：业务列表导入导出** —— 已完成（14 个业务列表导出、8 个模块 CSV 导入与模板下载、全量校验事务写入、独立 `*.export` / `*.import` 权限、租户与数据范围校验、审计；报价/合同/订单/案件/收款/退款仅支持导出）。
- **增量功能：工作台经营看板** —— 已完成（权限感知的经营概览 8 项指标、近 7 天跟进提醒与案件期限、近 6 个月回款趋势、最近跟进与最近案件；复用现有接口与数据范围过滤）。

## 技术栈
- 管理端：Next.js 16（App Router）+ TypeScript + Tailwind CSS v4 + shadcn/ui + TanStack Query + React Hook Form + Zod + TanStack Table v8
- 后端：Laravel 12 + PHP 8.3，RESTful API（`/api/v1`），Sanctum
- 数据库：MySQL 8.0（InnoDB / utf8mb4），测试使用 SQLite 内存库
- 缓存与队列：Redis
- 权限：Laravel Policies + Spatie Permission（团队模式按 `tenant_id` 隔离角色）

## 本地开发环境（已安装并验证）
| 组件 | 版本 | 说明 |
|---|---|---|
| OS | Ubuntu 22.04.5 LTS | systemd 管理服务 |
| PHP | 8.3.37 | `/usr/bin/php`，扩展含 pdo_mysql、redis、mbstring、xml、curl、zip、bcmath、intl、gd |
| Composer | 2.11.4 | 全局可用 |
| Node.js / npm | 26.15.1 / 11.21.3 | |
| MySQL | 8.0.46 | 库 `zhiflow`，账号 `zhiflow@127.0.0.1` |
| Redis | 6.0.16 | 本机无密码，仅开发用 |

### 服务启停
```bash
sudo systemctl start mysql
sudo systemctl start redis-server
sudo systemctl status mysql redis-server
```

### 启动项目
```bash
# 后端 API（http://127.0.0.1:8000）
cd backend && php artisan serve --host=127.0.0.1 --port=8000

# 前端管理端（http://localhost:3000）
cd frontend && npm run dev -- --port 3000
```

### 初始化数据库（仅本地开发环境，会重建数据表）
```bash
cd backend && php artisan migrate:fresh --seed
```
Seeder 会创建：默认租户、8 个预置角色、权限点、示例部门（总部/销售部/案件部/财务部）、3 个字典、管理员账号。

**本地默认管理员**：`admin@zhiflow.test` / `Admin@123456`（仅开发环境，请勿用于生产）。

### 测试
```bash
# 后端 Feature Tests（SQLite 内存库）
cd backend && php artisan test

# 前端类型检查 / Lint / 构建
cd frontend && npx tsc --noEmit && npm run lint && npm run build
```

### 省市区数据同步
客户管理省市区联动依赖 `regions` 表数据。在 `backend/.env` 配置高德开放平台「Web 服务」类型的 `AMAP_WEB_KEY` 后执行：

```bash
cd backend && php artisan regions:sync
# 需要清空后重新同步时（仅影响 regions 字典表）
cd backend && php artisan regions:sync --fresh
```

### 权限同步说明
新增权限点（如列表导入导出的 `*.export` / `*.import`）后，需重新执行 `cd backend && php artisan db:seed --force` 将权限同步到 `permissions` 表并更新默认角色；已有自定义角色需在「角色权限」页面手动勾选新权限。

### 环境变量
- 后端模板：`backend/.env.example`（本地已生成 `backend/.env`，含数据库密码，不入库）
- 前端模板：`frontend/.env.example`（本地可复制为 `frontend/.env.local`，默认 API 地址 `http://localhost:8000/api/v1`）
- `.env` 文件已在 `.gitignore` 中排除，禁止提交。

### 数据库连接（本地开发）
- Host：`127.0.0.1`，Port：`3306`
- Database：`zhiflow`（utf8mb4 / utf8mb4_unicode_ci）
- User：`zhiflow`（密码保存在本机 `backend/.env`，不入库）

## 文档索引
- `.agent/CURRENT.md`：当前阶段与阻塞项
- `.agent/TASKS.md`：任务清单与状态
- `.agent/SESSION.md`：最近一次会话交接
- `.agent/DECISIONS.md`：决策记录
- `docs/architecture/ARCHITECTURE.md`：架构
- `docs/database/DATABASE.md`、`docs/database/ERD.md`：数据库
- `docs/api/API.md`：API 规范与端点
- `docs/business/*.md`：业务规则
- `docs/permissions/PERMISSIONS.md`：权限与数据范围
- `docs/frontend/COMPONENT_REGISTRY.md`：前端组件登记表
- `docs/decisions/ADR.md`：架构决策记录
- `docs/ops/DEPLOYMENT.md`：生产环境配置与部署指南
- `docs/ops/BACKUP_RESTORE.md`：备份恢复策略、脚本用法与演练记录
- `docs/ops/PERFORMANCE.md`：慢查询与索引检查
- `docs/ops/RELEASE_CHECKLIST.md`：发布检查清单
- `deploy/`：Nginx、systemd 与备份恢复脚本模板
