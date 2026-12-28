# 前端组件登记表（COMPONENT_REGISTRY）

> 规范依据：`PROJECT_SPEC.md` 2.5 节。
> 所有后台页面必须复用本表组件；新增通用组件前先检查是否已有可复用/可扩展示例，新增后必须登记到本表。

## 技术约定
- 框架：Next.js 16（App Router）+ React 19 + TypeScript，路径别名 `@/*` → `frontend/src/*`。
- 样式：Tailwind CSS v4 + shadcn/ui（`radix-nova` 风格，`components.json` 已配置）。
- 图标：仅使用 `lucide-react`。
- 数据请求：TanStack Query（`Providers` 已注入 `QueryClientProvider`）。
- 表单：React Hook Form + Zod（配合 `components/ui/field.tsx` 的 Field 系列组件）。
- 表格：`@tanstack/react-table` **v8**（v9 API 变动大且与 Next 16 预渲染有兼容问题，暂锁定 v8）。
- 日期格式：统一 `yyyy-MM-dd`（`DATE_FORMAT`）。
- 分页参数：`page` 从 1 开始，`pageSize` 默认 20。
- 全局 Provider：`frontend/src/app/providers.tsx`（QueryClient + Tooltip + Toaster）。
- 全局提示：`import { toast } from "sonner"`。

## 一、基础组件（`frontend/src/components/ui/`，shadcn/ui 生成）

> 由 `npx shadcn@latest add <name>` 生成，非必要不手改内部样式；如需扩展通过 `className` 或组合组件实现。

| 组件 | 文件 | 导出 | 用途 |
|---|---|---|---|
| Button | `ui/button.tsx` | `Button`, `buttonVariants` | 统一按钮；variant：default/outline/secondary/ghost/destructive/link；size：xs/sm/default/lg/icon 系列 |
| Input | `ui/input.tsx` | `Input` | 单行输入 |
| Textarea | `ui/textarea.tsx` | `Textarea` | 多行输入 |
| Label | `ui/label.tsx` | `Label` | 表单标签 |
| Field | `ui/field.tsx` | `Field`, `FieldLabel`, `FieldError`, `FieldDescription`, `FieldGroup`, `FieldSet`, `FieldLegend`, `FieldContent`, `FieldTitle`, `FieldSeparator` | 表单字段布局与校验错误展示（配合 React Hook Form） |
| Select | `ui/select.tsx` | `Select`, `SelectTrigger`, `SelectValue`, `SelectContent`, `SelectItem`, `SelectGroup`, `SelectLabel`, `SelectSeparator` | 统一下拉选择（禁止页面自造下拉框） |
| DropdownMenu | `ui/dropdown-menu.tsx` | `DropdownMenu`, `DropdownMenuTrigger`, `DropdownMenuContent`, `DropdownMenuItem`, `DropdownMenuLabel`, `DropdownMenuSeparator` 等 | 操作菜单、用户菜单 |
| Dialog | `ui/dialog.tsx` | `Dialog`, `DialogTrigger`, `DialogContent`, `DialogHeader`, `DialogTitle`, `DialogDescription`, `DialogFooter`, `DialogClose` | 弹窗 |
| Sheet | `ui/sheet.tsx` | `Sheet`, `SheetTrigger`, `SheetContent`, `SheetHeader`, `SheetTitle`, `SheetDescription`, `SheetFooter`, `SheetClose` | 抽屉（新增/编辑表单默认用 Sheet） |
| Table | `ui/table.tsx` | `Table`, `TableHeader`, `TableBody`, `TableFooter`, `TableHead`, `TableRow`, `TableCell`, `TableCaption` | 基础表格（业务页面优先用 DataTable） |
| Badge | `ui/badge.tsx` | `Badge`, `badgeVariants` | 标签（业务状态优先用 StatusBadge） |
| Card | `ui/card.tsx` | `Card`, `CardHeader`, `CardTitle`, `CardDescription`, `CardAction`, `CardContent`, `CardFooter` | 卡片容器 |
| Tabs | `ui/tabs.tsx` | `Tabs`, `TabsList`, `TabsTrigger`, `TabsContent` | 详情页 Tab |
| Alert | `ui/alert.tsx` | `Alert`, `AlertTitle`, `AlertDescription`, `AlertAction` | 提示条 |
| Checkbox / Switch | `ui/checkbox.tsx`、`ui/switch.tsx` | `Checkbox`、`Switch` | 勾选 / 开关 |
| Calendar | `ui/calendar.tsx` | `Calendar`, `CalendarDayButton` | 日历基础（业务页面优先用 DatePicker） |
| Popover | `ui/popover.tsx` | `Popover`, `PopoverTrigger`, `PopoverContent` 等 | 浮层 |
| Skeleton | `ui/skeleton.tsx` | `Skeleton` | 骨架屏 |
| Sonner | `ui/sonner.tsx` | `Toaster` | 全局 Toast（已在 Providers 挂载） |
| Tooltip | `ui/tooltip.tsx` | `Tooltip`, `TooltipTrigger`, `TooltipContent` 等 | 文字提示（TooltipProvider 已在 Providers 挂载） |
| Separator | `ui/separator.tsx` | `Separator` | 分割线 |
| Pagination（基础） | `ui/pagination.tsx` | `Pagination` 等 | 基础分页样式（业务列表请使用 shared/Pagination） |
| Empty（基础） | `ui/empty.tsx` | `Empty`, `EmptyHeader`, `EmptyTitle`, `EmptyDescription`, `EmptyMedia`, `EmptyContent` | 空状态基础（业务请使用 shared/EmptyState） |

