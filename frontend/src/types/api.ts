/** 统一响应结构（与后端 ApiResponse 保持一致） */
export interface ApiResponse<T> {
  success: true
  message: string
  data: T
  meta?: PaginationMeta & Record<string, unknown>
}

export interface PaginationMeta {
  current_page: number
  per_page: number
  total: number
  last_page: number
}

export interface ApiErrorBody {
  success: false
  message: string
  code: string
  errors?: Record<string, string[]>
  meta?: PaginationMeta
}

export interface MenuItem {
  key: string
  label: string
  icon: string
  path: string | null
  permission: string | null
  children?: MenuItem[]
}

export interface User {
  id: number
  tenant_id: number
  name: string
  email: string | null
  phone: string | null
  status: "active" | "disabled"
  status_label: string
  data_scope: DataScopeValue
  data_scope_label: string
  department_id: number | null
  department?: { id: number; name: string } | null
  roles?: { id: number; name: string }[]
  last_login_at: string | null
  created_at: string | null
  updated_at: string | null
}

export type DataScopeValue = "self" | "self_and_subordinates" | "department" | "company"

export interface AuthPayload {
  token?: string
  token_type?: string
  user: User
  roles: string[]
  permissions: string[]
  menus: MenuItem[]
}

export interface Department {
  id: number
  parent_id: number | null
  name: string
  code: string
  leader_user_id: number | null
  leader?: { id: number; name: string } | null
  sort: number
  status: "active" | "disabled"
  status_label: string
  users_count?: number
  children?: Department[]
  created_at: string | null
  updated_at: string | null
}

export interface Role {
  id: number
  name: string
  guard_name: string
  permissions?: string[]
  is_protected?: boolean
  users_count?: number
  created_at: string | null
  updated_at: string | null
}

export interface PermissionItem {
  name: string
  label: string
  group: string
  group_label: string
}

export interface PermissionGroups {
  groups: { code: string; label: string }[]
  permissions: PermissionItem[]
}

export interface DictionaryItem {
  id: number
  label: string
  value: string
  sort: number
  status: "active" | "disabled"
}

export interface Dictionary {
  id: number
  code: string
  name: string
  status: "active" | "disabled"
  status_label: string
  remark: string | null
  items?: DictionaryItem[]
  created_at: string | null
  updated_at: string | null
}

export interface AuditLog {
  id: number
  action: string
  user: { id: number; name: string } | null
  subject_type: string | null
  subject_id: number | null
  before: Record<string, unknown> | null
  after: Record<string, unknown> | null
  ip_address: string | null
  user_agent: string | null
  created_at: string | null
}

export interface DashboardSummary {
  users_count: number
  departments_count: number
  roles_count: number
  dictionaries_count: number
}

export interface CommonOptions {
  service_items: {
    id: number
    code: string
    name: string
    category: string
    default_price: string
  }[]
  users: { id: number; name: string; department_id: number | null }[]
  departments: { id: number; name: string; parent_id: number | null }[]
  dictionaries: Record<string, { value: string; label: string }[]>
}

export interface Contact {
  id: number
  customer_id: number
  name: string
  position: string | null
  phone: string | null
  email: string | null
  wechat: string | null
  is_primary: boolean
  remark: string | null
  created_at: string | null
  updated_at: string | null
}

export interface CustomerTag {
  id: number
  name: string
  color: string | null
  sort: number
  status: "active" | "disabled"
  status_label: string
  customers_count?: number
  created_at: string | null
  updated_at: string | null
}

export interface CustomerOwnerHistory {
  id: number
  before: { owner_user_id?: number | null; owner_name?: string | null } | null
  after: { owner_user_id?: number | null; owner_name?: string | null } | null
  operator: { id: number; name: string } | null
  created_at: string | null
}

export interface RegionOption {
  code: string
  name: string
  parent_code: string | null
  level: "province" | "city" | "district"
}

