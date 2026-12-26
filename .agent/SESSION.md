# Session Handoff

## Completed
- Phase 1 后端：Laravel 12 初始化（按规范锁定 12.x，未使用 13）；Sanctum + Spatie Permission（团队模式 tenant_id）；基础迁移与 Seeder；统一响应/异常；认证、员工、部门、角色权限、字典、操作日志 API；租户隔离与数据范围中间层；30 个 Feature Tests 全部通过。
- Phase 1 前端：API 客户端、登录页、后台布局（侧边栏/顶栏/用户菜单/路由守卫）、工作台、员工管理、部门管理、角色权限、字典管理、操作日志页面。
- 联调验证：启动前后端，浏览器实测登录、菜单权限、工作台统计、员工列表、新增员工表单、操作日志记录均通过。
- 文档更新：README、API.md、DATABASE.md、PERMISSIONS.md、COMPONENT_REGISTRY.md、.agent/*。

## Changed Files
- 后端新增/修改：`backend/app/**`（Enums、Models、Support、Services、Http/Controllers/Api/V1、Requests、Resources、Middleware、Policies、Providers）、`backend/config/{permissions,menus,permission,app}.php`、`backend/database/{migrations,seeders,factories}`、`backend/routes/api.php`、`backend/bootstrap/app.php`、`backend/tests/**`、`backend/.env.example`（`.env` 本地不入库）。
- 前端新增/修改：`frontend/src/{types,lib,services,hooks,components/layout,app}`。
- 文档：`README.md`、`docs/**`、`.agent/**`。

## Decisions
- D-009：Spatie Permission 启用团队模式，团队键为 `tenant_id`；角色按租户隔离。
- D-010：租户隔离三层兜底（模型全局作用域 + 中间件上下文 + 控制器 ensureTenant 返回 404）。
- D-011：数据范围放在 `users.data_scope`，不建 `user_data_scopes` 表；口径见 PERMISSIONS.md。
- D-012：测试使用 SQLite 内存库（迁移同时兼容 MySQL 8）；`api` 路由组中间件顺序导致模型绑定早于认证，跨租户按 ID 访问由 `ensureTenant` 统一转 404。
- D-013：前端 401 处理采用 `zhiflow:unauthorized` 事件，不在请求层直接跳转路由。

## Tests
- `cd backend && php artisan test` → 30 passed (160 assertions)
- `cd frontend && npx tsc --noEmit` → 通过
- `cd frontend && npm run lint` → 通过（0 error / 0 warning）
- `cd frontend && npm run build` → 成功
- 浏览器实测（后端 8000 + 前端 3000）：登录 → 工作台（统计 1/4/8/3）→ 员工管理（系统管理员行）→ 新增员工（测试员工）→ 操作日志出现「新增员工」记录，均 PASS。

## Known Issues
- 尚未提交 Git commit（文件已暂存）。
- 开发库含联调测试数据（测试员工及审计记录）。
- 浏览器实测时 dev 日志出现 hydration mismatch 警告，原因为浏览器调试扩展注入 DOM（含 `trae-browser-inspect-highlight-tag`），非业务代码问题，未处理。
- `frontend/AGENTS.md` 为 Next 16 自动生成。
- 后台布局暂未实现全局搜索与通知入口（依赖后续模块与通知表），未放置无响应按钮。

## Next Task
- Phase 2：客户与线索（客户 CRUD/联系人/标签/线索/分配历史/转客户/跟进记录）。

## Context To Load
- `AGENTS.md`、`.agent/CURRENT.md`、`.agent/TASKS.md`
- `PROJECT_SPEC.md` 第 4、5、6、7 节（按需）
- `docs/api/API.md`、`docs/database/DATABASE.md`、`docs/permissions/PERMISSIONS.md`、`docs/frontend/COMPONENT_REGISTRY.md`