## 一（补充）、布局组件（`frontend/src/components/layout/`，Phase 1）

| 组件 | 文件 | 说明 |
|---|---|---|
| DashboardShell | `layout/dashboard-shell.tsx` | 后台整体布局：侧边栏（桌面折叠 + 移动端 Sheet）、顶栏、多标签页栏、内容区；负责登录态守卫与 401 失效跳转（监听 `zhiflow:unauthorized` 事件） |
| Sidebar | `layout/sidebar.tsx` | 左侧导航，菜单由后端 `/auth/me` 按权限下发；支持折叠与分组展开；图标名通过固定映射解析 lucide 图标 |
| Topbar | `layout/topbar.tsx` | 顶部导航：折叠/移动端菜单按钮、面包屑（按菜单配置与当前路由生成）、当前用户下拉菜单（角色展示 + 退出登录） |
| PageTabs | `layout/page-tabs.tsx` | 后台多标签页栏：按用户维度在 sessionStorage 保留已打开页面，支持标签切换、单独关闭、当前标签滚动可见与滚动位置恢复；标签按菜单权限过滤，工作台固定不可关闭；详情页标题自动显示“客户详情 #ID / 商机详情 #ID” |

### 多标签页状态 Hook（`frontend/src/hooks/use-tab-state.ts`）
- `useTabState(key, initialValue)`：按当前 `pathname` 将筛选、分页、排序、详情 Tab 等状态持久化到 `sessionStorage`，切换标签或刷新后恢复；关闭标签时清理对应路径状态，退出登录时清理全部标签与状态。
- 列表页的 `keyword`、筛选条件、`page`、`pageSize`、`sorting`，以及客户/商机详情页的 `activeTab` 已接入；`SearchForm` 的输入草稿也按路径保留。

## 二、业务共享组件（`frontend/src/components/shared/`）

