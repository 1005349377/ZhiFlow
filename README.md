# ZhiFlow（知枢）IP CRM

知识产权行业 CRM 管理系统，覆盖客户、线索、商机、报价、合同、订单、知识产权案件、收款退款、经营报表与权限审计等业务。产品与技术基线见 [`PROJECT_SPEC.md`](PROJECT_SPEC.md)，Agent 协作规则见 [`AGENTS.md`](AGENTS.md)。

## 界面预览

> 以下截图基于本地演示数据，展示管理端主要页面。

| 工作台经营看板 | 客户管理 |
|---|---|
| ![工作台](docs/images/01-dashboard.png) | ![客户管理](docs/images/02-customers.png) |

| 客户详情（含省市区） | 合同管理 |
|---|---|
| ![客户详情](docs/images/03-customer-detail.png) | ![合同管理](docs/images/04-contracts.png) |

| 案件管理 | 统计报表 |
|---|---|
| ![案件管理](docs/images/05-cases.png) | ![统计报表](docs/images/06-reports.png) |

## 功能概览

- **工作台**：权限感知的经营概览指标、待办与跟进提醒、案件期限、近 6 个月回款趋势和最近动态。
- **客户中心**：客户、联系人、客户标签、线索、跟进记录与提醒、商机、商机阶段、报价，支持省市区三级联动（高德行政区划字典）。
- **合同与订单**：服务项目、合同及附件、订单、订单生成案件。
- **案件管理**：知识产权案件、案件主体、进度事件、期限提醒、附件。
- **财务管理**：收款登记、作废、退款申请/审批/退款完成。
- **统计报表**：经营统计与 CSV 导出。
- **系统设置**：员工、部门、角色权限、字典、操作日志。
- **平台能力**：Sanctum 登录认证、多租户隔离、数据范围权限、审计日志、后台多标签页、业务列表导入导出与独立权限控制。

## 技术栈

- 管理端：Next.js 16（App Router）+ TypeScript + Tailwind CSS v4 + shadcn/ui + TanStack Query + React Hook Form + Zod + TanStack Table v8
- 后端：Laravel 12 + PHP 8.3，RESTful API（`/api/v1`），Sanctum
- 数据库：MySQL 8.0（InnoDB / utf8mb4），测试使用 SQLite 内存库
- 缓存与队列：Redis
- 权限：Laravel Policies + Spatie Permission（团队模式按 `tenant_id` 隔离角色）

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
- **增量功能：工作台经营看板** —— 已完成（权限感知的经营概览 8 项指标、近 7 天跟进提醒与案件期限、近 6 个月回款趋势、最近跟进与最近案件）。
- **增量功能：客户省市区联动** —— 已完成（高德行政区划同步到 `regions` 表、平台区域接口、共享组件 `RegionCascader`、客户列表/详情省市区展示，兼容港澳无城市层级及东莞/中山等无区县层级）。

## 项目结构

```text
zhiflow/
├─ backend/                 Laravel 12 API 服务
│  ├─ app/                  控制器、服务、模型、策略、命令
│  ├─ config/               应用配置（含 permissions.php 权限单一事实来源）
│  ├─ database/migrations/  数据库迁移（建表唯一入口）
│  ├─ database/seeders/     初始化数据（租户、角色权限、部门、字典、管理员）
│  ├─ routes/api.php        API 路由
│  └─ tests/Feature/        Feature 测试
├─ frontend/                Next.js 16 管理端
│  └─ src/
│     ├─ app/               页面路由
│     ├─ components/        页面与共享组件
│     ├─ services/          API 请求封装
│     └─ types/             类型定义
├─ deploy/                  Nginx / systemd / 备份恢复脚本模板
├─ docs/                    架构、API、业务、数据库、运维与组件文档
└─ docs/images/             README 界面截图
```

## 快速开始（从 clone 到本地运行）

### 1. 环境要求

| 组件 | 要求 |
|---|---|
| PHP | 8.3，扩展：pdo_mysql、redis、mbstring、xml、curl、zip、bcmath、intl、gd |
| Composer | 2.x |
| Node.js / npm | Node 22 LTS 或 26.15.1，npm 11.x |
| MySQL | 8.0（InnoDB / utf8mb4） |
| Redis | 6.0+ |

本地已安装验证版本：Ubuntu 22.04.5、PHP 8.3.37、Composer 2.11.4、Node 26.15.1 / npm 11.21.3、MySQL 8.0.46、Redis 6.0.16。

### 2. 获取代码

```bash
git clone https://github.com/1005349377/ZhiFlow.git
cd ZhiFlow
```

### 3. 启动依赖服务

```bash
sudo systemctl start mysql
sudo systemctl start redis-server
sudo systemctl status mysql redis-server
```

创建数据库与账号（账号密码可自行修改，需与 `backend/.env` 保持一致）：

```sql
CREATE DATABASE zhiflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'zhiflow'@'127.0.0.1' IDENTIFIED BY '<数据库密码>';
GRANT ALL PRIVILEGES ON zhiflow.* TO 'zhiflow'@'127.0.0.1';
FLUSH PRIVILEGES;
```

### 4. 初始化并启动后端

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate

# 编辑 .env，至少确认 DB_DATABASE / DB_USERNAME / DB_PASSWORD 与本地一致
# 如需省市区联动，填写高德开放平台「Web 服务」类型的 AMAP_WEB_KEY

# 建表并初始化基础数据（默认租户、8 个角色、权限点、部门、字典、商机阶段、服务项目、管理员）
php artisan migrate --seed

