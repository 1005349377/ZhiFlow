# ZhiFlow 慢查询与索引检查

> 检查日期：2026-12-26
> 环境：Ubuntu 22.04、MySQL 8.0.46、本地开发库 `zhiflow`（44 张表、约 564 行联调数据）
> 说明：本地数据量较小，MySQL 优化器在极小数据量下可能优先选择唯一索引的 `tenant_id` 前缀；本文同时给出索引设计与执行计划验证结论，生产上线后仍需结合实际数据量与慢查询日志复核。

## 1. 检查方法

1. 通过 `SHOW INDEX FROM ...` 检查核心业务表现有索引。
2. 对照控制器与 `ReportService` 的真实查询条件，梳理高频过滤/排序字段：
   - 列表页普遍使用 `tenant_id + deleted_at IS NULL + created_at 排序/日期筛选`；
   - 业务日期筛选使用合同 `sign_date`、订单 `order_date`、收款 `paid_at`、退款 `created_at/refunded_at`；
   - 案件期限提醒使用 `next_deadline_at`；
   - 数据范围使用 `owner_user_id`、`department_id`、`handler_user_id` 等。
3. 对代表性查询执行 `EXPLAIN`，对比补充索引前后的执行计划。
4. 新增迁移 `backend/database/migrations/2026_12_26_000014_add_query_performance_indexes.php` 并在本地 MySQL 执行 `php artisan migrate --force`。

## 2. 原有索引评估

已具备且满足主要查询的索引：

- 各业务表租户内编号唯一索引：`(tenant_id, customer_no/lead_no/opportunity_no/quote_no/contract_no/order_no/case_no/payment_no/refund_no)`。
- 数据范围字段索引：`(tenant_id, owner_user_id)`、`(tenant_id, department_id)`、`(tenant_id, handler_user_id)`。
- 关联与状态筛选：`(tenant_id, customer_id)`、`(tenant_id, status)`、`(tenant_id, case_type)`、`(tenant_id, payment_id)` 等。
- 业务日期：`(tenant_id, sign_date)`、`(tenant_id, order_date)`、`(tenant_id, paid_at)`、`(tenant_id, quote_date)`、`(tenant_id, next_deadline_at)`。
- 审计与分配历史：`audit_logs (tenant_id, created_at)`、`lead_assignments (tenant_id, created_at)` 等。

发现的主要缺口：

- 列表页按 `created_at` 倒序分页时，软删除表缺少 `(tenant_id, deleted_at, created_at)` 组合索引，`EXPLAIN` 出现 `Using filesort`；`quotes`、`follow_ups` 缺少 `(tenant_id, created_at)`。
- 报表退款月度统计按 `tenant_id + status='paid' + refunded_at BETWEEN` 查询，缺少 `(tenant_id, status, refunded_at)`。
- 报表客户/线索/商机/案件统计按 `tenant_id + created_at` 过滤，缺少对应组合索引。

## 3. 新增索引

迁移文件：`backend/database/migrations/2026_12_26_000014_add_query_performance_indexes.php`

| 表 | 新增索引 | 用途 |
|---|---|---|
| `customers` | `(tenant_id, deleted_at, created_at)` | 列表排序/日期筛选、报表客户趋势 |
| `leads` | `(tenant_id, deleted_at, created_at)` | 列表排序/日期筛选、报表线索统计 |
| `opportunities` | `(tenant_id, deleted_at, created_at)` | 列表排序/日期筛选、报表商机统计 |
| `quotes` | `(tenant_id, created_at)` | 报价列表排序/日期筛选 |
| `follow_ups` | `(tenant_id, created_at)` | 跟进列表按创建时间倒序 |
| `contracts` | `(tenant_id, deleted_at, created_at)` | 合同列表排序/日期筛选 |
| `orders` | `(tenant_id, deleted_at, created_at)` | 订单列表排序/日期筛选 |
| `ip_cases` | `(tenant_id, deleted_at, created_at)` | 案件列表排序/日期筛选、报表案件统计 |
| `payments` | `(tenant_id, deleted_at, created_at)` | 收款列表排序/日期筛选 |
| `refunds` | `(tenant_id, deleted_at, created_at)` | 退款列表排序/日期筛选、报表退款统计 |
| `refunds` | `(tenant_id, status, refunded_at)` | 报表已退款月度汇总 |

## 4. EXPLAIN 验证结果

### 4.1 列表查询（补充索引前）

以客户列表为例，补充前：

```sql
EXPLAIN SELECT id, name, created_at
FROM customers
WHERE tenant_id = 1 AND deleted_at IS NULL
ORDER BY created_at DESC LIMIT 20;
```

执行计划要点：`type=ref`，使用 `customers_tenant_id_customer_no_unique` 的 `tenant_id` 前缀，`Extra=Using where; Using filesort`。线索、商机、合同、订单、案件、收款、退款、报价列表存在同类 filesort。

### 4.2 列表查询（补充索引后）

补充后同一查询执行计划要点：

- `type=range`，命中 `customers_tenant_deleted_created_index`；
- `Extra=Using index condition; Backward index scan`，不再出现 `Using filesort`；
- 线索、商机、报价、合同、订单、案件、收款、退款列表同样命中新索引并采用倒序索引扫描。

案件期限提醒查询：

```sql
EXPLAIN SELECT id, next_deadline_at
FROM ip_cases
WHERE tenant_id = 1 AND deleted_at IS NULL
  AND next_deadline_at IS NOT NULL AND next_deadline_at <= '2027-01-01'
ORDER BY next_deadline_at ASC;
```

执行计划要点：`type=range`，命中既有 `ip_cases_tenant_id_next_deadline_at_index`。

### 4.3 报表聚合查询

- 合同 `sign_date`、订单 `order_date`、收款 `paid_at` 已有对应租户组合索引；退款已补充 `(tenant_id, status, refunded_at)`。
- 本地数据量极小（各表 1–5 行），MySQL 对部分 `COUNT/SUM` 查询仍选择 `tenant_id` 前缀或状态索引；索引已具备，生产数据量增长后建议通过 `ANALYZE TABLE` 与慢查询日志复核优化器选择。

## 5. 生产环境慢查询监控建议

在 MySQL 生产配置中开启慢查询日志（由 DBA 按规范调整，不直接修改业务库数据）：

```ini
slow_query_log = 1
slow_query_log_file = /var/log/mysql/slow.log
long_query_time = 1
log_queries_not_using_indexes = 0
```

建议：

- 上线后观察一周慢查询，使用 `mysqldumpslow` 或 `pt-query-digest` 聚合 Top SQL。
- 大批量导入或数据量显著增长后执行 `ANALYZE TABLE` 更新统计信息。
- 报表 `GET /reports/summary` 当前由多次聚合查询组成，数据量达到十万级以上时再评估缓存或预聚合表，避免过早复杂化。
- 导出接口已限制最多 5000 行并带 `throttle:10,1`；列表分页上限 100。
- 新增筛选/排序字段时同步检查索引，避免无条件堆叠索引。