export interface Customer {
  id: number
  tenant_id: number
  customer_no: string
  name: string
  customer_type: "company" | "individual"
  customer_type_label: string
  source: string | null
  industry: string | null
  credit_code: string | null
  phone: string | null
  email: string | null
  province: string | null
  city: string | null
  district: string | null
  province_code: string | null
  city_code: string | null
  district_code: string | null
  address: string | null
  owner_user_id: number | null
  owner?: { id: number; name: string } | null
  department_id: number | null
  department?: { id: number; name: string } | null
  level: string
  status: "active" | "inactive"
  status_label: string
  remark: string | null
  tags?: CustomerTag[]
  contacts?: Contact[]
  primary_contact?: Contact | null
  last_follow_up_at: string | null
  owner_histories?: CustomerOwnerHistory[]
  created_at: string | null
  updated_at: string | null
}

export type LeadStatus = "new" | "assigned" | "following" | "converted" | "invalid"

export interface LeadAssignment {
  id: number
  lead_id: number
  from_user_id: number | null
  from_user?: { id: number; name: string } | null
  to_user_id: number | null
  to_user?: { id: number; name: string } | null
  action: "assign" | "transfer" | "return"
  action_label: string
  reason: string | null
  assigned_by: number | null
  operator?: { id: number; name: string } | null
  created_at: string | null
}

export interface Lead {
  id: number
  tenant_id: number
  lead_no: string
  company_name: string | null
  contact_name: string | null
  phone: string | null
  email: string | null
  source: string | null
  demand: string | null
  status: LeadStatus
  status_label: string
  owner_user_id: number | null
  owner?: { id: number; name: string } | null
  department_id: number | null
  department?: { id: number; name: string } | null
  customer_id: number | null
  customer?: { id: number; name: string; customer_no: string } | null
  converted_at: string | null
  assignments?: LeadAssignment[]
  created_at: string | null
  updated_at: string | null
}

export type FollowUpType = "call" | "visit" | "wechat" | "email" | "other"

export interface FollowUp {
  id: number
  tenant_id: number
  customer_id: number | null
  customer?: { id: number; name: string; customer_no: string } | null
  lead_id: number | null
  lead?: { id: number; lead_no: string; company_name: string | null } | null
  opportunity_id: number | null
  opportunity?: {
    id: number
    opportunity_no: string
    name: string
    customer_id: number
  } | null
  contact_id: number | null
  contact?: { id: number; name: string } | null
  user_id: number
  user?: { id: number; name: string } | null
  type: FollowUpType
  type_label: string
  content: string
  next_follow_at: string | null
  result: string | null
  created_at: string | null
  updated_at: string | null
}

export type ReminderStatus = "overdue" | "upcoming"

export interface FollowUpReminder extends FollowUp {
  reminder_status: ReminderStatus
}

export interface FollowUpReminderMeta {
  total: number
  overdue: number
  upcoming: number
  days: number
}

export interface OpportunityStage {
  id: number
  code: string
  name: string
  sort: number
  is_won: boolean
  is_lost: boolean
  status: "active" | "disabled"
  status_label: string
  created_at: string | null
  updated_at: string | null
}

export type OpportunityStatus = "open" | "won" | "lost"

export interface Opportunity {
  id: number
  tenant_id: number
  opportunity_no: string
  customer_id: number
  customer?: { id: number; name: string; customer_no: string } | null
  contact_id: number | null
  contact?: { id: number; name: string } | null
  name: string
  service_type: string
  amount: string
  probability: number
  stage: string
  stage_name?: string
  stage_config?: {
    code: string
    name: string
    is_won: boolean
    is_lost: boolean
  } | null
  expected_close_date: string | null
  owner_user_id: number
  owner?: { id: number; name: string } | null
  department_id: number | null
  department?: { id: number; name: string } | null
  status: OpportunityStatus
  status_label: string
  lost_reason: string | null
  remark: string | null
  quotes_count?: number
  created_at: string | null
  updated_at: string | null
}

export type QuoteStatus = "draft" | "sent" | "accepted" | "rejected" | "expired"

export interface QuoteItem {
  id: number
  service_item_id: number | null
  item_name: string
  quantity: string
  unit_price: string
  discount: string
  amount: string
  remark: string | null
}

