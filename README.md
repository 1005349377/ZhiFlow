# ZhiFlow（知枢）IP CRM

知识产权行业 CRM 管理系统。产品与技术基线见 `PROJECT_SPEC.md`，Agent 协作规则见 `AGENTS.md`。

## 当前状态
- Phase 0 已完成（环境初始化、目录骨架、文档骨架）。
- Phase 0.5 已完成（前端框架与共享组件库，见 `docs/frontend/COMPONENT_REGISTRY.md`）。
- **Phase 1 已完成**：基础框架与权限（登录、员工、部门、角色权限、字典、操作日志、数据范围中间层、租户隔离）。
- 下一步：Phase 2 客户与线索（等待确认）。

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
