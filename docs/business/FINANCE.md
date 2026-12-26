# 财务业务规则

> 基线：`PROJECT_SPEC.md` 第 4.3、7.7 节；Phase 6 已落地。

## 收款
- 状态：`confirmed / voided`；支付方式：`cash / bank / online / other`。
- 关联客户（必填）、订单（可空，必须属于所选客户且不能为已取消订单）、记录经办人（当前操作人）。
- 编号：`SK-YYYY-NNNN`（租户内唯一，事务行锁生成）。
- 创建收款默认 `status=confirmed`，写审计 `payment.created`。
- 关联订单时，同步订单已收金额：
  `orders.received_amount = max(Σ已确认收款 - Σ已退款, 0)`。
- 作废规则：仅 `confirmed` 可作废（否则 422 `PAYMENT_STATUS_INVALID`）；存在待审批/已批准/已退款的退款记录时禁止作废（422 `PAYMENT_HAS_REFUNDS`）；作废只改状态并写审计 `payment.voided`，不物理删除；作废后重算订单已收金额。

## 退款
- 状态机：`pending → approved / rejected`，`approved → paid`；非法流转 422 `REFUND_STATUS_INVALID`（审批状态与实际退款状态分离）。
- 编号：`TK-YYYY-NNNN`；退款记录保留原收款 `payment_id` 与订单 `order_id`。
- 申请退款：原收款必须为 `confirmed`（否则 422 `PAYMENT_NOT_REFUNDABLE`），且 `退款金额 ≤ 原收款金额 - 占用中退款金额`（占用状态为 `pending/approved/paid`，驳回不占用），超额 422 `REFUND_EXCEEDS_BALANCE`。
- 并发控制：申请退款在事务内对原收款行 `lockForUpdate` 后计算可退余额并写入退款；审批与退款完成对退款行加锁。
- 审批通过/驳回需 `refunds.approve`，写审计 `refund.approved` / `refund.rejected`；登记退款完成需 `refunds.pay`，写审计 `refund.paid` 并重算关联订单已收金额。
- 财务记录不能被普通销售人员无痕修改或删除：仅支持状态流转，模型启用软删除，列表/详情不提供物理删除接口；作废、审批、退款完成均记录审计。

## 收款退款汇总与报表
- `GET /reports/summary`：客户新增趋势、线索转化、商机金额与阶段分布、合同金额、订单金额与状态分布、收款/退款汇总与月度趋势、案件类型与状态分布、员工/部门业绩。
- 所有统计强制应用租户隔离与当前用户数据范围（客户/线索/商机/合同/订单/案件按各自 `visibleTo`；收款按关联订单或客户可见性；退款跟随原收款可见性）。
- 日期筛选口径：客户/线索/商机/案件按 `created_at`，合同按 `sign_date`，订单按 `order_date`，收款按 `paid_at`，退款按 `created_at`；趋势默认近 6 个月，区间超过 12 个月自动截取末 12 个月。
- 员工业绩按订单/合同负责人汇总（合同金额、订单金额、订单已收金额），部门业绩按负责人所属部门/订单部门汇总；数据范围外数据不参与统计。

## 数据导出
- `GET /reports/export?type=...` 支持 `customers / leads / opportunities / contracts / orders / payments / refunds / ip_cases`，输出带 BOM 的 UTF-8 CSV（最多 5000 行）。
- 需 `reports.export` 权限，路由限流 `throttle:10,1`；导出查询与报表一致应用租户与数据范围过滤。
- 每次导出写审计 `report.exported`（记录类型、筛选条件与导出行数）；客户/线索导出不包含手机号、邮箱、证件号等敏感字段。
