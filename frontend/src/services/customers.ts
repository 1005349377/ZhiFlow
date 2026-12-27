import { request, requestData, requestPage } from "@/lib/api"
import type { Customer } from "@/types/api"

export interface CustomerQuery {
  keyword?: string
  customer_type?: string
  source?: string
  level?: string
  status?: string
  owner_user_id?: number | string
  department_id?: number | string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface CustomerPayload {
  name: string
  customer_type: "company" | "individual"
  source?: string | null
  industry?: string | null
  credit_code?: string | null
  phone?: string | null
  email?: string | null
  province?: string | null
  city?: string | null
  district?: string | null
  province_code?: string | null
  city_code?: string | null
  district_code?: string | null
  address?: string | null
  owner_user_id?: number | null
  department_id?: number | null
  level?: string | null
  remark?: string | null
  tag_ids?: number[]
}

export async function fetchCustomers(query: CustomerQuery) {
  return requestPage<Customer>("/customers", { query: { ...query } })
}

export async function fetchCustomer(id: number): Promise<Customer> {
  return requestData<Customer>(`/customers/${id}`)
}

/** 创建客户：返回完整响应以便读取同名重复提醒 meta */
export async function createCustomer(payload: CustomerPayload) {
  return request<Customer>("/customers", { method: "POST", body: payload })
}

export async function updateCustomer(id: number, payload: CustomerPayload): Promise<Customer> {
  return requestData<Customer>(`/customers/${id}`, { method: "PUT", body: payload })
}

export async function updateCustomerStatus(
  id: number,
  status: "active" | "inactive"
): Promise<Customer> {
  return requestData<Customer>(`/customers/${id}/status`, { method: "PATCH", body: { status } })
}

export async function syncCustomerTags(id: number, tagIds: number[]): Promise<Customer> {
  return requestData<Customer>(`/customers/${id}/tags`, {
    method: "PUT",
    body: { tag_ids: tagIds },
  })
}
