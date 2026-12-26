# Database Skill（MySQL 8.0）

## 基线
- 引擎 InnoDB，字符集 utf8mb4，排序规则 utf8mb4_unicode_ci。
- 主键 `BIGINT UNSIGNED` 自增；业务表通用字段 `tenant_id`、`created_at`、`updated_at`、`deleted_at`（适用时）；重要表加 `created_by`、`updated_by`。
- 状态字段用 VARCHAR + 应用层枚举/字典，不使用 MySQL ENUM。
- 唯一约束包含租户维度，如 `(tenant_id, code)`。
- 外键/高频筛选字段建立索引；组合索引按查询模式设计。
- 金额 `DECIMAL(12,2)`，禁止浮点。
- 关键记录（合同、案件、收款、退款、审计）禁止无痕物理删除。
- 编号生成必须并发安全（序列表或事务内唯一号策略），不得 `max+1`。
- 所有结构变更通过 Laravel Migration。

## 约束
- 禁止未经授权的 DROP / TRUNCATE / 无条件 DELETE / 无条件 UPDATE。
- 表字段清单以 `docs/database/DATABASE.md` 与 `PROJECT_SPEC.md` 第 4 节为准，不得自行编造字段。
