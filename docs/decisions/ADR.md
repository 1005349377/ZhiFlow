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
