# 架构决策记录（ADR）

重大架构/数据模型/权限边界决策记录于此；日常决策同步记录于 `.agent/DECISIONS.md`。

## ADR-001 技术栈基线
- 状态：已确认（PROJECT_SPEC.md 2.1）
- 内容：Next.js + TypeScript + shadcn/ui；Laravel 12 + PHP 8.3；MySQL 8.0；Redis；Sanctum 认证；Spatie Permission + Policies。

## ADR-002 单公司先行，预留多租户
- 状态：已确认（PROJECT_SPEC.md 1.3）
- 内容：核心业务表保留 `tenant_id`，后端统一注入租户上下文；首版不做 SaaS 运营功能。

## ADR-003 本地运行环境为 Ubuntu 22.04
- 状态：已确认（2026-12-26）
- 内容：规范基线为 Windows 11，实际开发机为 Ubuntu 22.04.5 LTS，仅适配运行方式，不改技术栈与代码约定。详见 `.agent/DECISIONS.md` D-001。

## ADR-004 后台多标签页与业务列表导入导出
- 状态：已确认（2026-12-26）
- 内容：后台采用会话级多标签页保留页面状态；业务列表统一提供 CSV 导出（14 个模块）与导入（8 个模块），复杂单据仅导出；导出/导入使用独立 `*.export` / `*.import` 权限点，导入采用全量校验事务写入并执行租户与数据范围校验。详见 `.agent/DECISIONS.md` D-023。