| 组件 | 文件 | 导出 | 说明 |
|---|---|---|---|
| DataTable | `shared/data-table.tsx` | `DataTable`, `DataTableColumn<TData>`, `DataTableProps` | 通用数据表格。内置：加载骨架、错误状态（含重试）、空状态、受控排序、服务端分页栏、行点击、工具栏。属性：`columns`、`data`、`getRowId`、`loading`、`error`、`onRetry`、`emptyTitle`、`emptyDescription`、`emptyAction`、`sorting`、`onSortingChange`、`manualSorting`、`page`、`pageSize`、`total`、`onPageChange`、`onPageSizeChange`、`onRowClick`、`toolbar`、`skeletonRows` |
| Pagination | `shared/pagination.tsx` | `Pagination` | 服务端分页栏：总条数、每页条数切换、页码（带省略号）、上一页/下一页。属性：`page`（从 1 开始）、`pageSize`、`total`、`onPageChange`、`onPageSizeChange`、`pageSizeOptions`、`disabled` |
| SearchForm | `shared/search-form.tsx` | `SearchForm` | 关键词搜索表单：输入框 + 查询 + 重置，可放额外筛选控件（`children`）与右侧操作按钮（`actions`）。属性：`defaultValue`、`placeholder`、`loading`、`onSearch(keyword)`、`onReset`、`actions`；输入草稿通过 `useTabState` 按页面路径保留 |
| FilterBar | `shared/filter-bar.tsx` | `FilterBar`, `FilterItem` | 筛选区容器与单项（标签 + 控件），统一间距与响应式换行。属性：`FilterBar`：`children`、`actions`；`FilterItem`：`label`、`htmlFor` |
| DatePicker | `shared/date-picker.tsx` | `DatePicker`, `DATE_FORMAT` | 单日期选择器（Popover + Calendar，中文 locale，`yyyy-MM-dd` 字符串受控）。属性：`value`、`onChange`、`placeholder`、`disabled`、`clearable`、`minDate`、`maxDate` |
| ConfirmDialog | `shared/confirm-dialog.tsx` | `ConfirmDialog` | 二次确认弹窗，支持 `variant: "destructive"`、`loading` 防重复提交。属性：`open`、`onOpenChange`、`title`、`description`、`confirmText`、`cancelText`、`variant`、`loading`、`onConfirm` |
| StatusBadge | `shared/status-badge.tsx` | `StatusBadge`, `StatusTone`, `StatusOption` | 状态标签：`status` 英文枚举 + `options` 字典映射 `{ label, tone }`，tone：success/warning/danger/info/primary/neutral；各模块维护自己的状态字典 |
| EmptyState | `shared/empty-state.tsx` | `EmptyState` | 统一空状态（图标 + 标题 + 描述 + 操作）。属性：`icon`、`title`、`description`、`action` |
| LoadingState | `shared/loading-state.tsx` | `LoadingState` | 统一加载状态，`variant: "spinner" \| "skeleton"`，`text`、`rows` |
| ImportExportActions | `shared/import-export-actions.tsx` | `ImportExportActions`, `ImportExportActionsProps` | 列表导入导出操作组：按当前筛选条件导出 CSV、下载导入模板、弹窗上传 CSV 导入并展示行级错误，成功后自动失效查询缓存。属性：`module`、`query`（当前筛选/排序参数）、`canExport`（传入 `*.export` 权限结果）、`canImport`（传入 `*.import` 权限结果）、`label`；已接入客户、联系人（客户详情 Tab）、客户标签、线索、跟进、商机、商机阶段、服务项目及报价/合同/订单/案件/收款/退款列表 |
| RegionCascader | `shared/region-cascader.tsx` | `RegionCascader`, `RegionCascaderProps`, `RegionCascaderValue`, `RegionCascaderFallbackNames` | 省市区三级联动受控组件：基于 `GET /regions` 按省→市→区逐级加载，切换上级自动清空下级；内置加载禁用、加载失败、空数据与历史名称提示状态。属性：`value`（`{ province_code, city_code, district_code }`，编码或 `null`）、`onChange(next)`、`active`（是否启用查询，默认 `true`）、`disabled`、`idPrefix`（默认 `region`）、`fallbackNames`（历史仅有名称无编码时的提示）、`className` |

### RegionCascader 省市区三级联动组件

**数据依赖**
- 区域字典来自后端 `GET /api/v1/regions`：不传参数返回省份列表，传 `parent_code` 返回下级城市/区县列表。
- 全国数据由后端命令 `php artisan regions:sync` 从高德行政区划 API 同步到 `regions` 表；前端只提交编码，后端负责校验层级并回写标准名称。