export interface Quote {
  id: number
  tenant_id: number
  quote_no: string
  customer_id: number
  customer?: { id: number; name: string; customer_no: string } | null
  opportunity_id: number | null
  opportunity?: { id: number; opportunity_no: string; name: string } | null
  quote_date: string
  valid_until: string | null
  subtotal: string
  discount_amount: string
  total_amount: string
  status: QuoteStatus
  status_label: string
  remark: string | null
  creator?: { id: number; name: string } | null
  items?: QuoteItem[]
  created_at: string | null
  updated_at: string | null
}

export interface ServiceItem {
  id: number
  tenant_id: number
  code: string
  name: string
  category: string
  category_label: string
  description: string | null
  default_price: string
  status: "active" | "disabled"
  status_label: string
  created_at: string | null
  updated_at: string | null
}

export type ContractStatus = "draft" | "pending" | "signed" | "terminated" | "expired"

export interface ContractItem {
  id: number
  service_item_id: number | null
  item_name: string
  quantity: string
  unit_price: string
  amount: string
  description: string | null
}

export interface ContractAttachment {
  id: number
  contract_id: number
  file_name: string
  file_size: number
  mime_type: string | null
  uploader?: { id: number; name: string } | null
  created_at: string | null
}

export interface Contract {
  id: number
  tenant_id: number
  contract_no: string
  customer_id: number
  customer?: { id: number; name: string; customer_no: string } | null
  quote_id: number | null
  quote?: { id: number; quote_no: string } | null
  name: string
  sign_date: string | null
  start_date: string | null
  end_date: string | null
  total_amount: string
  status: ContractStatus
  status_label: string
  owner_user_id: number
  owner?: { id: number; name: string } | null
  department_id: number | null
  department?: { id: number; name: string } | null
  remark: string | null
  creator?: { id: number; name: string } | null
  items?: ContractItem[]
  attachments?: ContractAttachment[]
  created_at: string | null
  updated_at: string | null
}

export type OrderStatus = "pending" | "in_progress" | "completed" | "cancelled"

export interface OrderItem {
  id: number
  service_item_id: number | null
  item_name: string
  quantity: string
  unit_price: string
  amount: string
  service_category: string
  service_category_label: string
  delivery_note: string | null
  cases_count?: number
}

export interface IpCaseParty {
  id: number
  ip_case_id: number
  party_type: string
  party_type_label: string
  name: string
  identifier: string | null
  contact_info: string | null
  remark: string | null
  created_at: string | null
  updated_at: string | null
}

export interface IpCaseEvent {
  id: number
  ip_case_id: number
  event_type: string
  event_type_label: string
  event_date: string
  title: string
  content: string | null
  operator_user_id: number | null
  operator?: { id: number; name: string } | null
  next_deadline_at: string | null
  created_at: string | null
}

export interface IpCaseAttachment {
  id: number
  ip_case_id: number
  file_name: string
  file_size: number
  mime_type: string | null
  uploader?: { id: number; name: string } | null
  created_at: string | null
}

export interface IpCase {
  id: number
  tenant_id: number
  case_no: string
  case_type: string
  case_type_label: string
  customer_id: number
  customer?: { id: number; name: string; customer_no: string } | null
  order_id: number | null
  order?: { id: number; order_no: string; order_date?: string | null } | null
  order_item_id: number | null
  order_item?: { id: number; item_name: string } | null
  case_name: string
  applicant_name: string | null
  application_no: string | null
  category_or_class: string | null
  jurisdiction: string | null
  filing_date: string | null
  status: string
  status_label: string
  handler_user_id: number | null
  handler?: { id: number; name: string } | null
  owner_user_id: number | null
  owner?: { id: number; name: string } | null
  department_id: number | null
  department?: { id: number; name: string } | null
  next_deadline_at: string | null
  remark: string | null
  creator?: { id: number; name: string } | null
  parties?: IpCaseParty[]
  events?: IpCaseEvent[]
  attachments?: IpCaseAttachment[]
  created_at: string | null
  updated_at: string | null
}

export interface IpCaseDeadlineItem extends IpCase {
  reminder_status: "overdue" | "upcoming"
  reminder_status_label: string
  days_left: number | null
}

