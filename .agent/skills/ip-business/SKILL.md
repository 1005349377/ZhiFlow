# IP Business Skill（知识产权业务口径）

## 业务边界
- 首版是标准 CRM 闭环，不做官方商标/专利申报系统，不直连国知局或第三方代理平台。
- 案件类型：`trademark` / `patent` / `copyright` / `other`。
- 客户 ≠ 申请人/权利人：申请主体通过 `ip_case_parties` 管理，不得把申请人字段等同于客户。
- 案件必须同时保留客户关系（`customer_id`）与申请主体信息。
- 案件事件（`ip_case_events`）原则上不可无痕修改或删除。
- 财务：退款不得超过原收款可退余额；审批状态与实际退款状态分离。

## 口径依据
- `PROJECT_SPEC.md` 第 3、4、7 节。
- 详细规则在 Phase 2-6 开发时补充到 `docs/business/*.md`。