**受控用法（React Hook Form）**
```tsx
const provinceCode = useWatch({ control, name: "province_code" })
const cityCode = useWatch({ control, name: "city_code" })
const districtCode = useWatch({ control, name: "district_code" })

<RegionCascader
  active={open}
  idPrefix="customer"
  value={{
    province_code: provinceCode === "none" ? null : provinceCode,
    city_code: cityCode === "none" ? null : cityCode,
    district_code: districtCode === "none" ? null : districtCode,
  }}
  onChange={(next) => {
    setValue("province_code", next.province_code ?? "none")
    setValue("city_code", next.city_code ?? "none")
    setValue("district_code", next.district_code ?? "none")
  }}
  fallbackNames={legacyRegionNames}
/>
```

**行为约定**
- 选择省份时清空城市与区县；选择城市时清空区县；选择「请选择…」选项时清空对应编码。
- 查询缓存键：省份 `["regions", "provinces"]`，下级 `["regions", "children", parentCode]`，缓存时间 10 分钟。
- 城市/区县在父级未选或下级加载中时禁用；省份加载中时禁用。
- 兼容非标准三级结构：香港/澳门特别行政区在字典中为「省 → 区县」（无城市层级），此时城市选择禁用并显示「无城市层级」，区县直接从省的下级加载；东莞、中山等无区县层级的城市在区县选择处显示「无区县」。缺失层级的编码以 `null` 提交，后端已兼容。
- 历史客户仅有省市区名称、无编码时，可通过 `fallbackNames` 展示原地址提示；未重新选择时不覆盖原名称。
- 当前已接入：`customers/customer-form-sheet.tsx`（客户新增/编辑）。

### 使用示例（列表页标准组合）
```tsx
<SearchForm onSearch={setKeyword} onReset={() => setKeyword("")}>
  <FilterItem label="客户类型">
    <Select value={type} onValueChange={setType}>
      <SelectTrigger className="w-[150px]"><SelectValue /></SelectTrigger>
      <SelectContent>
        <SelectItem value="all">全部</SelectItem>
        <SelectItem value="company">企业</SelectItem>
      </SelectContent>
    </Select>
  </FilterItem>
</SearchForm>

<DataTable
  columns={columns}
  data={rows}
  loading={isLoading}
  error={error ? "加载失败，请稍后重试" : null}
  onRetry={refetch}
  page={page}
  pageSize={pageSize}
  total={total}
  onPageChange={setPage}
  onPageSizeChange={setPageSize}
/>
```

## 二（补充）、业务组件（Phase 2，`frontend/src/components/{customers,leads,follow-ups}/`）

| 组件 | 文件 | 导出 | 说明 |
|---|---|---|---|
| CustomerFormSheet | `customers/customer-form-sheet.tsx` | `CustomerFormSheet` | 客户新增/编辑抽屉（RHF + Zod）；内部拉取 `/options` 与客户标签；创建时读取 `meta.duplicate_name` 做同名提醒；负责人字段在无 `customers.assign` 权限时禁用 |
| ContactFormSheet | `customers/contact-form-sheet.tsx` | `ContactFormSheet` | 联系人新增/编辑抽屉，支持主要联系人标记 |
| FollowUpFormSheet | `follow-ups/follow-up-form-sheet.tsx` | `FollowUpFormSheet` | 跟进记录新增抽屉；支持预设客户/线索/商机（详情页、提醒页）或下拉选择客户/线索/商机（跟进列表页）；客户预设时可关联联系人；日期使用 DatePicker；成功后同时失效 `follow-ups` 与 `follow-up-reminders` |
| LeadFormSheet | `leads/lead-form-sheet.tsx` | `LeadFormSheet` | 线索新增/编辑抽屉；新增时可选择负责人或「暂不分配」，编辑时负责人只读并提示使用分配/转派 |
| LeadAssignDialog | `leads/lead-assign-dialog.tsx` | `LeadAssignDialog`, `LeadAssignAction` | 线索分配/转派/退回弹窗；选择目标负责人（退回时隐藏）与原因说明；父组件按需挂载以重置表单状态 |
| LeadDetailSheet | `leads/lead-detail-sheet.tsx` | `LeadDetailSheet` | 线索详情抽屉：基本信息、操作按钮（按权限与状态展示）、分配历史时间线、跟进记录列表与新增跟进入口 |

## 二（补充）、业务组件（Phase 3，`frontend/src/components/{opportunities,quotes}/`）

