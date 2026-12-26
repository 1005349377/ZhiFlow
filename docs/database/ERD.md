# ERD

> 基线：`PROJECT_SPEC.md` 第 3.2 节。Phase 1 起按实际迁移更新。

```text
Tenant 1 --- N Department
Tenant 1 --- N User
Department 1 --- N User

Customer 1 --- N Contact
Customer 1 --- N Lead (转化后关联)
Customer 1 --- N FollowUp
Customer 1 --- N Opportunity
Opportunity 1 --- N Quote
Quote 1 --- N QuoteItem
Customer 1 --- N Contract
Contract 1 --- N ContractItem
Contract 1 --- N Order
Order 1 --- N OrderItem
OrderItem 1 --- N IPCase
IPCase N --- 1 Customer
IPCase N --- 1 Contact (可选)
IPCase 1 --- N IPCaseEvent
IPCase 1 --- N IPCaseParty
Order 1 --- N Payment
Payment 1 --- N Refund
任意业务实体 1 --- N Attachment (多态)
User / Tenant / 实体 1 --- N AuditLog
```

待补充：Phase 1 基础表关系图（角色/权限/数据范围）。
