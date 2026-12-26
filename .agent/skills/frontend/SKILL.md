# Frontend Skill（Next.js + TypeScript + shadcn/ui）

## 技术基线
- Next.js App Router + TypeScript。
- Tailwind CSS + shadcn/ui + lucide-react。
- React Hook Form + Zod 校验；TanStack Query 管理服务端状态。

## 强制规则
- 所有后台页面复用同一套共享组件（见 `docs/frontend/COMPONENT_REGISTRY.md`，Phase 1 建立）。
- 新增通用组件必须登记到 COMPONENT_REGISTRY.md。
- 列表页必须覆盖：加载中、空状态、错误状态、成功反馈、分页、筛选。
- 表单前后端双重校验，提交态防重复提交。
- 前端权限仅用于界面展示，不作为安全控制；后端必须独立鉴权。
- 金额以字符串传输与展示，前端不做浮点运算。
- 不写无响应的假按钮、不展示假数据掩盖接口问题。