| 组件 | 文件 | 导出 | 说明 |
|---|---|---|---|
| OpportunityFormSheet | `opportunities/opportunity-form-sheet.tsx` | `OpportunityFormSheet` | 商机新增/编辑抽屉（RHF + Zod）；选择客户后联动加载联系人；创建时选择可创建的启用阶段（排除赢单/输单），编辑时阶段只读；负责人默认当前用户；支持客户详情页预设 `customerId` |
| OpportunityStageDialog | `opportunities/opportunity-stage-dialog.tsx` | `OpportunityStageDialog` | 商机阶段变更弹窗；从启用阶段中选择目标阶段；选择输单阶段时显示必填输单原因；赢单阶段展示概率自动 100% 提示 |
| QuoteFormSheet | `quotes/quote-form-sheet.tsx` | `QuoteFormSheet` | 报价单新增/编辑抽屉（RHF + Zod + useFieldArray）；客户与商机联动、报价日期/有效期 DatePicker、动态明细增删、前端金额预览并提示以后端计算为准；校验明细折扣与整单折扣；支持商机详情页预设客户与商机 |
| QuoteDetailSheet | `quotes/quote-detail-sheet.tsx` | `QuoteDetailSheet` | 报价单详情抽屉；展示客户/商机关联、明细表格、合计与备注；草稿可进入编辑；按状态与权限展示状态流转按钮（标记已发送/接受/拒绝/标记过期），统一使用 ConfirmDialog 二次确认 |

## 二（补充）、业务组件（Phase 4，`frontend/src/components/{service-items,contracts,orders}/`）

| 组件 | 文件 | 导出 | 说明 |
|---|---|---|---|
| ServiceItemFormSheet | `service-items/service-item-form-sheet.tsx` | `ServiceItemFormSheet` | 服务项目新增/编辑抽屉（RHF + Zod）；维护编码、名称、类别、默认价格、状态与服务说明 |
| ContractFormSheet | `contracts/contract-form-sheet.tsx` | `ContractFormSheet` | 合同新增/编辑抽屉（RHF + Zod + useFieldArray）；客户与关联报价联动、签约/开始/结束日期 DatePicker、明细选择服务项目自动带出名称与默认单价、前端金额预览并提示以后端计算为准；支持客户详情页预设客户 |
| ContractDetailSheet | `contracts/contract-detail-sheet.tsx` | `ContractDetailSheet` | 合同详情抽屉；展示基本信息、明细表格、合同总额、备注；按状态与权限展示提交待签署/标记已签署/终止/到期按钮（ConfirmDialog）；草稿可编辑、已签署可生成订单；附件区域支持上传、鉴权 blob 下载与删除确认 |
| OrderFormSheet | `orders/order-form-sheet.tsx` | `OrderFormSheet` | 订单新增/编辑抽屉（RHF + Zod + useFieldArray）；创建时可选择已签署合同（自动带出合同明细与金额并锁定）或手动填写客户与明细；支持客户详情页预设客户、合同详情页预设合同；明细含服务类别与交付说明 |
| OrderDetailSheet | `orders/order-detail-sheet.tsx` | `OrderDetailSheet` | 订单详情抽屉；展示基本信息、明细表格（含每项已生成案件数）、金额汇总（订单/已收/待收）、已生成案件列表；按状态与权限展示开始处理/完成/取消按钮（ConfirmDialog）与「生成待办理案件」幂等入口；待处理手动订单可编辑 |

## 二（补充）、业务组件（Phase 5，`frontend/src/components/cases/`）