# 可选：同步全国省市区字典（需配置 AMAP_WEB_KEY）
php artisan regions:sync

# 启动 API（默认 http://127.0.0.1:8000）
php artisan serve --host=127.0.0.1 --port=8000
```

### 5. 初始化并启动前端

```bash
# 新终端，在项目根目录执行
cd frontend
cp .env.example .env.local
npm ci

# 默认 NEXT_PUBLIC_API_BASE_URL=http://localhost:8000/api/v1
# 如前后端不在同一台机器，请改成浏览器可访问的后端地址
npm run dev -- --hostname 0.0.0.0 --port 3000
```

### 6. 登录

- 管理端地址：<http://localhost:3000>
- 默认管理员：`admin@zhiflow.test` / `Admin@123456`（仅开发环境默认值，请勿用于生产）
- 默认租户：`default`（知枢示例企业）

> 需要重置本地开发数据库时，可执行 `cd backend && php artisan migrate:fresh --seed`；该命令会清空现有表数据，请先确认。

## 数据库说明

### 数据库有没有随仓库提交？

**没有提交本地数据库数据，这是有意设计。**

- 仓库**已包含**数据库结构迁移 `backend/database/migrations/`（20 个迁移文件）和初始化 Seeder `backend/database/seeders/DatabaseSeeder.php`，clone 后执行 `php artisan migrate --seed` 即可自动建表并写入运行所需的基础数据。
- 仓库**不包含**本地 MySQL 数据目录、`*.sql` 导出文件、数据库备份、`backend/.env` 和 `frontend/.env.local`；根目录 `.gitignore` 已排除 `.env*`（保留 `.env.example`）、`*.sql`、`*.dump`、`storage/`、`backups/` 等，避免业务数据、附件和密钥进入 Git。
- 省市区数据属于公共字典，不随仓库提交：配置 `AMAP_WEB_KEY` 后执行 `php artisan regions:sync` 从高德行政区划 API 拉取并存入 `regions` 表（支持 `--fresh` 清空后重新同步）。
- 仓库不自带业务演示数据；README 截图中的客户、合同、案件等为本地演示数据。生产部署只需初始化基础数据，再按业务需要录入真实数据。

### 本地开发环境

- Host：`127.0.0.1`，Port：`3306`
- Database：`zhiflow`（utf8mb4 / utf8mb4_unicode_ci）
- User：`zhiflow`（密码保存在本机 `backend/.env`，不入库）

### 权限同步说明

新增权限点（如列表导入导出的 `*.export` / `*.import`）后，需重新执行 `cd backend && php artisan db:seed --force` 将权限同步到 `permissions` 表并更新默认角色；已有自定义角色需在「角色权限」页面手动勾选新权限。

## 环境变量

- 后端模板：[`backend/.env.example`](backend/.env.example)
  - 必填：`APP_KEY`（`php artisan key:generate` 生成）、`DB_*` 数据库连接、`APP_URL`、`FRONTEND_URL`、`CORS_ALLOWED_ORIGINS`
  - 生产必填：独立强密码 `DB_PASSWORD` / `REDIS_PASSWORD`、`APP_ENV=production`、`APP_DEBUG=false`、`SESSION_SECURE_COOKIE=true`、`INITIAL_ADMIN_PASSWORD`
  - 省市区同步：`AMAP_WEB_KEY`（高德开放平台「Web 服务」Key）
- 前端模板：[`frontend/.env.example`](frontend/.env.example)
  - `NEXT_PUBLIC_APP_NAME=ZhiFlow`
  - `NEXT_PUBLIC_API_BASE_URL=http://localhost:8000/api/v1`（生产改为对外 API 地址，构建时注入，修改后需重新 `npm run build`）
- `.env` 文件已在 `.gitignore` 中排除，禁止提交。

## 测试

```bash
# 后端 Feature Tests（SQLite 内存库）
cd backend && php artisan test

# 前端类型检查 / Lint / 构建
cd frontend && npx tsc --noEmit && npm run lint && npm run build
```

## 生产部署

生产环境建议前后端分离部署：Nginx → Next.js 管理端（127.0.0.1:3000）与 PHP-FPM → Laravel API；MySQL、Redis 不对外开放，私有附件通过后端鉴权接口下载。

核心步骤：

```bash
# 后端
cd /var/www/zhiflow/backend
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
# 编辑 .env 为生产配置（APP_ENV=production、APP_DEBUG=false、独立强密码、域名与 CORS、INITIAL_ADMIN_PASSWORD、AMAP_WEB_KEY）
php artisan migrate --force
php artisan db:seed --force
php artisan regions:sync
php artisan optimize

# 前端
cd /var/www/zhiflow/frontend
# 配置 .env.production 中的 NEXT_PUBLIC_API_BASE_URL
npm ci && npm run build
```

使用 `deploy/nginx/`、`deploy/systemd/` 与 `deploy/scripts/` 中的模板配置 Nginx、systemd 服务及备份恢复脚本。完整步骤、安全加固与回滚方案见：

- [`docs/ops/DEPLOYMENT.md`](docs/ops/DEPLOYMENT.md)：生产部署指南
- [`docs/ops/BACKUP_RESTORE.md`](docs/ops/BACKUP_RESTORE.md)：备份恢复策略与脚本用法
- [`docs/ops/RELEASE_CHECKLIST.md`](docs/ops/RELEASE_CHECKLIST.md)：发布检查清单
- [`docs/ops/PERFORMANCE.md`](docs/ops/PERFORMANCE.md)：慢查询与索引检查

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
