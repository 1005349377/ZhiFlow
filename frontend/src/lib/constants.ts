import type { DataScopeValue } from "@/types/api"

export const STATUS_OPTIONS = {
  active: { label: "启用", tone: "success" as const },
  disabled: { label: "停用", tone: "neutral" as const },
}

export const DATA_SCOPE_OPTIONS: { value: DataScopeValue; label: string }[] = [
  { value: "self", label: "仅本人" },
  { value: "self_and_subordinates", label: "本人及下属" },
  { value: "department", label: "所属部门" },
  { value: "company", label: "全公司" },
]

export const CUSTOMER_STATUS_OPTIONS = {
  active: { label: "启用", tone: "success" as const },
  inactive: { label: "停用", tone: "neutral" as const },
}

export const CUSTOMER_TYPE_OPTIONS: { value: "company" | "individual"; label: string }[] = [
  { value: "company", label: "企业" },
  { value: "individual", label: "个人" },
]

export const LEAD_STATUS_OPTIONS = {
  new: { label: "待分配", tone: "info" as const },
  assigned: { label: "已分配", tone: "primary" as const },
  following: { label: "跟进中", tone: "warning" as const },
  converted: { label: "已转化", tone: "success" as const },
  invalid: { label: "无效", tone: "neutral" as const },
}

export const FOLLOW_UP_TYPE_OPTIONS: { value: string; label: string }[] = [
  { value: "call", label: "电话沟通" },
  { value: "visit", label: "上门拜访" },
  { value: "wechat", label: "微信沟通" },
  { value: "email", label: "邮件沟通" },
  { value: "other", label: "其他" },
]

export const OPPORTUNITY_STATUS_OPTIONS = {
  open: { label: "进行中", tone: "info" as const },
  won: { label: "赢单", tone: "success" as const },
  lost: { label: "输单", tone: "danger" as const },
}

export const QUOTE_STATUS_OPTIONS = {
  draft: { label: "草稿", tone: "neutral" as const },
  sent: { label: "已发送", tone: "info" as const },
  accepted: { label: "已接受", tone: "success" as const },
  rejected: { label: "已拒绝", tone: "danger" as const },
  expired: { label: "已过期", tone: "warning" as const },
}

export const SERVICE_TYPE_OPTIONS: { value: string; label: string }[] = [
  { value: "trademark", label: "商标服务" },
  { value: "patent", label: "专利服务" },
  { value: "copyright", label: "版权服务" },
  { value: "other", label: "其他" },
]

export const SERVICE_CATEGORY_OPTIONS: { value: string; label: string }[] = [
  { value: "trademark", label: "商标" },
  { value: "patent", label: "专利" },
  { value: "copyright", label: "版权" },
  { value: "other", label: "其他" },
]

export const CONTRACT_STATUS_OPTIONS = {
  draft: { label: "草稿", tone: "neutral" as const },
  pending: { label: "待签署", tone: "info" as const },
  signed: { label: "已签署", tone: "success" as const },
  terminated: { label: "已终止", tone: "danger" as const },
  expired: { label: "已到期", tone: "warning" as const },
}

export const ORDER_STATUS_OPTIONS = {
  pending: { label: "待处理", tone: "neutral" as const },
  in_progress: { label: "进行中", tone: "info" as const },
  completed: { label: "已完成", tone: "success" as const },
  cancelled: { label: "已取消", tone: "danger" as const },
}

export const CASE_STATUS_OPTIONS = {
  draft: { label: "草稿", tone: "neutral" as const },
  preparing: { label: "准备中", tone: "info" as const },
  submitted: { label: "已提交", tone: "primary" as const },
  in_review: { label: "审查中", tone: "warning" as const },
  completed: { label: "已完成", tone: "success" as const },
  rejected: { label: "已驳回", tone: "danger" as const },
  withdrawn: { label: "已撤回", tone: "neutral" as const },
}

export const REMINDER_STATUS_OPTIONS = {
  overdue: { label: "已逾期", tone: "danger" as const },
  upcoming: { label: "即将到期", tone: "warning" as const },
}

export const TAG_COLOR_OPTIONS: { value: string; label: string; tone: "primary" | "info" | "success" | "warning" | "danger" | "neutral" }[] = [
  { value: "primary", label: "主题蓝", tone: "primary" },
  { value: "info", label: "天蓝", tone: "info" },
  { value: "success", label: "绿色", tone: "success" },
  { value: "warning", label: "橙色", tone: "warning" },
  { value: "danger", label: "红色", tone: "danger" },
  { value: "neutral", label: "灰色", tone: "neutral" },
]

