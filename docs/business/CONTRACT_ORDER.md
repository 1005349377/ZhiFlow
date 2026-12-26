# 合同与订单业务规则

> 基线：`PROJECT_SPEC.md` 第 4.3、7.5 节。Phase 4 实施时补全细节。

## 服务项目
- 类别至少支持 `trademark / patent / copyright / other`。

## 合同
- 状态：`draft / pending / signed / terminated / expired`。
- 签署状态不得仅由前端任意修改；关键状态变更写审计日志。
- 合同附件私有存储，下载需鉴权。

## 订单
- 可由合同创建，也允许按权限手动创建。
- 状态：`pending / in_progress / completed / cancelled`。
- 订单明细可生成待办理案件（写入 `ip_cases`，记录来源订单与明细）。

## 待补充
- [ ] 状态流转矩阵、金额一致性（已收金额与收款记录）规则（Phase 4）