| 组件 | 文件 | 导出 | 说明 |
|---|---|---|---|
| CaseFormSheet | `cases/case-form-sheet.tsx` | `CaseFormSheet` | 案件新增/编辑抽屉（RHF + Zod）；类型/客户/案件名称必填，按案件类型动态展示申请号、类别/分类、受理机关标签；创建时可选关联订单与订单明细（联动客户订单与订单明细）及下一期限；编辑时不提交来源订单与下一期限；支持客户详情页预设 `customerId` / `customerLabel` |
| CaseDetailSheet | `cases/case-detail-sheet.tsx` | `CaseDetailSheet` | 案件详情抽屉；展示基本信息、动态类型字段、客户/来源订单/经办/负责人/部门、下一期限；按状态与权限展示状态流转按钮（ConfirmDialog）、调整期限、编辑；主体列表增改删、进度事件列表与登记、附件上传/blob 下载/删除 |
| CasePartyDialog | `cases/case-party-dialog.tsx` | `CasePartyDialog` | 案件主体新增/编辑弹窗（party_type、名称、证件号、联系方式、备注） |
| CaseEventDialog | `cases/case-event-dialog.tsx` | `CaseEventDialog` | 案件进度事件登记弹窗（event_type、event_date、title、content、可空 next_deadline_at） |
| CaseDeadlineDialog | `cases/case-deadline-dialog.tsx` | `CaseDeadlineDialog` | 调整/清除案件下一期限弹窗；关闭时卸载内部表单以保证重新打开以最新期限初始化 |

## 二（补充）、业务组件（Phase 6，`frontend/src/components/{payments,refunds}/`）

| 组件 | 文件 | 导出 | 说明 |
|---|---|---|---|
| PaymentFormSheet | `payments/payment-form-sheet.tsx` | `PaymentFormSheet` | 收款登记抽屉（RHF + Zod）；客户必选、订单可选（按客户联动，自动带出待收金额并展示订单金额/已收/待收）、金额、收款方式、收款时间 DatePicker、外部流水号、备注；选项来自 `/payments/options` |
| PaymentDetailSheet | `payments/payment-detail-sheet.tsx` | `PaymentDetailSheet` | 收款详情抽屉；展示收款信息、已退/退款占用中/可退余额与退款记录表格；按权限与状态展示「申请退款」「作废收款」（ConfirmDialog） |
| RefundFormSheet | `refunds/refund-form-sheet.tsx` | `RefundFormSheet` | 退款申请抽屉（RHF + Zod）；支持从收款列表/详情预设原收款或从已确认收款中选择，展示可退余额并校验退款金额上限，填写退款原因 |
| RefundDetailSheet | `refunds/refund-detail-sheet.tsx` | `RefundDetailSheet` | 退款详情抽屉；展示退款状态、原收款与客户、订单、申请人/审批人、时间节点与退款原因；按状态与权限展示通过审批/驳回申请/登记退款完成（ConfirmDialog） |

## 三、新增组件流程
1. 先检索本表与 `src/components/`，确认无同类组件。
2. 通用 UI 优先用 `npx shadcn@latest add <name>` 引入；业务通用组件放 `src/components/shared/`。
3. 必须支持加载、空、错误、禁用等必要状态，文案使用简体中文。
4. 完成后登记到本表（文件、导出、属性、用途）。