export function tagTone(color: string | null | undefined) {
  const found = TAG_COLOR_OPTIONS.find((item) => item.value === color)
  return found?.tone ?? "neutral"
}

export const AUDIT_ACTION_LABELS: Record<string, string> = {
  "auth.login": "登录",
  "auth.logout": "退出登录",
  "auth.login_failed": "登录失败",
  "user.created": "新增员工",
  "user.updated": "编辑员工",
  "user.status_changed": "变更员工状态",
  "department.created": "新增部门",
  "department.updated": "编辑部门",
  "role.created": "新增角色",
  "role.updated": "编辑角色",
  "role.deleted": "删除角色",
  "dictionary.created": "新增字典",
  "dictionary.updated": "编辑字典",
  "dictionary.items_synced": "保存字典项",
  "customer.created": "新增客户",
  "customer.updated": "编辑客户",
  "customer.owner_changed": "变更客户负责人",
  "customer.status_changed": "变更客户状态",
  "customer.tags_synced": "保存客户标签",
  "contact.created": "新增联系人",
  "contact.updated": "编辑联系人",
  "contact.deleted": "删除联系人",
  "customer_tag.created": "新增客户标签",
  "customer_tag.updated": "编辑客户标签",
  "customer_tag.deleted": "删除客户标签",
  "lead.created": "新增线索",
  "lead.updated": "编辑线索",
  "lead.assigned": "分配线索",
  "lead.transferred": "转派线索",
  "lead.returned": "退回线索",
  "lead.status_changed": "变更线索状态",
  "lead.converted": "线索转客户",
  "follow_up.created": "新增跟进记录",
  "opportunity.created": "新增商机",
  "opportunity.updated": "编辑商机",
  "opportunity.stage_changed": "变更商机阶段",
  "opportunity_stage.created": "新增商机阶段",
  "opportunity_stage.updated": "编辑商机阶段",
  "opportunity_stage.deleted": "删除商机阶段",
  "quote.created": "新增报价单",
  "quote.updated": "编辑报价单",
  "quote.status_changed": "变更报价状态",
  "service_item.created": "新增服务项目",
  "service_item.updated": "编辑服务项目",
  "contract.created": "新增合同",
  "contract.updated": "编辑合同",
  "contract.status_changed": "变更合同状态",
  "contract.attachment_uploaded": "上传合同附件",
  "contract.attachment_deleted": "删除合同附件",
  "order.created": "新增订单",
  "order.updated": "编辑订单",
  "order.status_changed": "变更订单状态",
  "order.cases_generated": "订单生成案件",
}

export const AUDIT_ACTION_OPTIONS = Object.entries(AUDIT_ACTION_LABELS).map(([value, label]) => ({
  value,
  label,
}))

export function formatDateTime(value: string | null | undefined): string {
  if (!value) return "-"
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return "-"
  return new Intl.DateTimeFormat("zh-CN", {
    timeZone: "Asia/Shanghai",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
    hour12: false,
  }).format(date)
}

export function formatDate(value: string | null | undefined): string {
  if (!value) return "-"
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return "-"
  return new Intl.DateTimeFormat("zh-CN", {
    timeZone: "Asia/Shanghai",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(date)
}

export function formatMoney(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === "") return "-"
  const amount = Number(value)
  if (Number.isNaN(amount)) return "-"
  return `¥${amount.toLocaleString("zh-CN", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`
}

export const SUBJECT_TYPE_LABELS: Record<string, string> = {
  "App\\Models\\User": "员工",
  "App\\Models\\Department": "部门",
  "App\\Models\\Dictionary": "字典",
  "Spatie\\Permission\\Models\\Role": "角色",
  "App\\Models\\Customer": "客户",
  "App\\Models\\Contact": "联系人",
  "App\\Models\\CustomerTag": "客户标签",
  "App\\Models\\Lead": "线索",
  "App\\Models\\FollowUp": "跟进记录",
  "App\\Models\\Opportunity": "商机",
  "App\\Models\\OpportunityStage": "商机阶段",
  "App\\Models\\Quote": "报价单",
  "App\\Models\\QuoteItem": "报价明细",
  "App\\Models\\ServiceItem": "服务项目",
  "App\\Models\\Contract": "合同",
  "App\\Models\\ContractItem": "合同明细",
  "App\\Models\\ContractAttachment": "合同附件",
  "App\\Models\\Order": "订单",
  "App\\Models\\OrderItem": "订单明细",
  "App\\Models\\IpCase": "案件",
}

export function subjectTypeLabel(type: string | null): string {
  if (!type) return "-"
  return SUBJECT_TYPE_LABELS[type] ?? type
}