export interface Order {
  id: number
  tenant_id: number
  order_no: string
  customer_id: number
  customer?: { id: number; name: string; customer_no: string } | null
  contract_id: number | null
  contract?: { id: number; contract_no: string; name: string } | null
  order_date: string
  total_amount: string
  received_amount: string
  status: OrderStatus
  status_label: string
  owner_user_id: number
  owner?: { id: number; name: string } | null
  department_id: number | null
  department?: { id: number; name: string } | null
  remark: string | null
  creator?: { id: number; name: string } | null
  items?: OrderItem[]
  cases?: IpCase[]
  created_at: string | null
  updated_at: string | null
}

export type PaymentStatus = "confirmed" | "voided"
export type PaymentMethod = "cash" | "bank" | "online" | "other"

export interface Payment {
  id: number
  tenant_id: number
  payment_no: string
  customer_id: number
  customer?: { id: number; name: string; customer_no: string } | null
  order_id: number | null
  order?: {
    id: number
    order_no: string
    order_date?: string | null
    total_amount?: string
  } | null
  amount: string
  payment_method: PaymentMethod
  payment_method_label: string
  paid_at: string
  status: PaymentStatus
  status_label: string
  reference_no: string | null
  received_by: number
  receiver?: { id: number; name: string } | null
  remark: string | null
  creator?: { id: number; name: string } | null
  refunded_amount: string
  reserved_refund_amount: string
  refundable_amount: string
  refunds?: Refund[]
  created_at: string | null
  updated_at: string | null
}

export type RefundStatus = "pending" | "approved" | "paid" | "rejected"

export interface Refund {
  id: number
  tenant_id: number
  refund_no: string
  payment_id: number
  payment?: {
    id: number
    payment_no: string
    amount: string
    payment_method: PaymentMethod
    payment_method_label: string
    paid_at: string | null
    status: PaymentStatus
    status_label: string
    customer?: { id: number; name: string; customer_no: string } | null
  } | null
  order_id: number | null
  order?: { id: number; order_no: string; order_date?: string | null } | null
  amount: string
  reason: string | null
  status: RefundStatus
  status_label: string
  requested_by: number
  requester?: { id: number; name: string } | null
  approved_by: number | null
  approver?: { id: number; name: string } | null
  approved_at: string | null
  refunded_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface PaymentFormOptions {
  customers: { id: number; name: string; customer_no: string }[]
  orders: {
    id: number
    order_no: string
    customer_id: number
    customer_name: string | null
    order_date: string | null
    total_amount: string
    received_amount: string
    status: OrderStatus
    status_label: string
  }[]
}

export interface ReportSummary {
  range: { date_from: string | null; date_to: string | null }
  customers: {
    total: number
    new_count: number
    trend: { month: string; count: number }[]
  }
  leads: {
    total: number
    converted: number
    conversion_rate: number
  }
  opportunities: {
    count: number
    total_amount: string
    won_count: number
    won_amount: string
    stages: { stage: string; stage_name: string; count: number; amount: string }[]
  }
  contracts: {
    count: number
    total_amount: string
    signed_count: number
    signed_amount: string
  }
  orders: {
    count: number
    total_amount: string
    received_amount: string
    outstanding_amount: string
    statuses: { status: string; status_label: string; count: number; amount: string }[]
  }
  finance: {
    payment_count: number
    payment_total: string
    voided_count: number
    refund_total: string
    refund_paid_total: string
    refund_pending_count: number
    refund_pending_amount: string
    net_received: string
    monthly: { month: string; payment_amount: string; refund_amount: string }[]
  }
  cases: {
    total: number
    by_type: { case_type: string; case_type_label: string; count: number }[]
    by_status: { status: string; status_label: string; count: number }[]
  }
  performance: {
    by_owner: {
      owner_user_id: number
      owner_name: string
      department_name: string | null
      contracts_count: number
      contract_amount: string
      orders_count: number
      order_amount: string
      received_amount: string
    }[]
    by_department: {
      department_id: number
      department_name: string
      contracts_count: number
      contract_amount: string
      orders_count: number
      order_amount: string
      received_amount: string
    }[]
  }
}