## 四、页面与请求约定（Phase 1–6）
- 请求封装：`src/lib/api.ts`（`request` / `requestData` / `requestPage` / `ApiError`，并导出 `API_BASE_URL`；Token 存 `localStorage` 的 `zhiflow_token`；401 时清 Token 并派发 `zhiflow:unauthorized` 事件）。
- 登录态：`src/hooks/use-auth.ts` 的 `useAuth()`（基于 TanStack Query 拉取 `/auth/me`，提供 `user`、`roles`、`permissions`、`menus`、`can(permission)`、`logout()`）。
- 接口服务：`src/services/*.ts`（auth、users、departments、roles、dictionaries、audit-logs、dashboard；Phase 2 新增 options、customers、contacts、customer-tags、leads、follow-ups；Phase 3 新增 opportunity-stages、opportunities、quotes，并在 follow-ups 中增加提醒接口 `fetchFollowUpReminders`；Phase 4 新增 service-items、contracts（含附件上传/删除/鉴权 blob 下载）、orders（含 `generateOrderCases`），并在 options 增加 `service_items`；Phase 5 新增 `ip-cases`（案件 CRUD、状态、期限、主体、进度事件、附件上传/删除/鉴权 blob 下载、期限提醒 `fetchIpCaseDeadlines`）；Phase 6 新增 `payments`（列表/详情/登记/作废/表单选项）、`refunds`（列表/详情/申请/审批/退款完成）、`reports`（统计汇总 `fetchReportSummary`、鉴权 blob CSV 导出 `downloadReportExport`）；增量新增 `regions`（省市区字典 `fetchRegions(parentCode?)`））。
- 页面：`/login`、`/dashboard`、`/system/{users,departments,roles,dictionaries,audit-logs}`；Phase 2 新增 `/customers`、`/customers/[id]`、`/leads`、`/follow-ups`、`/customer-tags`；Phase 3 新增 `/opportunities`、`/opportunities/[id]`、`/quotes`、`/opportunity-stages`、`/follow-up-reminders`，并将 `/customers/[id]` 商机 Tab 替换为真实商机列表与新增入口；Phase 4 新增 `/contracts`、`/orders`、`/service-items`，并将 `/customers/[id]` 合同 Tab、订单 Tab 替换为真实列表、新增入口与详情弹层；Phase 5 新增 `/cases`（列表/筛选/排序/详情/新增编辑）、`/case-deadlines`（期限提醒统计与卡片列表），并将 `/customers/[id]` 案件 Tab 替换为真实列表、新增入口与详情弹层；Phase 6 新增 `/payments`（收款列表/筛选/登记/详情/作废/申请退款）、`/refunds`（退款列表/筛选/申请/详情/审批/登记退款完成）、`/reports`（经营统计卡片、客户新增趋势、收款退款月度汇总、商机/订单/案件分布、员工与部门业绩、日期筛选与 CSV 导出）。
- 表单统一使用 React Hook Form + Zod，弹层新增/编辑使用 Sheet，二次确认使用 ConfirmDialog，状态标签使用 StatusBadge + 常量映射（`src/lib/constants.ts`）。
- 业务枚举与颜色映射集中在 `src/lib/constants.ts`：`CUSTOMER_STATUS_OPTIONS`、`CUSTOMER_TYPE_OPTIONS`、`LEAD_STATUS_OPTIONS`、`FOLLOW_UP_TYPE_OPTIONS`、`OPPORTUNITY_STATUS_OPTIONS`、`QUOTE_STATUS_OPTIONS`、`SERVICE_CATEGORY_OPTIONS`、`CONTRACT_STATUS_OPTIONS`、`ORDER_STATUS_OPTIONS`、`CASE_STATUS_OPTIONS`、`REMINDER_STATUS_OPTIONS`、`PAYMENT_STATUS_OPTIONS`、`PAYMENT_METHOD_OPTIONS`、`REFUND_STATUS_OPTIONS`、`SERVICE_TYPE_OPTIONS`、`PARTY_TYPE_OPTIONS`、`EVENT_TYPE_OPTIONS`、`caseTypeFieldLabels`、`TAG_COLOR_OPTIONS` / `tagTone`、`formatMoney`，并补充审计动作（含 Phase 6 收款/退款/导出）与主体类型中文映射。
- 业务表单的负责人/部门/字典/服务项目选项统一来自 `GET /options`（`services/options.ts`），避免依赖系统管理权限。
- 前端金额仅做预览展示，报价、合同、订单最终金额始终以后端返回为准；状态流转均有二次确认或明确校验提示。
- 合同附件与案件附件下载均通过 `downloadContractAttachment` / `downloadIpCaseAttachment` 携带 Bearer Token 请求 blob 后触发浏览器下载，不直接使用公开文件 URL。
- 报表导出通过 `downloadReportExport` 携带 Bearer Token 请求 CSV blob 并触发浏览器下载，导出类型与日期筛选由前端传入，权限、数据范围、限流与审计由后端强制校验。

## 五、已知约定与注意事项
- `next.config.ts` 已关闭 `cacheComponents` / `partialPrefetching`：TanStack Table v8 内部在渲染期调用 `Date.now()`，与 Cache Components 预渲染检查冲突；如后续启用需重新评估。
- `frontend/AGENTS.md` 由 Next.js 16 自动生成（`next dev`/`next build` 会重写），用于提示查阅本地 Next 文档，不属于业务规则。
- 组件验证方式：临时页面 + 浏览器实际操作（已对 DataTable 排序/加载/空状态、DatePicker、ConfirmDialog 验证通过）。
