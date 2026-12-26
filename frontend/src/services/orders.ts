import { requestData, requestPage } from "@/lib/api"
import type { IpCase, Order, OrderStatus } from "@/types/api"

export interface OrderQuery {
  keyword?: string
  status?: string
  customer_id?: number | string
  contract_id?: number | string
  owner_user_id?: number | string
  department_id?: number | string
  order_date_from?: string
  order_date_to?: string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface OrderItemPayload {
  service_item_id?: number | null
  item_name: string
  quantity: number
  unit_price: number
  service_category?: string | null
  delivery_note?: string | null
}

export interface OrderPayload {
  contract_id?: number | null
  customer_id?: number | null
  order_date: string
  owner_user_id?: number | null
  department_id?: number | null
  remark?: string | null
  items?: OrderItemPayload[]
}

export interface GenerateCasesResult {
  generated_count: number
  skipped_count: number
  cases: IpCase[]
}

export async function fetchOrders(query: OrderQuery = {}) {
  return requestPage<Order>("/orders", { query: { ...query } })
}

export async function fetchOrder(id: number): Promise<Order> {
  return requestData<Order>(`/orders/${id}`)
}

export async function createOrder(payload: OrderPayload): Promise<Order> {
  return requestData<Order>("/orders", { method: "POST", body: payload })
}

export async function updateOrder(id: number, payload: OrderPayload): Promise<Order> {
  return requestData<Order>(`/orders/${id}`, { method: "PUT", body: payload })
}

export async function updateOrderStatus(id: number, status: OrderStatus): Promise<Order> {
  return requestData<Order>(`/orders/${id}/status`, {
    method: "PATCH",
    body: { status },
  })
}

export async function generateOrderCases(id: number): Promise<GenerateCasesResult> {
  return requestData<GenerateCasesResult>(`/orders/${id}/generate-cases`, {
    method: "POST",
  })
}
