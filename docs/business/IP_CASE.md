# 知识产权案件业务规则

> 基线：`PROJECT_SPEC.md` 第 4.3、7.6 节。Phase 5 实施时补全细节。

## 要点
- 类型：`trademark / patent / copyright / other`。
- 状态：`draft / preparing / submitted / in_review / completed / rejected / withdrawn`。
- 关联客户、订单、订单明细；**客户 ≠ 申请人/权利人**，申请主体由 `ip_case_parties` 管理。
- 进度事件记录在 `ip_case_events`，原则上不可无痕修改或删除。
- 关键状态与期限（`next_deadline_at`）变更留痕。
- 列表支持按类型、状态、客户、经办人、期限筛选。

## 待补充
- [ ] 各类型专属字段的扩展策略（事件/扩展字段，稳定后再考虑拆明细表）
- [ ] 期限提醒机制（Phase 5）
